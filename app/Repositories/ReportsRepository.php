<?php

namespace App\Repositories;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ReportsRepository
{
    public function getKpis(array $filters): array
    {
        $query = DB::table('orders as o')
            ->leftJoin('customers as c', 'c.id', '=', 'o.customer_id')
            ->selectRaw('COALESCE(SUM(o.total), 0) as total_revenue')
            ->selectRaw('COUNT(o.id) as total_orders')
            ->selectRaw('COALESCE(AVG(o.total), 0) as avg_ticket')
            ->selectRaw('COUNT(DISTINCT CASE WHEN c.created_at BETWEEN ? AND ? THEN c.id END) as new_customers', [
                $filters['from_start_day'],
                $filters['to_end_day'],
            ]);

        $this->applyOrderFilters($query, $filters);

        $row = (array) $query->first();

        return [
            'total_revenue' => (float) ($row['total_revenue'] ?? 0),
            'total_orders' => (int) ($row['total_orders'] ?? 0),
            'avg_ticket' => (float) ($row['avg_ticket'] ?? 0),
            'new_customers' => (int) ($row['new_customers'] ?? 0),
        ];
    }

    public function getOrdersByStatus(array $filters): array
    {
        $query = DB::table('orders as o')
            ->select('o.status')
            ->selectRaw('COUNT(*) as total');

        $this->applyOrderFilters($query, $filters);

        return $query
            ->groupBy('o.status')
            ->orderByDesc('total')
            ->get()
            ->map(fn($row) => [
                'status' => (string) $row->status,
                'total' => (int) $row->total,
            ])
            ->all();
    }

    public function getTopProducts(array $filters): array
    {
        $query = DB::table('order_items as oi')
            ->join('orders as o', 'o.id', '=', 'oi.order_id')
            ->leftJoin('products as p', 'p.id', '=', 'oi.product_id')
            ->selectRaw('COALESCE(p.name, oi.name) as name')
            ->selectRaw('SUM(oi.quantity) as qty')
            ->selectRaw('SUM(oi.quantity * oi.price) as total_revenue');

        $this->applyOrderFilters($query, $filters);

        if (!empty($filters['category']) && Schema::hasColumn('products', 'category_id')) {
            $query->where('p.category_id', (int) $filters['category']);
        }

        return $query
            ->groupByRaw('COALESCE(p.name, oi.name)')
            ->orderByDesc('qty')
            ->limit(8)
            ->get()
            ->map(fn($row) => [
                'name' => (string) $row->name,
                'qty' => (int) $row->qty,
                'total_revenue' => (float) $row->total_revenue,
            ])
            ->all();
    }

    public function getPaymentsBreakdown(array $filters): array
    {
        $query = DB::table('orders as o')
            ->selectRaw("COALESCE(NULLIF(TRIM(o.payment_method), ''), 'nao_informado') as payment_method")
            ->selectRaw('COUNT(*) as total')
            ->selectRaw('COALESCE(SUM(o.total), 0) as revenue');

        $this->applyOrderFilters($query, $filters);

        return $query
            ->groupBy('payment_method')
            ->orderByDesc('total')
            ->get()
            ->map(fn($row) => [
                'payment_method' => (string) $row->payment_method,
                'total' => (int) $row->total,
                'revenue' => (float) $row->revenue,
            ])
            ->all();
    }

    public function getSalesSeries(array $filters): array
    {
        $query = DB::table('orders as o')
            ->selectRaw('DATE(o.created_at) as period')
            ->selectRaw('COUNT(*) as total_orders')
            ->selectRaw('COALESCE(SUM(o.total), 0) as total_revenue');

        $this->applyOrderFilters($query, $filters);

        return $query
            ->groupBy('period')
            ->orderBy('period')
            ->get()
            ->map(fn($row) => [
                'period' => (string) $row->period,
                'total_orders' => (int) $row->total_orders,
                'total_revenue' => (float) $row->total_revenue,
            ])
            ->all();
    }

    public function getMonthlyComparison(array $filters): array
    {
        $query = DB::table('orders as o')
            ->selectRaw($this->monthExpression() . ' as month')
            ->selectRaw('COUNT(*) as total_orders')
            ->selectRaw('COALESCE(SUM(o.total), 0) as total_revenue');

        $this->applyOrderFilters($query, $filters);

        return $query
            ->groupBy('month')
            ->orderBy('month')
            ->limit(12)
            ->get()
            ->map(fn($row) => [
                'month' => (string) $row->month,
                'total_orders' => (int) $row->total_orders,
                'total_revenue' => (float) $row->total_revenue,
            ])
            ->all();
    }

    private function applyOrderFilters($query, array $filters): void
    {
        $query->whereIn('o.status', ['pago', 'em_preparo', 'saiu_para_entrega', 'entregue', 'finalizado']);

        if (!empty($filters['from'])) {
            $query->where('o.created_at', '>=', $filters['from_start_day']);
        }

        if (!empty($filters['to'])) {
            $query->where('o.created_at', '<=', $filters['to_end_day']);
        }

        if (!empty($filters['status'])) {
            $query->where('o.status', $filters['status']);
        }

        if (!empty($filters['payment_method'])) {
            $query->where('o.payment_method', $filters['payment_method']);
        }

        if (!empty($filters['delivery_type']) && Schema::hasColumn('orders', 'delivery_type')) {
            $query->where('o.delivery_type', $filters['delivery_type']);
        }

        if (!empty($filters['driver']) && Schema::hasColumn('orders', 'driver_name')) {
            $query->where('o.driver_name', $filters['driver']);
        }
    }

    private function monthExpression(): string
    {
        $driver = DB::connection()->getDriverName();

        return match ($driver) {
            'mysql', 'mariadb' => "DATE_FORMAT(o.created_at, '%Y-%m')",
            'pgsql' => "TO_CHAR(o.created_at, 'YYYY-MM')",
            default => "strftime('%Y-%m', o.created_at)",
        };
    }
}
