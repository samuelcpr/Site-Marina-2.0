<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('drivers')) {
            return;
        }

        Schema::table('drivers', function (Blueprint $table) {
            if (!Schema::hasColumn('drivers', 'password_hash')) {
                $table->string('password_hash', 255)->nullable()->after('phone');
            }
        });

        if (Schema::hasColumn('drivers', 'password_hash')) {
            DB::table('drivers')
                ->whereNull('password_hash')
                ->update(['password_hash' => password_hash('123456', PASSWORD_BCRYPT)]);
        }
    }

    public function down(): void
    {
        if (!Schema::hasTable('drivers')) {
            return;
        }

        Schema::table('drivers', function (Blueprint $table) {
            if (Schema::hasColumn('drivers', 'password_hash')) {
                $table->dropColumn('password_hash');
            }
        });
    }
};
