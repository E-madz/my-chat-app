<?php

namespace Tests\Feature\Tenancy;

use App\Enums\WorkspaceRole;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Site;
use App\Models\Visitor;
use App\Models\WorkspaceMember;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route as LaravelRoute;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Tests\Concerns\ActsAsPanelMember;
use Tests\TestCase;

/**
 * Calls every operator endpoint that takes an id with an id from ANOTHER workspace and expects
 * "not found". A new endpoint with an unmapped parameter fails the test on purpose: add its
 * foreign id to $foreign so it is covered.
 */
class TenantIsolationSweepTest extends TestCase
{
    use ActsAsPanelMember, RefreshDatabase;

    private WorkspaceMember $ours;

    private WorkspaceMember $theirs;

    /** @var array<string, string> */
    private array $foreign;

    protected function setUp(): void
    {
        parent::setUp();

        Event::fake();

        // The most privileged role: if even an owner cannot reach another workspace, nobody can.
        $this->ours = WorkspaceMember::factory()->create(['role' => WorkspaceRole::Owner]);
        $this->theirs = WorkspaceMember::factory()->create();

        $site = Site::factory()->create(['workspace_id' => $this->theirs->workspace_id]);
        $visitor = Visitor::factory()->create(['site_id' => $site->id, 'name' => 'ForeignVisitor', 'ip_address' => '203.0.113.99']);
        $conversation = Conversation::factory()->create(['visitor_id' => $visitor->id]);
        Message::factory()->fromVisitor()->create(['conversation_id' => $conversation->id, 'body' => 'Foreign secret']);

        $this->foreign = [
            'conversation' => $conversation->id,
            'site' => (string) $site->id,
            'member' => (string) $this->theirs->id,
            'visitor' => (string) $visitor->id,
        ];
    }

    /** @return array<int, LaravelRoute> */
    private function panelRoutes(): array
    {
        return array_values(array_filter(
            Route::getRoutes()->getRoutes(),
            fn (LaravelRoute $route) => str_starts_with($route->uri(), 'api/v1/panel'),
        ));
    }

    public function test_foreign_ids_are_not_found_on_every_endpoint_that_takes_one(): void
    {
        $headers = $this->panelHeaders($this->ours);
        $checked = 0;

        foreach ($this->panelRoutes() as $route) {
            $parameters = $route->parameterNames();

            if ($parameters === []) {
                continue;
            }

            $uri = '/'.$route->uri();

            foreach ($parameters as $name) {
                $this->assertArrayHasKey($name, $this->foreign, "Map a foreign id for {{$name}} (route /{$route->uri()}) in this test.");
                $uri = str_replace('{'.$name.'}', $this->foreign[$name], $uri);
            }

            foreach (array_diff($route->methods(), ['HEAD', 'OPTIONS']) as $method) {
                $this->json($method, $uri, ['body' => 'x', 'name' => 'x'], $headers)
                    ->assertNotFound("{$method} /{$route->uri()} reached another workspace's data");
                $checked++;
            }
        }

        $this->assertGreaterThan(0, $checked);
        $this->assertDatabaseMissing('messages', ['body' => 'x']);
    }

    public function test_list_endpoints_never_contain_another_workspaces_data(): void
    {
        $headers = $this->panelHeaders($this->ours);
        $ownConversation = Conversation::factory()->create(['workspace_id' => $this->ours->workspace_id]);
        $checked = 0;

        foreach ($this->panelRoutes() as $route) {
            if ($route->parameterNames() !== [] || ! in_array('GET', $route->methods(), true)) {
                continue;
            }

            $body = $this->getJson('/'.$route->uri(), $headers)->assertOk()->getContent();

            foreach ([$this->foreign['conversation'], 'ForeignVisitor', '203.0.113.99', 'Foreign secret', $this->theirs->email] as $secret) {
                $this->assertStringNotContainsString($secret, $body, "/{$route->uri()} leaked another workspace's data");
            }
            $checked++;
        }

        $this->assertGreaterThan(0, $checked);
        $this->assertNotEmpty($ownConversation->id);
    }

    public function test_the_conversation_list_still_shows_our_own_data(): void
    {
        $own = Conversation::factory()->create(['workspace_id' => $this->ours->workspace_id]);

        $ids = collect($this->getJson('/api/v1/panel/conversations', $this->panelHeaders($this->ours))->assertOk()->json('data'))->pluck('id');

        $this->assertSame([$own->id], $ids->all());
    }
}
