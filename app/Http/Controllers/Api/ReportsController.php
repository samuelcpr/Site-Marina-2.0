<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\ReportsService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Response;
use Illuminate\Http\Request;

class ReportsController extends Controller
{
    private const ADMIN_OVERVIEW_CACHE_TTL_SECONDS = 60;
    private const ADMIN_PULSE_CACHE_TTL_SECONDS = 30;
    private const ADMIN_DASHBOARD_CACHE_TTL_SECONDS = 30;

    public function __construct(private readonly ReportsService $reportsService) {}

    public function sales(Request $request)
    {
        $overview = $this->reportsService->getOverview($request->query());
        $kpis = $overview['kpis'];

        return response()->json([
            'success' => true,
            'data' => [
                'orders' => $kpis['total_orders'],
                'revenue' => $kpis['total_revenue'],
            ],
        ]);
    }

    public function overview(Request $request)
    {
        $cacheKey = 'admin.reports.overview.' . md5(json_encode($request->query(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $overview = Cache::remember($cacheKey, self::ADMIN_OVERVIEW_CACHE_TTL_SECONDS, function () use ($request) {
            return $this->reportsService->getOverview($request->query());
        });

        return response()->json([
            'success' => true,
            'data' => $overview,
        ]);
    }

    public function pulse(Request $request)
    {
        $cacheKey = 'admin.reports.pulse';
        $data = Cache::remember($cacheKey, self::ADMIN_PULSE_CACHE_TTL_SECONDS, function () {
            $overview = $this->reportsService->getOverview([]);

            $onRoute = (int) DB::table('orders')
                ->where('status', 'saiu_para_entrega')
                ->count();

            $deliveryTotals = DB::table('orders')
                ->selectRaw('COUNT(*) as total')
                ->selectRaw("SUM(CASE WHEN status IN ('entregue', 'finalizado') THEN 1 ELSE 0 END) as concluded")
                ->whereIn('status', ['saiu_para_entrega', 'entregue', 'finalizado'])
                ->first();

            $onlineDrivers = (int) DB::table('drivers')
                ->where('online', 1)
                ->where('active', 1)
                ->count();

            $activeChats = (int) DB::table('messages')
                ->where('created_at', '>=', now()->subMinutes(5))
                ->distinct('customer_id')
                ->count('customer_id');

            $deliveryTotal = (int) ($deliveryTotals->total ?? 0);
            $deliveryConcluded = (int) ($deliveryTotals->concluded ?? 0);

            return [
                'ordersToday' => (int) ($overview['kpis']['total_orders'] ?? 0),
                'onRoute' => $onRoute,
                'onlineDrivers' => $onlineDrivers,
                'activeChats' => $activeChats,
                'concludedRate' => $deliveryTotal > 0
                    ? (int) round(($deliveryConcluded / $deliveryTotal) * 100)
                    : 0,
            ];
        });

        return response()->json([
            'success' => true,
            'data' => $data,
        ]);
    }

    public function dashboard(Request $request)
    {
        $cacheKey = 'admin.reports.dashboard';
        $data = Cache::remember($cacheKey, self::ADMIN_DASHBOARD_CACHE_TTL_SECONDS, function () {
            $overview = $this->reportsService->getOverview([]);

            $recentOrders = DB::table('orders as o')
                ->leftJoin('customers as c', 'c.id', '=', 'o.customer_id')
                ->select('o.id', 'o.order_code', 'o.total', 'c.name as customer_name')
                ->orderByDesc('o.id')
                ->limit(5)
                ->get();

            $lowStockCount = (int) DB::table('products')
                ->where('stock', '<', 5)
                ->count();

            return [
                'total_sales' => (float) ($overview['kpis']['total_revenue'] ?? 0),
                'total_orders' => (int) ($overview['kpis']['total_orders'] ?? 0),
                'low_stock_count' => $lowStockCount,
                'recent_orders' => $recentOrders,
            ];
        });

        return response()->json([
            'success' => true,
            'data' => $data,
        ]);
    }

    public function export(Request $request, string $format)
    {
        $overview = $this->reportsService->getOverview($request->query());
        $normalized = strtolower(trim($format));

        if (in_array($normalized, ['csv', 'excel', 'xlsx'], true)) {
            $content = $this->reportsService->buildCsv($overview);
            $filename = 'relatorio-' . now()->format('Ymd-His') . ($normalized === 'csv' ? '.csv' : '.xls');

            return response($content, Response::HTTP_OK, [
                'Content-Type' => $normalized === 'csv'
                    ? 'text/csv; charset=UTF-8'
                    : 'application/vnd.ms-excel; charset=UTF-8',
                'Content-Disposition' => 'attachment; filename="' . $filename . '"',
            ]);
        }

        if ($normalized === 'pdf') {
            $pdfContent = $this->buildPdf($overview);
            $filename = 'relatorio-' . now()->format('Ymd-His') . '.pdf';

            return response($pdfContent, Response::HTTP_OK, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'attachment; filename="' . $filename . '"',
            ]);
        }

        return response()->json([
            'success' => false,
            'message' => 'Formato inválido. Use csv, excel ou pdf.',
        ], 422);
    }

    private function buildPdf(array $overview): string
    {
        require_once base_path('lib/fpdf.php');

        $pdf = new \FPDF();
        $pdf->AddPage();
        $pdf->SetFont('Arial', 'B', 14);
        $pdf->Cell(0, 10, 'Relatorio de Vendas', 0, 1, 'L');

        $pdf->SetFont('Arial', '', 11);
        $pdf->Cell(0, 8, 'Periodo: ' . $overview['filters']['from'] . ' ate ' . $overview['filters']['to'], 0, 1, 'L');
        $pdf->Ln(2);

        $kpis = $overview['kpis'];
        $pdf->Cell(0, 8, 'Faturamento: R$ ' . number_format((float) $kpis['total_revenue'], 2, ',', '.'), 0, 1, 'L');
        $pdf->Cell(0, 8, 'Pedidos: ' . (int) $kpis['total_orders'], 0, 1, 'L');
        $pdf->Cell(0, 8, 'Ticket medio: R$ ' . number_format((float) $kpis['avg_ticket'], 2, ',', '.'), 0, 1, 'L');
        $pdf->Cell(0, 8, 'Clientes novos: ' . (int) $kpis['new_customers'], 0, 1, 'L');
        $pdf->Ln(4);

        $pdf->SetFont('Arial', 'B', 12);
        $pdf->Cell(0, 8, 'Top produtos', 0, 1, 'L');
        $pdf->SetFont('Arial', '', 10);

        foreach (array_slice($overview['top_products'], 0, 10) as $product) {
            $line = sprintf(
                '%s - %d un - R$ %s',
                $product['name'],
                $product['qty'],
                number_format((float) $product['total_revenue'], 2, ',', '.')
            );
            $pdf->Cell(0, 7, $line, 0, 1, 'L');
        }

        return $pdf->Output('S');
    }
}
