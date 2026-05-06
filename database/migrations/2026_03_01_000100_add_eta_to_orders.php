<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('orders')) {
            return;
        }

        Schema::table('orders', function (Blueprint $table) {
            if (!Schema::hasColumn('orders', 'eta_minutes')) {
                $table->integer('eta_minutes')->nullable()->after('status');
            }
            if (!Schema::hasColumn('orders', 'eta_updated_at')) {
                $table->timestamp('eta_updated_at')->nullable()->after('eta_minutes');
            }
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            if (Schema::hasColumn('orders', 'eta_updated_at')) {
                $table->dropColumn('eta_updated_at');
            }
            if (Schema::hasColumn('orders', 'eta_minutes')) {
                $table->dropColumn('eta_minutes');
            }
        });
    }
};
