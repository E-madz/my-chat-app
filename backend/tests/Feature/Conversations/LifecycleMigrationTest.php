<?php

namespace Tests\Feature\Conversations;

use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** The migration must cope with data written before the rules existed. */
class LifecycleMigrationTest extends TestCase
{
    use DatabaseMigrations;

    private const MIGRATION = 'database/migrations/2026_10_07_000001_add_lifecycle_and_read_cursors_to_conversations.php';

    public function test_old_duplicates_are_resolved_and_history_counts_as_read(): void
    {
        Artisan::call('migrate:rollback', ['--path' => self::MIGRATION, '--force' => true]);
        $this->assertFalse(Schema::hasColumn('conversations', 'team_read_seq'));

        $workspace = DB::table('workspaces')->insertGetId(['name' => 'W', 'slug' => 'w', 'created_at' => now(), 'updated_at' => now()]);
        $site = DB::table('sites')->insertGetId(['workspace_id' => $workspace, 'name' => 'S', 'site_key' => 'k', 'created_at' => now(), 'updated_at' => now()]);
        $visitor = DB::table('visitors')->insertGetId(['workspace_id' => $workspace, 'site_id' => $site, 'token_hash' => str_repeat('a', 64), 'created_at' => now(), 'updated_at' => now()]);
        foreach (['01A', '01B', '01C'] as $id) {
            DB::table('conversations')->insert(['id' => $id, 'workspace_id' => $workspace, 'site_id' => $site, 'visitor_id' => $visitor, 'status' => 'open', 'last_seq' => 4, 'created_at' => now(), 'updated_at' => now()]);
        }

        Artisan::call('migrate', ['--path' => self::MIGRATION, '--force' => true]);

        $this->assertSame(['01A' => 'closed', '01B' => 'closed', '01C' => 'open'], DB::table('conversations')->orderBy('id')->pluck('status', 'id')->all());
        $this->assertSame([4], DB::table('conversations')->pluck('team_read_seq')->unique()->map(fn ($v) => (int) $v)->all());
        $this->assertSame([4], DB::table('conversations')->pluck('visitor_read_seq')->unique()->map(fn ($v) => (int) $v)->all());
        $this->assertNotNull(DB::table('conversations')->where('id', '01A')->value('closed_at'));
    }

    public function test_it_rolls_back_and_forward_again(): void
    {
        Artisan::call('migrate:rollback', ['--path' => self::MIGRATION, '--force' => true]);
        $this->assertFalse(Schema::hasColumn('conversations', 'active_visitor_id'));

        Artisan::call('migrate', ['--path' => self::MIGRATION, '--force' => true]);
        $this->assertTrue(Schema::hasColumn('conversations', 'active_visitor_id'));
    }
}
