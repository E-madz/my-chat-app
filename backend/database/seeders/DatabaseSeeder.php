<?php

namespace Database\Seeders;

use App\Enums\WorkspaceRole;
use App\Models\Site;
use App\Models\Workspace;
use App\Models\WorkspaceMember;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /** Public key embedded in the dev widget page; not a secret. */
    public const DEMO_SITE_KEY = 'demo-site-key-local';

    /** The dev demo page served by `npm run demo` in frontend/widget (port 5174). */
    public const DEMO_ALLOWED_ORIGINS = ['http://localhost:5174', 'http://127.0.0.1:5174'];

    public function run(): void
    {
        $workspace = Workspace::firstOrCreate(
            ['slug' => 'demo'],
            ['name' => 'Demo Workspace'],
        );

        // updateOrCreate so re-seeding also refreshes the allowed origins of an existing demo site.
        Site::updateOrCreate(
            ['site_key' => self::DEMO_SITE_KEY],
            [
                'workspace_id' => $workspace->id,
                'name' => 'Demo Site',
                'allowed_origins' => self::DEMO_ALLOWED_ORIGINS,
            ],
        );

        WorkspaceMember::firstOrCreate(
            ['email' => config('chat.panel_dev_member_email')],
            [
                'workspace_id' => $workspace->id,
                'name' => 'Demo Owner',
                'password' => 'password',
                'role' => WorkspaceRole::Owner,
            ],
        );
    }
}
