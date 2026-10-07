<?php

namespace Tests\Feature\Messages;

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * The migration that introduces message numbers must number messages that already exist, in the order
 * users have always seen them, and must be reversible.
 */
class BackfillMigrationTest extends TestCase
{
    use DatabaseMigrations;

    private const MIGRATION = 'database/migrations/2026_10_06_000001_add_sequence_and_client_id_to_messages.php';

    private function rollBackToBefore(): void
    {
        Artisan::call('migrate:rollback', ['--path' => self::MIGRATION, '--force' => true]);
    }

    private function applyIt(): void
    {
        Artisan::call('migrate', ['--path' => self::MIGRATION, '--force' => true]);
    }

    /** @return array{0: int, 1: int, 2: string} a workspace id, a site id and a visitor-less conversation id source */
    private function legacyConversation(string $id): array
    {
        $workspace = DB::table('workspaces')->first() ?? (object) ['id' => DB::table('workspaces')->insertGetId(['name' => 'W', 'slug' => 'w'.$id, 'created_at' => now(), 'updated_at' => now()])];
        $site = DB::table('sites')->where('workspace_id', $workspace->id)->first() ?? (object) ['id' => DB::table('sites')->insertGetId(['workspace_id' => $workspace->id, 'name' => 'S', 'site_key' => 'k'.$id, 'created_at' => now(), 'updated_at' => now()])];
        $visitor = DB::table('visitors')->insertGetId(['workspace_id' => $workspace->id, 'site_id' => $site->id, 'token_hash' => str_repeat($id, 64), 'created_at' => now(), 'updated_at' => now()]);

        DB::table('conversations')->insert(['id' => "C{$id}", 'workspace_id' => $workspace->id, 'site_id' => $site->id, 'visitor_id' => $visitor, 'status' => 'open', 'created_at' => now(), 'updated_at' => now()]);

        return [$workspace->id, $visitor, "C{$id}"];
    }

    private function legacyMessage(int $workspace, string $conversation, string $id, string $body): void
    {
        DB::table('messages')->insert(['id' => $id, 'workspace_id' => $workspace, 'conversation_id' => $conversation, 'sender_type' => 'system', 'body' => $body, 'created_at' => now()]);
    }

    public function test_existing_messages_are_numbered_per_conversation_in_their_old_order(): void
    {
        $this->rollBackToBefore();
        $this->assertFalse(Schema::hasColumn('messages', 'seq'));

        [$workspace, , $one] = $this->legacyConversation('1');
        [, , $two] = $this->legacyConversation('2');
        // Inserted out of order on purpose: ULID order is what users have always seen.
        $this->legacyMessage($workspace, $one, '01HZ0000000000000000000003', 'third');
        $this->legacyMessage($workspace, $one, '01HZ0000000000000000000001', 'first');
        $this->legacyMessage($workspace, $one, '01HZ0000000000000000000002', 'second');
        $this->legacyMessage($workspace, $two, '01HZ0000000000000000000009', 'only');

        $this->applyIt();

        $this->assertSame(['first' => 1, 'second' => 2, 'third' => 3], DB::table('messages')->where('conversation_id', $one)->orderBy('seq')->pluck('seq', 'body')->all());
        $this->assertSame(['only' => 1], DB::table('messages')->where('conversation_id', $two)->pluck('seq', 'body')->all());
        $this->assertSame(3, (int) DB::table('conversations')->where('id', $one)->value('last_seq'));
        $this->assertSame(1, (int) DB::table('conversations')->where('id', $two)->value('last_seq'));
    }

    public function test_a_conversation_without_messages_keeps_a_zero_counter(): void
    {
        $this->rollBackToBefore();
        [, , $empty] = $this->legacyConversation('1');

        $this->applyIt();

        $this->assertSame(0, (int) DB::table('conversations')->where('id', $empty)->value('last_seq'));
    }

    public function test_the_migration_can_be_reversed_and_applied_again_without_losing_messages(): void
    {
        [$workspace, , $conversation] = $this->legacyConversation('1');
        $this->rollBackToBefore();
        $this->legacyMessage($workspace, $conversation, '01HZ0000000000000000000001', 'a');
        $this->legacyMessage($workspace, $conversation, '01HZ0000000000000000000002', 'b');
        $this->applyIt();
        $this->rollBackToBefore();
        $this->assertSame(2, DB::table('messages')->count());
        $this->assertFalse(Schema::hasColumn('messages', 'client_message_id'));

        $this->applyIt();

        $this->assertSame([1, 2], DB::table('messages')->orderBy('seq')->pluck('seq')->all());
    }

    public function test_the_enum_check_on_sender_type_survives_the_migration(): void
    {
        // Rebuilding the table would silently drop this constraint (see the migration's comment).
        [$workspace, , $conversation] = $this->legacyConversation('1');

        $this->expectException(QueryException::class);

        DB::table('messages')->insert(['id' => '01HZ0000000000000000000001', 'workspace_id' => $workspace, 'conversation_id' => $conversation, 'seq' => 1, 'sender_type' => 'robot', 'body' => 'x', 'created_at' => now()]);
    }
}
