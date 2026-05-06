<!DOCTYPE html>
<html lang="pt-BR">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Painel Admin - GourmetSystem</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="/css/admin.css?v=20260506-notif">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
</head>

<body>
    <div class="admin-wrapper">
        <nav class="admin-sidebar">
            <div class="admin-logo">
                <i class="fa-solid fa-utensils"></i> GS Admin
            </div>
            <ul>
                <li class="link-item"><a href="{{ url('/admin/dashboard') }}" data-section="dashboard"><i class="fa-solid fa-chart-line"></i> Dashboard</a></li>
                <li class="link-item"><a href="{{ url('/admin/products') }}" data-section="products"><i class="fa-solid fa-box"></i> Produtos</a></li>
                <li class="link-item"><a href="{{ url('/admin/categories') }}" data-section="categories"><i class="fa-solid fa-tags"></i> Categorias</a></li>
                <li class="link-item"><a href="{{ url('/admin/variations') }}" data-section="variations"><i class="fa-solid fa-list"></i> Variações</a></li>
                <li class="link-item"><a href="{{ url('/admin/stock') }}" data-section="stock"><i class="fa-solid fa-warehouse"></i> Estoque</a></li>
                <li class="link-item"><a href="{{ url('/admin/coupons') }}" data-section="coupons"><i class="fa-solid fa-ticket"></i> Cupons</a></li>
                <li class="link-item"><a href="{{ url('/admin/orders') }}" data-section="orders"><i class="fa-solid fa-receipt"></i> Pedidos</a></li>
                <li class="link-item"><a href="{{ url('/admin/customers') }}" data-section="customers"><i class="fa-solid fa-user-group"></i> Clientes</a></li>
                <li class="link-item"><a href="{{ url('/admin/images') }}" data-section="images"><i class="fa-solid fa-images"></i> Imagens</a></li>
                <li class="link-item"><a href="{{ url('/admin/shipping') }}" data-section="shipping"><i class="fa-solid fa-truck"></i> Frete</a></li>
                <li class="link-item"><a href="{{ url('/admin/reports') }}" data-section="reports"><i class="fa-solid fa-chart-pie"></i> Relatórios</a></li>
                <li class="link-item"><a href="{{ url('/admin/payments') }}" data-section="payments"><i class="fa-solid fa-credit-card"></i> Pagamentos</a></li>
                <li class="link-item"><a href="{{ url('/admin/whatsapp') }}" data-section="whatsapp"><i class="fa-brands fa-whatsapp"></i> WhatsApp</a></li>
                <li class="link-item"><a href="{{ url('/admin/chat') }}" data-section="chat"><i class="fa-solid fa-comments"></i> Chat</a></li>
                <li class="link-item"><a href="{{ url('/admin/deliveries') }}" data-section="deliveries"><i class="fa-solid fa-location-dot"></i> Entregas</a></li>
                <li class="link-item"><a href="{{ url('/admin/drivers') }}" data-section="drivers"><i class="fa-solid fa-motorcycle"></i> Motoristas</a></li>
                <li class="link-item"><a href="{{ url('/admin/backup') }}" data-section="backup"><i class="fa-solid fa-database"></i> Backup</a></li>
                <li class="link-item"><a href="{{ url('/admin/driverhub') }}" data-section="driverhub"><i class="fa-solid fa-map"></i> Central do Entregador</a></li>
                <li class="link-item"><a href="{{ url('/admin/branding') }}" data-section="branding"><i class="fa-solid fa-image"></i> Header e Banner</a></li>
                <li class="link-item"><a href="{{ url('/admin/settings') }}" data-section="settings"><i class="fa-solid fa-cog"></i> Configurações</a></li>
            </ul>
        </nav>

        <main class="admin-content">
            <header class="top-bar">
                <div class="page-head">
                    @php
                    $sectionMeta = [
                    'dashboard' => ['title' => 'Dashboard', 'icon' => 'fa-chart-line'],
                    'products' => ['title' => 'Produtos', 'icon' => 'fa-box'],
                    'categories' => ['title' => 'Categorias', 'icon' => 'fa-tags'],
                    'variations' => ['title' => 'Variações', 'icon' => 'fa-list'],
                    'stock' => ['title' => 'Estoque', 'icon' => 'fa-warehouse'],
                    'coupons' => ['title' => 'Cupons', 'icon' => 'fa-ticket'],
                    'orders' => ['title' => 'Pedidos', 'icon' => 'fa-receipt'],
                    'customers' => ['title' => 'Clientes', 'icon' => 'fa-user-group'],
                    'images' => ['title' => 'Imagens', 'icon' => 'fa-images'],
                    'shipping' => ['title' => 'Frete', 'icon' => 'fa-truck'],
                    'reports' => ['title' => 'Relatórios', 'icon' => 'fa-chart-pie'],
                    'payments' => ['title' => 'Pagamentos', 'icon' => 'fa-credit-card'],
                    'whatsapp' => ['title' => 'WhatsApp', 'icon' => 'fa-brands fa-whatsapp'],
                    'chat' => ['title' => 'Chat', 'icon' => 'fa-comments'],
                    'deliveries' => ['title' => 'Entregas', 'icon' => 'fa-location-dot'],
                    'drivers' => ['title' => 'Motoristas', 'icon' => 'fa-motorcycle'],
                    'backup' => ['title' => 'Backup', 'icon' => 'fa-database'],
                    'driverhub' => ['title' => 'Central do Entregador', 'icon' => 'fa-map'],
                    'branding' => ['title' => 'Header e Banner', 'icon' => 'fa-image'],
                    'settings' => ['title' => 'Configurações', 'icon' => 'fa-cog']
                    ];
                    $currentSection = $sectionMeta[$adminSection ?? 'dashboard'] ?? $sectionMeta['dashboard'];
                    @endphp
                    <nav aria-label="breadcrumb" class="mb-2">
                        <ol class="breadcrumb">
                            <li class="breadcrumb-item">
                                <a href="{{ url('/') }}" class="text-decoration-none">
                                    <i class="fa-solid fa-home"></i> Início
                                </a>
                            </li>
                            <li class="breadcrumb-item active" aria-current="page" id="breadcrumb-current">
                                <i class="fa-solid {{ $currentSection['icon'] }}"></i> {{ $currentSection['title'] }}
                            </li>
                        </ol>
                    </nav>
                    <h2 id="page-title">{{ $currentSection['title'] }}</h2>
                    <p id="page-subtitle" class="muted">
                        @switch($adminSection ?? 'dashboard')
                        @case('dashboard')
                        Visão consolidada da operação em tempo real.
                        @break
                        @case('products')
                        Catálogo, preços e disponibilidade dos itens.
                        @break
                        @case('categories')
                        Estrutura de organização do cardápio.
                        @break
                        @case('variations')
                        Regras de adicionais e opções de produto.
                        @break
                        @case('stock')
                        Controle de entrada, saída e itens críticos.
                        @break
                        @case('coupons')
                        Promoções e incentivos de conversão.
                        @break
                        @case('orders')
                        Gestão do fluxo operacional de venda.
                        @break
                        @case('customers')
                        Base ativa, retenção e relacionamento.
                        @break
                        @case('images')
                        Biblioteca de imagens do projeto com CRUD completo.
                        @break
                        @case('shipping')
                        Políticas de entrega por faixa e distância.
                        @break
                        @case('reports')
                        Indicadores para decisão estratégica.
                        @break
                        @case('payments')
                        Conciliação e performance por método.
                        @break
                        @case('whatsapp')
                        Configuração de comunicação e automações.
                        @break
                        @case('chat')
                        Atendimento ao cliente com monitoramento.
                        @break
                        @case('deliveries')
                        Acompanhamento de SLA e status de rota.
                        @break
                        @case('drivers')
                        Cadastro, disponibilidade e produtividade.
                        @break
                        @case('backup')
                        Backup e restauração de dados.
                        @break
                        @case('driverhub')
                        Operação dedicada para captação e status de rotas.
                        @break
                        @case('branding')
                        Configuração de header e banner.
                        @break
                        @case('settings')
                        Configurações gerais do sistema.
                        @break
                        @default
                        Visão consolidada da operação em tempo real.
                        @endswitch
                    </p>
                    <div id="saas-pulse" class="saas-pulse" style="display:none;">
                        <div class="saas-chip">
                            <span>Pedidos hoje</span>
                            <strong id="saas-kpi-orders">0</strong>
                        </div>
                        <div class="saas-chip">
                            <span>Em rota</span>
                            <strong id="saas-kpi-onroute">0</strong>
                        </div>
                        <div class="saas-chip">
                            <span>Motoristas online</span>
                            <strong id="saas-kpi-drivers">0</strong>
                        </div>
                        <div class="saas-chip">
                            <span>Conversas ativas</span>
                            <strong id="saas-kpi-chat">0</strong>
                        </div>
                        <div class="saas-chip">
                            <span>Entregas concluídas</span>
                            <strong id="saas-kpi-concluded">0%</strong>
                        </div>
                    </div>
                </div>
                <div style="display: flex; gap: 12px; align-items: center;">
                    <button id="notif-permission-btn" onclick="admin.enableNotifications()" class="btn-icon" title="Habilitar notificações de novos pedidos" style="display: none;">
                        <i class="fa-solid fa-bell"></i>
                    </button>
                    <button id="sound-toggle-btn" onclick="admin.toggleSound()" class="btn-icon" title="Ativar/Desativar som">
                        <i class="fa-solid fa-volume-mute"></i>
                    </button>
                    <button id="logout-btn" onclick="admin.logout()" class="btn btn-outline-danger" style="display: none;">Sair</button>
                    <a href="{{ url('/') }}" target="_blank" class="btn-link">Ver Loja <i class="fa-solid fa-external-link-alt"></i></a>
                </div>
            </header>

            <div id="view-login" class="view-section section-page active">
                <div class="panel-card" style="max-width: 420px;">
                    <h3>Login administrativo</h3>
                    <p class="muted">Acesse o painel com suas credenciais.</p>
                    <label>E-mail</label>
                    <input type="email" id="login-email" placeholder="admin@local.dev">
                    <label>Senha</label>
                    <input type="password" id="login-password" placeholder="••••••••">
                    <button type="button" onclick="handleLogin()" class="btn btn-primary">Entrar</button>

                    <script>
                        async function handleLogin() {
                            if (window.admin && window.admin.login) {
                                window.admin.login();
                                return;
                            }

                            // Fallback: login direto se admin não estiver pronto
                            const email = document.getElementById('login-email').value.trim();
                            const password = document.getElementById('login-password').value;

                            if (!email || !password) {
                                alert('Por favor, preencha email e senha.');
                                return;
                            }

                            try {
                                const response = await fetch('/api/login', {
                                    method: 'POST',
                                    headers: {
                                        'Content-Type': 'application/json'
                                    },
                                    credentials: 'include',
                                    body: JSON.stringify({
                                        email,
                                        password
                                    })
                                });

                                const result = await response.json();

                                if (result.success) {
                                    alert('Login realizado! Recarregando página...');
                                    location.reload();
                                } else {
                                    alert('Erro: ' + (result.message || 'Credenciais inválidas'));
                                }
                            } catch (error) {
                                alert('Erro de conexão: ' + error.message);
                            }
                        }
                    </script>
                </div>
            </div>

            <div id="view-dashboard" class="view-section section-page">
                <div class="kpi-grid">
                    <div class="kpi-card">
                        <h3>Vendas Hoje</h3>
                        <p id="kpi-sales">R$ 0,00</p>
                    </div>
                    <div class="kpi-card">
                        <h3>Pedidos</h3>
                        <p id="kpi-orders">0</p>
                    </div>
                    <div class="kpi-card alert">
                        <h3>Estoque Baixo</h3>
                        <p id="kpi-stock">0 itens</p>
                    </div>
                </div>

                <div class="recent-orders">
                    <h3>Últimos Pedidos</h3>
                    <table id="orders-table">
                        <thead>
                            <tr>
                                <th>Data</th>
                                <th>Cliente</th>
                                <th>Total</th>
                            </tr>
                        </thead>
                        <tbody></tbody>
                    </table>
                </div>
            </div>

            <div id="view-products" class="view-section section-page">
                <div class="section-actions">
                    <button onclick="admin.openProductModal()" class="btn btn-primary">+ Novo Produto</button>
                    <label style="display:flex; align-items:center; gap:8px;">
                        <input type="checkbox" id="products-select-all" onchange="admin.toggleBulkPageSelection('products', this.checked)">
                        <span>Selecionar página</span>
                    </label>
                    <button id="bulk-delete-products-btn" onclick="admin.deleteSelected('products')" class="btn btn-sec" disabled>Excluir selecionados</button>
                </div>
                <div class="panel-card" style="margin-bottom: 16px;">
                    <div class="panel-head">
                        <div>
                            <h3>Atualizar preços em massa</h3>
                            <p class="muted">Aplique porcentagem ou valor fixo.</p>
                        </div>
                        <button onclick="admin.bulkUpdatePrices()" class="btn btn-primary">Aplicar</button>
                    </div>
                    <div class="panel-grid">
                        <div class="panel-block">
                            <label>Tipo</label>
                            <select id="bulk-type">
                                <option value="percent">Percentual (%)</option>
                                <option value="fixed">Valor fixo (R$)</option>
                            </select>
                        </div>
                        <div class="panel-block">
                            <label>Valor</label>
                            <input type="number" id="bulk-value" step="0.01" placeholder="10">
                        </div>
                        <div class="panel-block">
                            <label>Categoria (opcional)</label>
                            <select id="bulk-category"></select>
                        </div>
                    </div>
                </div>
                <div class="panel-card" style="margin-bottom: 12px;">
                    <div class="panel-grid" style="grid-template-columns: repeat(5, minmax(0, 1fr));">
                        <div class="panel-block">
                            <label>Busca</label>
                            <input type="text" id="products-search" placeholder="Nome, SKU...">
                        </div>
                        <div class="panel-block">
                            <label>Categoria</label>
                            <select id="products-category-filter"></select>
                        </div>
                        <div class="panel-block">
                            <label>Status</label>
                            <select id="products-active-filter">
                                <option value="">Todos</option>
                                <option value="1">Ativo</option>
                                <option value="0">Inativo</option>
                            </select>
                        </div>
                        <div class="panel-block">
                            <label>Ordenar por</label>
                            <select id="products-sort-by">
                                <option value="id">Mais recente</option>
                                <option value="name">Nome</option>
                                <option value="price">Preço</option>
                                <option value="stock">Estoque</option>
                            </select>
                        </div>
                        <div class="panel-block">
                            <label>Direção</label>
                            <select id="products-sort-dir">
                                <option value="desc">Desc</option>
                                <option value="asc">Asc</option>
                            </select>
                        </div>
                    </div>
                    <div style="display:flex; gap:8px; margin-top:10px;">
                        <button class="btn" onclick="admin.loadProducts(1)">Aplicar filtros</button>
                        <button class="btn btn-sec" onclick="admin.resetProductsFilters()">Limpar</button>
                    </div>
                </div>
                <table class="data-table">
                    <thead>
                        <tr>
                            <th></th>
                            <th>Img</th>
                            <th>Nome</th>
                            <th>Estoque</th>
                            <th>Preço</th>
                            <th>Ações</th>
                        </tr>
                    </thead>
                    <tbody id="products-table-body"></tbody>
                </table>
                <div class="table-pagination" id="products-pagination"></div>
            </div>

            <div id="view-categories" class="view-section section-page">
                <div class="panel-card">
                    <div class="panel-head">
                        <div>
                            <h3>Categorias</h3>
                            <p class="muted">Gerencie as categorias da loja.</p>
                        </div>
                        <div style="display:flex; gap:8px; align-items:center; flex-wrap:wrap;">
                            <button onclick="admin.openCategoryModal()" class="btn btn-primary">+ Nova Categoria</button>
                            <label style="display:flex; align-items:center; gap:8px;">
                                <input type="checkbox" id="categories-select-all" onchange="admin.toggleBulkPageSelection('categories', this.checked)">
                                <span>Selecionar página</span>
                            </label>
                            <button id="bulk-delete-categories-btn" onclick="admin.deleteSelected('categories')" class="btn btn-sec" disabled>Excluir selecionadas</button>
                        </div>
                    </div>
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th></th>
                                <th>Nome</th>
                                <th>Slug</th>
                                <th>Ativo</th>
                                <th>Ações</th>
                            </tr>
                        </thead>
                        <tbody id="categories-table-body"></tbody>
                    </table>
                    <div class="panel-grid" style="margin-top:10px; grid-template-columns: repeat(4, minmax(0, 1fr));">
                        <div class="panel-block">
                            <label>Busca</label>
                            <input type="text" id="categories-search" placeholder="Nome, slug...">
                        </div>
                        <div class="panel-block">
                            <label>Status</label>
                            <select id="categories-active-filter">
                                <option value="">Todos</option>
                                <option value="1">Ativo</option>
                                <option value="0">Inativo</option>
                            </select>
                        </div>
                        <div class="panel-block">
                            <label>Ordenar por</label>
                            <select id="categories-sort-by">
                                <option value="sort_order">Ordem</option>
                                <option value="name">Nome</option>
                                <option value="slug">Slug</option>
                                <option value="id">ID</option>
                            </select>
                        </div>
                        <div class="panel-block">
                            <label>Direção</label>
                            <select id="categories-sort-dir">
                                <option value="asc">Asc</option>
                                <option value="desc">Desc</option>
                            </select>
                        </div>
                    </div>
                    <div style="display:flex; gap:8px; margin-top:10px;">
                        <button class="btn" onclick="admin.loadCategories(1)">Aplicar filtros</button>
                        <button class="btn btn-sec" onclick="admin.resetCategoriesFilters()">Limpar</button>
                    </div>
                    <div class="table-pagination" id="categories-pagination"></div>
                </div>
            </div>

            <div id="view-variations" class="view-section section-page">
                <div class="panel-card">
                    <div class="panel-head">
                        <div>
                            <h3>Adicionais</h3>
                            <p class="muted">CRUD completo de adicionais do cardápio.</p>
                        </div>
                        <div style="display:flex; gap:8px; align-items:center; flex-wrap:wrap;">
                            <button onclick="admin.openVariationModal()" class="btn btn-primary">+ Novo Adicional</button>
                            <label style="display:flex; align-items:center; gap:8px;">
                                <input type="checkbox" id="variations-select-all" onchange="admin.toggleBulkPageSelection('variations', this.checked)">
                                <span>Selecionar página</span>
                            </label>
                            <button id="bulk-delete-variations-btn" onclick="admin.deleteSelected('variations')" class="btn btn-sec" disabled>Excluir selecionadas</button>
                        </div>
                    </div>
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th></th>
                                <th>Nome</th>
                                <th>Preço</th>
                                <th>Ativo</th>
                                <th>Ações</th>
                            </tr>
                        </thead>
                        <tbody id="variations-table-body"></tbody>
                    </table>
                    <div class="panel-grid" style="margin-top:10px; grid-template-columns: repeat(4, minmax(0, 1fr));">
                        <div class="panel-block">
                            <label>Busca</label>
                            <input type="text" id="variations-search" placeholder="Nome...">
                        </div>
                        <div class="panel-block">
                            <label>Status</label>
                            <select id="variations-active-filter">
                                <option value="">Todos</option>
                                <option value="1">Ativo</option>
                                <option value="0">Inativo</option>
                            </select>
                        </div>
                        <div class="panel-block">
                            <label>Ordenar por</label>
                            <select id="variations-sort-by">
                                <option value="id">ID</option>
                                <option value="name">Nome</option>
                                <option value="price_delta">Preço</option>
                            </select>
                        </div>
                        <div class="panel-block">
                            <label>Direção</label>
                            <select id="variations-sort-dir">
                                <option value="desc">Desc</option>
                                <option value="asc">Asc</option>
                            </select>
                        </div>
                    </div>
                    <div style="display:flex; gap:8px; margin-top:10px;">
                        <button class="btn" onclick="admin.loadVariations(1)">Aplicar filtros</button>
                        <button class="btn btn-sec" onclick="admin.resetVariationsFilters()">Limpar</button>
                    </div>
                    <div class="table-pagination" id="variations-pagination"></div>
                </div>
            </div>

            <div id="view-stock" class="view-section section-page">
                <div class="panel-card">
                    <div class="panel-head">
                        <div>
                            <h3>Estoque</h3>
                            <p class="muted">Ajustes rápidos de estoque.</p>
                        </div>
                        <button onclick="admin.saveStockAdjustment()" class="btn btn-primary">Salvar ajuste</button>
                    </div>
                    <div class="panel-grid">
                        <div class="panel-block">
                            <label>Produto</label>
                            <select id="stock-product"></select>
                        </div>
                        <div class="panel-block">
                            <label>Quantidade</label>
                            <input type="number" id="stock-delta" placeholder="10">
                        </div>
                        <div class="panel-block">
                            <label>Motivo</label>
                            <input type="text" id="stock-reason" placeholder="Entrada/saída">
                        </div>
                    </div>
                    <div class="panel-grid" style="margin-top:10px; grid-template-columns: repeat(5, minmax(0, 1fr));">
                        <div class="panel-block">
                            <label>Busca</label>
                            <input type="text" id="stock-search" placeholder="Produto ou motivo...">
                        </div>
                        <div class="panel-block">
                            <label>Produto</label>
                            <select id="stock-product-filter"></select>
                        </div>
                        <div class="panel-block">
                            <label>Ordenar por</label>
                            <select id="stock-sort-by">
                                <option value="id">ID</option>
                                <option value="created_at">Data</option>
                                <option value="delta">Delta</option>
                            </select>
                        </div>
                        <div class="panel-block">
                            <label>Direção</label>
                            <select id="stock-sort-dir">
                                <option value="desc">Desc</option>
                                <option value="asc">Asc</option>
                            </select>
                        </div>
                        <div class="panel-block" style="display:flex; align-items:flex-end; gap:8px;">
                            <button class="btn" onclick="admin.loadStock(1)">Aplicar</button>
                            <button class="btn btn-sec" onclick="admin.resetStockFilters()">Limpar</button>
                        </div>
                    </div>
                    <table class="data-table" style="margin-top: 16px;">
                        <thead>
                            <tr>
                                <th>Produto</th>
                                <th>Delta</th>
                                <th>Motivo</th>
                                <th>Data</th>
                                <th>Ações</th>
                            </tr>
                        </thead>
                        <tbody id="stock-table-body"></tbody>
                    </table>
                    <div class="table-pagination" id="stock-pagination"></div>
                </div>
            </div>

            <div id="view-coupons" class="view-section section-page">
                <div class="panel-card">
                    <div class="panel-head">
                        <div>
                            <h3>Cupons</h3>
                            <p class="muted">Descontos e promoções.</p>
                        </div>
                        <button onclick="admin.openCouponModal()" class="btn btn-primary">+ Novo Cupom</button>
                    </div>
                    <div class="panel-grid" style="grid-template-columns: repeat(5, minmax(0, 1fr)); margin-bottom:10px;">
                        <div class="panel-block">
                            <label>Busca</label>
                            <input type="text" id="coupons-search" placeholder="Código...">
                        </div>
                        <div class="panel-block">
                            <label>Tipo</label>
                            <select id="coupons-type-filter">
                                <option value="">Todos</option>
                                <option value="percent">Percentual</option>
                                <option value="fixed">Valor fixo</option>
                            </select>
                        </div>
                        <div class="panel-block">
                            <label>Status</label>
                            <select id="coupons-active-filter">
                                <option value="">Todos</option>
                                <option value="1">Ativo</option>
                                <option value="0">Inativo</option>
                            </select>
                        </div>
                        <div class="panel-block">
                            <label>Ordenar por</label>
                            <select id="coupons-sort-by">
                                <option value="id">Mais recente</option>
                                <option value="code">Código</option>
                                <option value="type">Tipo</option>
                                <option value="value">Valor</option>
                            </select>
                        </div>
                        <div class="panel-block">
                            <label>Direção</label>
                            <select id="coupons-sort-dir">
                                <option value="desc">Desc</option>
                                <option value="asc">Asc</option>
                            </select>
                        </div>
                    </div>
                    <div style="display:flex; gap:8px; margin-bottom:10px;">
                        <button class="btn" onclick="admin.loadCoupons(1)">Aplicar</button>
                        <button class="btn btn-sec" onclick="admin.resetCouponsFilters()">Limpar</button>
                        <label style="display:flex; align-items:center; gap:8px; margin-left:auto;">
                            <input type="checkbox" id="coupons-select-all" onchange="admin.toggleBulkPageSelection('coupons', this.checked)">
                            <span>Selecionar página</span>
                        </label>
                        <button id="bulk-delete-coupons-btn" onclick="admin.deleteSelected('coupons')" class="btn btn-sec" disabled>Excluir selecionados</button>
                    </div>
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th></th>
                                <th>Código</th>
                                <th>Tipo</th>
                                <th>Valor</th>
                                <th>Ativo</th>
                                <th>Ações</th>
                            </tr>
                        </thead>
                        <tbody id="coupons-table-body"></tbody>
                    </table>
                    <div class="table-pagination" id="coupons-pagination"></div>
                </div>
            </div>

            <div id="view-orders" class="view-section section-page">
                <div class="panel-card">
                    <div class="panel-head">
                        <div>
                            <h3>🍳 Cozinha - Pedidos</h3>
                            <p class="muted">Notas de preparo para o cozinheiro</p>
                        </div>
                        <div style="display:flex; gap:8px; align-items:center; flex-wrap:wrap;">
                            <button onclick="admin.loadOrders(1)" class="btn">Atualizar</button>
                            <label style="display:flex; align-items:center; gap:8px;">
                                <input type="checkbox" id="orders-select-all" onchange="admin.toggleBulkPageSelection('orders', this.checked)">
                                <span>Selecionar página</span>
                            </label>
                            <button id="bulk-delete-orders-btn" onclick="admin.deleteSelected('orders')" class="btn btn-sec" disabled>Excluir selecionados</button>
                        </div>
                    </div>
                    <div class="panel-grid" style="grid-template-columns: repeat(8, minmax(0, 1fr)); margin-bottom:10px;">
                        <div class="panel-block">
                            <label>Busca</label>
                            <input type="text" id="orders-search" placeholder="Código, cliente, endereço...">
                        </div>
                        <div class="panel-block">
                            <label>Status</label>
                            <select id="orders-status-filter">
                                <option value="">Todos</option>
                                <option value="novo">Novo</option>
                                <option value="pago">Pago</option>
                                <option value="em_preparo">Em preparo</option>
                                <option value="saiu_para_entrega">Saiu para entrega</option>
                                <option value="entregue">Entregue</option>
                                <option value="finalizado">Finalizado</option>
                                <option value="cancelado">Cancelado</option>
                            </select>
                        </div>
                        <div class="panel-block">
                            <label>Pagamento</label>
                            <select id="orders-payment-filter">
                                <option value="">Todos</option>
                                <option value="pix">PIX</option>
                                <option value="cartao">Cartão</option>
                                <option value="dinheiro">Dinheiro</option>
                                <option value="mercadopago">Mercado Pago</option>
                            </select>
                        </div>
                        <div class="panel-block">
                            <label>Data Inicial</label>
                            <input type="date" id="orders-date-from">
                        </div>
                        <div class="panel-block">
                            <label>Data Final</label>
                            <input type="date" id="orders-date-to">
                        </div>
                        <div class="panel-block">
                            <label>Ordenar por</label>
                            <select id="orders-sort-by">
                                <option value="id">Mais recente</option>
                                <option value="created_at">Data</option>
                                <option value="total">Total</option>
                                <option value="status">Status</option>
                            </select>
                        </div>
                        <div class="panel-block">
                            <label>Direção</label>
                            <select id="orders-sort-dir">
                                <option value="desc">Desc</option>
                                <option value="asc">Asc</option>
                            </select>
                        </div>
                        <div class="panel-block" style="display:flex; align-items:flex-end; gap:8px;">
                            <button class="btn" onclick="applyOrdersFilters()">Aplicar Filtros</button>
                            <button class="btn btn-sec" onclick="resetOrdersFilters()">Limpar</button>
                        </div>
                    </div>
                    <div id="orders-kitchen-wall" class="kitchen-wall">
                        <!-- Cards de pedidos serão inseridos aqui -->
                    </div>
                    <div class="table-pagination" id="orders-pagination"></div>
                </div>
            </div>

            <div id="view-customers" class="view-section section-page">
                <div class="panel-card">
                    <div class="panel-head">
                        <div>
                            <h3>Clientes</h3>
                            <p class="muted">Base de clientes.</p>
                        </div>
                        <div style="display:flex; gap:8px;">
                            <button onclick="admin.openCustomerModal()" class="btn btn-primary">+ Novo Cliente</button>
                            <button onclick="admin.loadCustomers(1)" class="btn">Atualizar</button>
                        </div>
                    </div>
                    <div class="panel-grid" style="grid-template-columns: repeat(4, minmax(0, 1fr)); margin-bottom:10px;">
                        <div class="panel-block">
                            <label>Busca</label>
                            <input type="text" id="customers-search" placeholder="Nome, e-mail, telefone...">
                        </div>
                        <div class="panel-block">
                            <label>Ordenar por</label>
                            <select id="customers-sort-by">
                                <option value="id">Mais recente</option>
                                <option value="name">Nome</option>
                                <option value="created_at">Data</option>
                                <option value="loyalty_points">Pontos</option>
                            </select>
                        </div>
                        <div class="panel-block">
                            <label>Direção</label>
                            <select id="customers-sort-dir">
                                <option value="desc">Desc</option>
                                <option value="asc">Asc</option>
                            </select>
                        </div>
                        <div class="panel-block" style="display:flex; align-items:flex-end; gap:8px;">
                            <button class="btn" onclick="admin.loadCustomers(1)">Aplicar</button>
                            <button class="btn btn-sec" onclick="admin.resetCustomersFilters()">Limpar</button>
                        </div>
                    </div>
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Nome</th>
                                <th>Email</th>
                                <th>Telefone</th>
                                <th>Pedidos</th>
                                <th>Total gasto</th>
                                <th>Data</th>
                                <th>Ações</th>
                            </tr>
                        </thead>
                        <tbody id="customers-table-body"></tbody>
                    </table>
                    <div class="table-pagination" id="customers-pagination"></div>
                </div>
            </div>

            <div id="view-images" class="view-section section-page">
                <div class="panel-card">
                    <div class="panel-head">
                        <div>
                            <h3>Biblioteca de Imagens</h3>
                            <p class="muted">Liste, envie, edite e exclua imagens do projeto.</p>
                        </div>
                        <button onclick="admin.loadImages(1)" class="btn">Atualizar</button>
                    </div>

                    <div class="panel-grid" style="grid-template-columns: repeat(4, minmax(0, 1fr)); margin-bottom: 12px;">
                        <div class="panel-block">
                            <label>Arquivo de imagem</label>
                            <input type="file" id="img-file" accept="image/*">
                        </div>
                        <div class="panel-block">
                            <label>Pasta destino</label>
                            <input type="text" id="img-folder" placeholder="products" value="products">
                        </div>
                        <div class="panel-block">
                            <label>Destino</label>
                            <select id="img-source">
                                <option value="storage">Storage (recomendado)</option>
                                <option value="public">Public</option>
                            </select>
                        </div>
                        <div class="panel-block" style="display:flex; align-items:flex-end;">
                            <button onclick="admin.uploadProjectImage()" class="btn btn-primary">Enviar imagem</button>
                        </div>
                    </div>

                    <div class="panel-grid" style="grid-template-columns: repeat(4, minmax(0, 1fr)); margin-bottom:10px;">
                        <div class="panel-block">
                            <label>Busca</label>
                            <input type="text" id="images-search" placeholder="Nome ou caminho...">
                        </div>
                        <div class="panel-block">
                            <label>Origem</label>
                            <select id="images-source-filter">
                                <option value="">Todas</option>
                                <option value="storage">Storage</option>
                                <option value="public">Public</option>
                                <option value="database">Banco</option>
                            </select>
                        </div>
                        <div class="panel-block" style="display:flex; align-items:flex-end; gap:8px;">
                            <button class="btn" onclick="admin.loadImages(1)">Aplicar</button>
                            <button class="btn btn-sec" onclick="admin.resetImagesFilters()">Limpar</button>
                        </div>
                        <div class="panel-block" style="display:flex; align-items:flex-end; justify-content:flex-end; gap:8px;">
                            <label class="images-bulk-toggle">
                                <input type="checkbox" id="images-select-all" onchange="admin.toggleImagePageSelection(this.checked)">
                                <span>Selecionar página</span>
                            </label>
                            <button class="btn" id="bulk-delete-images-btn" onclick="admin.deleteSelectedImages()" disabled>Excluir selecionados</button>
                        </div>
                    </div>

                    <div id="images-grid-body" class="images-grid"></div>
                    <div class="table-pagination" id="images-pagination"></div>
                </div>
            </div>

            <div id="customer-modal" class="modal">
                <div class="modal-content">
                    <h3>Gerenciar Cliente</h3>
                    <form onsubmit="admin.saveCustomer(event)">
                        <input type="hidden" id="cu-id">
                        <label>Nome</label>
                        <input type="text" id="cu-name" required>
                        <label>Email</label>
                        <input type="email" id="cu-email" placeholder="cliente@email.com">
                        <label>Telefone</label>
                        <input type="text" id="cu-phone" placeholder="(00) 00000-0000">
                        <label>Senha (deixe em branco para manter)</label>
                        <input type="password" id="cu-password" placeholder="••••••">
                        <label>Pontos</label>
                        <input type="number" id="cu-loyalty" min="0" value="0">
                        <label>
                            <input type="checkbox" id="cu-consent"> Consentimento LGPD
                        </label>
                        <label>
                            <input type="checkbox" id="cu-marketing"> Aceita marketing
                        </label>
                        <div class="modal-actions">
                            <button type="button" onclick="admin.closeCustomerModal()" class="btn-sec">Cancelar</button>
                            <button type="submit" class="btn btn-primary">Salvar</button>
                        </div>
                    </form>
                </div>
            </div>

            <div id="image-modal" class="modal">
                <div class="modal-content">
                    <h3>Editar Imagem</h3>
                    <form onsubmit="admin.saveImage(event)">
                        <input type="hidden" id="im-id">
                        <label>URL atual</label>
                        <input type="text" id="im-url" readonly>
                        <label>Nome do arquivo</label>
                        <input type="text" id="im-name" placeholder="foto-produto.png" required>
                        <label>Pasta</label>
                        <input type="text" id="im-folder" placeholder="products" required>
                        <div class="modal-actions">
                            <button type="button" onclick="admin.closeImageModal()" class="btn-sec">Cancelar</button>
                            <button type="submit" class="btn btn-primary">Salvar</button>
                        </div>
                    </form>
                </div>
            </div>

            <div id="view-shipping" class="view-section section-page">
                <div class="panel-card">
                    <div class="panel-head">
                        <div>
                            <h3>Frete</h3>
                            <p class="muted">Métodos de entrega.</p>
                        </div>
                        <button onclick="admin.openShippingModal()" class="btn btn-primary">+ Novo Frete</button>
                    </div>
                    <div class="panel-grid" style="grid-template-columns: repeat(5, minmax(0, 1fr)); margin-bottom:10px;">
                        <div class="panel-block">
                            <label>Busca</label>
                            <input type="text" id="shipping-search" placeholder="Nome do frete...">
                        </div>
                        <div class="panel-block">
                            <label>Status</label>
                            <select id="shipping-active-filter">
                                <option value="">Todos</option>
                                <option value="1">Ativo</option>
                                <option value="0">Inativo</option>
                            </select>
                        </div>
                        <div class="panel-block">
                            <label>Ordenar por</label>
                            <select id="shipping-sort-by">
                                <option value="id">Mais recente</option>
                                <option value="name">Nome</option>
                                <option value="price">Preço</option>
                            </select>
                        </div>
                        <div class="panel-block">
                            <label>Direção</label>
                            <select id="shipping-sort-dir">
                                <option value="desc">Desc</option>
                                <option value="asc">Asc</option>
                            </select>
                        </div>
                        <div class="panel-block" style="display:flex; align-items:flex-end; gap:8px;">
                            <button class="btn" onclick="admin.loadShipping(1)">Aplicar</button>
                            <button class="btn btn-sec" onclick="admin.resetShippingFilters()">Limpar</button>
                        </div>
                    </div>
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Nome</th>
                                <th>Preço</th>
                                <th>Ativo</th>
                                <th>Ações</th>
                            </tr>
                        </thead>
                        <tbody id="shipping-table-body"></tbody>
                    </table>
                    <div class="table-pagination" id="shipping-pagination"></div>
                </div>
            </div>

            @include('admin.sections.reports')
            @include('admin.sections.payments')
            @include('admin.sections.whatsapp')
            @include('admin.sections.chat')
            @include('admin.sections.deliveries')
            @include('admin.sections.drivers')
            @include('admin.sections.backup')
            @include('admin.sections.driverhub')
            @include('admin.sections.settings')
            @include('admin.sections.branding')
        </main>
    </div>

    <div id="product-modal" class="modal">
        <div class="modal-content">
            <h3>Gerenciar Produto</h3>
            <form onsubmit="admin.saveProduct(event)">
                <input type="hidden" id="p-id">
                <label>Nome</label>
                <input type="text" id="p-name" required>
                <label>Descrição</label>
                <textarea id="p-description" rows="3" placeholder="Resumo exibido no cardápio"></textarea>
                <label>Ingredientes (separar por vírgula)</label>
                <textarea id="p-ingredients" rows="3" placeholder="Queijo, tomate, manjericão"></textarea>
                <label>SKU</label>
                <input type="text" id="p-sku" maxlength="80" placeholder="COD-001">
                <label>Preço</label>
                <input type="number" step="0.01" id="p-price" required>
                <label>Estoque</label>
                <input type="number" id="p-stock" required>
                <label>Status</label>
                <select id="p-active">
                    <option value="1">Ativo</option>
                    <option value="0">Inativo</option>
                </select>
                <label>URL Imagem</label>
                <input type="text" id="p-image">
                <div class="field-inline-actions">
                    <button type="button" class="btn btn-sec" onclick="admin.openImagePicker('p-image', 'product-image-preview')">Selecionar da galeria</button>
                </div>
                <img id="product-image-preview" class="image-preview" alt="Pré-visualização da imagem do produto" style="display:none;">
                <div id="product-image-preview-placeholder" class="image-placeholder">🖼️ Sem imagem</div>
                <small id="product-image-preview-error" class="preview-error" style="display:none;">Não foi possível carregar a imagem.</small>
                <label>Upload Imagem</label>
                <input type="file" id="p-image-file" accept="image/*">
                <label>Categoria</label>
                <select id="p-category"></select>
                <div class="modal-actions">
                    <button type="button" onclick="admin.closeModal()" class="btn-sec">Cancelar</button>
                    <button type="submit" class="btn btn-primary">Salvar</button>
                </div>
            </form>
        </div>
    </div>

    <div id="category-modal" class="modal">
        <div class="modal-content">
            <h3>Gerenciar Categoria</h3>
            <form onsubmit="admin.saveCategory(event)">
                <input type="hidden" id="c-id">
                <label>Nome</label>
                <input type="text" id="c-name" required>
                <label>Slug</label>
                <input type="text" id="c-slug">
                <label>Ordem</label>
                <input type="number" id="c-sort-order" value="0">
                <label>Status</label>
                <select id="c-active">
                    <option value="1">Ativo</option>
                    <option value="0">Inativo</option>
                </select>
                <label>Categoria pai (opcional)</label>
                <select id="c-parent"></select>
                <div class="modal-actions">
                    <button type="button" onclick="admin.closeCategoryModal()" class="btn-sec">Cancelar</button>
                    <button type="submit" class="btn btn-primary">Salvar</button>
                </div>
            </form>
        </div>
    </div>

    <div id="variation-modal" class="modal">
        <div class="modal-content">
            <h3>Gerenciar Adicional</h3>
            <form onsubmit="admin.saveVariation(event)">
                <input type="hidden" id="v-id">
                <input type="hidden" id="v-type" value="adicional">
                <label>Nome</label>
                <input type="text" id="v-name" required>
                <label>Preço adicional</label>
                <input type="number" step="0.01" id="v-price" value="0">
                <label>Status</label>
                <select id="v-active">
                    <option value="1">Ativo</option>
                    <option value="0">Inativo</option>
                </select>
                <div class="modal-actions">
                    <button type="button" onclick="admin.closeVariationModal()" class="btn-sec">Cancelar</button>
                    <button type="submit" class="btn btn-primary">Salvar</button>
                </div>
            </form>
        </div>
    </div>

    <div id="stock-modal" class="modal">
        <div class="modal-content">
            <h3>Editar Movimentação de Estoque</h3>
            <form onsubmit="admin.saveStockMovement(event)">
                <input type="hidden" id="sm-id">
                <label>Produto</label>
                <select id="sm-product"></select>
                <label>Quantidade (delta)</label>
                <input type="number" id="sm-delta" required>
                <label>Motivo</label>
                <input type="text" id="sm-reason" placeholder="Entrada/saída" required>
                <div class="modal-actions">
                    <button type="button" onclick="admin.closeStockModal()" class="btn-sec">Cancelar</button>
                    <button type="submit" class="btn btn-primary">Salvar</button>
                </div>
            </form>
        </div>
    </div>

    <div id="coupon-modal" class="modal">
        <div class="modal-content">
            <h3>Gerenciar Cupom</h3>
            <form onsubmit="admin.saveCoupon(event)">
                <input type="hidden" id="coupon-id">
                <label>Código</label>
                <input type="text" id="coupon-code" required>
                <label>Tipo</label>
                <select id="coupon-type">
                    <option value="percent">Percentual</option>
                    <option value="fixed">Valor fixo</option>
                </select>
                <label>Valor</label>
                <input type="number" step="0.01" id="coupon-value" required>
                <div class="modal-actions">
                    <button type="button" onclick="admin.closeCouponModal()" class="btn-sec">Cancelar</button>
                    <button type="submit" class="btn btn-primary">Salvar</button>
                </div>
            </form>
        </div>
    </div>

    <div id="shipping-modal" class="modal">
        <div class="modal-content">
            <h3>Gerenciar Frete</h3>
            <form onsubmit="admin.saveShipping(event)">
                <input type="hidden" id="s-id">
                <label>Nome</label>
                <input type="text" id="s-name" required>
                <label>Preço</label>
                <input type="number" step="0.01" id="s-price" required>
                <div class="modal-actions">
                    <button type="button" onclick="admin.closeShippingModal()" class="btn-sec">Cancelar</button>
                    <button type="submit" class="btn btn-primary">Salvar</button>
                </div>
            </form>
        </div>
    </div>

    <div id="image-picker-modal" class="modal">
        <div class="modal-content image-picker-modal-content">
            <h3>Selecionar Imagem da Galeria</h3>
            <div class="image-picker-toolbar">
                <input type="text" id="image-picker-search" placeholder="Buscar por nome ou caminho...">
                <select id="image-picker-source">
                    <option value="">Todas as origens</option>
                    <option value="storage">Storage</option>
                    <option value="public">Public</option>
                    <option value="database">Banco</option>
                </select>
                <button type="button" class="btn" onclick="admin.loadImagePicker(1)">Buscar</button>
            </div>
            <div id="image-picker-grid" class="image-picker-grid"></div>
            <div class="table-pagination" id="image-picker-pagination"></div>
            <div class="modal-actions">
                <button type="button" onclick="admin.closeImagePicker()" class="btn-sec">Cancelar</button>
            </div>
        </div>
    </div>

    <div id="driver-modal" class="modal">
        <div class="modal-content">
            <h3>Gerenciar Motorista</h3>
            <form onsubmit="admin.saveDriver(event)">
                <input type="hidden" id="driver-id">
                <label>Nome</label>
                <input type="text" id="driver-name" required>
                <label>Telefone</label>
                <input type="text" id="driver-phone">
                <label>Senha de acesso</label>
                <input type="password" id="driver-password" placeholder="Defina ou altere a senha do entregador">
                <label>Veículo</label>
                <input type="text" id="driver-vehicle" placeholder="Moto/Placa">
                <label>Comissão (%)</label>
                <input type="number" step="0.01" id="driver-commission" value="0">
                <label><input type="checkbox" id="driver-online"> Online</label>
                <label><input type="checkbox" id="driver-active" checked> Ativo</label>
                <div class="modal-actions">
                    <button type="button" onclick="admin.closeDriverModal()" class="btn-sec">Cancelar</button>
                    <button type="submit" class="btn btn-primary">Salvar</button>
                </div>
            </form>
        </div>
    </div>

    <div id="order-timeline-modal" class="modal">
        <div class="modal-content">
            <h3 id="timeline-title">Timeline do pedido</h3>
            <div id="timeline-body" class="timeline-list"></div>
            <div class="modal-actions">
                <button type="button" onclick="admin.closeOrderTimelineModal()" class="btn-sec">Fechar</button>
            </div>
        </div>
    </div>

    <div id="order-view-modal" class="modal">
        <div class="modal-content">
            <h3 id="order-view-title">Detalhes do Pedido</h3>
            <div id="order-view-body">
                <!-- Detalhes do pedido serão inseridos aqui -->
            </div>
            <div class="modal-actions">
                <button type="button" onclick="admin.closeOrderViewModal()" class="btn-sec">Fechar</button>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js"></script>
    <script>
        window.adminInitialSection = "{{ $adminSection ?? 'dashboard' }}";
    </script>
    <script src="{{ \App\Support\VersionedAsset::url('js/api.js') }}"></script>
    <script src="{{ \App\Support\VersionedAsset::url('js/admin.js') }}"></script>
    <script>
        async function applyOrdersFilters() {
            if (!window.admin || !window.admin.loadOrders) {
                alert('Admin não carregado. Tente novamente em alguns segundos.');
                return;
            }
            try {
                console.log('Aplicando filtros...');
                await window.admin.loadOrders(1);
                console.log('Filtros aplicados com sucesso');
            } catch (error) {
                console.error('Erro ao aplicar filtros:', error);
                alert('Erro ao aplicar filtros: ' + error.message);
            }
        }

        async function applyReportsFilters() {
            if (!window.admin || !window.admin.loadReports) {
                alert('Admin não carregado. Tente novamente em alguns segundos.');
                return;
            }
            try {
                console.log('Aplicando filtros de relatórios...');
                await window.admin.loadReports();
                console.log('Filtros de relatórios aplicados com sucesso');
            } catch (error) {
                console.error('Erro ao aplicar filtros de relatórios:', error);
                alert('Erro ao aplicar filtros de relatórios: ' + error.message);
            }
        }

        function resetReportsFilters() {
            if (!window.admin || !window.admin.resetReportsFilters) {
                alert('Admin não carregado. Tente novamente em alguns segundos.');
                return;
            }
            try {
                console.log('Limpando filtros de relatórios...');
                window.admin.resetReportsFilters();
            } catch (error) {
                console.error('Erro ao limpar filtros de relatórios:', error);
                alert('Erro ao limpar filtros de relatórios: ' + error.message);
            }
        }
    </script>
</body>

</html>