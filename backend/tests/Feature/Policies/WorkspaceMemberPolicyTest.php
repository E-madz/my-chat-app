<?php

namespace Tests\Feature\Policies;

use App\Enums\WorkspaceRole;
use App\Models\Workspace;
use App\Models\WorkspaceMember;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The permission matrix of docs/slice-2b.md, one row per (actor, target) pair.
 * Columns: update, changeRole, setPassword, delete.
 */
class WorkspaceMemberPolicyTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Peers (same role, different people) cannot manage each other; renaming oneself is covered below.
     *
     * @return array<string, array{WorkspaceRole, WorkspaceRole, bool, bool, bool, bool}>
     */
    public static function matrix(): array
    {
        $o = WorkspaceRole::Owner;
        $a = WorkspaceRole::Admin;
        $p = WorkspaceRole::Operator;

        return [
            //                         actor target  update  role   password delete
            'owner -> admin' => [$o, $a, true, true, true, true],
            'owner -> operator' => [$o, $p, true, true, true, true],
            'admin -> operator' => [$a, $p, true, false, true, true],
            'admin -> admin (peer)' => [$a, $a, false, false, false, false],
            'admin -> owner' => [$a, $o, false, false, false, false],
            'operator -> admin' => [$p, $a, false, false, false, false],
            'operator -> owner' => [$p, $o, false, false, false, false],
            'operator -> operator (peer)' => [$p, $p, false, false, false, false],
        ];
    }

    #[DataProvider('matrix')]
    public function test_the_matrix_for_a_colleague(WorkspaceRole $actorRole, WorkspaceRole $targetRole, bool $update, bool $role, bool $password, bool $delete): void
    {
        $workspace = Workspace::factory()->create();
        $actor = WorkspaceMember::factory()->create(['workspace_id' => $workspace->id, 'role' => $actorRole]);
        // A distinct colleague, even when the roles are equal (peers).
        $target = WorkspaceMember::factory()->create(['workspace_id' => $workspace->id, 'role' => $targetRole]);
        $gate = Gate::forUser($actor);

        $this->assertSame($update, $gate->allows('update', $target), 'update');
        $this->assertSame($role, $gate->allows('changeRole', $target), 'changeRole');
        $this->assertSame($password, $gate->allows('setPassword', $target), 'setPassword');
        $this->assertSame($delete, $gate->allows('delete', $target), 'delete');
    }

    /** @return array<string, array{WorkspaceRole}> */
    public static function roles(): array
    {
        return array_combine(
            array_map(fn ($r) => $r->value, WorkspaceRole::cases()),
            array_map(fn ($r) => [$r], WorkspaceRole::cases()),
        );
    }

    #[DataProvider('roles')]
    public function test_everyone_may_rename_themselves_but_nothing_else_about_themselves(WorkspaceRole $role): void
    {
        $self = WorkspaceMember::factory()->create(['role' => $role]);
        $gate = Gate::forUser($self);

        $this->assertTrue($gate->allows('update', $self));
        $this->assertFalse($gate->allows('changeRole', $self), 'no one changes their own role');
        $this->assertFalse($gate->allows('setPassword', $self), 'own password goes through PUT /auth/password');
        $this->assertFalse($gate->allows('delete', $self), 'no one removes themselves');
    }

    #[DataProvider('roles')]
    public function test_nobody_may_act_on_a_member_of_another_workspace(WorkspaceRole $role): void
    {
        $actor = WorkspaceMember::factory()->create(['role' => $role]);
        $foreign = WorkspaceMember::factory()->create(['role' => WorkspaceRole::Operator]);
        $gate = Gate::forUser($actor);

        foreach (['update', 'changeRole', 'setPassword', 'delete'] as $ability) {
            $this->assertFalse($gate->allows($ability, $foreign), "{$ability} across workspaces");
        }
    }

    public function test_who_may_create_whom(): void
    {
        $owner = WorkspaceMember::factory()->create(['role' => WorkspaceRole::Owner]);
        $admin = WorkspaceMember::factory()->create(['role' => WorkspaceRole::Admin]);
        $operator = WorkspaceMember::factory()->create(['role' => WorkspaceRole::Operator]);

        $this->assertTrue(Gate::forUser($owner)->allows('create', WorkspaceMember::class));
        $this->assertTrue(Gate::forUser($admin)->allows('create', WorkspaceMember::class));
        $this->assertFalse(Gate::forUser($operator)->allows('create', WorkspaceMember::class));

        $creates = fn ($actor, $role) => Gate::forUser($actor)->allows('createWithRole', [WorkspaceMember::class, $role]);

        $this->assertTrue($creates($owner, WorkspaceRole::Admin));
        $this->assertTrue($creates($owner, WorkspaceRole::Operator));
        $this->assertFalse($creates($owner, WorkspaceRole::Owner), 'there is exactly one owner');
        $this->assertTrue($creates($admin, WorkspaceRole::Operator));
        $this->assertFalse($creates($admin, WorkspaceRole::Admin));
        $this->assertFalse($creates($admin, WorkspaceRole::Owner));
        $this->assertFalse($creates($operator, WorkspaceRole::Operator));
    }

    public function test_everyone_may_list_colleagues(): void
    {
        foreach (WorkspaceRole::cases() as $role) {
            $this->assertTrue(Gate::forUser(WorkspaceMember::factory()->create(['role' => $role]))->allows('viewAny', WorkspaceMember::class));
        }
    }
}
