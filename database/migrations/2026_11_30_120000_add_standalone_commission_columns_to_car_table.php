<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('car')) {
            return;
        }

        Schema::table('car', function (Blueprint $table) {
            if (! Schema::hasColumn('car', 'purchase_commission')) {
                $table->integer('purchase_commission')->default(0);
            }
            if (! Schema::hasColumn('car', 'sales_commission')) {
                $table->integer('sales_commission')->default(0);
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('car')) {
            return;
        }

        Schema::table('car', function (Blueprint $table) {
            $drop = [];
            if (Schema::hasColumn('car', 'purchase_commission')) {
                $drop[] = 'purchase_commission';
            }
            if (Schema::hasColumn('car', 'sales_commission')) {
                $drop[] = 'sales_commission';
            }
            if ($drop !== []) {
                $table->dropColumn($drop);
            }
        });
    }
};
