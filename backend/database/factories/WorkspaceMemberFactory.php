<?php

namespace Database\Factories;

use App\Enums\WorkspaceRole;
use App\Models\Workspace;
use App\Models\WorkspaceMember;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<WorkspaceMember> */
class WorkspaceMemberFactory extends Factory
{
    public function definition(): array
    {
        return [
            'workspace_id' => Workspace::factory(),
            'name' => fake()->firstName(),
            'email' => fake()->unique()->safeEmail(),
            'password' => 'password',
            'role' => WorkspaceRole::Operator,
        ];
    }
}
