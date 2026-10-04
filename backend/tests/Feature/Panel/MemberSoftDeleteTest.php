<?php

namespace Tests\Feature\Panel;

use App\Enums\WorkspaceRole;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Workspace;
use App\Models\WorkspaceMember;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ActsAsPanelMember;
use Tests\TestCase;

/**
 * Removing a member is a soft delete: the row, the original email and the messages' authorship are
 * kept, the member can no longer sign in, and the same email can be given to a new member.
 */
class MemberSoftDeleteTest extends TestCase
{
    use ActsAsPanelMember, RefreshDatabase;

    private Workspace $workspace;

    private WorkspaceMember $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->workspace = Workspace::factory()->create();
        $this->owner = $this->member(WorkspaceRole::Owner);
    }

    private function member(WorkspaceRole $role, array $attributes = []): WorkspaceMember
    {
        return WorkspaceMember::factory()->create(['workspace_id' => $this->workspace->id, 'role' => $role, ...$attributes]);
    }

    private function remove(WorkspaceMember $member): void
    {
        $this->deleteJson("/api/v1/panel/members/{$member->id}", [], $this->panelHeaders($this->owner))->assertNoContent();
    }

    private function add(string $email, string $name = 'Newcomer')
    {
        return $this->postJson('/api/v1/panel/members', [
            'name' => $name,
            'email' => $email,
            'role' => 'operator',
            'password' => 'a long enough password',
        ], $this->panelHeaders($this->owner));
    }

    private function operatorMessage(WorkspaceMember $member, string $body): Message
    {
        return Message::factory()->create([
            'conversation_id' => Conversation::factory()->create(['workspace_id' => $this->workspace->id])->id,
            'sender_type' => 'operator',
            'workspace_member_id' => $member->id,
            'body' => $body,
        ]);
    }

    public function test_a_removed_member_is_kept_with_their_original_email(): void
    {
        $leaver = $this->member(WorkspaceRole::Operator, ['email' => 'leaver@example.com', 'name' => 'Leaver']);

        $this->remove($leaver);

        $row = WorkspaceMember::withTrashed()->findOrFail($leaver->id);
        $this->assertTrue($row->trashed());
        $this->assertSame('leaver@example.com', $row->email, 'the original email is kept for the record');
        $this->assertSame('Leaver', $row->name);
        $this->assertNull($row->active_email, 'a removed member no longer holds the email');
        $this->assertNull(WorkspaceMember::find($leaver->id));
    }

    public function test_a_removed_member_disappears_from_lists_and_cannot_sign_in(): void
    {
        $leaver = $this->member(WorkspaceRole::Operator, ['email' => 'leaver@example.com', 'password' => 'leaver password 1']);
        $this->remove($leaver);

        $emails = collect($this->getJson('/api/v1/panel/members', $this->panelHeaders($this->owner))->json('data'))->pluck('email');
        $this->assertSame([$this->owner->email], $emails->all());

        $this->postJson('/api/v1/auth/login', ['email' => 'leaver@example.com', 'password' => 'leaver password 1'])->assertUnprocessable();
    }

    public function test_a_token_that_somehow_survived_is_still_useless(): void
    {
        // Defence in depth: tokens are deleted on removal, but even a leftover one authenticates nobody
        // because the member it belongs to is no longer found.
        $leaver = $this->member(WorkspaceRole::Operator);
        $headers = $this->panelHeaders($leaver);
        $leaver->tokens()->getQuery()->update(['tokenable_id' => $leaver->id]); // keep tokens in place

        DB::table('workspace_members')->where('id', $leaver->id)->update(['deleted_at' => now()]);

        $this->assertSame(1, $leaver->tokens()->count(), 'the token row really is still there');
        $this->getJson('/api/v1/auth/me', $headers)->assertUnauthorized();
        $this->getJson('/api/v1/panel/conversations', $headers)->assertUnauthorized();
    }

    public function test_the_same_email_can_be_used_again_after_removal(): void
    {
        $first = $this->member(WorkspaceRole::Operator, ['email' => 'again@example.com', 'name' => 'First stint']);
        $this->remove($first);

        $response = $this->add('again@example.com', 'Second stint')->assertCreated();

        $this->assertNotSame($first->id, $response->json('data.id'), 'a returning person is a new member');
        $this->postJson('/api/v1/auth/login', ['email' => 'again@example.com', 'password' => 'a long enough password'])
            ->assertOk()
            ->assertJsonPath('data.member.id', $response->json('data.id'));
        $this->assertSame(2, WorkspaceMember::withTrashed()->where('email', 'again@example.com')->count());
    }

    public function test_one_person_can_come_and_go_repeatedly_but_never_be_active_twice(): void
    {
        foreach (range(1, 3) as $stint) {
            $id = $this->add('cycle@example.com', "Stint {$stint}")->assertCreated()->json('data.id');

            // While active, nobody else can take the address - not through the API ...
            $this->add('cycle@example.com')->assertUnprocessable()->assertJsonValidationErrors('email');
            // ... and not by going around it either: the database refuses.
            try {
                WorkspaceMember::create(['workspace_id' => $this->workspace->id, 'name' => 'X', 'email' => 'cycle@example.com', 'password' => 'x', 'role' => WorkspaceRole::Operator]);
                $this->fail('the database accepted a second active member with the same email');
            } catch (UniqueConstraintViolationException) {
                $this->addToAssertionCount(1);
            }

            $this->deleteJson("/api/v1/panel/members/{$id}", [], $this->panelHeaders($this->owner))->assertNoContent();
        }

        $this->assertSame(3, WorkspaceMember::onlyTrashed()->where('email', 'cycle@example.com')->count());
        $this->assertSame(0, WorkspaceMember::where('email', 'cycle@example.com')->count());
    }

    public function test_an_email_differing_only_in_case_is_the_same_address(): void
    {
        $this->member(WorkspaceRole::Operator, ['email' => 'case@example.com']);

        $this->add('CASE@Example.com')->assertUnprocessable()->assertJsonValidationErrors('email');
    }

    public function test_a_removed_member_cannot_be_restored_over_an_active_one(): void
    {
        $old = $this->member(WorkspaceRole::Operator, ['email' => 'back@example.com']);
        $this->remove($old);
        $this->add('back@example.com')->assertCreated();

        $this->expectException(UniqueConstraintViolationException::class);

        WorkspaceMember::withTrashed()->findOrFail($old->id)->restore();
    }

    public function test_a_removed_member_can_be_restored_when_the_email_is_free(): void
    {
        $old = $this->member(WorkspaceRole::Operator, ['email' => 'free@example.com']);
        $this->remove($old);

        WorkspaceMember::withTrashed()->findOrFail($old->id)->restore();

        $this->assertSame('free@example.com', $old->fresh()->active_email);
    }

    public function test_the_email_of_a_removed_member_is_free_in_every_workspace(): void
    {
        $leaver = $this->member(WorkspaceRole::Operator, ['email' => 'shared@example.com']);
        $this->remove($leaver);

        $other = Workspace::factory()->create();
        WorkspaceMember::factory()->create(['workspace_id' => $other->id, 'email' => 'shared@example.com']);

        $this->assertSame(1, WorkspaceMember::where('email', 'shared@example.com')->count());
    }

    public function test_workspace_create_accepts_a_removed_members_email_but_not_an_active_ones(): void
    {
        $leaver = $this->member(WorkspaceRole::Operator, ['email' => 'boss@acme.test']);
        $this->remove($leaver);

        $this->artisan('workspace:create', ['name' => 'Acme', 'owner-email' => 'boss@acme.test', '--password' => 'a long enough password'])
            ->assertSuccessful();
        $this->artisan('workspace:create', ['name' => 'Acme 2', 'owner-email' => 'boss@acme.test', '--password' => 'a long enough password'])
            ->assertFailed();
    }

    // ---- authorship -----------------------------------------------------------------------------

    public function test_a_removed_members_messages_still_say_who_wrote_them(): void
    {
        $leaver = $this->member(WorkspaceRole::Operator, ['name' => 'Alice', 'email' => 'alice@example.com']);
        $message = $this->operatorMessage($leaver, 'Written by Alice');
        $this->remove($leaver);

        $this->assertSame($leaver->id, $message->fresh()->workspace_member_id);

        $response = $this->getJson("/api/v1/panel/conversations/{$message->conversation_id}/messages", $this->panelHeaders($this->owner))->assertOk();

        $this->assertSame(['id' => $leaver->id, 'name' => 'Alice', 'removed' => true], $response->json('data.0.sender'));
        $this->assertSame($leaver->id, $response->json('data.0.workspace_member_id'));
        $this->assertStringNotContainsString('alice@example.com', $response->getContent(), 'the email is kept, not shown');
    }

    public function test_an_active_members_messages_say_so(): void
    {
        $alice = $this->member(WorkspaceRole::Admin, ['name' => 'Alice']);
        $message = $this->operatorMessage($alice, 'Still here');

        $this->getJson("/api/v1/panel/conversations/{$message->conversation_id}/messages", $this->panelHeaders($this->owner))
            ->assertJsonPath('data.0.sender', ['id' => $alice->id, 'name' => 'Alice', 'removed' => false]);
    }

    public function test_visitor_messages_have_no_operator_sender(): void
    {
        $conversation = Conversation::factory()->create(['workspace_id' => $this->workspace->id]);
        Message::factory()->fromVisitor()->create(['conversation_id' => $conversation->id]);

        $this->getJson("/api/v1/panel/conversations/{$conversation->id}/messages", $this->panelHeaders($this->owner))
            ->assertJsonPath('data.0.sender', null);
    }

    public function test_a_message_whose_author_was_hard_deleted_is_reported_as_a_removed_member(): void
    {
        // Messages written before members were soft-deleted may have lost their author for good.
        $ghost = $this->member(WorkspaceRole::Operator);
        $message = $this->operatorMessage($ghost, 'From long ago');
        $ghost->forceDelete();

        $this->assertNull($message->fresh()->workspace_member_id);

        $this->getJson("/api/v1/panel/conversations/{$message->conversation_id}/messages", $this->panelHeaders($this->owner))
            ->assertJsonPath('data.0.sender', ['id' => null, 'name' => null, 'removed' => true]);
    }

    public function test_the_conversation_list_shows_the_latest_authors_removed_state(): void
    {
        $alice = $this->member(WorkspaceRole::Operator, ['name' => 'Alice']);
        $message = $this->operatorMessage($alice, 'Last word');
        $this->remove($alice);

        $this->getJson('/api/v1/panel/conversations', $this->panelHeaders($this->owner))
            ->assertJsonPath('data.0.latest_message.sender', ['id' => $alice->id, 'name' => 'Alice', 'removed' => true]);
        $this->assertNotNull($message);
    }

    public function test_deleting_a_workspace_still_removes_its_soft_deleted_members(): void
    {
        $leaver = $this->member(WorkspaceRole::Operator);
        $this->remove($leaver);

        $this->workspace->delete();

        $this->assertDatabaseMissing('workspace_members', ['id' => $leaver->id]);
        $this->assertDatabaseCount('workspace_members', 0);
    }
}
