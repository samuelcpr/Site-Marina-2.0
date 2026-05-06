<div id="view-deliveries" class="view-section section-page">
    <div class="panel-card">
        <div class="kpi-grid" style="margin-bottom:12px;">
            <div class="kpi-card">
                <h3>Total no quadro</h3>
                <p id="deliveries-kpi-total">0</p>
            </div>
            <div class="kpi-card">
                <h3>Sem motorista</h3>
                <p id="deliveries-kpi-unassigned">0</p>
            </div>
            <div class="kpi-card">
                <h3>Saiu para entrega</h3>
                <p id="deliveries-kpi-onroute">0</p>
            </div>
        </div>
        <div class="kpi-grid" style="margin-bottom:12px;">
            <div class="kpi-card"><h3>Taxa de atribuição</h3><p id="deliveries-kpi-assigned">0%</p></div>
            <div class="kpi-card"><h3>Taxa de conclusão</h3><p id="deliveries-kpi-completed">0%</p></div>
            <div class="kpi-card"><h3>Período operacional</h3><p id="deliveries-kpi-period">7 dias</p></div>
        </div>

        <div class="panel-head">
            <div>
                <h3>Entregas</h3>
                <p class="muted">Despacho de pedidos e vínculo com motorista.</p>
            </div>
            <div style="display:flex; gap:8px; align-items:flex-end;">
                <div class="ops-period-filter">
                    <label for="deliveries-period-filter">Período</label>
                    <select id="deliveries-period-filter" onchange="admin.onOpsPeriodChange('deliveries', this.value)">
                        <option value="today">Hoje</option>
                        <option value="7d">7 dias</option>
                        <option value="30d">30 dias</option>
                    </select>
                </div>
                <button class="btn" onclick="admin.loadDeliveries(1)">Atualizar</button>
            </div>
        </div>
        <div class="panel-grid" style="grid-template-columns: repeat(4, minmax(0, 1fr)); margin-bottom:10px;">
            <div class="panel-block">
                <label>Busca</label>
                <input type="text" id="deliveries-search" placeholder="Código, cliente, endereço...">
            </div>
            <div class="panel-block">
                <label>Status</label>
                <select id="deliveries-status-filter">
                    <option value="">Todos</option>
                    <option value="novo">Novo</option>
                    <option value="em_preparo">Em preparo</option>
                    <option value="saiu_para_entrega" selected>Saiu para entrega</option>
                    <option value="entregue">Entregue</option>
                    <option value="finalizado">Finalizado</option>
                </select>
            </div>
            <div class="panel-block">
                <label>Motorista</label>
                <select id="deliveries-driver-filter"></select>
            </div>
            <div class="panel-block" style="display:flex; align-items:flex-end; gap:8px;">
                <button class="btn" onclick="admin.loadDeliveries(1)">Aplicar</button>
                <button class="btn btn-sec" onclick="admin.resetDeliveriesFilters()">Limpar</button>
            </div>
        </div>
        <div id="deliveries-wall" class="deliveries-wall">
            <!-- Cartões de entregas serão inseridos aqui -->
        </div>
        <div class="table-pagination" id="deliveries-pagination"></div>
    </div>
</div>
