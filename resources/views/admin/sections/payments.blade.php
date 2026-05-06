<div id="view-payments" class="view-section section-page">
    <div class="panel-card">
        <div class="panel-head">
            <div>
                <h3>Pagamentos</h3>
                <p class="muted">Resumo financeiro e configuração de métodos.</p>
            </div>
            <div style="display:flex; gap:8px;">
                <button onclick="admin.testPayment()" class="btn btn-primary">Testar preferência</button>
            </div>
        </div>
        <div class="kpi-grid" style="margin-bottom:12px;">
            <div class="kpi-card">
                <h3>Taxa de aprovação</h3>
                <p id="payments-kpi-approval">0%</p>
            </div>
            <div class="kpi-card">
                <h3>Valor médio pedido</h3>
                <p id="payments-kpi-avg">R$ 0,00</p>
            </div>
            <div class="kpi-card">
                <h3>Método líder</h3>
                <p id="payments-kpi-top-method">-</p>
            </div>
        </div>
        <div class="panel-grid" style="margin-bottom:12px;">
            <div class="panel-block">
                <label>Período inicial</label>
                <input type="date" id="payments-from">
            </div>
            <div class="panel-block">
                <label>Período final</label>
                <input type="date" id="payments-to">
            </div>
            <div class="panel-block">
                <label>&nbsp;</label>
                <button onclick="admin.loadPaymentsSummary()" class="btn btn-primary">Aplicar filtro</button>
            </div>
        </div>
        <div class="kpi-grid" style="margin-bottom:12px;">
            <div class="kpi-card">
                <h3>Total pedidos</h3>
                <p id="payments-kpi-orders">0</p>
            </div>
            <div class="kpi-card">
                <h3>Total recebido</h3>
                <p id="payments-kpi-total">R$ 0,00</p>
            </div>
            <div class="kpi-card">
                <h3>Pagos / Pendentes</h3>
                <p id="payments-kpi-status">0 / 0</p>
            </div>
        </div>
        <div class="panel-grid">
            <div class="panel-block">
                <h4>Métodos de pagamento</h4>
                <div id="payments-methods-list" class="report-list"></div>
            </div>
            <div class="panel-block">
                <h4>Configurações</h4>
                <label><input type="checkbox" id="payment-pix-active"> PIX ativo</label>
                <label><input type="checkbox" id="payment-card-active"> Cartão ativo</label>
                <label><input type="checkbox" id="payment-cash-active"> Dinheiro ativo</label>
                <label><input type="checkbox" id="payment-mp-active"> Mercado Pago ativo</label>
                <label>Chave PIX</label>
                <input type="text" id="payment-pix-key" placeholder="sua-chave-pix">
                <button onclick="admin.savePaymentSettings()" class="btn btn-primary" style="margin-top:8px;">Salvar métodos</button>
            </div>
        </div>
        <label>Access Token</label>
        <input type="text" id="mp-token" placeholder="MP_ACCESS_TOKEN">
    </div>

    <!-- Seção de Backup -->
    <div class="panel-card" style="margin-top: 20px;">
        <div class="panel-head">
            <div>
                <h3>Gerar Backup para Produção</h3>
                <p class="muted">Crie um arquivo ZIP do projeto configurado para hospedagem HostGator.</p>
            </div>
        </div>

        <div class="panel-grid">
            <div class="panel-block">
                <h4>Configurações do Banco de Dados</h4>
                <label>Host do Banco</label>
                <input type="text" id="backup-db-host" placeholder="localhost" value="localhost">

                <label>Porta do Banco</label>
                <input type="text" id="backup-db-port" placeholder="3306" value="3306">

                <label>Nome do Banco</label>
                <input type="text" id="backup-db-name" placeholder="gourmet_db">

                <label>Usuário do Banco</label>
                <input type="text" id="backup-db-user" placeholder="root">

                <label>Senha do Banco</label>
                <input type="password" id="backup-db-password" placeholder="••••••••">
            </div>

            <div class="panel-block">
                <h4>Configurações da Hospedagem</h4>
                <label>URL da Hospedagem</label>
                <input type="text" id="backup-site-url" placeholder="https://seusite.com">

                <button onclick="admin.generateBackup()" class="btn btn-success" style="margin-top: 15px;">
                    <i class="fa-solid fa-download"></i> Gerar Backup ZIP
                </button>
            </div>
        </div>

        <div id="backup-progress" style="display: none; margin-top: 15px;">
            <div class="alert alert-info">
                <i class="fa-solid fa-spinner fa-spin"></i> Gerando backup... Por favor, aguarde.
            </div>
        </div>

        <div id="backup-result" style="display: none; margin-top: 15px;">
            <div class="alert alert-success">
                <i class="fa-solid fa-check"></i> Backup gerado com sucesso!
                <a id="backup-download-link" href="#" class="btn btn-sm btn-primary" style="margin-left: 10px;">
                    <i class="fa-solid fa-download"></i> Baixar ZIP
                </a>
            </div>
        </div>
    </div>
</div>