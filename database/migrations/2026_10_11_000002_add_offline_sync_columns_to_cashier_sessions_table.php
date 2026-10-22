<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cashier_sessions', function (Blueprint $table) {
            $table->uuid('client_id')->nullable()->unique()->after('id');
            $table->json('client_summary')->nullable()->after('closing_notes');
            $table->boolean('summary_mismatch')->default(false)->after('client_summary');
        });
    }

    public function down(): void
    {
        Schema::table('cashier_sessions', function (Blueprint $table) {
            $table->dropUnique(['client_id']);
            $table->dropColumn(['client_id', 'client_summary', 'summary_mismatch']);
        });
    }
};
