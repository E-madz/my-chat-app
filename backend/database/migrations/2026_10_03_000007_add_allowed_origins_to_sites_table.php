<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sites', function (Blueprint $table) {
            // Origins allowed to use the site key, e.g. "https://shop.example.com" or "https://*.example.com".
            // Null or empty means no origin is allowed (fail closed).
            $table->json('allowed_origins')->nullable()->after('site_key');
        });
    }

    public function down(): void
    {
        Schema::table('sites', function (Blueprint $table) {
            $table->dropColumn('allowed_origins');
        });
    }
};
