<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;

class AdminPanelController extends Controller
{
    public function index(string $section = 'dashboard')
    {
        $map = [
            'dashboard' => 'dashboard',
            'produtos' => 'products',
            'products' => 'products',
            'categorias' => 'categories',
            'categories' => 'categories',
            'variacoes' => 'variations',
            'variations' => 'variations',
            'estoque' => 'stock',
            'stock' => 'stock',
            'cupons' => 'coupons',
            'coupons' => 'coupons',
            'pedidos' => 'orders',
            'orders' => 'orders',
            'clientes' => 'customers',
            'customers' => 'customers',
            'imagens' => 'images',
            'images' => 'images',
            'frete' => 'shipping',
            'shipping' => 'shipping',
            'relatorios' => 'reports',
            'reports' => 'reports',
            'pagamentos' => 'payments',
            'payments' => 'payments',
            'whatsapp' => 'whatsapp',
            'chat' => 'chat',
            'entregas' => 'deliveries',
            'deliveries' => 'deliveries',
            'motoristas' => 'drivers',
            'drivers' => 'drivers',
            'driverhub' => 'driverhub',
            'central-entregador' => 'driverhub',
            'backup' => 'backup',
            'branding' => 'branding',
            'header-banner' => 'branding',
            'configuracoes' => 'settings',
            'settings' => 'settings',
        ];

        $normalized = $map[strtolower($section)] ?? 'dashboard';

        return view('admin', [
            'adminSection' => $normalized,
        ]);
    }
}
