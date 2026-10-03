<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('visitors', function (Blueprint $table) {
            // Raw client IP (IPv6 fits in 45 chars); kept for IP bans and shown to operators.
            $table->string('ip_address', 45)->nullable()->after('email');
            $table->string('user_agent')->nullable()->after('ip_address');
            // The page the widget was loaded on when the visitor was first identified.
            $table->string('initial_url', 2048)->nullable()->after('user_agent');
            $table->timestamp('last_seen_at')->nullable()->after('initial_url');
        });
    }

    public function down(): void
    {
        Schema::table('visitors', function (Blueprint $table) {
            $table->dropColumn(['ip_address', 'user_agent', 'initial_url', 'last_seen_at']);
        });
    }
};
