<div id="view-backup" class="view-section section-page">
    <div class="panel-card">
        <div class="panel-head">
            <div>
                <h3>🖥️ Desenvolvimento Local / Backup</h3>
                <p class="muted">Configure o sistema para rodar localmente consumindo o banco remoto da HostGator.</p>
            </div>
            <div>
                <button onclick="admin.cleanupOldBuilds()" class="btn btn-secondary" style="margin-right:8px;">Excluir Antigos</button>
                <button onclick="admin.clearBuildCache()" class="btn btn-secondary" style="margin-right:8px;">Limpar Cache</button>
                <button onclick="admin.generateBuild()" class="btn btn-primary">Gerar Build Local</button>
            </div>
        </div>

        <!-- Instruções de Uso -->
        <div class="panel-block" style="margin-bottom:20px; background: #f8f9fa; border-radius: 8px; padding: 16px;">
            <h4 style="margin-bottom:12px; color: #2c3e50;">📋 Como usar:</h4>
            <ol style="margin: 0; padding-left: 20px; color: #555;">
                <li><strong>Configure as credenciais</strong> do banco remoto da HostGator (já preenchidas)</li>
                <li><strong>Selecione "desenvolvimento (local)"</strong> como ambiente</li>
                <li><strong>Defina a URL</strong> como <code>http://localhost:8000</code></li>
                <li><strong>Clique em "Gerar Build Local"</strong> para baixar os arquivos</li>
                <li><strong>Execute localmente</strong>: <code>php artisan serve --host=localhost --port=8000</code></li>
            </ol>
            <p style="margin-top: 12px; color: #e74c3c;"><strong>⚠️ Importante:</strong> O sistema local consumirá dados reais do banco remoto. Tenha cuidado com alterações!</p>
        </div>
        <div class="panel-grid">
            <div class="panel-block">
                <label>Host do banco</label>
                <input type="text" id="bk-db-host" placeholder="localhost" value="{{ config('database.connections.mysql.host', env('DB_HOST', 'localhost')) }}">
            </div>
            <div class="panel-block">
                <label>Nome do banco</label>
                <input type="text" id="bk-db-name" placeholder="sistem_gormet" value="{{ config('database.connections.mysql.database', env('DB_DATABASE', '')) }}">
            </div>
            <div class="panel-block">
                <label>Usuário</label>
                <input type="text" id="bk-db-user" placeholder="root" value="{{ config('database.connections.mysql.username', env('DB_USERNAME', 'root')) }}">
            </div>
            <div class="panel-block">
                <label>Senha</label>
                <input type="text" id="bk-db-pass" placeholder="" value="{{ config('database.connections.mysql.password', env('DB_PASSWORD', '')) }}">
            </div>
            <div class="panel-block">
                <label>Porta</label>
                <input type="number" id="bk-db-port" placeholder="3306" value="{{ config('database.connections.mysql.port', env('DB_PORT', '3306')) }}">
            </div>
            <div class="panel-block">
                <label>Ambiente</label>
                <select id="bk-env">
                    <option value="local">desenvolvimento (local)</option>
                    <option value="production">produção</option>
                    <option value="staging">homologação</option>
                </select>
            </div>
            <div class="panel-block">
                <label>URL do sistema</label>
                <input type="text" id="bk-url" placeholder="http://localhost:8000" value="{{ config('app.url', url('/')) }}">
            </div>
            <div class="panel-block">
                <label>Nome do projeto</label>
                <input type="text" id="bk-project" placeholder="Gourmet System" value="Gourmet System">
            </div>
        </div>

        <div class="panel-block backup-options">
            <label class="checkbox-inline">
                <input type="checkbox" id="bk-include-db" checked>
                <span>Gerar backup do banco junto com o build</span>
            </label>
            <p class="muted">Desmarque se quiser gerar apenas os arquivos do sistema, sem o SQL.</p>
        </div>

        <!-- Resultado do Build Atual -->
        <div id="backup-result" class="panel-block" style="margin-bottom:20px; display:none;"></div>

        <!-- Lista de Builds -->
        <div class="panel-block">
            <h4 style="margin-bottom:12px;">Builds Anteriores</h4>
            <div id="builds-list" class="builds-container">
                <div class="loading">Carregando builds...</div>
            </div>
        </div>
    </div>
</div>

<script>
    document.addEventListener('DOMContentLoaded', function() {
        // Inicializar seção backup quando ela for ativada
        const observer = new MutationObserver(function(mutations) {
            mutations.forEach(function(mutation) {
                if (mutation.type === 'attributes' && mutation.attributeName === 'class') {
                    const target = mutation.target;
                    if (target.id === 'view-backup' && target.classList.contains('active')) {
                        admin.initBackupSection();
                    }
                }
            });
        });

        const backupView = document.getElementById('view-backup');
        if (backupView) {
            observer.observe(backupView, {
                attributes: true,
                attributeFilter: ['class']
            });
        }
    });
</script>

<style>
    .backup-options {
        margin-top: 16px;
    }

    .checkbox-inline {
        display: inline-flex;
        align-items: center;
        gap: 10px;
        font-weight: 600;
        color: #1f2937;
        cursor: pointer;
    }

    .checkbox-inline input {
        width: 18px;
        height: 18px;
        margin: 0;
    }

    .backup-options .muted {
        margin-top: 8px;
    }

    .builds-container {
        max-height: 600px;
        overflow-y: auto;
    }

    .build-item {
        border: 1px solid #e1e5e9;
        border-radius: 8px;
        padding: 16px;
        margin-bottom: 12px;
        background: #fff;
    }

    .builds-toolbar {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 12px;
        margin-bottom: 16px;
        padding: 12px 14px;
        border: 1px solid #e5e7eb;
        border-radius: 8px;
        background: #f9fafb;
    }

    .build-select-row {
        display: inline-flex;
        align-items: center;
        gap: 10px;
    }

    .build-select-row input {
        width: 16px;
        height: 16px;
        margin: 0;
    }

    .build-item.success {
        border-color: #10b981;
        background: #f0fdf4;
    }

    .build-item.error {
        border-color: #ef4444;
        background: #fef2f2;
    }

    .build-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-bottom: 8px;
    }

    .build-id {
        font-weight: 600;
        color: #1f2937;
    }

    .build-date {
        color: #6b7280;
        font-size: 14px;
    }

    .build-status {
        display: flex;
        gap: 8px;
        margin-bottom: 12px;
    }

    .status-badge {
        padding: 4px 8px;
        border-radius: 4px;
        font-size: 12px;
        font-weight: 500;
    }

    .status-success {
        background: #dcfce7;
        color: #166534;
    }

    .status-error {
        background: #fee2e2;
        color: #991b1b;
    }

    .status-pending {
        background: #fef3c7;
        color: #92400e;
    }

    .build-files {
        display: flex;
        flex-wrap: wrap;
        gap: 8px;
    }

    .file-link {
        display: inline-flex;
        align-items: center;
        padding: 6px 12px;
        background: #f3f4f6;
        border-radius: 6px;
        text-decoration: none;
        color: #374151;
        font-size: 14px;
        transition: background 0.2s;
    }

    .file-link:hover {
        background: #e5e7eb;
        color: #1f2937;
    }

    .file-link i {
        margin-right: 6px;
    }

    .build-actions {
        margin-top: 12px;
        display: flex;
        gap: 8px;
    }

    .btn-small {
        padding: 6px 12px;
        font-size: 14px;
        border-radius: 4px;
        border: none;
        cursor: pointer;
        transition: background 0.2s;
    }

    .btn-danger {
        background: #ef4444;
        color: white;
    }

    .btn-danger:hover {
        background: #dc2626;
    }

    .loading {
        text-align: center;
        padding: 40px;
        color: #6b7280;
    }
</style>