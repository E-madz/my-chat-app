<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('messages', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('conversation_id')->constrained()->cascadeOnDelete();
            $table->enum('sender_type', ['visitor', 'operator', 'system']);
            // Exactly one is set, matching sender_type (both null for 'system').
            $table->foreignId('visitor_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('workspace_member_id')->nullable()->constrained()->nullOnDelete();
            $table->text('body');
            // Messages are immutable for now, so there is no updated_at.
            $table->timestamp('created_at', 3)->useCurrent();

            // No extra index for history pagination: InnoDB appends the primary key to the
            // conversation_id foreign-key index, making it (conversation_id, id) for free.
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('messages');
    }
};
