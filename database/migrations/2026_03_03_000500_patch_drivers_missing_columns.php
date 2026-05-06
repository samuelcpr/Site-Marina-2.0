<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('drivers')) {
            return;
        }

        Schema::table('drivers', function (Blueprint $table) {
            if (!Schema::hasColumn('drivers', 'commission_rate')) {
                $table->decimal('commission_rate', 5, 2)->default(0)->after('vehicle');
            }

            if (!Schema::hasColumn('drivers', 'online')) {
                $table->boolean('online')->default(false)->after('commission_rate');
            }

            if (!Schema::hasColumn('drivers', 'updated_at')) {
                $table->timestamp('updated_at')->nullable()->after('created_at');
            }
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('drivers')) {
            return;
        }

        Schema::table('drivers', function (Blueprint $table) {
            if (Schema::hasColumn('drivers', 'updated_at')) {
                $table->dropColumn('updated_at');
            }

            if (Schema::hasColumn('drivers', 'online')) {
                $table->dropColumn('online');
            }

            if (Schema::hasColumn('drivers', 'commission_rate')) {
                $table->dropColumn('commission_rate');
            }
        });
    }
};
