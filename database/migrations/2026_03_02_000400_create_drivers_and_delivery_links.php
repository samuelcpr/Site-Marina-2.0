<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('drivers')) {
            Schema::create('drivers', function (Blueprint $table) {
                $table->increments('id');
                $table->string('name', 120);
                $table->string('phone', 40)->nullable();
                $table->string('vehicle', 80)->nullable();
                $table->decimal('commission_rate', 5, 2)->default(0);
                $table->boolean('online')->default(false);
                $table->boolean('active')->default(true);
                $table->timestamps();
            });
        }

        if (Schema::hasTable('orders')) {
            Schema::table('orders', function (Blueprint $table) {
                if (!Schema::hasColumn('orders', 'driver_id')) {
                    $table->unsignedInteger('driver_id')->nullable()->after('driver_name');
                }

                if (!Schema::hasColumn('orders', 'delivery_assigned_at')) {
                    $table->timestamp('delivery_assigned_at')->nullable()->after('driver_id');
                }

                if (!Schema::hasColumn('orders', 'delivered_at')) {
                    $table->timestamp('delivered_at')->nullable()->after('delivery_assigned_at');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('orders')) {
            Schema::table('orders', function (Blueprint $table) {
                if (Schema::hasColumn('orders', 'delivered_at')) {
                    $table->dropColumn('delivered_at');
                }
                if (Schema::hasColumn('orders', 'delivery_assigned_at')) {
                    $table->dropColumn('delivery_assigned_at');
                }
                if (Schema::hasColumn('orders', 'driver_id')) {
                    $table->dropColumn('driver_id');
                }
            });
        }

        Schema::dropIfExists('drivers');
    }
};
