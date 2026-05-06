<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('admins')) {
            return;
        }

        Schema::create('admins', function (Blueprint $table) {
            $table->increments('id');
            $table->string('name', 120);
            $table->string('email', 150)->unique();
            $table->string('password_hash', 255);
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::create('settings', function (Blueprint $table) {
            $table->string('setting_key', 80)->primary();
            $table->text('setting_value')->nullable();
        });

        Schema::create('categories', function (Blueprint $table) {
            $table->increments('id');
            $table->string('name', 120);
            $table->string('slug', 150)->unique();
            $table->unsignedInteger('parent_id')->nullable()->index();
            $table->boolean('active')->default(true);
            $table->integer('sort_order')->default(0);
        });

        Schema::create('products', function (Blueprint $table) {
            $table->increments('id');
            $table->string('name', 150);
            $table->text('description')->nullable();
            $table->text('ingredients')->nullable();
            $table->decimal('price', 10, 2)->default(0);
            $table->string('sku', 80)->nullable();
            $table->text('image_url')->nullable();
            $table->unsignedInteger('category_id')->nullable()->index();
            $table->integer('stock')->default(0);
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::create('variations', function (Blueprint $table) {
            $table->increments('id');
            $table->string('name', 120);
            $table->string('type', 40);
            $table->decimal('price_delta', 10, 2)->default(0);
            $table->boolean('active')->default(true);
        });

        Schema::create('product_variations', function (Blueprint $table) {
            $table->unsignedInteger('product_id');
            $table->unsignedInteger('variation_id');
            $table->primary(['product_id', 'variation_id']);
        });

        Schema::create('coupons', function (Blueprint $table) {
            $table->increments('id');
            $table->string('code', 40)->unique();
            $table->string('type', 20)->default('percent');
            $table->decimal('value', 10, 2)->default(0);
            $table->boolean('active')->default(true);
            $table->dateTime('starts_at')->nullable();
            $table->dateTime('ends_at')->nullable();
        });

        Schema::create('customers', function (Blueprint $table) {
            $table->increments('id');
            $table->string('name', 120);
            $table->string('email', 150)->nullable();
            $table->string('phone', 40)->nullable();
            $table->string('password_hash', 255)->nullable();
            $table->boolean('consent_lgpd')->default(false);
            $table->boolean('marketing_opt_in')->default(false);
            $table->boolean('chat_archived')->default(false);
            $table->integer('loyalty_points')->default(0);
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('orders', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('customer_id')->nullable();
            $table->decimal('total', 10, 2)->default(0);
            $table->decimal('delivery_fee', 10, 2)->default(0);
            $table->string('status', 30)->default('novo');
            $table->string('payment_method', 40)->nullable();
            $table->string('shipping_method', 80)->nullable();
            $table->text('address')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('order_items', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('order_id');
            $table->unsignedInteger('product_id')->nullable();
            $table->string('name', 150);
            $table->integer('quantity')->default(1);
            $table->decimal('price', 10, 2)->default(0);
        });

        Schema::create('shipping_methods', function (Blueprint $table) {
            $table->increments('id');
            $table->string('name', 120);
            $table->decimal('price', 10, 2)->default(0);
            $table->boolean('active')->default(true);
        });

        Schema::create('stock_movements', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('product_id');
            $table->integer('delta');
            $table->string('reason', 120)->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('messages', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('customer_id')->index();
            $table->unsignedInteger('order_id')->nullable()->index();
            $table->string('sender', 20);
            $table->text('body');
            $table->boolean('is_read')->default(false);
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('messages');
        Schema::dropIfExists('stock_movements');
        Schema::dropIfExists('shipping_methods');
        Schema::dropIfExists('order_items');
        Schema::dropIfExists('orders');
        Schema::dropIfExists('customers');
        Schema::dropIfExists('coupons');
        Schema::dropIfExists('product_variations');
        Schema::dropIfExists('variations');
        Schema::dropIfExists('products');
        Schema::dropIfExists('categories');
        Schema::dropIfExists('settings');
        Schema::dropIfExists('admins');
    }
};
