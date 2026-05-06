<div id="view-driverhub" class="view-section section-page">
    <div class="panel-card">
        <div class="panel-head">
            <div>
                <h3>Central do Entregador</h3>
                <p class="muted">Acesso rápido ao portal operacional dos entregadores.</p>
            </div>
            <div style="display:flex; gap:8px;">
                <button class="btn" onclick="admin.reloadDriverHub()">Atualizar portal</button>
                <a href="{{ url('/entregador') }}" target="_blank" class="btn btn-primary">Abrir em nova aba</a>
            </div>
        </div>
        <div class="kpi-grid" style="margin-bottom:12px;">
            <div class="kpi-card"><h3>Status do portal</h3><p id="driverhub-kpi-status">Online</p></div>
            <div class="kpi-card"><h3>Link ativo</h3><p id="driverhub-kpi-url">/entregador</p></div>
            <div class="kpi-card"><h3>Última checagem</h3><p id="driverhub-kpi-check">-</p></div>
        </div>
        <iframe id="driverhub-frame" class="driverhub-frame" src="{{ url('/entregador') }}" title="Central do Entregador"></iframe>
    </div>
</div>
