<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\ThermalPrinterService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

class PublicController extends Controller
{
    private const DEFAULT_HOME_ADDONS = [
        ['name' => 'Arroz pequeno', 'price_delta' => 13.00],
        ['name' => 'Arroz grande', 'price_delta' => 15.00],
        ['name' => 'Feijão 350g', 'price_delta' => 12.90],
    ];

    private const PUBLIC_CACHE_TTL_SECONDS = 3600;
    private const PUBLIC_CONFIG_CACHE_KEY = 'public.config';
    private const PUBLIC_CATEGORIES_CACHE_KEY = 'public.categories';
    private const PUBLIC_PRODUCTS_CACHE_KEY = 'public.products.v3';
    private const PUBLIC_BOOTSTRAP_CACHE_KEY = 'public.bootstrap.v3';
    private const PUBLIC_MENU_IMAGES_CACHE_KEY = 'public.menu.images';

    private function customerSessionId(Request $request): ?int
    {
        try {
            if (!$request->hasSession()) {
                return null;
            }

            $customerId = $request->session()->get('customer_id');

            return $customerId ? (int) $customerId : null;
        } catch (Throwable $e) {
            return null;
        }
    }

    private function rememberCustomerSession(Request $request, int $customerId): void
    {
        try {
            if ($request->hasSession()) {
                $request->session()->put('customer_id', $customerId);
            }
        } catch (Throwable $e) {
            // Ignore session write failures.
        }
    }

    private function forgetCustomerSession(Request $request): void
    {
        try {
            if ($request->hasSession()) {
                $request->session()->forget('customer_id');
            }
        } catch (Throwable $e) {
            // Ignore session write failures.
        }
    }

    private function customerRecordBySession(Request $request, array $columns = ['id', 'name', 'email', 'phone', 'loyalty_points']): ?object
    {
        $customerId = $this->customerSessionId($request);

        if (!$customerId) {
            return null;
        }

        return DB::table('customers')
            ->select($columns)
            ->where('id', $customerId)
            ->first();
    }

    private function menuImageUrls(): array
    {
        return Cache::remember(self::PUBLIC_MENU_IMAGES_CACHE_KEY, self::PUBLIC_CACHE_TTL_SECONDS, function (): array {
            $directory = base_path('uploads');

            if (!is_dir($directory)) {
                return [];
            }

            $files = [];

            foreach (scandir($directory) ?: [] as $file) {
                if ($file === '.' || $file === '..') {
                    continue;
                }

                $path = $directory . DIRECTORY_SEPARATOR . $file;
                if (!is_file($path)) {
                    continue;
                }

                if (str_starts_with($file, 'screencapture-')) {
                    continue;
                }

                $extension = strtolower(pathinfo($file, PATHINFO_EXTENSION));
                if (!in_array($extension, ['jpg', 'jpeg', 'png', 'webp', 'gif'], true)) {
                    continue;
                }

                $imageInfo = @getimagesize($path);
                if (!$imageInfo) {
                    continue;
                }

                [$width, $height] = $imageInfo;
                if ($width < 200 || $height < 200) {
                    continue;
                }

                $files[] = $this->publicUploadsUrl($file);
            }

            natsort($files);

            return array_values($files);
        });
    }

    private function publicUploadsUrl(string $path): string
    {
        $segments = array_filter(explode('/', str_replace('\\', '/', ltrim($path, '/'))));

        return '/uploads/' . implode('/', array_map(static fn(string $segment): string => rawurlencode($segment), $segments));
    }

    private function menuImageBuckets(): array
    {
        $images = $this->menuImageUrls();

        return [
            'lasanha' => array_slice($images, 0, 2),
            'fricasse' => array_slice($images, 2, 2),
            'escondidinho' => array_slice($images, 4, 2),
            'panqueca' => array_slice($images, 6, 2),
            'macarrao' => array_slice($images, 8, 2),
            'combo' => array_slice($images, 10, 1),
            'feijoada' => array_slice($images, 11, 2),
            'bebida' => array_slice($images, 13, 1),
            'default' => $images,
        ];
    }

    private function detectMenuImageGroup(array $product): string
    {
        $text = Str::of(trim((string) ($product['name'] ?? '') . ' ' . (string) ($product['category_name'] ?? '')))
            ->ascii()
            ->lower()
            ->toString();

        if (str_contains($text, 'lasanha')) {
            return 'lasanha';
        }

        if (str_contains($text, 'fricasse')) {
            return 'fricasse';
        }

        if (str_contains($text, 'escondidinho')) {
            return 'escondidinho';
        }

        if (str_contains($text, 'panqueca')) {
            return 'panqueca';
        }

        if (str_contains($text, 'macarrao')) {
            return 'macarrao';
        }

        if (str_contains($text, 'combo')) {
            return 'combo';
        }

        if (str_contains($text, 'feijoada')) {
            return 'feijoada';
        }

        if (str_contains($text, 'refrigerante') || str_contains($text, 'bebida') || str_contains($text, 'coca')) {
            return 'bebida';
        }

        return 'default';
    }

    private function resolveProductImageUrl(array $product): string
    {
        $existing = $this->normalizeCatalogImageUrl((string) ($product['image_url'] ?? ''));
        if ($existing === '' || $this->isBrandingAssetUrl($existing)) {
            return '';
        }

        return $existing;
    }

    private function isBrandingAssetUrl(string $value): bool
    {
        $path = strtolower((string) (parse_url($value, PHP_URL_PATH) ?: $value));

        return str_contains($path, '/uploads/branding/')
            || str_contains($path, '/storage/uploads/branding/');
    }

    private function normalizeCatalogImageUrl(string $value): string
    {
        $value = trim($value);
        if ($value === '') {
            return '';
        }

        if (preg_match('/^https?:\/\//i', $value) || str_starts_with($value, 'data:')) {
            return $value;
        }

        $path = (string) (parse_url($value, PHP_URL_PATH) ?: $value);
        $path = '/' . ltrim($path, '/');

        if (str_starts_with($path, '/storage/uploads/')) {
            return $path;
        }

        if (str_starts_with($path, '/uploads/')) {
            // Legacy assets may be referenced as /uploads/* while files are under public/storage/uploads/*.
            $publicRelative = ltrim($path, '/');
            if (is_file(public_path($publicRelative))) {
                return $path;
            }

            $storageRelative = 'uploads/' . ltrim(substr($path, strlen('/uploads/')), '/');
            if (is_file(public_path('storage/' . $storageRelative))) {
                return '/storage/' . $storageRelative;
            }

            return $path;
        }

        return $value;
    }

    private function decorateProductsWithImages(iterable $items): array
    {
        return collect($items)->map(function ($item) {
            $product = (array) $item;
            $product['image_url'] = $this->resolveProductImageUrl($product);

            return (object) $product;
        })->all();
    }

    private function attachProductVariations(iterable $items): array
    {
        $products = collect($items)->map(fn($item) => (array) $item)->values();

        if ($products->isEmpty()) {
            return [];
        }

        // Em alguns ambientes de teste/deploy antigo a tabela pivô pode não existir.
        // Nesses casos o catálogo continua funcional sem variações vinculadas.
        if (!Schema::hasTable('product_variations') || !Schema::hasTable('variations')) {
            return $products->map(function (array $product) {
                $product['variations'] = [];

                return (object) $product;
            })->all();
        }

        $productIds = $products->pluck('id')->map(fn($id) => (int) $id)->all();

        $variationRows = DB::table('product_variations as pv')
            ->join('variations as v', 'v.id', '=', 'pv.variation_id')
            ->whereIn('pv.product_id', $productIds)
            ->where('v.active', 1)
            ->select('pv.product_id', 'v.id', 'v.name', 'v.type', 'v.price_delta')
            ->orderBy('v.type')
            ->orderBy('v.name')
            ->get();

        $variationsByProduct = [];
        foreach ($variationRows as $row) {
            $productId = (int) $row->product_id;
            if (!isset($variationsByProduct[$productId])) {
                $variationsByProduct[$productId] = [];
            }

            $variationsByProduct[$productId][] = [
                'id' => (int) $row->id,
                'name' => (string) $row->name,
                'type' => (string) $row->type,
                'price_delta' => (float) $row->price_delta,
            ];
        }

        return $products->map(function (array $product) use ($variationsByProduct) {
            $id = (int) ($product['id'] ?? 0);
            $product['variations'] = $variationsByProduct[$id] ?? [];

            return (object) $product;
        })->all();
    }

    private function activeQuickAddons()
    {
        if (!Schema::hasTable('variations')) {
            return [];
        }

        $this->ensureDefaultHomeAddons();

        return DB::table('variations')
            ->select('id', 'name', 'price_delta')
            ->whereRaw('LOWER(TRIM(COALESCE(type, ""))) = ?', ['adicional'])
            ->where('active', 1)
            ->orderBy('name')
            ->get()
            ->map(static function ($row) {
                return [
                    'id' => (int) $row->id,
                    'name' => (string) $row->name,
                    'price' => (float) $row->price_delta,
                ];
            })
            ->values()
            ->all();
    }

    private function ensureDefaultHomeAddons(): void
    {
        if (!Schema::hasTable('variations')) {
            return;
        }

        foreach (self::DEFAULT_HOME_ADDONS as $addon) {
            $name = trim((string) ($addon['name'] ?? ''));
            if ($name === '') {
                continue;
            }

            $exists = DB::table('variations')
                ->whereRaw('LOWER(TRIM(COALESCE(type, ""))) = ?', ['adicional'])
                ->whereRaw('LOWER(name) = ?', [mb_strtolower($name, 'UTF-8')])
                ->exists();

            if ($exists) {
                continue;
            }

            DB::table('variations')->insert([
                'name' => $name,
                'type' => 'adicional',
                'price_delta' => (float) ($addon['price_delta'] ?? 0),
                'active' => 1,
            ]);
        }
    }

    public function config()
    {
        $data = Cache::remember(self::PUBLIC_CONFIG_CACHE_KEY, self::PUBLIC_CACHE_TTL_SECONDS, function () {
            $rows = DB::table('settings')
                ->select('setting_key', 'setting_value')
                ->get();

            $data = [];
            foreach ($rows as $row) {
                $data[$row->setting_key] = $row->setting_value;
            }

            return $data;
        });

        return response()->json(['success' => true, 'data' => $data]);
    }

    public function categories()
    {
        $items = Cache::remember(self::PUBLIC_CATEGORIES_CACHE_KEY, self::PUBLIC_CACHE_TTL_SECONDS, function () {
            return DB::table('categories')
                ->select('id', 'name', 'slug', 'parent_id')
                ->where('active', 1)
                ->orderByRaw('parent_id IS NOT NULL')
                ->orderBy('sort_order')
                ->orderBy('name')
                ->get();
        });

        return response()->json(['success' => true, 'items' => $items]);
    }

    public function products()
    {
        $items = Cache::remember(self::PUBLIC_PRODUCTS_CACHE_KEY, self::PUBLIC_CACHE_TTL_SECONDS, function () {
            $items = DB::table('products as p')
                ->leftJoin('categories as c', 'c.id', '=', 'p.category_id')
                ->where('p.active', 1)
                ->select(
                    'p.id',
                    'p.name',
                    'p.description',
                    'p.ingredients',
                    'p.price',
                    'p.image_url',
                    'p.category_id',
                    'p.stock',
                    'c.name as category_name'
                )
                ->orderBy('p.category_id')
                ->orderBy('p.name')
                ->get();

            $items = $this->decorateProductsWithImages($items);

            return $this->attachProductVariations($items);
        });

        return response()->json(['success' => true, 'items' => $items]);
    }

    public function bootstrap()
    {
        $payload = Cache::remember(self::PUBLIC_BOOTSTRAP_CACHE_KEY, self::PUBLIC_CACHE_TTL_SECONDS, function () {
            $configRows = DB::table('settings')
                ->select('setting_key', 'setting_value')
                ->get();

            $config = [];
            foreach ($configRows as $row) {
                $config[$row->setting_key] = $row->setting_value;
            }

            $categories = DB::table('categories')
                ->select('id', 'name', 'slug', 'parent_id')
                ->where('active', 1)
                ->orderByRaw('parent_id IS NOT NULL')
                ->orderBy('sort_order')
                ->orderBy('name')
                ->get();

            $products = DB::table('products as p')
                ->leftJoin('categories as c', 'c.id', '=', 'p.category_id')
                ->where('p.active', 1)
                ->select(
                    'p.id',
                    'p.name',
                    'p.description',
                    'p.ingredients',
                    'p.price',
                    'p.image_url',
                    'p.category_id',
                    'p.stock',
                    'c.name as category_name'
                )
                ->orderBy('p.category_id')
                ->orderBy('p.name')
                ->get();

            $products = $this->decorateProductsWithImages($products);
            $products = $this->attachProductVariations($products);
            $addons = $this->activeQuickAddons();

            return [
                'config' => $config,
                'categories' => $categories,
                'products' => $products,
                'addons' => $addons,
            ];
        });

        return response()->json([
            'success' => true,
            'data' => $payload,
        ]);
    }

    public function addons()
    {
        return response()->json([
            'success' => true,
            'items' => $this->activeQuickAddons(),
        ]);
    }

    public function registerCustomer(Request $request)
    {
        $email = trim((string)$request->input('email', ''));
        $phone = trim((string)$request->input('phone', ''));
        $password = (string)$request->input('password', '');
        $name = (string)$request->input('name', 'Cliente');
        $consent = (int)$request->input('consent_lgpd', 0);
        $marketing = (int)$request->input('marketing_opt_in', 0);

        if ($phone === '' || $password === '' || !$consent) {
            return response()->json(['success' => false, 'message' => 'Dados invalidos ou consentimento ausente.'], 400);
        }

        $exists = DB::table('customers')->where('phone', $phone)->exists();
        if ($exists) {
            return response()->json(['success' => false, 'message' => 'Telefone ja cadastrado.'], 400);
        }

        $hash = password_hash($password, PASSWORD_BCRYPT);
        $id = DB::table('customers')->insertGetId([
            'name' => $name,
            'email' => $email,
            'phone' => $phone,
            'password_hash' => $hash,
            'consent_lgpd' => $consent,
            'marketing_opt_in' => $marketing,
        ]);

        $this->rememberCustomerSession($request, (int) $id);

        return response()->json(['success' => true]);
    }

    public function loginCustomer(Request $request)
    {
        $phone = trim((string)$request->input('phone', ''));
        $email = trim((string)$request->input('email', ''));
        $password = (string)$request->input('password', '');

        $query = DB::table('customers')->select('id', 'password_hash');
        if ($phone !== '') {
            $query->where('phone', $phone);
        } else {
            $query->where('email', $email);
        }
        $user = $query->first();
        if (!$user || !password_verify($password, (string)$user->password_hash)) {
            return response()->json(['success' => false, 'message' => 'Credenciais invalidas.'], 401);
        }

        $this->rememberCustomerSession($request, (int) $user->id);

        return response()->json(['success' => true]);
    }

    public function customerMe(Request $request)
    {
        $user = $this->customerRecordBySession($request);

        if (!$user) {
            return response()->json(['authenticated' => false]);
        }

        return response()->json(['authenticated' => true, 'user' => $user]);
    }

    public function customerLogout(Request $request)
    {
        $this->forgetCustomerSession($request);

        return response()->json(['success' => true]);
    }

    public function createOrder(Request $request)
    {
        $customer = (array)$request->input('customer', []);
        $items = (array)$request->input('items', []);
        $deliveryFee = (float)$request->input('delivery_fee', 0);
        $address = (string)$request->input('address', '');
        $email = (string)($customer['email'] ?? '');
        $phone = (string)($customer['phone'] ?? '');
        $consent = (int)($customer['consent_lgpd'] ?? 0);
        $marketing = (int)($customer['marketing_opt_in'] ?? 0);

        if (count($items) === 0) {
            return response()->json(['success' => false, 'message' => 'Carrinho vazio.'], 400);
        }

        $orderId = null;
        $orderCode = null;
        $total = 0;
        $paymentMethod = (string)$request->input('payment_method', '');
        $paymentStatus = in_array($paymentMethod, ['pix', 'cartao', 'mercadopago'], true)
            ? 'pending'
            : 'paid';

        DB::beginTransaction();
        try {
            $customerId = $this->customerSessionId($request);
            if (!$customerId && $email !== '') {
                $row = DB::table('customers')->select('id')->where('email', $email)->first();
                if ($row) {
                    $customerId = (int)$row->id;
                }
            }

            if ($customerId === null) {
                $customerId = DB::table('customers')->insertGetId([
                    'name' => (string)($customer['name'] ?? 'Cliente'),
                    'email' => $email,
                    'phone' => $phone,
                    'consent_lgpd' => $consent,
                    'marketing_opt_in' => $marketing,
                ]);
                $this->rememberCustomerSession($request, (int) $customerId);
            } else {
                DB::table('customers')->where('id', $customerId)->update([
                    'name' => (string)($customer['name'] ?? 'Cliente'),
                    'phone' => $phone,
                    'consent_lgpd' => $consent,
                    'marketing_opt_in' => $marketing,
                ]);
            }

            foreach ($items as $item) {
                $total += (float)($item['price'] ?? 0) * (int)($item['quantity'] ?? 0);
            }
            $total += $deliveryFee;

            $orderId = DB::table('orders')->insertGetId([
                'customer_id' => $customerId,
                'total' => $total,
                'delivery_fee' => $deliveryFee,
                'status' => $paymentStatus === 'paid' ? 'pago' : 'novo',
                'payment_method' => $paymentMethod,
                'payment_status' => $paymentStatus,
                'shipping_method' => (string)$request->input('shipping_method', ''),
                'delivery_type' => (string)$request->input('delivery_type', ''),
                'driver_name' => (string)$request->input('driver_name', ''),
                'address' => $address,
            ]);

            $orderCode = str_pad((string)$orderId, 6, '0', STR_PAD_LEFT);
            DB::table('orders')->where('id', $orderId)->update([
                'order_code' => $orderCode,
            ]);

            $queuePosition = DB::table('orders')
                ->whereIn('status', ['novo', 'em_preparo', 'saiu_para_entrega'])
                ->where('created_at', '<=', DB::raw('(SELECT created_at FROM orders WHERE id = ' . (int)$orderId . ')'))
                ->count();

            $summaryItems = [];

            foreach ($items as $item) {
                $productId = (int)($item['product_id'] ?? 0);
                $quantity = (int)($item['quantity'] ?? 1);

                DB::table('order_items')->insert([
                    'order_id' => $orderId,
                    'product_id' => $productId,
                    'name' => (string)($item['name'] ?? ''),
                    'quantity' => $quantity,
                    'price' => (float)($item['price'] ?? 0),
                ]);

                $summaryItems[] = [
                    'name' => (string)($item['name'] ?? ''),
                    'quantity' => $quantity,
                    'price' => (float)($item['price'] ?? 0),
                ];

                if ($productId > 0 && $quantity > 0) {
                    DB::table('products')->where('id', $productId)->update([
                        'stock' => DB::raw('GREATEST(stock - ' . $quantity . ', 0)'),
                    ]);

                    DB::table('stock_movements')->insert([
                        'product_id' => $productId,
                        'delta' => -$quantity,
                        'reason' => 'Pedido #' . $orderId,
                    ]);
                }
            }

            $summaryMessage = $this->buildOrderSummaryMessage([
                'order_code' => $orderCode,
                'customer_name' => (string)($customer['name'] ?? 'Cliente'),
                'status' => (string)($paymentStatus === 'paid' ? 'pago' : 'novo'),
                'queue_position' => (int)$queuePosition,
                'eta_minutes' => null,
                'shipping_method' => (string)$request->input('shipping_method', ''),
                'address' => $address,
                'delivery_fee' => $deliveryFee,
                'items' => $summaryItems,
                'total' => $total,
            ]);

            DB::table('messages')->insert([
                'customer_id' => $customerId,
                'order_id' => $orderId,
                'sender' => 'system',
                'body' => $summaryMessage,
            ]);

            DB::commit();

            // Auto-imprimir pedido nas impressoras configuradas
            try {
                $printerController = new PrinterController();
                $printerController->autoPrintNewOrder($orderId);
            } catch (Throwable $printError) {
                // Não falhar o pedido se a impressão falhar
                \Log::error('Erro ao auto-imprimir pedido: ' . $printError->getMessage());
            }
        } catch (Throwable $e) {
            DB::rollBack();
            return response()->json(['success' => false, 'message' => 'Erro ao criar pedido.'], 500);
        }

        // Invalida cache de listagem administrativa de pedidos para refletir novos pedidos em tempo real.
        Cache::increment('admin.orders.cache.version');

        try {
            $settings = DB::table('settings')->get();
            $cfg = [];
            foreach ($settings as $row) {
                $cfg[$row->setting_key] = $row->setting_value;
            }
            $token = $cfg['whatsapp_token'] ?? '';
            $phoneId = $cfg['whatsapp_phone_id'] ?? '';

            if ($token !== '' && $phoneId !== '' && $phone !== '') {
                $text = 'Pedido #' . $orderId . ' recebido. Total: R$ ' . number_format($total, 2, ',', '.') . '. Status: novo.';
                Http::timeout(5)->withToken($token)->post(
                    "https://graph.facebook.com/v17.0/{$phoneId}/messages",
                    [
                        'messaging_product' => 'whatsapp',
                        'to' => $phone,
                        'type' => 'text',
                        'text' => ['body' => $text],
                    ]
                );
            }
        } catch (Throwable $e) {
            // Ignore WhatsApp failures.
        }

        return response()->json([
            'success' => true,
            'order_id' => $orderId,
            'order_code' => $orderCode ?? str_pad((string)$orderId, 6, '0', STR_PAD_LEFT),
        ]);
    }

    private function buildOrderSummaryMessage(array $payload): string
    {
        $orderCode = (string)($payload['order_code'] ?? '-');
        $customerName = trim((string)($payload['customer_name'] ?? 'Cliente'));
        $status = $this->formatOrderStatusForChat((string)($payload['status'] ?? 'novo'));
        $queuePosition = max(1, (int)($payload['queue_position'] ?? 1));
        $etaMinutes = $payload['eta_minutes'] ?? null;
        $shippingLabel = $this->formatShippingMethodForChat((string)($payload['shipping_method'] ?? ''));
        $address = trim((string)($payload['address'] ?? ''));
        $deliveryFee = (float)($payload['delivery_fee'] ?? 0);
        $items = is_array($payload['items'] ?? null) ? $payload['items'] : [];
        $total = (float)($payload['total'] ?? 0);

        $etaText = is_numeric($etaMinutes) && (int)$etaMinutes > 0
            ? (int)$etaMinutes . ' min'
            : '-';

        $itemLines = [];
        foreach ($items as $item) {
            $name = trim((string)($item['name'] ?? 'Item'));
            $quantity = max(1, (int)($item['quantity'] ?? 1));
            $price = (float)($item['price'] ?? 0);
            $itemLines[] = $quantity . 'x ' . $name . ' (R$ ' . number_format($price, 2, '.', '') . ')';
        }

        if ($itemLines === []) {
            $itemLines[] = '-';
        }

        $lines = [
            'Pedido ' . $orderCode,
            'Cliente: ' . ($customerName !== '' ? $customerName : 'Cliente'),
            '',
            'Status: ' . $status,
            'Posicao na fila: ' . $queuePosition . 'o na fila',
            'Previsao de chegada: ' . $etaText,
            '',
            'Dados da compra',
            'Opcao: ' . $shippingLabel,
            '',
            'Endereco: ' . ($address !== '' ? $address : '-'),
            '',
            'Taxa do entregador: R$ ' . number_format($deliveryFee, 2, '.', ''),
            '',
            'Itens:',
            ...$itemLines,
            '',
            'Total: R$ ' . number_format($total, 2, '.', ''),
        ];

        return implode("\n", $lines);
    }

    private function formatShippingMethodForChat(string $shippingMethod): string
    {
        $normalized = strtolower(trim($shippingMethod));

        if ($normalized === 'pickup' || $normalized === 'retirada') {
            return 'Retirar na loja';
        }

        if ($normalized === 'combine' || $normalized === 'frete_a_combinar') {
            return 'Frete a combinar';
        }

        if ($normalized === 'delivery' || $normalized === 'entrega') {
            return 'Entrega';
        }

        return $normalized !== '' ? $shippingMethod : 'Frete a combinar';
    }

    private function formatOrderStatusForChat(string $status): string
    {
        $normalized = strtolower(trim($status));

        return match ($normalized) {
            'novo', 'em_preparo' => 'Em preparo',
            'saiu_para_entrega' => 'Saiu para entrega',
            'concluido', 'entregue' => 'Entregue',
            'cancelado' => 'Cancelado',
            'pago' => 'Pago',
            default => ucfirst($normalized !== '' ? $normalized : 'novo'),
        };
    }

    public function showOrder(string $orderId)
    {
        $code = (string)$orderId;
        $order = DB::table('orders as o')
            ->leftJoin('customers as c', 'c.id', '=', 'o.customer_id')
            ->select(
                'o.id',
                'o.order_code',
                'o.status',
                'o.eta_minutes',
                'o.eta_updated_at',
                'o.created_at',
                'o.total',
                'o.delivery_fee',
                'o.shipping_method',
                'o.address',
                'c.name as customer_name'
            )
            ->where('o.order_code', $code)
            ->first();

        if (!$order && is_numeric($code)) {
            $order = DB::table('orders as o')
                ->leftJoin('customers as c', 'c.id', '=', 'o.customer_id')
                ->select(
                    'o.id',
                    'o.order_code',
                    'o.status',
                    'o.eta_minutes',
                    'o.eta_updated_at',
                    'o.created_at',
                    'o.total',
                    'o.delivery_fee',
                    'o.shipping_method',
                    'o.address',
                    'c.name as customer_name'
                )
                ->where('o.id', (int)$code)
                ->first();
        }

        if (!$order) {
            return response()->json(['success' => false, 'message' => 'Pedido nao encontrado.'], 404);
        }

        $queuePosition = null;
        $activeStatuses = ['novo', 'em_preparo', 'saiu_para_entrega'];
        if (in_array($order->status, $activeStatuses, true)) {
            $queuePosition = DB::table('orders')
                ->whereIn('status', $activeStatuses)
                ->where('created_at', '<=', $order->created_at)
                ->count();
        }

        $data = (array)$order;
        $data['order_code'] = $order->order_code ?: str_pad((string)$order->id, 6, '0', STR_PAD_LEFT);
        $data['queue_position'] = $queuePosition;
        $data['items'] = DB::table('order_items')
            ->select('name', 'quantity', 'price')
            ->where('order_id', $order->id)
            ->get();

        return response()->json(['success' => true, 'data' => $data]);
    }

    public function customerMessages(Request $request)
    {
        try {
            $customerId = $request->hasSession() ? (int)$request->session()->get('customer_id') : 0;
            if (!$customerId) {
                return response()->json(['success' => false, 'message' => 'Cliente nao autenticado.'], 401);
            }
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => 'Cliente nao autenticado.'], 401);
        }

        $orderId = $request->query('order_id');

        $query = DB::table('messages')
            ->select('id', 'order_id', 'sender', 'body', 'created_at')
            ->where('customer_id', $customerId)
            ->orderByDesc('id')
            ->limit(100);

        if ($orderId) {
            $query->where('order_id', (int)$orderId);
        }

        return response()->json(['success' => true, 'items' => $query->get()]);
    }

    public function customerMessagesSend(Request $request)
    {
        try {
            $customerId = $request->hasSession() ? (int)$request->session()->get('customer_id') : 0;
            if (!$customerId) {
                return response()->json(['success' => false, 'message' => 'Cliente nao autenticado.'], 401);
            }
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => 'Cliente nao autenticado.'], 401);
        }

        $orderId = (int)$request->input('order_id', 0) ?: null;
        $text = trim((string)$request->input('body', ''));

        if ($text === '') {
            return response()->json(['success' => false, 'message' => 'Mensagem vazia.'], 400);
        }

        DB::table('messages')->insert([
            'customer_id' => $customerId,
            'order_id' => $orderId,
            'sender' => 'customer',
            'body' => $text,
        ]);

        return response()->json(['success' => true]);
    }
}
