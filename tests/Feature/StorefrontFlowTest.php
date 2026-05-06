<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class StorefrontFlowTest extends TestCase
{
  private string $menuImageFixturePath = '';

  protected function setUp(): void
  {
    parent::setUp();

    $this->prepareSchema();
    $this->prepareMenuImageFixture();
  }

  protected function tearDown(): void
  {
    if ($this->menuImageFixturePath !== '' && is_file($this->menuImageFixturePath)) {
      @unlink($this->menuImageFixturePath);
    }

    parent::tearDown();
  }

  protected function prepareSchema(): void
  {
    Schema::disableForeignKeyConstraints();

    foreach (
      [
        'stock_movements',
        'messages',
        'order_items',
        'orders',
        'customers',
        'products',
        'categories',
        'settings',
        'admins',
      ] as $table
    ) {
      Schema::dropIfExists($table);
    }

    Schema::create('admins', function (Blueprint $table) {
      $table->increments('id');
      $table->string('name');
      $table->string('email')->unique();
      $table->string('password_hash');
      $table->boolean('active')->default(true);
    });

    Schema::create('settings', function (Blueprint $table) {
      $table->string('setting_key')->primary();
      $table->text('setting_value')->nullable();
    });

    Schema::create('categories', function (Blueprint $table) {
      $table->increments('id');
      $table->string('name');
      $table->string('slug')->unique();
      $table->unsignedInteger('parent_id')->nullable();
      $table->boolean('active')->default(true);
      $table->integer('sort_order')->default(0);
    });

    Schema::create('products', function (Blueprint $table) {
      $table->increments('id');
      $table->string('name');
      $table->text('description')->nullable();
      $table->text('ingredients')->nullable();
      $table->decimal('price', 10, 2)->default(0);
      $table->text('image_url')->nullable();
      $table->unsignedInteger('category_id')->nullable();
      $table->integer('stock')->default(0);
      $table->boolean('active')->default(true);
    });

    Schema::create('customers', function (Blueprint $table) {
      $table->increments('id');
      $table->string('name');
      $table->string('email')->nullable();
      $table->string('phone')->nullable();
      $table->string('password_hash')->nullable();
      $table->boolean('consent_lgpd')->default(false);
      $table->boolean('marketing_opt_in')->default(false);
      $table->boolean('chat_archived')->default(false);
      $table->integer('loyalty_points')->default(0);
    });

    Schema::create('orders', function (Blueprint $table) {
      $table->increments('id');
      $table->unsignedInteger('customer_id')->nullable();
      $table->decimal('total', 10, 2)->default(0);
      $table->decimal('delivery_fee', 10, 2)->default(0);
      $table->string('status')->default('novo');
      $table->string('payment_method')->nullable();
      $table->string('payment_status')->nullable();
      $table->string('shipping_method')->nullable();
      $table->string('delivery_type')->nullable();
      $table->string('driver_name')->nullable();
      $table->unsignedInteger('driver_id')->nullable();
      $table->timestamp('delivery_assigned_at')->nullable();
      $table->timestamp('delivered_at')->nullable();
      $table->integer('eta_minutes')->nullable();
      $table->timestamp('eta_updated_at')->nullable();
      $table->text('address')->nullable();
      $table->string('order_code', 20)->nullable();
      $table->timestamp('created_at')->nullable();
    });

    Schema::create('order_items', function (Blueprint $table) {
      $table->increments('id');
      $table->unsignedInteger('order_id');
      $table->unsignedInteger('product_id')->nullable();
      $table->string('name');
      $table->integer('quantity')->default(1);
      $table->decimal('price', 10, 2)->default(0);
    });

    Schema::create('messages', function (Blueprint $table) {
      $table->increments('id');
      $table->unsignedInteger('customer_id');
      $table->unsignedInteger('order_id')->nullable();
      $table->string('sender');
      $table->text('body');
      $table->boolean('is_read')->default(false);
      $table->timestamp('created_at')->nullable();
    });

    Schema::create('stock_movements', function (Blueprint $table) {
      $table->increments('id');
      $table->unsignedInteger('product_id');
      $table->integer('delta');
      $table->string('reason')->nullable();
      $table->timestamp('created_at')->nullable();
    });

    DB::table('settings')->insert([
      ['setting_key' => 'store_name', 'setting_value' => 'Loja Teste'],
      ['setting_key' => 'whatsapp', 'setting_value' => '5511999999999'],
    ]);
  }

  protected function prepareMenuImageFixture(): void
  {
    $source = base_path('uploads/img_09e4eba9-2260-4339-b8d3-67d641ab499a.png');
    $target = base_path('uploads/lasanha-de-frango.jpg');

    if (is_file($source)) {
      copy($source, $target);
      $this->menuImageFixturePath = $target;
    }
  }

  public function test_customer_registers_and_session_is_available_in_me_endpoint(): void
  {
    $this->postJson('/api/public/customers/register', [
      'name' => 'Cliente Teste',
      'email' => 'cliente@teste.com',
      'phone' => '5511999999999',
      'password' => 'secret123',
      'consent_lgpd' => 1,
    ])->assertOk()->assertJson(['success' => true]);

    $this->getJson('/api/public/customer/me')
      ->assertOk()
      ->assertJsonPath('authenticated', true)
      ->assertJsonPath('user.name', 'Cliente Teste')
      ->assertJsonPath('user.phone', '5511999999999');
  }

  public function test_customer_login_refreshes_session_and_me_endpoint_returns_user(): void
  {
    DB::table('customers')->insert([
      'name' => 'Cliente Login',
      'email' => 'login@teste.com',
      'phone' => '559988887777',
      'password_hash' => password_hash('secret123', PASSWORD_BCRYPT),
      'consent_lgpd' => 1,
      'marketing_opt_in' => 0,
    ]);

    $this->postJson('/api/public/customers/login', [
      'phone' => '559988887777',
      'password' => 'secret123',
    ])->assertOk()->assertJson(['success' => true]);

    $this->getJson('/api/public/customer/me')
      ->assertOk()
      ->assertJsonPath('authenticated', true)
      ->assertJsonPath('user.email', 'login@teste.com');
  }

  public function test_authenticated_customer_can_create_order_using_backend_session(): void
  {
    $customerId = DB::table('customers')->insertGetId([
      'name' => 'Cliente Pedido',
      'email' => 'pedido@teste.com',
      'phone' => '5511977776666',
      'password_hash' => password_hash('secret123', PASSWORD_BCRYPT),
      'consent_lgpd' => 1,
      'marketing_opt_in' => 0,
    ]);

    $response = $this->withSession(['customer_id' => $customerId])
      ->postJson('/api/public/orders', [
        'customer' => [
          'name' => 'Cliente Pedido',
          'email' => 'pedido@teste.com',
          'phone' => '5511977776666',
          'consent_lgpd' => 1,
          'marketing_opt_in' => 0,
        ],
        'items' => [
          [
            'product_id' => 0,
            'name' => 'Combo Especial',
            'quantity' => 2,
            'price' => 25.50,
          ],
        ],
        'payment_method' => 'Pix',
        'shipping_method' => 'delivery',
        'address' => 'Rua Teste, 123',
        'delivery_fee' => 5.00,
      ]);

    $response->assertOk()->assertJsonPath('success', true);

    $this->assertDatabaseHas('orders', [
      'customer_id' => $customerId,
      'delivery_fee' => 5,
      'payment_method' => 'Pix',
      'shipping_method' => 'delivery',
      'address' => 'Rua Teste, 123',
    ]);

    $this->assertDatabaseHas('order_items', [
      'name' => 'Combo Especial',
      'quantity' => 2,
      'price' => 25.50,
    ]);
  }

  public function test_bootstrap_prefers_local_upload_image_for_matching_product(): void
  {
    $categoryId = DB::table('categories')->insertGetId([
      'name' => 'Pratos Principais',
      'slug' => 'pratos-principais',
      'parent_id' => null,
      'active' => 1,
      'sort_order' => 1,
    ]);

    DB::table('products')->insert([
      'name' => 'Lasanha de Frango',
      'description' => 'Lasanha de frango',
      'ingredients' => null,
      'price' => 24.99,
      'image_url' => '',
      'category_id' => $categoryId,
      'stock' => 0,
      'active' => 1,
    ]);

    $this->getJson('/api/public/bootstrap')
      ->assertOk()
      ->assertJsonPath('data.products.0.image_url', '/uploads/lasanha-de-frango.jpg');
  }
}
