<div id="view-settings" class="view-section section-page">
    <div class="panel-card">
        <div class="panel-head">
            <div>
                <h3>Configurações Gerais</h3>
                <p class="muted">Parâmetros principais do SaaS de delivery.</p>
            </div>
            <button onclick="admin.saveSettings()" class="btn btn-success">Salvar Alterações</button>
        </div>
        <div class="kpi-grid" style="margin-bottom:12px;">
            <div class="kpi-card">
                <h3>Loja configurada</h3>
                <p id="settings-kpi-name">-</p>
            </div>
            <div class="kpi-card">
                <h3>WhatsApp principal</h3>
                <p id="settings-kpi-whatsapp">-</p>
            </div>
            <div class="kpi-card">
                <h3>Taxa padrão</h3>
                <p id="settings-kpi-fee">R$ 0,00</p>
            </div>
        </div>
        <div class="panel-grid">
            <div class="panel-block">
                <label>Nome do Restaurante</label>
                <input type="text" id="conf-name">
                <label>WhatsApp (apenas números)</label>
                <input type="text" id="conf-whatsapp">
            </div>
            <div class="panel-block">
                <label>Taxa de entrega (R$)</label>
                <input type="number" step="0.01" id="conf-delivery-fee">
                <label>URL Logo</label>
                <input type="text" id="conf-logo">
            </div>
            <div class="panel-block">
                <label>Favicon (ícone da aba)</label>
                <div class="input-group">
                    <input type="text" id="conf-favicon" placeholder="URL do favicon">
                    <input type="file" id="upload-favicon" accept="image/x-icon,image/png,image/jpeg,image/gif" style="display: none;">
                    <button type="button" onclick="document.getElementById('upload-favicon').click()" class="btn btn-outline-secondary">
                        <i class="fa-solid fa-upload"></i> Upload
                    </button>
                </div>
                <div class="image-preview" style="margin-top: 8px;">
                    <img id="favicon-preview" class="image-preview" alt="Favicon preview" style="display:none; max-width: 32px; max-height: 32px;">
                    <div id="favicon-preview-placeholder" class="image-placeholder">
                        <i class="fa-solid fa-image"></i>
                        <span>Sem favicon</span>
                    </div>
                    <small id="favicon-preview-error" class="preview-error" style="display:none;">Não foi possível carregar a imagem.</small>
                </div>
            </div>
        </div>
    </div>

    <div class="panel-card">
        <div class="panel-head">
            <div>
                <h3>Importação de Produtos</h3>
                <p class="muted">Importe produtos em massa através de arquivo CSV/Excel.</p>
            </div>
        </div>
        <div class="panel-block">
            <label>Arquivo CSV/Excel</label>
            <div class="input-group">
                <input type="file" id="import-products-file" accept=".csv,.xlsx,.xls" style="display: none;">
                <button type="button" onclick="document.getElementById('import-products-file').click()" class="btn btn-outline-primary">
                    <i class="fa-solid fa-file-csv"></i> Selecionar Arquivo
                </button>
                <span id="import-file-name" class="muted" style="margin-left: 10px;"></span>
            </div>
            <div style="margin-top: 10px;">
                <button onclick="admin.importProducts()" class="btn btn-success" id="import-btn" disabled>
                    <i class="fa-solid fa-upload"></i> Importar Produtos
                </button>
                <button onclick="admin.downloadProductTemplate()" class="btn btn-outline-secondary" style="margin-left: 10px;">
                    <i class="fa-solid fa-download"></i> Baixar Modelo CSV
                </button>
            </div>
        </div>
        <div class="panel-block">
            <h4>Instruções para o arquivo CSV:</h4>
            <ul style="margin-top: 8px; padding-left: 20px;">
                <li><strong>Colunas obrigatórias:</strong> name, price</li>
                <li><strong>Colunas opcionais:</strong> description, ingredients, sku, image_url, category_name, stock, active</li>
                <li><strong>Formato:</strong> CSV com separador vírgula (,)</li>
                <li><strong>Categoria:</strong> Use o nome exato da categoria ou deixe vazio</li>
                <li><strong>Ativo:</strong> Use 1 para ativo, 0 para inativo (padrão: 1)</li>
                <li><strong>Estoque:</strong> Número inteiro (padrão: 0)</li>
                <li><strong>Preço:</strong> Use ponto como separador decimal (ex: 15.90)</li>
            </ul>
        </div>
        <div id="import-results" style="display: none; margin-top: 15px;">
            <div class="alert alert-success" id="import-success">
                <h5>Importação concluída!</h5>
                <p id="import-success-text"></p>
            </div>
            <div class="alert alert-danger" id="import-error" style="display: none;">
                <h5>Erros encontrados:</h5>
                <ul id="import-error-list"></ul>
            </div>
        </div>
    </div>

    <div class="printer-config-card">
        <div class="printer-config-header">
            <h3><i class="fa-solid fa-print"></i> Impressora Térmica</h3>
            <span id="printer-status" class="printer-status offline">
                <span class="printer-status-dot"></span>
                <span id="printer-status-text">Não configurada</span>
            </span>
        </div>
        <div class="panel-grid">
            <div class="panel-block">
                <label>Dispositivo da Impressora</label>
                <select id="printer-device">
                    <option value="">Selecione um dispositivo</option>
                </select>
                <small class="muted">Dispositivos USB detectados no sistema</small>
            </div>
            <div class="panel-block">
                <label>Largura do Papel</label>
                <select id="printer-width">
                    <option value="58">58mm (Padrão)</option>
                    <option value="80">80mm</option>
                </select>
            </div>
        </div>
        <div class="printer-actions">
            <button onclick="admin.listPrinters()" class="btn btn-outline-primary">
                <i class="fa-solid fa-sync"></i> Atualizar Dispositivos
            </button>
            <button onclick="admin.testPrinter()" class="btn btn-outline-secondary">
                <i class="fa-solid fa-print"></i> Testar Impressão
            </button>
            <button onclick="admin.savePrinterConfig()" class="btn btn-success">
                <i class="fa-solid fa-save"></i> Salvar Configuração
            </button>
            <button onclick="admin.removePrinterConfig()" class="btn btn-danger" style="margin-left: auto;">
                <i class="fa-solid fa-trash"></i> Remover
            </button>
        </div>
    </div>

    <div class="panel-card">
        <div class="panel-head">
            <div>
                <h3>Notificações</h3>
                <p class="muted">Configurações de alerta sonoro para novos pedidos.</p>
            </div>
        </div>
        <div class="panel-grid">
            <div class="panel-block">
                <label>Notificações Sonoras</label>
                <div class="toggle-switch">
                    <input type="checkbox" id="sound-enabled-toggle" onchange="admin.toggleSound()">
                    <label for="sound-enabled-toggle" class="toggle-label">
                        <span class="toggle-slider"></span>
                    </label>
                    <span id="sound-status-text" class="toggle-text">Desativado</span>
                </div>
                <small class="muted">Ative para tocar som quando novos pedidos chegarem</small>
            </div>
            <div class="panel-block">
                <label>Testar Som</label>
                <button onclick="admin.testNotificationSound()" class="btn btn-outline-primary">
                    <i class="fa-solid fa-volume-up"></i> Tocar Som de Teste
                </button>
            </div>
            <div class="panel-block">
                <label>Simular Notificação de Pedido</label>
                <button onclick="admin.simulateNewOrder()" class="btn btn-outline-warning">
                    <i class="fa-solid fa-bell"></i> Testar Notificação Completa
                </button>
                <small class="muted">Simula chegada de novo pedido com modal e som</small>
            </div>
        </div>
    </div>
</div>
        <div style="margin-top: 16px; padding: 12px; background: #f8fafc; border-radius: 8px; border: 1px solid #e2e8f0;">
            <p class="muted" style="margin: 0;">
                <i class="fa-solid fa-info-circle"></i>
                <strong>Desktop ID:</strong> <span id="desktop-id">-</span><br>
                <small>Esta configuração é específica para este desktop. Cada computador precisa configurar sua própria impressora.</small>
            </p>
        </div>
    </div>
</div>