<?php

namespace Tests\Feature\Panel;

use App\Enums\WorkspaceRole;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Workspace;
use App\Models\WorkspaceMember;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\PersonalAccessToken;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\ActsAsPanelMember;
use Tests\TestCase;

class MemberApiTest extends TestCase
{
    use ActsAsPanelMember, RefreshDatabase;

    private Workspace $workspace;

    protected function setUp(): void
    {
        parent::setUp();

        $this->workspace = Workspace::factory()->create();
    }

    private function member(WorkspaceRole $role, array $attributes = []): WorkspaceMember
    {
        return WorkspaceMember::factory()->create(['workspace_id' => $this->workspace->id, 'role' => $role, ...$attributes]);
    }

    private function payload(array $overrides = []): array
    {
        return [
            'name' => 'Newcomer',
            'email' => 'new@example.com',
            'role' => 'operator',
            'password' => 'a long enough password',
            ...$overrides,
        ];
    }

    /** @return array<string, array{WorkspaceRole}> */
    public static function roles(): array
    {
        return array_combine(
            array_map(fn ($r) => $r->value, WorkspaceRole::cases()),
            array_map(fn ($r) => [$r], WorkspaceRole::cases()),
        );
    }

    // ---- listing -------------------------------------------------------------------------------

    #[DataProvider('roles')]
    public function test_every_role_lists_its_own_workspaces_members_only(WorkspaceRole $role): void
    {
        $me = $this->member($role);
        $colleague = $this->member(WorkspaceRole::Operator);
        $stranger = WorkspaceMember::factory()->create();

        $response = $this->getJson('/api/v1/panel/members', $this->panelHeaders($me))->assertOk();

        $this->assertEqualsCanonicalizing([$me->id, $colleague->id], array_column($response->json('data'), 'id'));
        $this->assertStringNotContainsString($stranger->email, $response->getContent());
        $this->assertStringNotContainsString('password', $response->getContent());
    }

    public function test_listing_requires_authentication(): void
    {
        $this->getJson('/api/v1/panel/members')->assertUnauthorized();
    }

    // ---- creating ------------------------------------------------------------------------------

    /** @return array<string, array{WorkspaceRole, string, int}> */
    public static function creations(): array
    {
        return [
            'owner creates an admin' => [WorkspaceRole::Owner, 'admin', 201],
            'owner creates an operator' => [WorkspaceRole::Owner, 'operator', 201],
            'owner cannot create another owner' => [WorkspaceRole::Owner, 'owner', 422],
            'admin creates an operator' => [WorkspaceRole::Admin, 'operator', 201],
            'admin cannot create an admin' => [WorkspaceRole::Admin, 'admin', 403],
            'admin cannot create an owner' => [WorkspaceRole::Admin, 'owner', 422],
            'operator cannot create anyone' => [WorkspaceRole::Operator, 'operator', 403],
        ];
    }

    #[DataProvider('creations')]
    public function test_who_may_create_which_role(WorkspaceRole $actorRole, string $newRole, int $status): void
    {
        $actor = $this->member($actorRole);

        $this->postJson('/api/v1/panel/members', $this->payload(['role' => $newRole]), $this->panelHeaders($actor))->assertStatus($status);

        $this->assertDatabaseCount('workspace_members', $status === 201 ? 2 : 1);
    }

    public function test_a_created_member_belongs_to_the_creators_workspace_and_can_log_in(): void
    {
        $owner = $this->member(WorkspaceRole::Owner);
        $other = Workspace::factory()->create();

        $response = $this->postJson('/api/v1/panel/members', $this->payload([
            'email' => 'NEW@Example.com',
            'workspace_id' => $other->id,
        ]), $this->panelHeaders($owner))->assertCreated();

        $response->assertJsonPath('data.email', 'new@example.com')
            ->assertJsonPath('data.role', 'operator')
            ->assertJsonPath('data.workspace_id', $this->workspace->id);
        $this->assertStringNotContainsString('password', $response->getContent());

        $this->postJson('/api/v1/auth/login', ['email' => 'New@example.com', 'password' => 'a long enough password'])
            ->assertOk()
            ->assertJsonPath('data.member.workspace_id', $this->workspace->id);
    }

    public function test_an_operator_is_refused_before_validation_even_with_nonsense_input(): void
    {
        $operator = $this->member(WorkspaceRole::Operator);

        $this->postJson('/api/v1/panel/members', [], $this->panelHeaders($operator))->assertForbidden();
    }

    public function test_creation_is_validated(): void
    {
        $headers = $this->panelHeaders($this->member(WorkspaceRole::Owner));
        $this->member(WorkspaceRole::Operator, ['email' => 'taken@example.com']);

        $cases = [
            'name' => [['name' => ''], ['name' => str_repeat('a', 51)]],
            'email' => [['email' => 'nope'], ['email' => ''], ['email' => ['x@y.z']], ['email' => 'taken@example.com'], ['email' => 'TAKEN@example.com']],
            'password' => [['password' => 'short'], ['password' => ''], ['password' => str_repeat('a', 256)]],
            'role' => [['role' => 'superuser'], ['role' => ''], ['role' => 'owner']],
        ];

        foreach ($cases as $field => $variants) {
            foreach ($variants as $variant) {
                $this->postJson('/api/v1/panel/members', $this->payload($variant), $headers)
                    ->assertUnprocessable()
                    ->assertJsonValidationErrors($field);
            }
        }

        $this->assertSame(2, WorkspaceMember::count());
    }

    public function test_an_email_used_in_another_workspace_is_taken_too(): void
    {
        // Email is the login, so it is unique across workspaces.
        WorkspaceMember::factory()->create(['email' => 'new@example.com']);
        $headers = $this->panelHeaders($this->member(WorkspaceRole::Owner));

        $this->postJson('/api/v1/panel/members', $this->payload(), $headers)->assertUnprocessable()->assertJsonValidationErrors('email');
    }

    public function test_a_name_of_exactly_fifty_characters_is_accepted(): void
    {
        $headers = $this->panelHeaders($this->member(WorkspaceRole::Owner));

        $this->postJson('/api/v1/panel/members', $this->payload(['name' => str_repeat('a', 50)]), $headers)->assertCreated();
    }

    // ---- updating ------------------------------------------------------------------------------

    public function test_everyone_may_rename_themselves(): void
    {
        foreach (WorkspaceRole::cases() as $role) {
            $me = $this->member($role);

            $this->patchJson("/api/v1/panel/members/{$me->id}", ['name' => "Renamed {$role->value}"], $this->panelHeaders($me))
                ->assertOk()
                ->assertJsonPath('data.name', "Renamed {$role->value}");
        }
    }

    /** @return array<string, array{WorkspaceRole, WorkspaceRole, int}> */
    public static function renames(): array
    {
        return [
            'owner renames an admin' => [WorkspaceRole::Owner, WorkspaceRole::Admin, 200],
            'owner renames an operator' => [WorkspaceRole::Owner, WorkspaceRole::Operator, 200],
            'admin renames an operator' => [WorkspaceRole::Admin, WorkspaceRole::Operator, 200],
            'admin cannot rename another admin' => [WorkspaceRole::Admin, WorkspaceRole::Admin, 403],
            'admin cannot rename the owner' => [WorkspaceRole::Admin, WorkspaceRole::Owner, 403],
            'operator cannot rename an admin' => [WorkspaceRole::Operator, WorkspaceRole::Admin, 403],
            'operator cannot rename another operator' => [WorkspaceRole::Operator, WorkspaceRole::Operator, 403],
        ];
    }

    #[DataProvider('renames')]
    public function test_who_may_rename_whom(WorkspaceRole $actorRole, WorkspaceRole $targetRole, int $status): void
    {
        $actor = $this->member($actorRole);
        $target = $this->member($targetRole, ['name' => 'Before']);

        $this->patchJson("/api/v1/panel/members/{$target->id}", ['name' => 'After'], $this->panelHeaders($actor))->assertStatus($status);

        $this->assertSame($status === 200 ? 'After' : 'Before', $target->fresh()->name);
    }

    public function test_only_the_owner_changes_roles(): void
    {
        $owner = $this->member(WorkspaceRole::Owner);
        $admin = $this->member(WorkspaceRole::Admin);
        $operator = $this->member(WorkspaceRole::Operator);

        $this->patchJson("/api/v1/panel/members/{$operator->id}", ['role' => 'admin'], $this->panelHeaders($owner))
            ->assertOk()->assertJsonPath('data.role', 'admin');
        $this->patchJson("/api/v1/panel/members/{$admin->id}", ['role' => 'operator'], $this->panelHeaders($owner))
            ->assertOk()->assertJsonPath('data.role', 'operator');

        $this->assertSame(WorkspaceRole::Admin, $operator->fresh()->role);
        $this->assertSame(WorkspaceRole::Operator, $admin->fresh()->role);
    }

    public function test_privilege_escalation_attempts_are_refused(): void
    {
        $owner = $this->member(WorkspaceRole::Owner);
        $admin = $this->member(WorkspaceRole::Admin);
        $operator = $this->member(WorkspaceRole::Operator);

        // An operator making themselves admin, owner, or promoting a friend.
        foreach (['admin', 'owner', 'operator', 'nonsense'] as $role) {
            $this->patchJson("/api/v1/panel/members/{$operator->id}", ['role' => $role], $this->panelHeaders($operator))->assertForbidden();
        }
        // An admin promoting an operator, or taking the owner's role.
        $this->patchJson("/api/v1/panel/members/{$operator->id}", ['role' => 'admin'], $this->panelHeaders($admin))->assertForbidden();
        $this->patchJson("/api/v1/panel/members/{$admin->id}", ['role' => 'owner'], $this->panelHeaders($admin))->assertForbidden();
        // The owner cannot hand out ownership, change their own role, or be demoted.
        $this->patchJson("/api/v1/panel/members/{$admin->id}", ['role' => 'owner'], $this->panelHeaders($owner))->assertUnprocessable();
        $this->patchJson("/api/v1/panel/members/{$owner->id}", ['role' => 'admin'], $this->panelHeaders($owner))->assertForbidden();
        $this->patchJson("/api/v1/panel/members/{$owner->id}", ['role' => 'admin'], $this->panelHeaders($admin))->assertForbidden();

        $this->assertSame(
            [WorkspaceRole::Owner, WorkspaceRole::Admin, WorkspaceRole::Operator],
            [$owner->fresh()->role, $admin->fresh()->role, $operator->fresh()->role],
        );
    }

    public function test_the_updatable_fields_are_validated_and_nothing_else_is_writable(): void
    {
        $owner = $this->member(WorkspaceRole::Owner);
        $target = $this->member(WorkspaceRole::Operator, ['email' => 'target@example.com']);
        $other = Workspace::factory()->create();
        $headers = $this->panelHeaders($owner);

        $this->patchJson("/api/v1/panel/members/{$target->id}", ['name' => str_repeat('a', 51)], $headers)->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->patchJson("/api/v1/panel/members/{$target->id}", ['name' => ''], $headers)->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->patchJson("/api/v1/panel/members/{$target->id}", ['role' => 'owner'], $headers)->assertUnprocessable()->assertJsonValidationErrors('role');
        $this->patchJson("/api/v1/panel/members/{$target->id}", ['password' => 'short'], $headers)->assertUnprocessable()->assertJsonValidationErrors('password');

        $this->patchJson("/api/v1/panel/members/{$target->id}", [
            'name' => 'Safe',
            'email' => 'hijack@example.com',
            'workspace_id' => $other->id,
        ], $headers)->assertOk();

        $fresh = $target->fresh();
        $this->assertSame('Safe', $fresh->name);
        $this->assertSame('target@example.com', $fresh->email, 'email is not editable');
        $this->assertSame($this->workspace->id, $fresh->workspace_id, 'a member cannot be moved to another workspace');
    }

    // ---- setting somebody's password -----------------------------------------------------------

    public function test_a_superior_can_reset_a_password_which_signs_the_member_out(): void
    {
        $owner = $this->member(WorkspaceRole::Owner);
        $admin = $this->member(WorkspaceRole::Admin, ['email' => 'admin@example.com', 'password' => 'the old password 1']);
        $adminSession = $this->panelHeaders($admin);
        $ownerSession = $this->panelHeaders($owner);

        $this->patchJson("/api/v1/panel/members/{$admin->id}", ['password' => 'a brand new password'], $ownerSession)->assertOk();

        $this->getJson('/api/v1/auth/me', $adminSession)->assertUnauthorized();
        $this->getJson('/api/v1/auth/me', $ownerSession)->assertOk();
        $this->postJson('/api/v1/auth/login', ['email' => 'admin@example.com', 'password' => 'the old password 1'])->assertUnprocessable();
        $this->postJson('/api/v1/auth/login', ['email' => 'admin@example.com', 'password' => 'a brand new password'])->assertOk();
    }

    public function test_a_password_is_never_set_for_a_peer_a_superior_or_oneself_this_way(): void
    {
        $owner = $this->member(WorkspaceRole::Owner);
        $admin = $this->member(WorkspaceRole::Admin);
        $peer = $this->member(WorkspaceRole::Admin);
        $operator = $this->member(WorkspaceRole::Operator);
        $new = ['password' => 'a brand new password'];

        $this->patchJson("/api/v1/panel/members/{$peer->id}", $new, $this->panelHeaders($admin))->assertForbidden();
        $this->patchJson("/api/v1/panel/members/{$owner->id}", $new, $this->panelHeaders($admin))->assertForbidden();
        $this->patchJson("/api/v1/panel/members/{$admin->id}", $new, $this->panelHeaders($operator))->assertForbidden();
        $this->patchJson("/api/v1/panel/members/{$operator->id}", $new, $this->panelHeaders($operator))->assertForbidden();
        $this->patchJson("/api/v1/panel/members/{$admin->id}", $new, $this->panelHeaders($admin))->assertForbidden();
    }

    // ---- deleting ------------------------------------------------------------------------------

    /** @return array<string, array{WorkspaceRole, WorkspaceRole, int}> */
    public static function removals(): array
    {
        return [
            'owner removes an admin' => [WorkspaceRole::Owner, WorkspaceRole::Admin, 204],
            'owner removes an operator' => [WorkspaceRole::Owner, WorkspaceRole::Operator, 204],
            'admin removes an operator' => [WorkspaceRole::Admin, WorkspaceRole::Operator, 204],
            'admin cannot remove another admin' => [WorkspaceRole::Admin, WorkspaceRole::Admin, 403],
            'admin cannot remove the owner' => [WorkspaceRole::Admin, WorkspaceRole::Owner, 403],
            'operator cannot remove an admin' => [WorkspaceRole::Operator, WorkspaceRole::Admin, 403],
            'operator cannot remove another operator' => [WorkspaceRole::Operator, WorkspaceRole::Operator, 403],
        ];
    }

    #[DataProvider('removals')]
    public function test_who_may_remove_whom(WorkspaceRole $actorRole, WorkspaceRole $targetRole, int $status): void
    {
        $actor = $this->member($actorRole);
        $target = $this->member($targetRole);

        $this->deleteJson("/api/v1/panel/members/{$target->id}", [], $this->panelHeaders($actor))->assertStatus($status);

        $this->assertSame($status !== 204, WorkspaceMember::whereKey($target->id)->exists());
    }

    #[DataProvider('roles')]
    public function test_nobody_removes_themselves(WorkspaceRole $role): void
    {
        $me = $this->member($role);

        $this->deleteJson("/api/v1/panel/members/{$me->id}", [], $this->panelHeaders($me))->assertForbidden();

        $this->assertModelExists($me);
    }

    public function test_the_owner_cannot_be_removed_by_anyone(): void
    {
        $owner = $this->member(WorkspaceRole::Owner);

        foreach ([WorkspaceRole::Admin, WorkspaceRole::Operator, WorkspaceRole::Owner] as $role) {
            $actor = $role === WorkspaceRole::Owner ? $owner : $this->member($role);
            $this->deleteJson("/api/v1/panel/members/{$owner->id}", [], $this->panelHeaders($actor))->assertForbidden();
        }

        $this->assertModelExists($owner);
    }

    public function test_a_removed_member_loses_access_but_their_messages_stay(): void
    {
        $owner = $this->member(WorkspaceRole::Owner);
        $leaver = $this->member(WorkspaceRole::Operator, ['email' => 'leaver@example.com', 'password' => 'leaver password 1']);
        $leaverSession = $this->panelHeaders($leaver);
        $conversation = Conversation::factory()->create(['workspace_id' => $this->workspace->id]);
        $message = Message::factory()->create([
            'conversation_id' => $conversation->id,
            'sender_type' => 'operator',
            'workspace_member_id' => $leaver->id,
            'body' => 'Written before leaving',
        ]);

        $this->deleteJson("/api/v1/panel/members/{$leaver->id}", [], $this->panelHeaders($owner))->assertNoContent();

        $this->getJson('/api/v1/auth/me', $leaverSession)->assertUnauthorized();
        $this->postJson('/api/v1/auth/login', ['email' => 'leaver@example.com', 'password' => 'leaver password 1'])->assertUnprocessable();
        $this->assertSame(0, PersonalAccessToken::where('tokenable_id', $leaver->id)->count());

        // Their words stay, and so does the record of who wrote them (see MemberSoftDeleteTest).
        $this->assertSame('Written before leaving', $message->fresh()->body);
        $this->assertSame($leaver->id, $message->fresh()->workspace_member_id);
    }

    // ---- other workspaces ----------------------------------------------------------------------

    #[DataProvider('roles')]
    public function test_members_of_other_workspaces_do_not_exist_for_any_role(WorkspaceRole $role): void
    {
        $actor = $this->member($role);
        $foreign = WorkspaceMember::factory()->create(['role' => WorkspaceRole::Operator, 'name' => 'Untouched']);
        $headers = $this->panelHeaders($actor);

        $this->patchJson("/api/v1/panel/members/{$foreign->id}", ['name' => 'Hacked'], $headers)->assertNotFound();
        $this->patchJson("/api/v1/panel/members/{$foreign->id}", ['password' => 'a brand new password'], $headers)->assertNotFound();
        $this->patchJson("/api/v1/panel/members/{$foreign->id}", ['role' => 'admin'], $headers)->assertNotFound();
        $this->deleteJson("/api/v1/panel/members/{$foreign->id}", [], $headers)->assertNotFound();
        $this->patchJson('/api/v1/panel/members/999999', ['name' => 'x'], $headers)->assertNotFound();

        $this->assertSame('Untouched', $foreign->fresh()->name);
    }
}
