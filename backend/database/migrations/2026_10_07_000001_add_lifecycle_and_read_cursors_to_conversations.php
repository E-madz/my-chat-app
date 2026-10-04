<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('conversations', function (Blueprint $table) {
            // Read cursors, as message numbers (seq). The team reads as one: any member opening a
            // conversation marks it read for everybody (per-member unread comes with assignment, slice 5).
            $table->unsignedBigInteger('team_read_seq')->default(0);     // visitor messages up to here were seen by the team
            $table->unsignedBigInteger('visitor_read_seq')->default(0);  // operator messages up to here were seen by the visitor

            $table->timestamp('closed_at', 3)->nullable();
            $table->foreignId('closed_by')->nullable()->constrained('workspace_members')->nullOnDelete();

            // "At most one non-closed conversation per visitor", enforced by the database. MySQL has no
            // partial unique index, so a generated column carries the visitor id while the conversation
            // is not closed and NULL once it is; a unique index ignores NULLs (same trick as
            // workspace_members.active_email). Application code that forgets the rule gets an error.
            $table->unsignedBigInteger('active_visitor_id')->nullable()->virtualAs("CASE WHEN status <> 'closed' THEN visitor_id END");
        });

        // Before the rule existed, a visitor could in theory hold several open conversations (a race
        // in the old code). Keep the newest, close the rest, so the unique index can be created.
        DB::table('conversations')
            ->where('status', '<>', 'closed')
            ->whereIn('visitor_id', function ($query) {
                $query->select('visitor_id')->from('conversations')->where('status', '<>', 'closed')
                    ->groupBy('visitor_id')->havingRaw('COUNT(*) > 1');
            })
            ->orderBy('id')
            ->get(['id', 'visitor_id'])
            ->groupBy('visitor_id')
            ->each(function ($rows) {
                DB::table('conversations')
                    ->whereIn('id', $rows->pluck('id')->slice(0, -1)->all())
                    ->update(['status' => 'closed', 'closed_at' => now()]);
            });

        // History that exists today counts as read: otherwise every old conversation would light up.
        DB::table('conversations')->update(['team_read_seq' => DB::raw('last_seq'), 'visitor_read_seq' => DB::raw('last_seq')]);

        Schema::table('conversations', function (Blueprint $table) {
            $table->unique('active_visitor_id');
            // The inbox tabs: one workspace, one status, newest activity first.
            $table->index(['workspace_id', 'status', 'last_message_at']);
        });
    }

    public function down(): void
    {
        Schema::table('conversations', function (Blueprint $table) {
            $table->dropUnique(['active_visitor_id']);
            $table->dropIndex(['workspace_id', 'status', 'last_message_at']);
        });

        Schema::table('conversations', function (Blueprint $table) {
            $table->dropForeign(['closed_by']);
            $table->dropColumn(['active_visitor_id', 'closed_by', 'closed_at', 'visitor_read_seq', 'team_read_seq']);
        });
    }
};
