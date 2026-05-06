<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AdminCatalogMechanismTest extends TestCase
{
  protected function setUp(): void
  {
    parent::setUp();

    $this->prepareRuntimeDirectories();
    $this->prepareSchema();
    $this->seedAdmin();
  }

  private function prepareRuntimeDirectories(): void
  {
    foreach (
      [
        storage_path('logs'),
        storage_path('framework/cache'),
        storage_path('framework/sessions'),
        storage_path('framework/views'),
        base_path('bootstrap/cache'),
      ] as $directory
    ) {
      if (!is_dir($directory)) {
        @mkdir($directory, 0777, true);
      }

      @chmod($directory, 0777);
    }
  }

  private function prepareSchema(): void
  {
    Schema::disableForeignKeyConstraints();

    foreach (['products', 'categories', 'settings', 'admins'] as $table) {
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
      $table->string('sku', 80)->nullable();
      $table->text('image_url')->nullable();
      $table->unsignedInteger('category_id')->nullable();
      $table->integer('stock')->default(0);
      $table->boolean('active')->default(true);
      $table->timestamps();
    });
  }

  private function seedAdmin(): void
  {
    DB::table('admins')->insert([
      'id' => 1,
      'name' => 'Administrador',
      'email' => 'admin@local.dev',
      'password_hash' => password_hash('admin123', PASSWORD_BCRYPT),
      'active' => 1,
    ]);
  }

  public function test_authenticated_admin_can_create_and_list_categories(): void
  {
    $this->withSession(['admin_id' => 1])
      ->postJson('/api/categories', [
        'name' => 'Massas Especiais',
        'slug' => 'massas-especiais',
        'active' => true,
        'sort_order' => 10,
      ])
      ->assertCreated()
      ->assertJsonPath('success', true)
      ->assertJsonPath('data.name', 'Massas Especiais');

    $this->withSession(['admin_id' => 1])
      ->getJson('/api/categories?page=1&per_page=20')
      ->assertOk()
      ->assertJsonPath('success', true)
      ->assertJsonFragment([
        'name' => 'Massas Especiais',
        'slug' => 'massas-especiais',
      ]);
  }

  public function test_branding_upload_updates_setting_even_when_settings_cache_was_primed(): void
  {
    Storage::fake('public');

    DB::table('settings')->insert([
      'setting_key' => 'logo_url',
      'setting_value' => '/storage/uploads/branding/logo_antiga.png',
    ]);

    $this->withSession(['admin_id' => 1])
      ->getJson('/api/settings')
      ->assertOk()
      ->assertJsonPath('data.logo_url', '/storage/uploads/branding/logo_antiga.png');

    $response = $this->withSession(['admin_id' => 1])
      ->post('/api/upload', [
        'file' => UploadedFile::fake()->create('logo.png', 16, 'image/png'),
        'folder' => 'branding',
        'setting_key' => 'logo_url',
      ]);

    $response->assertOk()->assertJsonPath('success', true);

    $uploadedUrl = $response->json('url');
    $uploadedPath = $response->json('path');

    $this->assertNotSame('/storage/uploads/branding/logo_antiga.png', $uploadedUrl);
    $this->assertTrue(Storage::disk('public')->exists($uploadedPath));

    $this->withSession(['admin_id' => 1])
      ->getJson('/api/settings')
      ->assertOk()
      ->assertJsonPath('data.logo_url', $uploadedUrl);
  }

  public function test_product_update_preserves_editable_fields_and_removes_replaced_managed_image(): void
  {
    Storage::fake('public');
    Storage::disk('public')->put('uploads/products/old-product.png', 'old-image');
    Storage::disk('public')->put('uploads/products/new-product.png', 'new-image');

    DB::table('products')->insert([
      'id' => 1,
      'name' => 'Lasanha Antiga',
      'description' => 'Descricao antiga',
      'ingredients' => 'Queijo, molho',
      'price' => 39.90,
      'sku' => 'LAS-001',
      'image_url' => '/storage/uploads/products/old-product.png',
      'stock' => 8,
      'active' => 1,
      'created_at' => now(),
      'updated_at' => now(),
    ]);

    $this->withSession(['admin_id' => 1])
      ->putJson('/api/products/1', [
        'name' => 'Lasanha Premium',
        'description' => 'Descricao atualizada',
        'ingredients' => 'Queijo, molho, manjericao',
        'price' => 45.50,
        'sku' => 'LAS-002',
        'image_url' => '/storage/uploads/products/new-product.png',
        'stock' => 3,
        'active' => false,
      ])
      ->assertOk()
      ->assertJsonPath('data.description', 'Descricao atualizada')
      ->assertJsonPath('data.sku', 'LAS-002')
      ->assertJsonPath('data.active', false)
      ->assertJsonPath('data.image_url', '/storage/uploads/products/new-product.png');

    $this->assertFalse(Storage::disk('public')->exists('uploads/products/old-product.png'));
    $this->assertTrue(Storage::disk('public')->exists('uploads/products/new-product.png'));

    $product = DB::table('products')->find(1);
    $this->assertSame('Descricao atualizada', $product->description);
    $this->assertSame('LAS-002', $product->sku);
    $this->assertSame(0, (int) $product->active);
  }

  public function test_product_delete_removes_managed_uploaded_image(): void
  {
    Storage::fake('public');
    Storage::disk('public')->put('uploads/products/delete-me.png', 'image');

    DB::table('products')->insert([
      'id' => 2,
      'name' => 'Produto Removivel',
      'description' => null,
      'ingredients' => null,
      'price' => 19.90,
      'sku' => 'DEL-001',
      'image_url' => '/storage/uploads/products/delete-me.png',
      'stock' => 1,
      'active' => 1,
      'created_at' => now(),
      'updated_at' => now(),
    ]);

    $this->withSession(['admin_id' => 1])
      ->deleteJson('/api/products/2')
      ->assertOk()
      ->assertJsonPath('success', true);

    $this->assertFalse(Storage::disk('public')->exists('uploads/products/delete-me.png'));
    $this->assertNull(DB::table('products')->find(2));
  }
}
