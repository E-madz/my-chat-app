<?php

namespace Tests\Unit;

use App\Enums\WorkspaceRole;
use PHPUnit\Framework\TestCase;

class WorkspaceRoleTest extends TestCase
{
    public function test_roles_are_ranked_owner_admin_operator(): void
    {
        $this->assertGreaterThan(WorkspaceRole::Admin->rank(), WorkspaceRole::Owner->rank());
        $this->assertGreaterThan(WorkspaceRole::Operator->rank(), WorkspaceRole::Admin->rank());
    }

    public function test_a_role_outranks_only_strictly_lower_roles(): void
    {
        $this->assertTrue(WorkspaceRole::Owner->outranks(WorkspaceRole::Admin));
        $this->assertTrue(WorkspaceRole::Owner->outranks(WorkspaceRole::Operator));
        $this->assertTrue(WorkspaceRole::Admin->outranks(WorkspaceRole::Operator));

        foreach (WorkspaceRole::cases() as $role) {
            $this->assertFalse($role->outranks($role), "{$role->value} must not outrank itself (peers cannot manage each other)");
        }

        $this->assertFalse(WorkspaceRole::Operator->outranks(WorkspaceRole::Admin));
        $this->assertFalse(WorkspaceRole::Admin->outranks(WorkspaceRole::Owner));
    }

    public function test_the_owner_role_cannot_be_assigned_through_the_api(): void
    {
        $this->assertSame([WorkspaceRole::Admin, WorkspaceRole::Operator], WorkspaceRole::assignable());
    }
}
