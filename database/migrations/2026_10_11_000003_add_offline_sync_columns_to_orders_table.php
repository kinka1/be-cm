<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->uuid('client_id')->nullable()->unique()->after('id');
            $table->string('client_order_number', 40)->nullable()->index()->after('order_number');
            $table->boolean('price_mismatch')->default(false)->after('order_status');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropUnique(['client_id']);
            $table->dropIndex(['client_order_number']);
            $table->dropColumn(['client_id', 'client_order_number', 'price_mismatch']);
        });
    }
};
