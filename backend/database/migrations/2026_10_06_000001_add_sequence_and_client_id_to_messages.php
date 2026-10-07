<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const REDUNDANT_INDEXES = [
        'messages_conversation_id_foreign',
        'messages_visitor_id_foreign',
        'messages_workspace_member_id_foreign',
    ];

    public function up(): void
    {
        Schema::table('conversations', function (Blueprint $table) {
            // The highest message number handed out in this conversation (see messages.seq).
            $table->unsignedBigInteger('last_seq')->default(0)->after('status');
        });

        Schema::table('messages', function (Blueprint $table) {
            // Position of a message inside its conversation: 1, 2, 3, ... with no gaps. Assigned while
            // the conversation row is locked, so it is the one reliable order (ULIDs are only ordered
            // inside a single process).
            //
            // NOT NULL from the start, with a default of 0 that exists only to let existing rows through
            // until the backfill numbers them. Tightening a column later with ->change() is not an
            // option: SQLite rebuilds the whole table for that and silently loses its CHECK constraints
            // (the sender_type enum), so the test schema would stop matching MariaDB/MySQL. A forgotten
            // seq cannot go unnoticed anyway: the unique index below rejects the second message that
            // carries 0.
            $table->unsignedBigInteger('seq')->default(0)->after('conversation_id');

            // A random id the sender makes once per message and repeats when retrying, so a retry can
            // never create a second message. Required by the API; null only on messages that predate it.
            $table->string('client_message_id', 36)->nullable()->after('seq');
        });

        $this->numberExistingMessages();

        Schema::table('messages', function (Blueprint $table) {
            // History is read as ranges of seq ("before 120", "after 87"), which this index serves.
            $table->unique(['conversation_id', 'seq']);

            // One key per sender. Each message has exactly one of visitor_id / workspace_member_id and
            // NULLs never collide in a unique index, so each index only constrains its own sender kind.
            $table->unique(['visitor_id', 'client_message_id']);
            $table->unique(['workspace_member_id', 'client_message_id']);
        });

        // The plain foreign-key indexes are now redundant: each new composite index starts with the same
        // column and can serve the constraint, so dropping them saves write cost. MySQL creates those
        // indexes for foreign keys; SQLite does not, so only drop what exists.
        Schema::table('messages', function (Blueprint $table) {
            foreach (self::REDUNDANT_INDEXES as $name) {
                if (Schema::hasIndex('messages', $name)) {
                    $table->dropIndex($name);
                }
            }
        });
    }

    public function down(): void
    {
        // Put back the indexes up() removed (where the database had them to begin with).
        if (DB::getDriverName() !== 'sqlite') {
            Schema::table('messages', function (Blueprint $table) {
                $table->index('conversation_id', 'messages_conversation_id_foreign');
                $table->index('visitor_id', 'messages_visitor_id_foreign');
                $table->index('workspace_member_id', 'messages_workspace_member_id_foreign');
            });
        }

        Schema::table('messages', function (Blueprint $table) {
            $table->dropUnique(['workspace_member_id', 'client_message_id']);
            $table->dropUnique(['visitor_id', 'client_message_id']);
            $table->dropUnique(['conversation_id', 'seq']);
        });

        Schema::table('messages', function (Blueprint $table) {
            $table->dropColumn(['client_message_id', 'seq']);
        });

        Schema::table('conversations', function (Blueprint $table) {
            $table->dropColumn('last_seq');
        });
    }

    /**
     * Number the messages that already exist, per conversation, in the order users have always seen
     * them (ULID order). Done in PHP, one conversation at a time, so it behaves the same on MySQL,
     * MariaDB and SQLite. Fine at this size; a very large table would want an online, batched
     * version.
     */
    private function numberExistingMessages(): void
    {
        DB::table('conversations')->orderBy('id')->select('id')->chunk(200, function ($conversations) {
            foreach ($conversations as $conversation) {
                $seq = 0;

                DB::table('messages')->where('conversation_id', $conversation->id)->orderBy('id')->select('id')
                    ->each(function ($message) use (&$seq) {
                        DB::table('messages')->where('id', $message->id)->update(['seq' => ++$seq]);
                    });

                DB::table('conversations')->where('id', $conversation->id)->update(['last_seq' => $seq]);
            }
        });
    }
};
