<div id="view-chat" class="view-section section-page">
    <div class="panel-card">
        <div class="panel-head">
            <div>
                <h3>Chat Interno</h3>
                <p class="muted">Conversas com clientes</p>
            </div>
            <button onclick="admin.loadChatList()" class="btn">Atualizar</button>
        </div>
        <div class="chat-container">
            <div id="chat-list" class="chat-list">
                <!-- Lista de conversas será carregada aqui -->
            </div>
            <div id="chat-messages" class="chat-messages">
                <div class="chat-placeholder">
                    <p>Selecione uma conversa para visualizar as mensagens</p>
                </div>
            </div>
        </div>
    </div>
</div>
