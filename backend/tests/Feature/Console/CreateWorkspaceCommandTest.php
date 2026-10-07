<?php

namespace Tests\Feature\Console;

use App\Enums\WorkspaceRole;
use App\Models\Workspace;
use App\Models\WorkspaceMember;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CreateWorkspaceCommandTest extends TestCase
{
    use RefreshDatabase;

    private function create(array $arguments = [])
    {
        return $this->artisan('workspace:create', [
            'name' => 'Acme Support',
            'owner-email' => 'Boss@Acme.test',
            '--password' => 'a long enough password',
            ...$arguments,
        ]);
    }

    public function test_it_creates_a_workspace_with_its_owner(): void
    {
        $this->create(['--owner-name' => 'Boss'])->assertSuccessful();

        $workspace = Workspace::sole();
        $this->assertSame('Acme Support', $workspace->name);
        $this->assertSame('acme-support', $workspace->slug);

        $owner = WorkspaceMember::sole();
        $this->assertSame($workspace->id, $owner->workspace_id);
        $this->assertSame(WorkspaceRole::Owner, $owner->role);
        $this->assertSame('boss@acme.test', $owner->email);
        $this->assertSame('Boss', $owner->name);
        $this->assertTrue(Hash::check('a long enough password', $owner->password));
    }

    public function test_the_new_owner_can_log_in(): void
    {
        $this->create()->assertSuccessful();

        $this->postJson('/api/v1/auth/login', ['email' => 'boss@acme.test', 'password' => 'a long enough password'])
            ->assertOk()
            ->assertJsonPath('data.member.role', 'owner');
    }

    public function test_workspaces_with_the_same_name_get_distinct_slugs(): void
    {
        $this->create()->assertSuccessful();
        $this->create(['owner-email' => 'second@acme.test'])->assertSuccessful();

        $slugs = Workspace::pluck('slug');
        $this->assertCount(2, $slugs->unique());
        $this->assertStringStartsWith('acme-support', $slugs[1]);
    }

    public function test_it_refuses_bad_input_and_creates_nothing(): void
    {
        $this->create(['name' => str_repeat('a', 51)])->assertFailed();
        $this->create(['owner-email' => 'not-an-email'])->assertFailed();
        $this->create(['--password' => 'short'])->assertFailed();
        $this->create(['--owner-name' => str_repeat('a', 51)])->assertFailed();

        $this->assertDatabaseCount('workspaces', 0);
        $this->assertDatabaseCount('workspace_members', 0);
    }

    public function test_it_refuses_an_email_that_is_already_in_use(): void
    {
        WorkspaceMember::factory()->create(['email' => 'boss@acme.test']);

        $this->create()->assertFailed();

        $this->assertDatabaseCount('workspaces', 1);
    }

    public function test_without_a_password_it_fails_when_not_interactive(): void
    {
        $this->artisan('workspace:create', ['name' => 'Acme', 'owner-email' => 'boss@acme.test', '--no-interaction' => true])
            ->assertFailed();

        $this->assertDatabaseCount('workspaces', 0);
    }
}
