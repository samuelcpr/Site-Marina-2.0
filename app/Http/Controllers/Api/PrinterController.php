<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\ThermalPrinterService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class PrinterController extends Controller
{
    /**
     * Lista impressoras USB disponíveis
     */
    public function listPrinters()
    {
        $printers = ThermalPrinterService::listUsbPrinters();
        
        return response()->json([
            'success' => true,
            'printers' => $printers,
        ]);
    }

    /**
     * Configura impressora para o desktop atual
     */
    public function configurePrinter(Request $request)
    {
        $validated = $request->validate([
            'device_path' => 'required|string',
            'paper_width' => 'nullable|integer|in:58,80',
            'desktop_id' => 'required|string',
        ]);

        $desktopId = $validated['desktop_id'];
        $configKey = "printer.config.{$desktopId}";

        $config = [
            'device_path' => $validated['device_path'],
            'paper_width' => $validated['paper_width'] ?? 58,
            'desktop_id' => $desktopId,
            'configured_at' => now()->toISOString(),
        ];

        Cache::put($configKey, $config, now()->addDays(30));

        return response()->json([
            'success' => true,
            'message' => 'Impressora configurada com sucesso',
            'config' => $config,
        ]);
    }

    /**
     * Obtém configuração da impressora do desktop atual
     */
    public function getPrinterConfig(Request $request)
    {
        $desktopId = $request->get('desktop_id');
        
        if (!$desktopId) {
            return response()->json([
                'success' => false,
                'message' => 'Desktop ID não fornecido',
            ], 400);
        }

        $configKey = "printer.config.{$desktopId}";
        $config = Cache::get($configKey);

        if (!$config) {
            return response()->json([
                'success' => false,
                'message' => 'Nenhuma impressora configurada para este desktop',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'config' => $config,
        ]);
    }

    /**
     * Testa conexão com a impressora
     */
    public function testPrinter(Request $request)
    {
        $validated = $request->validate([
            'device_path' => 'required|string',
            'paper_width' => 'nullable|integer|in:58,80',
        ]);

        $printer = new ThermalPrinterService($validated['device_path']);
        
        if ($validated['paper_width'] ?? null) {
            $printer->setPaperWidth($validated['paper_width']);
        }

        $success = $printer->testConnection();

        if ($success) {
            return response()->json([
                'success' => true,
                'message' => 'Teste de impressão realizado com sucesso',
            ]);
        }

        return response()->json([
            'success' => false,
            'message' => 'Falha ao imprimir teste. Verifique a conexão e permissões.',
        ], 500);
    }

    /**
     * Imprime um pedido específico
     */
    public function printOrder(Request $request, $orderId)
    {
        $order = Order::with(['customer', 'items'])->find($orderId);

        if (!$order) {
            return response()->json([
                'success' => false,
                'message' => 'Pedido não encontrado',
            ], 404);
        }

        $validated = $request->validate([
            'desktop_id' => 'required|string',
        ]);

        $desktopId = $validated['desktop_id'];
        $configKey = "printer.config.{$desktopId}";
        $config = Cache::get($configKey);

        if (!$config) {
            return response()->json([
                'success' => false,
                'message' => 'Nenhuma impressora configurada para este desktop',
            ], 404);
        }

        $printer = new ThermalPrinterService($config['device_path']);
        $printer->setPaperWidth($config['paper_width']);

        $orderData = [
            'id' => $order->id,
            'order_code' => $order->order_code,
            'store_name' => 'GourmetSystem',
            'customer' => $order->customer ? [
                'name' => $order->customer->name,
                'phone' => $order->customer->phone,
            ] : null,
            'address' => $order->address,
            'delivery_type' => $order->delivery_type,
            'payment_method' => $order->payment_method,
            'payment_status' => $order->payment_status,
            'status' => $order->status,
            'total' => (float) $order->total,
            'delivery_fee' => (float) ($order->delivery_fee ?? 0),
            'items' => $order->items->map(function ($item) {
                return [
                    'name' => $item->name,
                    'quantity' => $item->quantity,
                    'price' => (float) $item->price,
                ];
            })->toArray(),
        ];

        $success = $printer->printOrderReceipt($orderData);

        if ($success) {
            // Marca pedido como impresso
            Cache::put("order.{$order->id}.printed", true, now()->addDays(7));

            return response()->json([
                'success' => true,
                'message' => 'Pedido impresso com sucesso',
            ]);
        }

        return response()->json([
            'success' => false,
            'message' => 'Falha ao imprimir pedido. Verifique a impressora.',
        ], 500);
    }

    /**
     * Imprime automaticamente novos pedidos (chamado pelo sistema)
     */
    public function autoPrintNewOrder($orderId)
    {
        $order = Order::with(['customer', 'items'])->find($orderId);

        if (!$order) {
            Log::error("Pedido não encontrado para auto-impressão: {$orderId}");
            return false;
        }

        // Verifica se já foi impresso
        if (Cache::get("order.{$order->id}.printed")) {
            Log::info("Pedido {$orderId} já foi impresso anteriormente");
            return true;
        }

        // Busca todos os desktops configurados
        $allConfigs = [];
        $cacheKeys = Cache::get("printer.desktops", []);

        foreach ($cacheKeys as $desktopId) {
            $configKey = "printer.config.{$desktopId}";
            $config = Cache::get($configKey);
            if ($config) {
                $allConfigs[] = $config;
            }
        }

        if (empty($allConfigs)) {
            Log::info("Nenhuma impressora configurada para auto-impressão");
            return false;
        }

        // Tenta imprimir em todas as impressoras configuradas
        $printedAny = false;
        foreach ($allConfigs as $config) {
            $printer = new ThermalPrinterService($config['device_path']);
            $printer->setPaperWidth($config['paper_width']);

            $orderData = [
                'id' => $order->id,
                'order_code' => $order->order_code,
                'store_name' => 'GourmetSystem',
                'customer' => $order->customer ? [
                    'name' => $order->customer->name,
                    'phone' => $order->customer->phone,
                ] : null,
                'address' => $order->address,
                'delivery_type' => $order->delivery_type,
                'payment_method' => $order->payment_method,
                'payment_status' => $order->payment_status,
                'status' => $order->status,
                'total' => (float) $order->total,
                'delivery_fee' => (float) ($order->delivery_fee ?? 0),
                'items' => $order->items->map(function ($item) {
                    return [
                        'name' => $item->name,
                        'quantity' => $item->quantity,
                        'price' => (float) $item->price,
                    ];
                })->toArray(),
            ];

            if ($printer->printOrderReceipt($orderData)) {
                $printedAny = true;
                Log::info("Pedido {$orderId} impresso no desktop {$config['desktop_id']}");
            }
        }

        if ($printedAny) {
            Cache::put("order.{$order->id}.printed", true, now()->addDays(7));
        }

        return $printedAny;
    }

    /**
     * Registra desktop online
     */
    public function registerDesktop(Request $request)
    {
        $validated = $request->validate([
            'desktop_id' => 'required|string',
        ]);

        $desktopId = $validated['desktop_id'];
        $desktops = Cache::get("printer.desktops", []);

        if (!in_array($desktopId, $desktops)) {
            $desktops[] = $desktopId;
            Cache::put("printer.desktops", $desktops, now()->addDays(30));
        }

        Cache::put("printer.{$desktopId}.last_seen", now()->toISOString(), now()->addMinutes(5));

        return response()->json([
            'success' => true,
            'message' => 'Desktop registrado',
            'desktop_id' => $desktopId,
        ]);
    }

    /**
     * Remove configuração de impressora do desktop
     */
    public function removePrinterConfig(Request $request)
    {
        $validated = $request->validate([
            'desktop_id' => 'required|string',
        ]);

        $desktopId = $validated['desktop_id'];
        $configKey = "printer.config.{$desktopId}";
        
        Cache::forget($configKey);

        return response()->json([
            'success' => true,
            'message' => 'Configuração removida',
        ]);
    }
}
