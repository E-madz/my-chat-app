<?php

namespace Tests\Feature\Tenancy;

use App\Enums\WorkspaceRole;
use App\Events\MessageSent;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\WorkspaceMember;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\ActsAsPanelMember;
use Tests\TestCase;

class ConversationAccessTest extends TestCase
{
    use ActsAsPanelMember, RefreshDatabase;

    /** @return array<string, array{WorkspaceRole}> */
    public static function roles(): array
    {
        return [
            'owner' => [WorkspaceRole::Owner],
            'admin' => [WorkspaceRole::Admin],
            'operator' => [WorkspaceRole::Operator],
        ];
    }

    #[DataProvider('roles')]
    public function test_every_role_can_read_and_answer_its_workspaces_conversations(WorkspaceRole $role): void
    {
        Event::fake([MessageSent::class]);
        $member = WorkspaceMember::factory()->create(['role' => $role]);
        $conversation = Conversation::factory()->create(['workspace_id' => $member->workspace_id]);
        Message::factory()->fromVisitor()->create(['conversation_id' => $conversation->id, 'body' => 'Question']);
        $headers = $this->panelHeaders($member);

        $this->getJson('/api/v1/panel/conversations', $headers)->assertOk()->assertJsonCount(1, 'data');
        $this->getJson("/api/v1/panel/conversations/{$conversation->id}/messages", $headers)->assertOk()->assertJsonPath('data.0.body', 'Question');
        $this->postJson("/api/v1/panel/conversations/{$conversation->id}/messages", ['body' => 'Answer', 'client_message_id' => fake()->uuid()], $headers)
            ->assertCreated()
            ->assertJsonPath('data.workspace_member_id', $member->id);
    }

    #[DataProvider('roles')]
    public function test_no_role_reaches_another_workspaces_conversations(WorkspaceRole $role): void
    {
        Event::fake([MessageSent::class]);
        $member = WorkspaceMember::factory()->create(['role' => $role]);
        $foreign = Conversation::factory()->create();
        Message::factory()->fromVisitor()->create(['conversation_id' => $foreign->id]);
        $headers = $this->panelHeaders($member);

        $this->getJson('/api/v1/panel/conversations', $headers)->assertOk()->assertJsonCount(0, 'data');
        $this->getJson("/api/v1/panel/conversations/{$foreign->id}/messages", $headers)->assertNotFound();
        $this->postJson("/api/v1/panel/conversations/{$foreign->id}/messages", ['body' => 'Hi', 'client_message_id' => fake()->uuid()], $headers)->assertNotFound();
        Event::assertNotDispatched(MessageSent::class);
    }

    #[DataProvider('roles')]
    public function test_the_policy_denies_a_foreign_conversation_even_without_the_scope(WorkspaceRole $role): void
    {
        // Defence in depth: should the global scope ever be lifted, the policy still refuses.
        $member = WorkspaceMember::factory()->create(['role' => $role]);
        $own = Conversation::factory()->create(['workspace_id' => $member->workspace_id]);
        $foreign = Conversation::factory()->create();

        $gate = Gate::forUser($member);

        $this->assertTrue($gate->allows('view', $own));
        $this->assertTrue($gate->allows('reply', $own));
        $this->assertTrue($gate->denies('view', $foreign));
        $this->assertTrue($gate->denies('reply', $foreign));
    }

    public function test_an_unknown_conversation_id_is_not_found(): void
    {
        $headers = $this->panelHeaders(WorkspaceMember::factory()->create());

        $this->getJson('/api/v1/panel/conversations/01HZZZZZZZZZZZZZZZZZZZZZZZ/messages', $headers)->assertNotFound();
    }
}
