<?php

namespace Tests\Feature\Schema;

use App\Models\Site;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_demo_site_allows_the_local_demo_page_and_nothing_else(): void
    {
        $this->seed(DatabaseSeeder::class);

        $site = Site::where('site_key', DatabaseSeeder::DEMO_SITE_KEY)->sole();

        $this->assertTrue($site->allowsOrigin('http://localhost:5174'));
        $this->assertTrue($site->allowsOrigin('http://127.0.0.1:5174'));
        $this->assertFalse($site->allowsOrigin('http://localhost:5173'));
        $this->assertFalse($site->allowsOrigin('https://evil.test'));
        $this->assertFalse($site->allowsOrigin(null));
    }

    public function test_reseeding_is_idempotent_and_restores_the_allowed_origins(): void
    {
        $this->seed(DatabaseSeeder::class);
        Site::where('site_key', DatabaseSeeder::DEMO_SITE_KEY)->update(['allowed_origins' => null]);

        $this->seed(DatabaseSeeder::class);

        $this->assertDatabaseCount('sites', 1);
        $this->assertDatabaseCount('workspaces', 1);
        $this->assertDatabaseCount('workspace_members', 1);
        $this->assertTrue(Site::sole()->allowsOrigin('http://localhost:5174'));
    }

    public function test_the_seeded_owner_can_log_in(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->postJson('/api/v1/auth/login', [
            'email' => DatabaseSeeder::DEMO_OWNER_EMAIL,
            'password' => DatabaseSeeder::DEMO_OWNER_PASSWORD,
        ])->assertOk()->assertJsonPath('data.member.role', 'owner');
    }
}
