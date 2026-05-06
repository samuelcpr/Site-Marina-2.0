<div id="view-branding" class="view-section section-page">
    <div class="panel-card">
        <div class="panel-head">
            <div>
                <h3>Header e Banner</h3>
                <p class="muted">Configure logo, banner e suas dimensões de exibição. Defina largura, altura, posicionamento e comportamento responsivo.</p>
            </div>
            <button onclick="admin.saveBranding()" class="btn btn-primary">Salvar Header e Banner</button>
        </div>

        <div class="kpi-grid" style="margin-bottom:12px;">
            <div class="kpi-card">
                <h3>Status da logo</h3>
                <p id="branding-kpi-logo">Não definida</p>
            </div>
            <div class="kpi-card">
                <h3>Status do banner</h3>
                <p id="branding-kpi-banner">Não definido</p>
            </div>
            <div class="kpi-card">
                <h3>Última revisão</h3>
                <p id="branding-kpi-updated">-</p>
            </div>
        </div>

        <div class="panel-grid">
            <div class="panel-block">
                <h4>Logo</h4>
                <label>URL Logo</label>
                <input type="text" id="conf-brand-logo" placeholder="https://...">
                <img id="brand-logo-preview" class="image-preview logo" alt="Pré-visualização da logo" style="display:none;">
                <div id="brand-logo-preview-placeholder" class="image-placeholder logo">🖼️ Sem imagem</div>
                <small id="brand-logo-preview-error" class="preview-error" style="display:none;">Não foi possível carregar a imagem.</small>
                <label>Upload Logo</label>
                <input type="file" id="upload-logo" accept="image/*">
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px; margin-top: 12px;">
                    <div>
                        <label>Largura da Logo (px)</label>
                        <input type="number" id="conf-logo-width" placeholder="200" min="50" max="500">
                    </div>
                    <div>
                        <label>Altura da Logo (px)</label>
                        <input type="number" id="conf-logo-height" placeholder="80" min="30" max="300">
                    </div>
                </div>
                <div style="margin-top: 8px;">
                    <label>
                        <input type="checkbox" id="conf-logo-responsive"> Logo Responsiva (adapta ao tamanho do container)
                    </label>
                </div>
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px; margin-top: 12px;">
                    <div>
                        <label>Posicionamento Horizontal</label>
                        <select id="conf-logo-position">
                            <option value="left">Esquerda</option>
                            <option value="center">Centro</option>
                            <option value="right">Direita</option>
                        </select>
                    </div>
                    <div>
                        <label>Margem (px)</label>
                        <input type="number" id="conf-logo-margin" placeholder="10" min="0" max="50">
                    </div>
                </div>
            </div>

            <div class="panel-block">
                <h4>Banner</h4>
                <label>URL Banner</label>
                <input type="text" id="conf-brand-banner" placeholder="https://...">
                <img id="brand-banner-preview" class="image-preview" alt="Pré-visualização do banner" style="display:none;">
                <div id="brand-banner-preview-placeholder" class="image-placeholder">🖼️ Sem imagem</div>
                <small id="brand-banner-preview-error" class="preview-error" style="display:none;">Não foi possível carregar a imagem.</small>
                <label>Upload Banner</label>
                <input type="file" id="upload-banner" accept="image/*">
            </div>

            <div class="panel-block">
                <h4>Acompanhar Pedido</h4>
                <label>Posicionamento</label>
                <select id="conf-track-position">
                    <option value="left">Esquerda</option>
                    <option value="center">Centro</option>
                    <option value="right">Direita</option>
                    <option value="hidden">Oculto</option>
                </select>
                <small>Define onde o link "Acompanhar pedido" será exibido no header.</small>
            </div>
        </div>
    </div>
</div>