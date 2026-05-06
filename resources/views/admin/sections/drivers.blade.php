<div id="view-drivers" class="view-section section-page">
    <div class="panel-card">
        <div class="kpi-grid" style="margin-bottom:12px;">
            <div class="kpi-card">
                <h3>Total de motoristas</h3>
                <p id="drivers-kpi-total">0</p>
            </div>
            <div class="kpi-card">
                <h3>Online</h3>
                <p id="drivers-kpi-online">0</p>
            </div>
            <div class="kpi-card">
                <h3>Entregas (página)</h3>
                <p id="drivers-kpi-deliveries">0</p>
            </div>
        </div>
        <div class="kpi-grid" style="margin-bottom:12px;">
            <div class="kpi-card"><h3>Motoristas ativos</h3><p id="drivers-kpi-active">0</p></div>
            <div class="kpi-card"><h3>Média de entregas</h3><p id="drivers-kpi-avg">0,0</p></div>
            <div class="kpi-card"><h3>Período operacional</h3><p id="drivers-kpi-period">7 dias</p></div>
        </div>
        <div class="panel-block" style="margin-bottom:12px;">
            <h4>Ranking de Entregas por Motorista (Página)</h4>
            <canvas id="drivers-summary-chart" height="120" style="display:none;"></canvas>
        </div>
        <div class="panel-head">
            <div>
                <h3>Motoristas</h3>
                <p class="muted">Gerencie motoristas e acompanhe suas entregas.</p>
            </div>
            <div style="display:flex; gap:8px; align-items:flex-end;">
                <div class="ops-period-filter">
                    <label for="drivers-period-filter">Período</label>
                    <select id="drivers-period-filter" onchange="admin.onOpsPeriodChange('drivers', this.value)">
                        <option value="today">Hoje</option>
                        <option value="7d">7 dias</option>
                        <option value="30d">30 dias</option>
                    </select>
                </div>
                <div class="btn-group">
                    <button class="btn btn-sec" onclick="admin.generateDriverReport('daily')">Relatório Diário</button>
                    <button class="btn btn-sec" onclick="admin.generateDriverReport('weekly')">Relatório Semanal</button>
                    <button class="btn btn-sec" onclick="admin.generateDriverReport('monthly')">Relatório Mensal</button>
                </div>
                <button class="btn btn-primary" onclick="admin.openDriverModal()">+ Novo Motorista</button>
            </div>
        </div>
        <div class="panel-grid" style="grid-template-columns: repeat(4, minmax(0, 1fr)); margin-bottom:10px;">
            <div class="panel-block">
                <label>Busca</label>
                <input type="text" id="drivers-search" placeholder="Nome, telefone, veículo...">
            </div>
            <div class="panel-block">
                <label>Online</label>
                <select id="drivers-online-filter">
                    <option value="">Todos</option>
                    <option value="1">Online</option>
                    <option value="0">Offline</option>
                </select>
            </div>
            <div class="panel-block">
                <label>Status</label>
                <select id="drivers-active-filter">
                    <option value="">Todos</option>
                    <option value="1">Ativo</option>
                    <option value="0">Inativo</option>
                </select>
            </div>
            <div class="panel-block" style="display:flex; align-items:flex-end; gap:8px;">
                <button class="btn" onclick="admin.loadDrivers(1)">Aplicar</button>
                <button class="btn btn-sec" onclick="admin.resetDriversFilters()">Limpar</button>
            </div>
        </div>
        <div class="table-responsive">
            <table class="data-table" id="drivers-table">
                <thead>
                    <tr>
                        <th>Nome</th>
                        <th>Telefone</th>
                        <th>Veículo</th>
                        <th>Comissão</th>
                        <th>Status</th>
                        <th>Online</th>
                        <th>Entregas</th>
                        <th>Valor Total</th>
                        <th>Comissão Devida</th>
                        <th>Ações</th>
                    </tr>
                </thead>
                <tbody id="drivers-table-body">
                    <!-- Linhas da tabela serão inseridas aqui -->
                </tbody>
            </table>
        </div>
        <div class="table-pagination" id="drivers-pagination"></div>
    </div>
</div>
