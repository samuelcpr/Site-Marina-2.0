<div id="view-whatsapp" class="view-section section-page">
    <div class="panel-card">
        <div class="panel-head">
            <div>
                <h3>Central WhatsApp</h3>
                <p class="muted">Inbox operacional com conversas iniciadas pelos clientes e monitoramento de consumo da API.</p>
            </div>
            <div style="display:flex; gap:8px;">
                <button onclick="admin.loadWhatsappInbox(1)" class="btn">Sincronizar inbox</button>
                <button onclick="admin.saveWhatsapp()" class="btn btn-primary">Salvar credenciais</button>
            </div>
        </div>
        <div class="kpi-grid" style="margin-bottom:12px;">
            <div class="kpi-card"><h3>Status da integração</h3><p id="wa-kpi-config">Não configurado</p></div>
            <div class="kpi-card"><h3>Número ativo</h3><p id="wa-kpi-phone">-</p></div>
            <div class="kpi-card"><h3>Última atualização</h3><p id="wa-kpi-updated">-</p></div>
        </div>
        <div class="kpi-grid" style="margin-bottom:12px;">
            <div class="kpi-card"><h3>Conversas no inbox</h3><p id="wa-kpi-conversations">0</p></div>
            <div class="kpi-card"><h3>Inbound (lista)</h3><p id="wa-kpi-inbound">0</p></div>
            <div class="kpi-card"><h3>Outbound (lista)</h3><p id="wa-kpi-outbound">0</p></div>
        </div>
        <div class="kpi-grid" style="margin-bottom:12px;">
            <div class="kpi-card"><h3>Chamadas API (dia)</h3><p id="wa-kpi-api-calls">0</p></div>
            <div class="kpi-card"><h3>Mensagens enviadas (dia)</h3><p id="wa-kpi-api-sent">0</p></div>
            <div class="kpi-card"><h3>Taxa resposta estimada</h3><p id="wa-kpi-response">0%</p></div>
        </div>

        <div class="panel-grid" style="margin-bottom:12px;">
            <div class="panel-block">
                <label>Token</label>
                <input type="text" id="wa-token" placeholder="WHATSAPP_TOKEN">
            </div>
            <div class="panel-block">
                <label>Phone Number ID</label>
                <input type="text" id="wa-phone-id" placeholder="WHATSAPP_PHONE_NUMBER_ID">
            </div>
            <div class="panel-block" style="grid-column: 1 / -1;">
                <label>Telefone do remetente (ex: 5511999999999)</label>
                <input type="text" id="wa-phone-number" placeholder="5511999999999">
            </div>
        </div>

        <div class="chat-shell">
            <aside class="chat-list">
                <div class="chat-list-header">
                    Conversas WhatsApp
                    <label style="font-size:12px; display:flex; gap:6px; align-items:center;">
                        <input type="checkbox" id="wa-show-archived" onchange="admin.loadWhatsappInbox(1)">
                        Mostrar arquivadas
                    </label>
                </div>
                <div style="padding:10px; border-bottom:1px solid #eef2f7; display:flex; gap:8px;">
                    <input type="text" id="wa-chat-search" placeholder="Buscar cliente..." style="flex:1;">
                    <button class="btn btn-sec" onclick="admin.loadWhatsappInbox(1)">Buscar</button>
                </div>
                <div id="wa-chat-list" class="chat-list-body"></div>
                <div class="table-pagination" id="wa-chat-pagination" style="padding:8px;"></div>
            </aside>

            <section class="chat-thread">
                <div class="chat-thread-header">
                    <span id="wa-chat-header">Selecione uma conversa</span>
                    <div class="chat-actions">
                        <button class="btn" onclick="admin.archiveWhatsappChat()">Arquivar</button>
                        <button class="btn" onclick="admin.deleteWhatsappChat()">Excluir</button>
                        <button class="btn" onclick="admin.reportWhatsappChat()">PDF</button>
                    </div>
                </div>
                <div id="wa-chat-messages" class="chat-thread-body"></div>
                <div class="chat-thread-input">
                    <input type="text" id="wa-chat-text" placeholder="Digite a mensagem para o cliente">
                    <button class="btn btn-primary" onclick="admin.sendWhatsappMessage()">Enviar</button>
                </div>
            </section>
        </div>

        <div class="panel-block" style="margin-top:12px;">
            <h4>Estratégia de operação WhatsApp API</h4>
            <div class="report-list">
                <div class="report-list-item"><span>Entrada</span><strong>Conversa iniciada pelo cliente no chat vira ticket no inbox</strong></div>
                <div class="report-list-item"><span>Atendimento</span><strong>Resposta do operador envia evento de saída e contabiliza consumo</strong></div>
                <div class="report-list-item"><span>Métricas</span><strong>Chamadas API, mensagens enviadas e taxa de resposta monitoradas por dia</strong></div>
                <div class="report-list-item"><span>Próximo passo</span><strong>Conectar endpoint oficial Cloud API para envio real via token/phone_id</strong></div>
            </div>
        </div>
    </div>
</div>
