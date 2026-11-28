<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            if (! Schema::hasColumn('sales', 'cash_paid_amount')) {
                $table->decimal('cash_paid_amount', 15, 2)->nullable()->after('paid_amount');
            }
            if (! Schema::hasColumn('sales', 'transfer_paid_amount')) {
                $table->decimal('transfer_paid_amount', 15, 2)->nullable()->after('cash_paid_amount');
            }
        });
    }

    public function down(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            if (Schema::hasColumn('sales', 'transfer_paid_amount')) {
                $table->dropColumn('transfer_paid_amount');
            }
            if (Schema::hasColumn('sales', 'cash_paid_amount')) {
                $table->dropColumn('cash_paid_amount');
            }
        });
    }
};