<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class PlaceGourmetCatalogSeeder extends Seeder
{
  public function run(): void
  {
    DB::transaction(function (): void {
      $this->seedSettings();
      $categoryIds = $this->seedCategories();
      $this->seedProducts($categoryIds);
    });

    foreach (['admin.settings', 'public.config', 'public.categories', 'public.products', 'public.bootstrap'] as $cacheKey) {
      Cache::forget($cacheKey);
    }
  }

  private function seedSettings(): void
  {
    foreach (
      [
        'store_name' => 'Place Gourmet Massas',
        'logo_url' => 'https://placegourmetmassas.com.br/storage/uploads/branding/logo_1268cfa4-7a43-4cf8-a42b-608eb81b0eec.png',
        'favicon_url' => 'https://placegourmetmassas.com.br/storage/uploads/branding/logo_1268cfa4-7a43-4cf8-a42b-608eb81b0eec.png',
      ] as $key => $value
    ) {
      DB::table('settings')->updateOrInsert(
        ['setting_key' => $key],
        ['setting_value' => $value]
      );
    }
  }

  private function seedCategories(): array
  {
    $categories = [
      ['name' => 'Escondidinho', 'slug' => 'escondidinho', 'sort_order' => 10],
      ['name' => 'Pratos Principais', 'slug' => 'pratos-principais', 'sort_order' => 20],
      ['name' => 'Panquecas', 'slug' => 'panquecas', 'sort_order' => 30],
      ['name' => 'Macarrão no Pote', 'slug' => 'macarrao-no-pote', 'sort_order' => 40],
      ['name' => 'Combos', 'slug' => 'combos', 'sort_order' => 50],
      ['name' => 'Feijoada', 'slug' => 'feijoada', 'sort_order' => 60],
      ['name' => 'Bebidas', 'slug' => 'bebidas', 'sort_order' => 70],
    ];

    foreach ($categories as $category) {
      DB::table('categories')->updateOrInsert(
        ['slug' => $category['slug']],
        [
          'name' => $category['name'],
          'parent_id' => null,
          'active' => 1,
          'sort_order' => $category['sort_order'],
        ]
      );
    }

    return DB::table('categories')->pluck('id', 'slug')->map(fn($id) => (int) $id)->all();
  }

  private function seedProducts(array $categoryIds): void
  {
    $now = now();

    foreach ($this->catalogSnapshot() as $product) {
      DB::table('products')->updateOrInsert(
        ['sku' => $product['sku']],
        [
          'name' => $product['name'],
          'description' => $product['description'],
          'ingredients' => $product['ingredients'],
          'price' => $product['price'],
          'image_url' => $this->uploadUrl($product['image']),
          'category_id' => $categoryIds[$product['category_slug']] ?? null,
          'stock' => $product['stock'],
          'active' => 1,
          'updated_at' => $now,
          'created_at' => DB::raw('COALESCE(created_at, NOW())'),
        ]
      );
    }
  }

  private function uploadUrl(string $filename): string
  {
    return '/uploads/' . rawurlencode($filename);
  }

  private function catalogSnapshot(): array
  {
    return [
      [
        'category_slug' => 'escondidinho',
        'name' => 'Escondidinho de Carne de Sol',
        'description' => 'Escondidinho de carne de sol',
        'ingredients' => null,
        'price' => 96.99,
        'sku' => 'ESCONDIDINHO-CARNE-DE-SOL',
        'image' => 'WhatsApp Image 2026-03-24 at 11.00.01.jpeg',
        'stock' => 100,
      ],
      [
        'category_slug' => 'escondidinho',
        'name' => 'Escondidinho de Carne Moída',
        'description' => 'Escondidinho de carne moída',
        'ingredients' => null,
        'price' => 24.99,
        'sku' => 'ESCONDIDINHO-CARNE-MOIDA',
        'image' => 'WhatsApp Image 2026-03-24 at 11.00.01 (2).jpeg',
        'stock' => 100,
      ],
      [
        'category_slug' => 'escondidinho',
        'name' => 'Escondidinho de Frango',
        'description' => 'Escondidinho de frango',
        'ingredients' => null,
        'price' => 26.99,
        'sku' => 'ESCONDIDINHO-FRANGO',
        'image' => 'WhatsApp Image 2026-03-24 at 11.00.01 (2).jpeg',
        'stock' => 100,
      ],
      [
        'category_slug' => 'pratos-principais',
        'name' => 'Fricassê de Frango 400g',
        'description' => 'Fricassê de frango 400g',
        'ingredients' => null,
        'price' => 26.99,
        'sku' => 'FRICASSE-FRANGO-400G',
        'image' => 'WhatsApp Image 2026-03-24 at 11.00.00.jpeg',
        'stock' => 100,
      ],
      [
        'category_slug' => 'pratos-principais',
        'name' => 'Fricassê de Frango Família',
        'description' => 'Fricassê de frango família',
        'ingredients' => null,
        'price' => 84.99,
        'sku' => 'FRICASSE-FRANGO-FAMILIA',
        'image' => 'WhatsApp Image 2026-03-24 at 11.00.01 (1).jpeg',
        'stock' => 100,
      ],
      [
        'category_slug' => 'pratos-principais',
        'name' => 'Lasanha Bolonhesa',
        'description' => 'Lasanha bolonhesa',
        'ingredients' => null,
        'price' => 26.99,
        'sku' => 'LASANHA-BOLONHESA',
        'image' => 'WhatsApp Image 2026-03-24 at 11.00.00 (2).jpeg',
        'stock' => 100,
      ],
      [
        'category_slug' => 'pratos-principais',
        'name' => 'Lasanha Bolonhesa com Bacon',
        'description' => 'Lasanha bolonhesa com bacon',
        'ingredients' => null,
        'price' => 31.99,
        'sku' => 'LASANHA-BOLONHESA-BACON',
        'image' => 'WhatsApp Image 2026-03-24 at 11.00.00 (1).jpeg',
        'stock' => 100,
      ],
      [
        'category_slug' => 'pratos-principais',
        'name' => 'Lasanha de Carne de Sol',
        'description' => 'Lasanha de carne de sol',
        'ingredients' => null,
        'price' => 107.99,
        'sku' => 'LASANHA-CARNE-DE-SOL',
        'image' => 'WhatsApp Image 2026-03-24 at 11.00.00 (2).jpeg',
        'stock' => 100,
      ],
      [
        'category_slug' => 'pratos-principais',
        'name' => 'Lasanha de Frango',
        'description' => 'Lasanha de frango',
        'ingredients' => null,
        'price' => 24.99,
        'sku' => 'LASANHA-FRANGO',
        'image' => 'WhatsApp Image 2026-03-24 at 11.00.00 (2).jpeg',
        'stock' => 100,
      ],
      [
        'category_slug' => 'pratos-principais',
        'name' => 'Lasanha de Frango com Bacon',
        'description' => 'Lasanha de frango com bacon',
        'ingredients' => null,
        'price' => 29.99,
        'sku' => 'LASANHA-FRANGO-BACON',
        'image' => 'WhatsApp Image 2026-03-24 at 11.00.00 (1).jpeg',
        'stock' => 100,
      ],
      [
        'category_slug' => 'panquecas',
        'name' => 'Panqueca de Carne de Sol (mín. 2)',
        'description' => 'Panqueca de carne de sol, mínimo 2 unidades',
        'ingredients' => null,
        'price' => 11.99,
        'sku' => 'PANQUECA-CARNE-DE-SOL',
        'image' => 'WhatsApp Image 2026-03-24 at 11.00.02.jpeg',
        'stock' => 100,
      ],
      [
        'category_slug' => 'panquecas',
        'name' => 'Panqueca de Carne Moída (mín. 2)',
        'description' => 'Panqueca de carne moída, mínimo 2 unidades',
        'ingredients' => null,
        'price' => 10.99,
        'sku' => 'PANQUECA-CARNE-MOIDA',
        'image' => 'WhatsApp Image 2026-03-24 at 11.00.02 (1).jpeg',
        'stock' => 100,
      ],
      [
        'category_slug' => 'panquecas',
        'name' => 'Panqueca de Frango (mín. 2)',
        'description' => 'Panqueca de frango, mínimo 2 unidades',
        'ingredients' => null,
        'price' => 10.99,
        'sku' => 'PANQUECA-FRANGO',
        'image' => 'WhatsApp Image 2026-03-24 at 11.00.02.jpeg',
        'stock' => 100,
      ],
      [
        'category_slug' => 'panquecas',
        'name' => 'Panqueca Mista (mín. 2)',
        'description' => 'Panqueca mista (queijo e presunto), mínimo 2 unidades',
        'ingredients' => null,
        'price' => 9.99,
        'sku' => 'PANQUECA-MISTA',
        'image' => 'WhatsApp Image 2026-03-24 at 11.00.02 (1).jpeg',
        'stock' => 100,
      ],
      [
        'category_slug' => 'macarrao-no-pote',
        'name' => 'Macarrão no Pote - Bolonhesa com Almôndegas',
        'description' => 'Macarrão no pote bolonhesa com almôndegas',
        'ingredients' => null,
        'price' => 19.90,
        'sku' => 'MACARRAO-POTE-BOLONHESA-ALMONDEGAS',
        'image' => 'img_09e4eba9-2260-4339-b8d3-67d641ab499a.png',
        'stock' => 100,
      ],
      [
        'category_slug' => 'macarrao-no-pote',
        'name' => 'Macarrão no Pote - Carne em Cubos',
        'description' => 'Macarrão no pote com carne em cubos',
        'ingredients' => null,
        'price' => 19.90,
        'sku' => 'MACARRAO-POTE-CARNE-CUBOS',
        'image' => 'img_09e4eba9-2260-4339-b8d3-67d641ab499a.png',
        'stock' => 100,
      ],
      [
        'category_slug' => 'macarrao-no-pote',
        'name' => 'Macarrão no Pote - Frango em Cubos',
        'description' => 'Macarrão no pote com frango em cubos',
        'ingredients' => null,
        'price' => 19.90,
        'sku' => 'MACARRAO-POTE-FRANGO-CUBOS',
        'image' => 'WhatsApp Image 2026-03-24 at 11.00.39.jpeg',
        'stock' => 100,
      ],
      [
        'category_slug' => 'combos',
        'name' => 'Combo Lasanha 1kg + Arroz + Refri 1,5L',
        'description' => 'Lasanha 1kg + arroz + refrigerante 1,5L',
        'ingredients' => null,
        'price' => 71.99,
        'sku' => 'COMBO-LASANHA-1KG-ARROZ-REFRI-15L',
        'image' => 'WhatsApp Image 2026-03-24 at 11.00.00 (1).jpeg',
        'stock' => 100,
      ],
      [
        'category_slug' => 'combos',
        'name' => 'Combo lasanha de frago 1kg + Arroz + Refri 1,5L',
        'description' => 'Lasanha de frango 1kg + arroz + refrigerante 1,5L',
        'ingredients' => null,
        'price' => 69.99,
        'sku' => 'COMBO-LASANHA-FRANGO-1KG-ARROZ-REFRI-15L',
        'image' => 'WhatsApp Image 2026-03-24 at 11.00.00 (2).jpeg',
        'stock' => 100,
      ],
      [
        'category_slug' => 'feijoada',
        'name' => 'Combo Família Feijoada',
        'description' => 'Feijoada + arroz + refri 2L + lasanha 1kg (sábado e domingo)',
        'ingredients' => null,
        'price' => 109.99,
        'sku' => 'COMBO-FAMILIA-FEIJOADA',
        'image' => 'img_3ce9aad5-ea61-4aab-9d2e-ac3aa3456eb2.png',
        'stock' => 100,
      ],
      [
        'category_slug' => 'feijoada',
        'name' => 'Feijoada Grande',
        'description' => 'Feijoada grande (sábado e domingo)',
        'ingredients' => null,
        'price' => 29.99,
        'sku' => 'FEIJOADA-GRANDE',
        'image' => 'img_7dd6d63d-c085-4d7d-aee1-bec09a689fc9.jpeg',
        'stock' => 100,
      ],
      [
        'category_slug' => 'feijoada',
        'name' => 'Feijoada Marmita Completa',
        'description' => 'Feijoada marmita completa (sábado e domingo)',
        'ingredients' => null,
        'price' => 19.99,
        'sku' => 'FEIJOADA-MARMITA-COMPLETA',
        'image' => 'img_7af6ddce-94cc-4e52-a705-524b0ce9c386.png',
        'stock' => 100,
      ],
      [
        'category_slug' => 'feijoada',
        'name' => 'Feijoada Média',
        'description' => 'Feijoada média (sábado e domingo)',
        'ingredients' => null,
        'price' => 23.99,
        'sku' => 'FEIJOADA-MEDIA',
        'image' => 'img_7af6ddce-94cc-4e52-a705-524b0ce9c386.png',
        'stock' => 100,
      ],
      [
        'category_slug' => 'feijoada',
        'name' => 'Feijoada Pequena',
        'description' => 'Feijoada pequena (sábado e domingo)',
        'ingredients' => null,
        'price' => 19.99,
        'sku' => 'FEIJOADA-PEQUENA',
        'image' => 'img_7dd6d63d-c085-4d7d-aee1-bec09a689fc9.jpeg',
        'stock' => 100,
      ],
      [
        'category_slug' => 'bebidas',
        'name' => 'Refrigerante 1,5L',
        'description' => 'Refrigerante 1,5L',
        'ingredients' => null,
        'price' => 11.00,
        'sku' => 'REFRIGERANTE-15L',
        'image' => 'img_34e0d4e2-e35b-4daa-ae47-adc4ecc7ca08.png',
        'stock' => 100,
      ],
      [
        'category_slug' => 'bebidas',
        'name' => 'Refrigerante 2L',
        'description' => 'Refrigerante 2L',
        'ingredients' => null,
        'price' => 13.00,
        'sku' => 'REFRIGERANTE-2L',
        'image' => 'img_34e0d4e2-e35b-4daa-ae47-adc4ecc7ca08.png',
        'stock' => 100,
      ],
      [
        'category_slug' => 'bebidas',
        'name' => 'Refrigerante 600ml',
        'description' => 'Refrigerante 600ml',
        'ingredients' => null,
        'price' => 8.00,
        'sku' => 'REFRIGERANTE-600ML',
        'image' => 'img_34e0d4e2-e35b-4daa-ae47-adc4ecc7ca08.png',
        'stock' => 100,
      ],
      [
        'category_slug' => 'bebidas',
        'name' => 'Refrigerante Lata',
        'description' => 'Refrigerante em lata',
        'ingredients' => null,
        'price' => 5.00,
        'sku' => 'REFRIGERANTE-LATA',
        'image' => 'img_34e0d4e2-e35b-4daa-ae47-adc4ecc7ca08.png',
        'stock' => 100,
      ],
    ];
  }
}
