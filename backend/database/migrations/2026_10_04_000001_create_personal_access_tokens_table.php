<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('personal_access_tokens', function (Blueprint $table) {
            $table->id();
            // Workspace members. A morph has no foreign key, so deleting a member must delete
            // their tokens in code (see WorkspaceMember::booted()).
            $table->morphs('tokenable');
            // A label for the login (device / app), capped like every other name column.
            $table->string('name', 50);
            // SHA-256 of the plain-text token; the plain text is shown once, at login.
            $table->string('token', 64)->unique();
            $table->text('abilities')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at')->nullable()->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('personal_access_tokens');
    }
};
