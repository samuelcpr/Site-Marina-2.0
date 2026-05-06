<?php

namespace App\Services;

use App\Repositories\ReportsRepository;

class ReportsService
{
    public function __construct(private readonly ReportsRepository $reportsRepository)
    {
    }

    public function getOverview(array $rawFilters): array
    {
        $filters = $this->normalizeFilters($rawFilters);

        return [
            'filters' => $filters,
            'kpis' => $this->reportsRepository->getKpis($filters),
            'orders_by_status' => $this->reportsRepository->getOrdersByStatus($filters),
            'top_products' => $this->reportsRepository->getTopProducts($filters),
            'payments_breakdown' => $this->reportsRepository->getPaymentsBreakdown($filters),
            'sales_series' => $this->reportsRepository->getSalesSeries($filters),
            'monthly_comparison' => $this->reportsRepository->getMonthlyComparison($filters),
        ];
    }

    public function buildCsv(array $overview): string
    {
        $lines = [
            'tipo,chave,valor,extra',
            sprintf('kpi,total_revenue,%.2f,', $overview['kpis']['total_revenue']),
            sprintf('kpi,total_orders,%d,', $overview['kpis']['total_orders']),
            sprintf('kpi,avg_ticket,%.2f,', $overview['kpis']['avg_ticket']),
            sprintf('kpi,new_customers,%d,', $overview['kpis']['new_customers']),
        ];

        foreach ($overview['orders_by_status'] as $row) {
            $lines[] = sprintf('orders_by_status,%s,%d,', $this->sanitizeCsv($row['status']), $row['total']);
        }

        foreach ($overview['top_products'] as $row) {
            $lines[] = sprintf(
                'top_products,%s,%d,%.2f',
                $this->sanitizeCsv($row['name']),
                $row['qty'],
                $row['total_revenue']
            );
        }

        foreach ($overview['payments_breakdown'] as $row) {
            $lines[] = sprintf(
                'payments,%s,%d,%.2f',
                $this->sanitizeCsv($row['payment_method']),
                $row['total'],
                $row['revenue']
            );
        }

        foreach ($overview['sales_series'] as $row) {
            $lines[] = sprintf(
                'sales_series,%s,%d,%.2f',
                $this->sanitizeCsv($row['period']),
                $row['total_orders'],
                $row['total_revenue']
            );
        }

        return implode("\n", $lines) . "\n";
    }

    private function normalizeFilters(array $rawFilters): array
    {
        $from = trim((string) ($rawFilters['from'] ?? ''));
        $to = trim((string) ($rawFilters['to'] ?? ''));

        if ($from === '') {
            $from = now()->startOfMonth()->toDateString();
        }

        if ($to === '') {
            $to = now()->toDateString();
        }

        return [
            'from' => $from,
            'to' => $to,
            'from_start_day' => $from . ' 00:00:00',
            'to_end_day' => $to . ' 23:59:59',
            'status' => trim((string) ($rawFilters['status'] ?? '')),
            'payment_method' => trim((string) ($rawFilters['payment_method'] ?? '')),
            'category' => trim((string) ($rawFilters['category'] ?? '')),
            'driver' => trim((string) ($rawFilters['driver'] ?? '')),
            'delivery_type' => trim((string) ($rawFilters['delivery_type'] ?? '')),
        ];
    }

    private function sanitizeCsv(string $value): string
    {
        return '"' . str_replace('"', '""', $value) . '"';
    }
}
