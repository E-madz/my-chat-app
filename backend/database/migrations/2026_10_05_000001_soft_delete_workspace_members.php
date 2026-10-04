<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('workspace_members', function (Blueprint $table) {
            // A removed member stays in the table so their messages keep saying who wrote them, and
            // their original email is kept for the record.
            $table->softDeletes();

            // MySQL has no partial indexes ("unique among rows WHERE deleted_at IS NULL"), so the same
            // rule is built from a generated column: the email while the member is active, NULL once
            // removed. A unique index ignores NULLs, which lets one person be added, removed and
            // added again, while still allowing only one ACTIVE member per email. The database
            // computes it, so no code path can forget to keep it in step.
            $table->string('active_email')->nullable()->virtualAs('CASE WHEN deleted_at IS NULL THEN email END');
        });

        Schema::table('workspace_members', function (Blueprint $table) {
            $table->dropUnique(['email']);
            $table->unique('active_email');
            // Login looks members up by email; keep that lookup indexed (no longer unique).
            $table->index('email');
        });
    }

    public function down(): void
    {
        Schema::table('workspace_members', function (Blueprint $table) {
            $table->dropUnique(['active_email']);
            $table->dropIndex(['email']);
        });

        Schema::table('workspace_members', function (Blueprint $table) {
            // Fails if the same email now exists on several rows (a removed and an active member):
            // resolve those first.
            $table->unique('email');
            $table->dropColumn(['active_email', 'deleted_at']);
        });
    }
};
