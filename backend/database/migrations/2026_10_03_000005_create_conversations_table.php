<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('conversations', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('site_id')->constrained()->cascadeOnDelete();
            $table->foreignId('visitor_id')->constrained()->cascadeOnDelete();
            // Validated by App\Enums\ConversationStatus: open | pending | closed
            $table->string('status', 20)->default('open');
            // Denormalized, updated in the same transaction that stores a message.
            $table->timestamp('last_message_at', 3)->nullable();
            $table->timestamps();

            // Operator inbox: one tenant's conversations, newest activity first.
            $table->index(['workspace_id', 'last_message_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('conversations');
    }
};
