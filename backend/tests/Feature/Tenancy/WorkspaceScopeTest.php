<?php

namespace Tests\Feature\Tenancy;

use App\Events\MessageSent;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Site;
use App\Models\Visitor;
use App\Models\Workspace;
use App\Models\WorkspaceMember;
use App\Tenancy\CurrentWorkspace;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class WorkspaceScopeTest extends TestCase
{
    use RefreshDatabase;

    private Workspace $a;

    private Workspace $b;

    protected function setUp(): void
    {
        parent::setUp();

        $this->a = Workspace::factory()->create();
        $this->b = Workspace::factory()->create();

        foreach ([$this->a, $this->b] as $workspace) {
            $site = Site::factory()->create(['workspace_id' => $workspace->id]);
            $visitor = Visitor::factory()->create(['site_id' => $site->id]);
            $conversation = Conversation::factory()->create(['visitor_id' => $visitor->id]);
            Message::factory()->fromVisitor()->create(['conversation_id' => $conversation->id]);
            WorkspaceMember::factory()->create(['workspace_id' => $workspace->id]);
        }
    }

    private function current(): CurrentWorkspace
    {
        return app(CurrentWorkspace::class);
    }

    /** @return array<string, array{class-string}> */
    public static function scopedModels(): array
    {
        return array_map(fn ($class) => [$class], [
            'conversation' => Conversation::class,
            'message' => Message::class,
            'site' => Site::class,
            'visitor' => Visitor::class,
            'member' => WorkspaceMember::class,
        ]);
    }

    /** @param class-string<Model> $model */
    #[DataProvider('scopedModels')]
    public function test_nothing_is_filtered_while_no_workspace_is_current(string $model): void
    {
        $this->assertSame(2, $model::count());
    }

    /** @param class-string<Model> $model */
    #[DataProvider('scopedModels')]
    public function test_queries_are_confined_to_the_current_workspace(string $model): void
    {
        $foreignId = $model::withoutGlobalScopes()->where('workspace_id', $this->b->id)->value('id');

        $this->current()->runAs($this->a->id, function () use ($model, $foreignId) {
            $this->assertSame(1, $model::count());
            $this->assertSame([$this->a->id], $model::pluck('workspace_id')->unique()->all());
            $this->assertNull($model::find($foreignId), 'a foreign row must be unreachable by id');
            $this->assertNull($model::where('workspace_id', $this->b->id)->first(), 'asking for it explicitly must not help');
        });
    }

    public function test_the_scope_can_be_lifted_deliberately(): void
    {
        $this->current()->runAs($this->a->id, function () {
            $this->assertSame(2, Conversation::withoutGlobalScopes()->count());
        });
    }

    public function test_the_context_is_restored_even_when_the_callback_throws(): void
    {
        $this->current()->set($this->b->id);

        try {
            $this->current()->runAs($this->a->id, fn () => throw new RuntimeException('boom'));
        } catch (RuntimeException) {
        }

        $this->assertSame($this->b->id, $this->current()->id());
    }

    public function test_new_rows_get_the_current_workspace(): void
    {
        $this->current()->runAs($this->a->id, function () {
            $site = Site::create(['name' => 'New', 'site_key' => 'k', 'allowed_origins' => []]);

            $this->assertSame($this->a->id, $site->workspace_id);
        });
    }

    public function test_a_row_cannot_be_created_in_another_workspace(): void
    {
        $this->expectException(LogicException::class);

        $this->current()->runAs($this->a->id, fn () => Site::create([
            'workspace_id' => $this->b->id,
            'name' => 'Sneaky',
            'site_key' => 'k',
        ]));
    }

    public function test_creating_rows_without_a_current_workspace_needs_an_explicit_one(): void
    {
        // Widget requests and jobs have no current workspace; they state it themselves.
        $site = Site::create(['workspace_id' => $this->b->id, 'name' => 'Explicit', 'site_key' => 'k2']);

        $this->assertSame($this->b->id, $site->workspace_id);
    }

    public function test_a_queued_event_can_still_restore_its_models_in_another_context(): void
    {
        // Workers run without a current workspace, and model restoration must not depend on one.
        $message = Message::withoutGlobalScopes()->where('workspace_id', $this->b->id)->firstOrFail();
        $payload = serialize(new MessageSent($message));

        $restored = $this->current()->runAs($this->a->id, fn () => unserialize($payload));

        $this->assertTrue($restored->message->is($message));
    }
}
