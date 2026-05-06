<div id="view-reports" class="view-section section-page">
    <div class="panel-card">
        <div class="panel-head">
            <div>
                <h3>Relatórios</h3>
                <p class="muted">Painel analítico com filtros, gráficos e exportações.</p>
            </div>
            <div style="display:flex; gap:8px; flex-wrap:wrap;">
                <button onclick="admin.loadReports()" class="btn">Atualizar</button>
                <button onclick="admin.exportReport('csv')" class="btn btn-sec">CSV</button>
                <button onclick="admin.exportReport('excel')" class="btn btn-sec">Excel</button>
                <button onclick="admin.exportReport('pdf')" class="btn btn-sec">PDF</button>
            </div>
        </div>
        <div class="panel-grid">
            <div class="panel-block">
                <label>De</label>
                <input type="date" id="report-from">
            </div>
            <div class="panel-block">
                <label>Até</label>
                <input type="date" id="report-to">
            </div>
            <div class="panel-block">
                <label>Status do pedido</label>
                <select id="report-status">
                    <option value="">Todos</option>
                    <option value="novo">Novo</option>
                    <option value="pago">Pago</option>
                    <option value="em_preparo">Em preparo</option>
                    <option value="saiu_para_entrega">Saiu para entrega</option>
                    <option value="entregue">Entregue</option>
                    <option value="finalizado">Finalizado</option>
                </select>
            </div>
            <div class="panel-block">
                <label>Forma de pagamento</label>
                <select id="report-payment-method">
                    <option value="">Todas</option>
                    <option value="pix">PIX</option>
                    <option value="cartao">Cartão</option>
                    <option value="dinheiro">Dinheiro</option>
                    <option value="mercadopago">Mercado Pago</option>
                </select>
            </div>
            <div class="panel-block">
                <label>Categoria</label>
                <select id="report-category">
                    <option value="">Todas</option>
                </select>
            </div>
            <div class="panel-block">
                <label>Motorista</label>
                <input type="text" id="report-driver" placeholder="Nome do motorista">
            </div>
            <div class="panel-block">
                <label>Tipo de entrega</label>
                <select id="report-delivery-type">
                    <option value="">Todos</option>
                    <option value="delivery">Delivery</option>
                    <option value="retirada">Retirada</option>
                </select>
            </div>
            <div class="panel-block" style="display:flex; align-items:flex-end; gap:8px;">
                <button class="btn" onclick="applyReportsFilters()">Aplicar Filtros</button>
                <button class="btn btn-sec" onclick="resetReportsFilters()">Limpar</button>
            </div>
        </div>
        <div class="kpi-grid" style="margin-top: 16px;">
            <div class="kpi-card">
                <h3>Faturamento Total</h3>
                <p id="report-revenue">R$ 0,00</p>
            </div>
            <div class="kpi-card">
                <h3>Total de Pedidos</h3>
                <p id="report-orders">0</p>
            </div>
            <div class="kpi-card">
                <h3>Ticket Médio</h3>
                <p id="report-avg-ticket">R$ 0,00</p>
            </div>
            <div class="kpi-card">
                <h3>Clientes Novos</h3>
                <p id="report-new-customers">0</p>
            </div>
        </div>

        <div class="panel-grid" style="margin-top: 10px; grid-template-columns: repeat(2, minmax(0, 1fr));">
            <div class="panel-block">
                <h4>Vendas por período</h4>
                <div class="report-chart-box">
                    <canvas id="report-line-chart"></canvas>
                </div>
            </div>
            <div class="panel-block">
                <h4>Produtos mais vendidos</h4>
                <div class="report-chart-box">
                    <canvas id="report-bar-chart"></canvas>
                </div>
            </div>
            <div class="panel-block">
                <h4>Formas de pagamento</h4>
                <div class="report-chart-box">
                    <canvas id="report-pie-chart"></canvas>
                </div>
            </div>
            <div class="panel-block">
                <h4>Comparativo mensal</h4>
                <div class="report-chart-box">
                    <canvas id="report-monthly-chart"></canvas>
                </div>
            </div>
        </div>

        <div class="panel-grid" style="margin-top: 10px;">
            <div class="panel-block">
                <h4>Pedidos por status</h4>
                <div id="report-status-list" class="report-list"></div>
            </div>
            <div class="panel-block">
                <h4>Top produtos</h4>
                <div id="report-products-list" class="report-list"></div>
            </div>
        </div>
    </div>
</div>