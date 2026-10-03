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

    public function run(): void
    {
        $workspace = Workspace::firstOrCreate(
            ['slug' => 'demo'],
            ['name' => 'Demo Workspace'],
        );

        Site::firstOrCreate(
            ['site_key' => self::DEMO_SITE_KEY],
            ['workspace_id' => $workspace->id, 'name' => 'Demo Site'],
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
