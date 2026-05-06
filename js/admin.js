class Admin {
    constructor() {
        this.products = [];
        this.customers = [];
        this.categories = [];
        this.categoriesAll = [];
        this.variations = [];
        this.images = [];
        this.charts = {};
        this.opsCharts = {};
        this.productsMeta = { page: 1, last_page: 1 };
        this.categoriesMeta = { page: 1, last_page: 1 };
        this.variationsMeta = { page: 1, last_page: 1 };
        this.ordersMeta = { page: 1, last_page: 1 };
        this.customersMeta = { page: 1, last_page: 1 };
        this.imagesMeta = { page: 1, last_page: 1 };
        this.stockMeta = { page: 1, last_page: 1 };
        this.stockMovements = [];
        this.couponsMeta = { page: 1, last_page: 1 };
        this.shippingMeta = { page: 1, last_page: 1 };
        this.driversMeta = { page: 1, last_page: 1 };
        this.deliveriesMeta = { page: 1, last_page: 1 };
        this.chatMeta = { page: 1, last_page: 1 };
        this.waMeta = { page: 1, last_page: 1 };
        this.opsPeriods = {
            chat: "7d",
            deliveries: "7d",
            drivers: "7d",
        };
        this.waActiveCustomer = null;
        this.waUsage = { date: "", api_calls: 0, sent_messages: 0 };
        this.saasPulseCache = { ts: 0, data: null };
        this.desktopId = this.generateDesktopId();
        this.printerConfig = null;
        this.lastOrderCount = 0;
        this.orderPollingTimer = null;
        // Ativa som por padrão se não estiver configurado
        const savedSoundEnabled = localStorage.getItem('admin_sound_enabled');
        this.soundEnabled = savedSoundEnabled === null ? true : savedSoundEnabled === 'true';
        this.newOrderModal = null;
        this.notificationAudio = null;
        this.audioUnlocked = false;
        this.activeNotifications = [];
        this.bulkSelection = {
            products: new Set(),
            categories: new Set(),
            variations: new Set(),
            coupons: new Set(),
            orders: new Set(),
        };
        this.imageSelection = new Set();
        this.imagePicker = {
            targetInputId: "",
            targetPreviewId: "",
            page: 1,
            meta: { page: 1, last_page: 1 },
        };
        this.productModalSessionId = 0;
        this.productImageUploadInFlight = 0;
        this.bootstrapPromise = null;
        this.currentView = "dashboard";
        this.pollingTimer = null;
        // this.init(); // Removido - será chamado no DOMContentLoaded
    }

    async init() {
        this.initOpsPeriodFilters();
        this.initWhatsappUsage();
        this.initPrinterSystem();
        this.updateSoundToggle();
        this.initNotificationAudio();
        this.updateNotificationPermissionUi();
        // Observação: Notification.requestPermission() exige gesto do usuário
        // (clique). É invocado em login(), testNotificationSound(),
        // simulateNewOrder() e enableNotifications().
        await this.checkAuth();
    }

    initNotificationAudio() {
        if (this.notificationAudio) return;
        try {
            const audio = new Audio('/notification.mp3');
            audio.preload = 'auto';
            audio.loop = false;
            this.notificationAudio = audio;
        } catch (error) {
            console.warn('Não foi possível inicializar áudio de notificação:', error);
        }
    }

    async unlockNotifications() {
        // Solicita permissão para notificações nativas (deve ser chamado dentro
        // de um gesto do usuário — clique em botão de login/teste).
        let permission = typeof Notification !== 'undefined' ? Notification.permission : 'denied';
        if ('Notification' in window && Notification.permission === 'default') {
            try {
                permission = await Notification.requestPermission();
            } catch (error) {
                console.warn('Falha ao solicitar permissão de notificação:', error);
            }
        }

        // Desbloqueia o autoplay do áudio com uma reprodução silenciosa.
        // Após esse "unlock", o navegador permite play() programático nas
        // próximas chegadas de pedido.
        if (!this.audioUnlocked && this.notificationAudio) {
            try {
                const previousVolume = this.notificationAudio.volume;
                this.notificationAudio.volume = 0;
                const playPromise = this.notificationAudio.play();
                if (playPromise && typeof playPromise.then === 'function') {
                    await playPromise;
                }
                this.notificationAudio.pause();
                this.notificationAudio.currentTime = 0;
                this.notificationAudio.volume = previousVolume || 1;
                this.audioUnlocked = true;
            } catch (error) {
                console.warn('Não foi possível desbloquear o áudio:', error);
            }
        }

        this.updateNotificationPermissionUi();
        return permission === 'granted';
    }

    async enableNotifications() {
        const granted = await this.unlockNotifications();
        if (granted) {
            this.showToast('Notificações ativadas!', 'success');
        } else if (typeof Notification !== 'undefined' && Notification.permission === 'denied') {
            this.showToast('Permissão de notificações bloqueada pelo navegador. Habilite nas configurações do site.', 'error');
        } else {
            this.showToast('Permissão de notificação não concedida.', 'info');
        }
    }

    updateNotificationPermissionUi() {
        const btn = document.getElementById('notif-permission-btn');
        if (!btn) return;
        const permission = typeof Notification !== 'undefined' ? Notification.permission : 'unsupported';
        if (permission === 'granted') {
            btn.style.display = 'none';
        } else if (permission === 'denied') {
            btn.style.display = '';
            btn.title = 'Permissão de notificação bloqueada — habilite manualmente nas configurações do site';
            btn.innerHTML = '<i class="fa-solid fa-bell-slash"></i>';
            btn.classList.add('btn-icon-danger');
        } else {
            btn.style.display = '';
            btn.title = 'Habilitar notificações de novos pedidos';
            btn.innerHTML = '<i class="fa-solid fa-bell"></i>';
            btn.classList.remove('btn-icon-danger');
        }
    }

    generateDesktopId() {
        let id = localStorage.getItem('admin_desktop_id');
        if (!id) {
            id = 'desktop_' + Date.now() + '_' + Math.random().toString(36).substr(2, 9);
            localStorage.setItem('admin_desktop_id', id);
        }
        return id;
    }

    initPrinterSystem() {
        this.loadPrinterConfig();
        this.registerDesktop();
        this.startOrderPolling();
    }

    playNotificationSound() {
        // Reproduz o arquivo de áudio para garantir som audível, independentemente
        // das configurações de som de notificação do sistema operacional.
        // (Esta é a abordagem usada por Gmail, Slack, Facebook etc.)
        if (this.notificationAudio) {
            try {
                this.notificationAudio.currentTime = 0;
                this.notificationAudio.volume = 1;
                const playPromise = this.notificationAudio.play();
                if (playPromise && typeof playPromise.catch === 'function') {
                    playPromise.catch((error) => {
                        console.warn('Falha ao reproduzir som de notificação. O áudio pode não ter sido desbloqueado por um gesto do usuário ainda.', error);
                    });
                }
            } catch (error) {
                console.warn('Erro ao reproduzir áudio de notificação:', error);
            }
        }

        // Mostra notificação nativa do navegador (toast do sistema operacional).
        // O som é tratado pelo elemento <audio>, então usamos silent: true para
        // evitar dois sons sobrepostos quando o SO também tocaria seu som padrão.
        if ('Notification' in window && Notification.permission === 'granted') {
            try {
                const notification = new Notification('Novo Pedido!', {
                    body: 'Um novo pedido foi recebido',
                    icon: '/favicon.ico',
                    tag: 'new-order-' + Date.now(),
                    requireInteraction: false,
                    silent: true
                });

                notification.onclick = () => {
                    window.focus();
                    notification.close();
                };

                this.activeNotifications.push(notification);
                // Fecha automaticamente após 10 segundos
                setTimeout(() => {
                    try { notification.close(); } catch (e) { /* noop */ }
                    this.activeNotifications = this.activeNotifications.filter((n) => n !== notification);
                }, 10000);
            } catch (error) {
                console.warn('Falha ao exibir notificação nativa:', error);
            }
        }
    }

    stopNotificationSound() {
        if (this.notificationAudio) {
            try {
                this.notificationAudio.pause();
                this.notificationAudio.currentTime = 0;
            } catch (error) {
                console.warn('Erro ao parar áudio de notificação:', error);
            }
        }
        if (this.activeNotifications && this.activeNotifications.length) {
            this.activeNotifications.forEach((n) => {
                try { n.close(); } catch (e) { /* noop */ }
            });
            this.activeNotifications = [];
        }
    }

    async loadPrinterConfig() {
        try {
            const response = await fetch(`/api/printer/config?desktop_id=${this.desktopId}`, {
                credentials: 'include'
            });
            const result = await response.json();
            if (result.success) {
                this.printerConfig = result.config;
                console.log('Impressora configurada:', this.printerConfig);
            }
        } catch (error) {
            console.log('Nenhuma impressora configurada para este desktop');
        }
    }

    async registerDesktop() {
        try {
            await fetch('/api/printer/register-desktop', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                credentials: 'include',
                body: JSON.stringify({ desktop_id: this.desktopId })
            });
        } catch (error) {
            console.error('Erro ao registrar desktop:', error);
        }
    }

    startOrderPolling() {
        // Polling a cada 10 segundos para novos pedidos
        this.orderPollingTimer = setInterval(async () => {
            await this.checkNewOrders();
        }, 10000);

        // Verifica imediatamente ao iniciar
        this.checkNewOrders();
    }

    async checkNewOrders() {
        try {
            const response = await fetch('/api/orders?per_page=1', {
                credentials: 'include'
            });
            const result = await response.json();
            
            if (result.success && result.meta) {
                const currentCount = result.meta.total;
                console.log('Polling pedidos - Total:', currentCount, 'Último:', this.lastOrderCount);
                
                if (this.lastOrderCount > 0 && currentCount > this.lastOrderCount) {
                    // Novo pedido detectado!
                    const newOrdersCount = currentCount - this.lastOrderCount;
                    console.log('Novo pedido detectado! Count:', newOrdersCount);
                    this.triggerNewOrderAlert(newOrdersCount);
                }
                
                this.lastOrderCount = currentCount;
            }
        } catch (error) {
            console.error('Erro ao verificar novos pedidos:', error);
        }
    }

    triggerNewOrderAlert(count) {
        console.log('triggerNewOrderAlert chamado - Sound enabled:', this.soundEnabled, 'Count:', count);
        
        // Toca alarme sonoro se habilitado
        if (this.soundEnabled) {
            console.log('Tocando som de notificação...');
            this.playNotificationSound();
        } else {
            console.log('Som desativado, não tocando');
        }

        // Mostra modal de notificação
        this.showNewOrderModal(count);

        // Se impressora configurada, imprime automaticamente
        if (this.printerConfig) {
            this.autoPrintLatestOrder();
        }
    }

    showOrderNotification(count) {
        // Método depreciado - usar showNewOrderModal
        this.showNewOrderModal(count);
    }

    showNewOrderModal(count) {
        // Remove modal existente se houver
        if (this.newOrderModal) {
            this.newOrderModal.remove();
        }

        const modal = document.createElement('div');
        modal.className = 'new-order-modal';
        modal.innerHTML = `
            <div class="new-order-modal-content">
                <div class="new-order-modal-header">
                    <div class="new-order-modal-icon">
                        <i class="fa-solid fa-bell"></i>
                    </div>
                    <h2>Novo Pedido Recebido!</h2>
                    <button class="new-order-modal-close" onclick="window.admin.closeNewOrderModal()">
                        <i class="fa-solid fa-times"></i>
                    </button>
                </div>
                <div class="new-order-modal-body">
                    <p class="new-order-modal-message">${count} novo(s) pedido(s) recebido(s)</p>
                    <div class="new-order-modal-actions">
                        <button class="btn btn-primary" onclick="window.admin.closeNewOrderModal(); window.admin.navigate('orders')">
                            <i class="fa-solid fa-list"></i> Ver Pedidos
                        </button>
                        <button class="btn btn-outline-secondary" onclick="window.admin.closeNewOrderModal(); window.admin.stopAlarm()">
                            <i class="fa-solid fa-volume-mute"></i> Parar Alarme
                        </button>
                    </div>
                </div>
            </div>
        `;

        document.body.appendChild(modal);
        this.newOrderModal = modal;

        // Auto-remove após 30 segundos
        this.modalTimeout = setTimeout(() => {
            this.closeNewOrderModal();
        }, 30000);
    }

    closeNewOrderModal() {
        if (this.newOrderModal) {
            this.newOrderModal.remove();
            this.newOrderModal = null;
        }
        if (this.modalTimeout) {
            clearTimeout(this.modalTimeout);
            this.modalTimeout = null;
        }
        this.stopAlarm();
    }

    toggleSound() {
        this.soundEnabled = !this.soundEnabled;
        localStorage.setItem('admin_sound_enabled', this.soundEnabled);
        this.updateSoundToggle();
        
        if (this.soundEnabled) {
            this.showToast('Notificações sonoras ativadas', 'success');
        } else {
            this.showToast('Notificações sonoras desativadas', 'info');
        }
    }

    updateSoundToggle() {
        const toggleBtn = document.getElementById('sound-toggle-btn');
        const toggleCheckbox = document.getElementById('sound-enabled-toggle');
        const statusText = document.getElementById('sound-status-text');
        
        if (toggleBtn) {
            if (this.soundEnabled) {
                toggleBtn.innerHTML = '<i class="fa-solid fa-volume-up"></i>';
                toggleBtn.classList.add('active');
                toggleBtn.title = 'Som ativado - Clique para desativar';
            } else {
                toggleBtn.innerHTML = '<i class="fa-solid fa-volume-mute"></i>';
                toggleBtn.classList.remove('active');
                toggleBtn.title = 'Som desativado - Clique para ativar';
            }
        }
        
        if (toggleCheckbox) {
            toggleCheckbox.checked = this.soundEnabled;
        }
        
        if (statusText) {
            statusText.textContent = this.soundEnabled ? 'Ativado' : 'Desativado';
        }
    }

    async testNotificationSound() {
        await this.unlockNotifications();
        this.playNotificationSound();
        this.showToast('Som de teste tocado!', 'success');
    }

    async simulateNewOrder() {
        console.log('Simulando novo pedido...');
        await this.unlockNotifications();
        this.triggerNewOrderAlert(1);
        this.showToast('Notificação de pedido simulada!', 'info');
    }

    stopAlarm() {
        this.stopNotificationSound();
    }

    async autoPrintLatestOrder() {
        try {
            const response = await fetch('/api/orders?per_page=1&sort_by=id&sort_dir=desc', {
                credentials: 'include'
            });
            const result = await response.json();
            
            if (result.success && result.items && result.items.length > 0) {
                const latestOrder = result.items[0];
                await this.printOrder(latestOrder.id);
            }
        } catch (error) {
            console.error('Erro ao auto-imprimir pedido:', error);
        }
    }

    async printOrder(orderId) {
        if (!this.printerConfig) {
            alert('Impressora não configurada. Configure em Configurações > Impressora.');
            return;
        }

        try {
            const response = await fetch(`/api/printer/print/${orderId}`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                credentials: 'include',
                body: JSON.stringify({ desktop_id: this.desktopId })
            });
            const result = await response.json();

            if (result.success) {
                this.showToast('Pedido impresso com sucesso!', 'success');
            } else {
                this.showToast('Erro ao imprimir: ' + result.message, 'error');
            }
        } catch (error) {
            this.showToast('Erro ao imprimir pedido', 'error');
        }
    }

    showToast(message, type = 'info') {
        const toast = document.createElement('div');
        toast.className = `toast toast-${type}`;
        toast.textContent = message;
        document.body.appendChild(toast);

        setTimeout(() => toast.remove(), 3000);
    }

    async listPrinters() {
        try {
            const response = await fetch('/api/printer/list', {
                credentials: 'include'
            });
            const result = await response.json();

            if (result.success) {
                const select = document.getElementById('printer-device');
                select.innerHTML = '<option value="">Selecione um dispositivo</option>';
                
                result.printers.forEach(printer => {
                    const option = document.createElement('option');
                    option.value = printer.path;
                    option.textContent = `${printer.path} ${printer.writable ? '(✓)' : '(✗ Sem permissão)'}`;
                    if (!printer.writable) {
                        option.disabled = true;
                    }
                    select.appendChild(option);
                });

                if (result.printers.length === 0) {
                    select.innerHTML = '<option value="">Nenhuma impressora detectada</option>';
                }

                this.showToast('Dispositivos atualizados', 'info');
            } else {
                this.showToast('Erro ao listar impressoras', 'error');
            }
        } catch (error) {
            this.showToast('Erro ao listar impressoras', 'error');
        }
    }

    async testPrinter() {
        const devicePath = document.getElementById('printer-device').value;
        const paperWidth = document.getElementById('printer-width').value;

        if (!devicePath) {
            this.showToast('Selecione um dispositivo primeiro', 'error');
            return;
        }

        try {
            const response = await fetch('/api/printer/test', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                credentials: 'include',
                body: JSON.stringify({
                    device_path: devicePath,
                    paper_width: parseInt(paperWidth)
                })
            });
            const result = await response.json();

            if (result.success) {
                this.showToast('Teste de impressão realizado!', 'success');
            } else {
                this.showToast('Erro no teste: ' + result.message, 'error');
            }
        } catch (error) {
            this.showToast('Erro ao testar impressora', 'error');
        }
    }

    async savePrinterConfig() {
        const devicePath = document.getElementById('printer-device').value;
        const paperWidth = document.getElementById('printer-width').value;

        if (!devicePath) {
            this.showToast('Selecione um dispositivo primeiro', 'error');
            return;
        }

        try {
            const response = await fetch('/api/printer/configure', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                credentials: 'include',
                body: JSON.stringify({
                    device_path: devicePath,
                    paper_width: parseInt(paperWidth),
                    desktop_id: this.desktopId
                })
            });
            const result = await response.json();

            if (result.success) {
                this.printerConfig = result.config;
                this.updatePrinterStatus(true);
                this.showToast('Impressora configurada com sucesso!', 'success');
            } else {
                this.showToast('Erro ao configurar: ' + result.message, 'error');
            }
        } catch (error) {
            this.showToast('Erro ao configurar impressora', 'error');
        }
    }

    async removePrinterConfig() {
        try {
            const response = await fetch('/api/printer/config', {
                method: 'DELETE',
                headers: { 'Content-Type': 'application/json' },
                credentials: 'include',
                body: JSON.stringify({ desktop_id: this.desktopId })
            });
            const result = await response.json();

            if (result.success) {
                this.printerConfig = null;
                this.updatePrinterStatus(false);
                this.showToast('Configuração removida', 'success');
            }
        } catch (error) {
            this.showToast('Erro ao remover configuração', 'error');
        }
    }

    updatePrinterStatus(configured) {
        const statusEl = document.getElementById('printer-status');
        const statusTextEl = document.getElementById('printer-status-text');

        if (configured) {
            statusEl.className = 'printer-status online';
            statusTextEl.textContent = 'Configurada e Online';
        } else {
            statusEl.className = 'printer-status offline';
            statusTextEl.textContent = 'Não configurada';
        }
    }

    updateDesktopIdDisplay() {
        const desktopIdEl = document.getElementById('desktop-id');
        if (desktopIdEl) {
            desktopIdEl.textContent = this.desktopId;
        }
    }

    initPrinterUI() {
        this.updateDesktopIdDisplay();
        this.updatePrinterStatus(!!this.printerConfig);
        this.updateSoundToggle();
        
        // Carrega lista de impressoras disponíveis
        this.listPrinters();
        
        // Se já tiver configuração, preenche os campos
        if (this.printerConfig) {
            const deviceSelect = document.getElementById('printer-device');
            const widthSelect = document.getElementById('printer-width');
            
            if (deviceSelect) {
                deviceSelect.value = this.printerConfig.device_path;
            }
            if (widthSelect) {
                widthSelect.value = this.printerConfig.paper_width;
            }
        }
    }

    initWhatsappUsage() {
        const key = "admin_whatsapp_usage";
        const today = new Date().toISOString().slice(0, 10);
        const saved = localStorage.getItem(key);
        if (!saved) {
            this.waUsage = { date: today, api_calls: 0, sent_messages: 0 };
            localStorage.setItem(key, JSON.stringify(this.waUsage));
            return;
        }
        try {
            const parsed = JSON.parse(saved);
            if (parsed.date !== today) {
                this.waUsage = { date: today, api_calls: 0, sent_messages: 0 };
            } else {
                this.waUsage = {
                    date: today,
                    api_calls: Number(parsed.api_calls || 0),
                    sent_messages: Number(parsed.sent_messages || 0),
                };
            }
        } catch {
            this.waUsage = { date: today, api_calls: 0, sent_messages: 0 };
        }
        localStorage.setItem(key, JSON.stringify(this.waUsage));
    }

    initOpsPeriodFilters() {
        ["chat", "deliveries", "drivers"].forEach((section) => {
            const key = `admin_ops_period_${section}`;
            const saved = localStorage.getItem(key);
            if (["today", "7d", "30d"].includes(saved)) {
                this.opsPeriods[section] = saved;
            }
            const select = document.getElementById(`${section}-period-filter`);
            if (select) {
                select.value = this.opsPeriods[section];
            }
        });
    }

    onOpsPeriodChange(section, value) {
        if (!["chat", "deliveries", "drivers"].includes(section)) return;

        const normalized = ["today", "7d", "30d"].includes(value)
            ? value
            : "7d";
        this.opsPeriods[section] = normalized;
        localStorage.setItem(`admin_ops_period_${section}`, normalized);

        if (section === "chat") {
            this.loadChatList(this.chatMeta.page || 1);
            return;
        }
        if (section === "deliveries") {
            this.loadDeliveries(this.deliveriesMeta.page || 1);
            return;
        }
        this.loadDrivers(this.driversMeta.page || 1);
    }

    isWithinOpsPeriod(dateValue, section) {
        const period = this.opsPeriods[section] || "7d";
        const date = dateValue ? new Date(dateValue) : null;
        if (!date || Number.isNaN(date.getTime())) return true;

        const now = new Date();
        const startOfToday = new Date(
            now.getFullYear(),
            now.getMonth(),
            now.getDate(),
            0,
            0,
            0,
            0,
        );

        if (period === "today") {
            return date >= startOfToday;
        }

        const days = period === "30d" ? 30 : 7;
        const threshold = new Date(now.getTime() - days * 24 * 60 * 60 * 1000);
        return date >= threshold;
    }

    filterItemsByOpsPeriod(items, section, resolver) {
        return (items || []).filter((item) =>
            this.isWithinOpsPeriod(resolver(item), section),
        );
    }

    getPeriodStartDate(period) {
        const now = new Date();

        if (period === "today") {
            return new Date(
                now.getFullYear(),
                now.getMonth(),
                now.getDate(),
                0,
                0,
                0,
                0,
            )
                .toISOString()
                .split("T")[0];
        }

        const days = period === "30d" ? 30 : 7;
        const threshold = new Date(now.getTime() - days * 24 * 60 * 60 * 1000);
        return threshold.toISOString().split("T")[0];
    }

    async checkAuth() {
        try {
            const res = await apiGet("me");
            if (res.authenticated) {
                this.setAuth(true);
                const initial = this.normalizeSection(
                    window.adminInitialSection || "dashboard",
                );
                if (initial && initial !== "dashboard") {
                    this.navigate(initial);
                } else {
                    this.navigate("dashboard");
                }
                this.bootstrap().catch((error) => {
                    console.error("Falha no bootstrap do admin:", error);
                });
            } else {
                // Mesmo sem login, ativa a seção correta para visualização
                const initial = this.normalizeSection(
                    window.adminInitialSection || "dashboard",
                );
                this.setAuth(false, initial);
                if (initial && initial !== "dashboard") {
                    this.navigate(initial);
                }
            }
        } catch (error) {
            console.error("Erro ao validar sessão do admin:", error);
            // Mesmo com erro, ativa a seção correta
            const initial = this.normalizeSection(
                window.adminInitialSection || "dashboard",
            );
            this.setAuth(false, initial);
            if (initial && initial !== "dashboard") {
                this.navigate(initial);
            }
        }
    }

    setAuth(isAuth, forceSection = null) {
        this.isAuthenticated = isAuth;
        document
            .querySelectorAll(".view-section")
            .forEach((el) => el.classList.remove("active"));
        const initialSection =
            forceSection ||
            this.normalizeSection(window.adminInitialSection || "dashboard");
        document
            .getElementById(
                isAuth
                    ? `view-${initialSection}`
                    : forceSection
                      ? `view-${forceSection}`
                      : "view-login",
            )
            .classList.add("active");
        this.updatePageHeader(
            isAuth ? initialSection : forceSection ? forceSection : "login",
        );
        if (isAuth) {
            this.setSidebarActive(initialSection, null);
            document.getElementById("logout-btn").style.display = "block";
        }
        if (!isAuth && !forceSection) {
            this.setSidebarActive("", null);
            document.getElementById("logout-btn").style.display = "none";
        }
    }

    async login() {
        try {
            const email = document.getElementById("login-email").value.trim();
            const password = document.getElementById("login-password").value;

            console.log("Tentando login com email:", email);

            if (!email) {
                alert("Por favor, digite o e-mail.");
                return;
            }

            if (!password) {
                alert("Por favor, digite a senha.");
                return;
            }

            // Solicita permissão de notificação e desbloqueia o áudio
            // dentro do gesto de clique do usuário (requisito dos navegadores).
            await this.unlockNotifications();

            // Mostrar loading
            const button = document.querySelector(
                'button[onclick*="admin.login"]',
            );
            if (button) {
                button.disabled = true;
                button.innerText = "Entrando...";
            }

            const result = await apiPost("login", { email, password });

            if (result.success) {
                console.log("Login bem-sucedido");
                this.setAuth(true);
                const initialSection = this.normalizeSection(
                    window.adminInitialSection || this.currentView || "dashboard",
                );
                this.navigate(initialSection);
                this.bootstrap().catch((error) => {
                    console.error("Falha no bootstrap do admin:", error);
                });
            } else {
                alert(
                    "Falha no login: " +
                        (result.message || "Credenciais inválidas."),
                );
            }
        } catch (err) {
            console.error("Erro no login:", err);
            alert("Erro na conexão: " + (err.message || "Tente novamente."));
        } finally {
            // Reabilitar botão
            const button = document.querySelector(
                'button[onclick*="admin.login"]',
            );
            if (button) {
                button.disabled = false;
                button.innerText = "Entrar";
            }
        }
    }

    async logout() {
        try {
            await apiPost("logout", {});
        } catch (err) {
            console.error("Erro no logout:", err);
        }
        this.setAuth(false);
        // Redirecionar para a página de login
        window.location.href = "/admin";
    }

    async bootstrap() {
        if (this.bootstrapPromise) {
            return this.bootstrapPromise;
        }

        this.bootstrapPromise = Promise.allSettled([
            this.loadSettings(),
            this.loadSaasPulse(true),
        ]);

        const results = await this.bootstrapPromise;
        this.bootstrapPromise = null;

        const failedTasks = results.filter(
            (result) => result.status === "rejected",
        );
        if (failedTasks.length) {
            console.error("Falhas ao carregar partes do admin:", failedTasks);
        }

        this.seedReportFilters();
    }

    async loadSaasPulse(force = false) {
        const pulse = document.getElementById("saas-pulse");
        if (!pulse || !this.isAuthenticated) {
            if (pulse) pulse.style.display = "none";
            return;
        }

        try {
            const now = Date.now();
            const isFresh =
                !force &&
                this.saasPulseCache.data &&
                now - Number(this.saasPulseCache.ts || 0) < 45000;

            let data = this.saasPulseCache.data;
            if (!isFresh) {
                const pulseRes = await apiGet("reports/pulse", {
                    timeoutMs: 10000,
                });
                data = pulseRes.data || {};

                this.saasPulseCache = { ts: now, data };
            }

            document.getElementById("saas-kpi-orders").innerText = String(
                data.ordersToday || 0,
            );
            document.getElementById("saas-kpi-onroute").innerText = String(
                data.onRoute || 0,
            );
            document.getElementById("saas-kpi-drivers").innerText = String(
                data.onlineDrivers || 0,
            );
            document.getElementById("saas-kpi-chat").innerText = String(
                data.activeChats || 0,
            );
            document.getElementById("saas-kpi-concluded").innerText = `${
                data.concludedRate || 0
            }%`;

            pulse.style.display = "grid";
        } catch {
            pulse.style.display = "none";
        }
    }

    async loadCategoryOptions() {
        const res = await apiGet(
            "categories?page=1&per_page=500&sort_by=name&sort_dir=asc",
        );
        this.categoriesAll = res.items || [];

        const bulkCategory = document.getElementById("bulk-category");
        if (bulkCategory) {
            const current = bulkCategory.value;
            bulkCategory.innerHTML =
                `<option value="">Todas</option>` +
                this.categoriesAll
                    .map((c) => `<option value="${c.id}">${c.name}</option>`)
                    .join("");
            bulkCategory.value = current;
        }

        const reportCategory = document.getElementById("report-category");
        if (reportCategory) {
            const current = reportCategory.value;
            reportCategory.innerHTML =
                `<option value="">Todas</option>` +
                this.categoriesAll
                    .map((c) => `<option value="${c.id}">${c.name}</option>`)
                    .join("");
            reportCategory.value = current;
        }

        const productCategoryFilter = document.getElementById(
            "products-category-filter",
        );
        if (productCategoryFilter) {
            const current = productCategoryFilter.value;
            productCategoryFilter.innerHTML =
                `<option value="">Todas</option>` +
                this.categoriesAll
                    .map((c) => `<option value="${c.id}">${c.name}</option>`)
                    .join("");
            productCategoryFilter.value = current;
        }
    }

    renderProductCategoryOptions(selectedId = "") {
        let html = '<option value="">Sem categoria</option>';
        this.categoriesAll.forEach((category) => {
            html += `<option value="${category.id}" ${String(selectedId) === String(category.id) ? "selected" : ""}>${category.name}</option>`;
        });
        return html;
    }

    seedReportFilters() {
        const from = document.getElementById("report-from");
        const to = document.getElementById("report-to");
        if (from && !from.value) {
            const now = new Date();
            const start = new Date(now.getFullYear(), now.getMonth(), 1);
            from.value = start.toISOString().slice(0, 10);
        }
        if (to && !to.value) {
            to.value = new Date().toISOString().slice(0, 10);
        }
    }

    navigate(viewId, clickedItem = null) {
        viewId = this.normalizeSection(viewId);
        if (!this.isAuthenticated) return this.setAuth(false);
        document
            .querySelectorAll(".view-section")
            .forEach((el) => el.classList.remove("active"));
        const sectionEl = document.getElementById(`view-${viewId}`);
        if (!sectionEl) return;
        sectionEl.classList.add("active");
        this.setSidebarActive(viewId, clickedItem);
        this.currentView = viewId;
        this.setupAutoRefresh();
        this.updatePageHeader(viewId);
        if (viewId === "dashboard") this.loadDashboard();
        if (viewId === "products") {
            this.loadProducts();
            this.bindUploads();
        }
        if (viewId === "categories") this.loadCategories();
        if (viewId === "variations") this.loadVariations();
        if (viewId === "stock") this.loadStock();
        if (viewId === "settings") {
            this.loadSettings();
            this.initPrinterUI();
        }
        if (viewId === "coupons") this.loadCoupons();
        if (viewId === "orders") this.loadOrders();
        if (viewId === "customers") this.loadCustomers();
        if (viewId === "images") this.loadImages();
        if (viewId === "shipping") this.loadShipping();
        if (viewId === "reports") this.loadReports();
        if (viewId === "payments") this.loadPaymentsSummary(); // Carregar com verificação de filtros
        if (viewId === "backup") {
            this.prefillBackup();
            this.initBackupSection();
        }
        if (viewId === "whatsapp") this.loadWhatsapp();
        if (viewId === "chat") setTimeout(() => this.loadChatList(1), 100);
        if (viewId === "deliveries") this.loadDeliveries(1);
        if (viewId === "drivers") this.loadDrivers(1);
        if (viewId === "driverhub") this.loadDriverHub();
        if (viewId === "branding") {
            this.loadSettings();
            this.bindUploads();
        }
        if (viewId === "settings") {
            this.loadSettings();
            this.bindUploads();
        }
        this.loadSaasPulse();

        requestAnimationFrame(() => this.resizeVisibleCharts());
    }

    setSidebarActive(viewId, clickedItem = null) {
        document
            .querySelectorAll(".admin-sidebar li[data-section]")
            .forEach((item) => item.classList.remove("active"));
        document
            .querySelectorAll(".admin-sidebar a[data-section]")
            .forEach((link) => link.classList.remove("active"));

        if (clickedItem && clickedItem.classList) {
            clickedItem.classList.add("active");
            return;
        }

        const activeItem = document.querySelector(
            `.admin-sidebar li[data-section="${viewId}"]`,
        );
        if (activeItem) {
            activeItem.classList.add("active");
            return;
        }

        const activeLink = document.querySelector(
            `.admin-sidebar a[data-section="${viewId}"]`,
        );
        if (activeLink) {
            activeLink.classList.add("active");
        }
    }

    normalizeSection(section) {
        const map = {
            produtos: "products",
            categories: "categories",
            categorias: "categories",
            variacoes: "variations",
            estoque: "stock",
            cupons: "coupons",
            pedidos: "orders",
            clientes: "customers",
            imagens: "images",
            frete: "shipping",
            relatorios: "reports",
            pagamentos: "payments",
            whatsapp: "whatsapp",
            chat: "chat",
            entregas: "deliveries",
            motoristas: "drivers",
            deliveries: "deliveries",
            drivers: "drivers",
            settings: "settings",
            backup: "backup",
            branding: "branding",
            driverhub: "driverhub",
            dashboard: "dashboard",
            products: "products",
            stock: "stock",
            variations: "variations",
            coupons: "coupons",
            orders: "orders",
            customers: "customers",
            images: "images",
            shipping: "shipping",
            reports: "reports",
            payments: "payments",
            driverhub: "driverhub",
        };
        return map[String(section || "").toLowerCase()] || "dashboard";
    }

    getSectionMeta(section) {
        const meta = {
            login: {
                title: "Login Administrativo",
                subtitle: "Acesso seguro ao painel de operação.",
            },
            dashboard: {
                title: "Dashboard",
                subtitle: "Visão consolidada da operação em tempo real.",
            },
            products: {
                title: "Produtos",
                subtitle: "Catálogo, preços e disponibilidade dos itens.",
            },
            categories: {
                title: "Categorias",
                subtitle: "Estrutura de organização do cardápio.",
            },
            variations: {
                title: "Variações",
                subtitle: "Regras de adicionais e opções de produto.",
            },
            stock: {
                title: "Estoque",
                subtitle: "Controle de entrada, saída e itens críticos.",
            },
            coupons: {
                title: "Cupons",
                subtitle: "Promoções e incentivos de conversão.",
            },
            orders: {
                title: "Pedidos",
                subtitle: "Gestão do fluxo operacional de venda.",
            },
            customers: {
                title: "Clientes",
                subtitle: "Base ativa, retenção e relacionamento.",
            },
            images: {
                title: "Imagens",
                subtitle: "Biblioteca de imagens com CRUD completo.",
            },
            shipping: {
                title: "Frete",
                subtitle: "Políticas de entrega por faixa e distância.",
            },
            reports: {
                title: "Relatórios",
                subtitle: "Indicadores para decisão estratégica.",
            },
            payments: {
                title: "Pagamentos",
                subtitle: "Conciliação e performance por método.",
            },
            whatsapp: {
                title: "WhatsApp",
                subtitle: "Configuração de comunicação e automações.",
            },
            chat: {
                title: "Chat",
                subtitle: "Atendimento ao cliente com monitoramento.",
            },
            deliveries: {
                title: "Entregas",
                subtitle: "Acompanhamento de SLA e status de rota.",
            },
            drivers: {
                title: "Motoristas",
                subtitle: "Cadastro, disponibilidade e produtividade.",
            },
            driverhub: {
                title: "Central do Entregador",
                subtitle: "Operação dedicada para captação e status de rotas.",
            },
            backup: {
                title: "Backup",
                subtitle: "Segurança e restauração de dados críticos.",
            },
            branding: {
                title: "Header e Banner",
                subtitle: "Identidade visual e apresentação da marca.",
            },
            settings: {
                title: "Configurações",
                subtitle: "Parâmetros globais do sistema.",
            },
        };
        return (
            meta[section] || {
                title: section.charAt(0).toUpperCase() + section.slice(1),
                subtitle: "Gestão operacional desta seção.",
            }
        );
    }

    updatePageHeader(section) {
        const titleEl = document.getElementById("page-title");
        const subtitleEl = document.getElementById("page-subtitle");
        const breadcrumbEl = document.getElementById("breadcrumb-current");
        if (!titleEl || !subtitleEl) return;

        const meta = this.getSectionMeta(section);
        titleEl.innerText = meta.title;
        subtitleEl.innerText = meta.subtitle;

        // Atualizar breadcrumb
        if (breadcrumbEl) {
            const iconMap = {
                dashboard: "fa-chart-line",
                products: "fa-box",
                categories: "fa-tags",
                variations: "fa-list",
                stock: "fa-warehouse",
                coupons: "fa-ticket",
                orders: "fa-receipt",
                customers: "fa-user-group",
                images: "fa-images",
                shipping: "fa-truck",
                reports: "fa-chart-pie",
                payments: "fa-credit-card",
                whatsapp: "fa-brands fa-whatsapp",
                chat: "fa-comments",
                deliveries: "fa-location-dot",
                drivers: "fa-motorcycle",
                backup: "fa-database",
                driverhub: "fa-map",
                branding: "fa-image",
                settings: "fa-cog",
            };

            const iconClass = iconMap[section] || "fa-circle";
            breadcrumbEl.innerHTML = `<i class="fa-solid ${iconClass}"></i> ${meta.title}`;
        }
    }

    resizeVisibleCharts() {
        const allCharts = [
            ...Object.values(this.charts),
            ...Object.values(this.opsCharts),
        ];
        allCharts.forEach((chart) => {
            if (chart && typeof chart.resize === "function") {
                chart.resize();
            }
        });
    }

    setupAutoRefresh() {
        if (this.pollingTimer) {
            clearInterval(this.pollingTimer);
            this.pollingTimer = null;
        }

        if (!["chat", "whatsapp", "orders"].includes(this.currentView)) {
            return;
        }

        this.pollingTimer = setInterval(async () => {
            try {
                if (this.currentView === "chat") {
                    await this.loadChatList(this.chatMeta.page || 1);
                    if (this.activeChatCustomer) {
                        await this.openChat(
                            this.activeChatCustomer,
                            document.getElementById("admin-chat-header")
                                .innerText,
                        );
                    }
                }

                if (this.currentView === "whatsapp") {
                    await this.loadWhatsappInbox(this.waMeta.page || 1);
                    if (this.waActiveCustomer) {
                        await this.openWhatsappChat(
                            this.waActiveCustomer,
                            document.getElementById("wa-chat-header").innerText,
                        );
                    }
                }

                if (this.currentView === "orders" && !document.hidden) {
                    await this.loadOrders(this.ordersMeta.page || 1);
                }
            } catch {
                // Ignora falhas transitórias de polling
            }
        }, this.currentView === "orders" ? 6000 : 12000);
    }

    async loadDashboard() {
        const dashboardRes = await apiGet("reports/dashboard", {
            timeoutMs: 10000,
        });
        const dashboard = dashboardRes.data || {};

        const totalSales = Number(dashboard.total_sales || 0);
        document.getElementById("kpi-sales").innerText =
            `R$ ${totalSales.toFixed(2)}`;
        document.getElementById("kpi-orders").innerText = Number(
            dashboard.total_orders || 0,
        );
        const lowStock = Number(dashboard.low_stock_count || 0);
        document.getElementById("kpi-stock").innerText = `${lowStock} itens`;

        const tbody = document.querySelector("#orders-table tbody");
        tbody.innerHTML = (dashboard.recent_orders || [])
            .slice(0, 5)
            .map(
                (o) => `
            <tr>
                <td>${o.order_code || String(o.id).padStart(6, "0")}</td>
                <td>${o.customer_name || "-"}</td>
                <td>R$ ${Number(o.total).toFixed(2)}</td>
            </tr>
        `,
            )
            .join("");
    }

    async loadProducts(page = null) {
        try {
            const params = this.getProductsFilters(page);
            const res = await apiGet(`products?${params.toString()}`);
            this.products = res.items || [];
            this.productsMeta = res.meta || this.productsMeta;
            const tbody = document.getElementById("products-table-body");
            if (!this.products.length) {
                tbody.innerHTML =
                    '<tr><td colspan="6">Nenhum produto cadastrado.</td></tr>';
            } else {
                const placeholderSvg = encodeURIComponent(
                    `<svg xmlns="http://www.w3.org/2000/svg" width="80" height="80"><rect width="100%" height="100%" fill="#f3f4f6"/><text x="50%" y="50%" dominant-baseline="middle" text-anchor="middle" fill="#9ca3af" font-size="11" font-family="Arial">Sem img</text></svg>`,
                );
                const placeholder = `data:image/svg+xml;charset=UTF-8,${placeholderSvg}`;
                tbody.innerHTML = this.products
                    .map(
                        (p) => `
                    <tr>
                        <td>
                            <input type="checkbox" data-bulk-section="products" value="${p.id}" ${this.isBulkSelected("products", p.id) ? "checked" : ""} onchange="admin.toggleBulkItemSelection('products', ${p.id}, this.checked)">
                        </td>
                        <td><img src="${p.image_url || placeholder}" width="40" style="border-radius:4px" onerror="this.onerror=null;this.src='${placeholder}'"></td>
                        <td>${p.name}</td>
                        <td>${p.stock}</td>
                        <td>R$ ${Number(p.price).toFixed(2)}</td>
                        <td>
                            <button onclick="admin.editProduct(${p.id})">✏️</button>
                            <button onclick="admin.duplicateProduct(${p.id})">📄</button>
                            <button onclick="admin.deleteProduct(${p.id})" style="color:red">🗑️</button>
                        </td>
                    </tr>
                `,
                    )
                    .join("");
            }
            this.renderPagination(
                "products-pagination",
                this.productsMeta,
                (nextPage) => this.loadProducts(nextPage),
            );
            this.updateBulkSectionUi("products");
        } catch (err) {
            alert(err.message || "Erro ao listar produtos.");
        }

        await this.loadCategoryOptions();

        const stockSelect = document.getElementById("stock-product");
        if (stockSelect) {
            stockSelect.innerHTML = this.products
                .map((p) => `<option value="${p.id}">${p.name}</option>`)
                .join("");
        }

        const stockFilter = document.getElementById("stock-product-filter");
        if (stockFilter) {
            const current = stockFilter.value;
            stockFilter.innerHTML =
                `<option value="">Todos</option>` +
                this.products
                    .map((p) => `<option value="${p.id}">${p.name}</option>`)
                    .join("");
            stockFilter.value = current;
        }
    }

    getProductsFilters(page = null) {
        const params = new URLSearchParams();
        params.set("page", String(page || this.productsMeta.page || 1));
        params.set("per_page", "10");
        const fields = [
            ["search", "products-search"],
            ["category_id", "products-category-filter"],
            ["active", "products-active-filter"],
            ["sort_by", "products-sort-by"],
            ["sort_dir", "products-sort-dir"],
        ];
        fields.forEach(([param, id]) => {
            const value = document.getElementById(id)?.value || "";
            if (value !== "") params.set(param, value);
        });
        return params;
    }

    resetProductsFilters() {
        [
            ["products-search", ""],
            ["products-category-filter", ""],
            ["products-active-filter", ""],
            ["products-sort-by", "id"],
            ["products-sort-dir", "desc"],
        ].forEach(([id, value]) => {
            const el = document.getElementById(id);
            if (el) el.value = value;
        });
        this.loadProducts(1);
    }

    openProductModal() {
        document.getElementById("product-modal").classList.add("active");
        this.productModalSessionId += 1;
        this.productImageUploadInFlight = 0;
        document.getElementById("p-category").innerHTML =
            this.renderProductCategoryOptions("");
        document.getElementById("p-id").value = "";
        document.getElementById("p-name").value = "";
        document.getElementById("p-description").value = "";
        document.getElementById("p-ingredients").value = "";
        document.getElementById("p-sku").value = "";
        document.getElementById("p-price").value = "";
        document.getElementById("p-stock").value = "";
        document.getElementById("p-active").value = "1";
        document.getElementById("p-image").value = "";
        const productImageFile = document.getElementById("p-image-file");
        if (productImageFile) {
            productImageFile.value = "";
        }
        this.setPreview("product-image-preview", "");
    }

    editProduct(id) {
        const p = this.products.find((x) => x.id == id);
        if (!p) {
            alert("Produto não encontrado.");
            return;
        }
        this.openProductModal();
        const currentImageUrl = this.isBrandingImageUrl(p.image_url || "")
            ? ""
            : p.image_url || "";
        document.getElementById("p-id").value = p.id;
        document.getElementById("p-name").value = p.name;
        document.getElementById("p-description").value = p.description || "";
        document.getElementById("p-ingredients").value = p.ingredients || "";
        document.getElementById("p-sku").value = p.sku || "";
        document.getElementById("p-price").value = p.price;
        document.getElementById("p-stock").value = p.stock;
        document.getElementById("p-active").value = p.active ? "1" : "0";
        document.getElementById("p-image").value = currentImageUrl;
        document.getElementById("p-category").value = p.category_id || "";
        this.setPreview("product-image-preview", currentImageUrl);
    }

    async saveProduct(e) {
        e.preventDefault();
        if (this.productImageUploadInFlight > 0) {
            alert("Aguarde o upload da imagem terminar para salvar o produto.");
            return;
        }
        const uploadedImageUrl = await this.ensureProductImageReadyForSave();
        if (uploadedImageUrl === null) {
            return;
        }
        if (this.isBrandingImageUrl(uploadedImageUrl)) {
            alert(
                "A imagem selecionada pertence ao branding (logo/banner). Use uma imagem da pasta de produtos.",
            );
            return;
        }
        const id = document.getElementById("p-id").value;
        const data = {
            name: document.getElementById("p-name").value,
            description: document.getElementById("p-description").value,
            ingredients: document.getElementById("p-ingredients").value,
            sku: document.getElementById("p-sku").value,
            price: parseFloat(document.getElementById("p-price").value || "0"),
            stock: parseInt(
                document.getElementById("p-stock").value || "0",
                10,
            ),
            image_url: uploadedImageUrl,
            category_id: document.getElementById("p-category").value || null,
            active: document.getElementById("p-active").value === "1",
        };
        try {
            if (id) {
                await apiPut(`products/${id}`, data);
            } else {
                await apiPost("products", data);
            }
            this.closeModal();
            await this.loadProducts();
        } catch (err) {
            alert(err.message || "Erro ao salvar produto.");
        }
    }

    async deleteProduct(id) {
        if (!confirm("Tem certeza?")) {
            return;
        }

        try {
            await apiDelete(`products/${id}`);
            this.bulkSelection.products.delete(Number(id));
            await this.loadProducts();
        } catch (err) {
            alert(err.message || "Erro ao excluir produto.");
        }
    }

    async duplicateProduct(id) {
        await apiPost(`products/${id}/duplicate`);
        await this.loadProducts();
    }

    closeModal() {
        document.getElementById("product-modal").classList.remove("active");
        this.productModalSessionId += 1;
        this.productImageUploadInFlight = 0;
        const productImageFile = document.getElementById("p-image-file");
        if (productImageFile) {
            productImageFile.value = "";
        }
    }

    async bulkUpdatePrices() {
        const type = document.getElementById("bulk-type").value;
        const value = parseFloat(
            document.getElementById("bulk-value").value || 0,
        );
        const category_id =
            document.getElementById("bulk-category").value || null;
        await apiPost("products/price-bulk", { type, value, category_id });
        await this.loadProducts();
        alert("Preços atualizados!");
    }

    async loadCategories(page = null) {
        try {
            const params = this.getCategoriesFilters(page);
            const res = await apiGet(`categories?${params.toString()}`);
            this.categories = res.items || [];
            this.categoriesMeta = res.meta || this.categoriesMeta;
            await this.loadCategoryOptions();
            const tbody = document.getElementById("categories-table-body");
            if (tbody) {
                tbody.innerHTML = this.categories.length
                    ? this.categories
                          .map(
                              (c) => `
                <tr>
                    <td>
                        <input type="checkbox" data-bulk-section="categories" value="${c.id}" ${this.isBulkSelected("categories", c.id) ? "checked" : ""} onchange="admin.toggleBulkItemSelection('categories', ${c.id}, this.checked)">
                    </td>
                    <td>${c.name}</td>
                    <td>${c.slug}</td>
                    <td>${c.active ? "Sim" : "Não"}</td>
                    <td>
                        <button onclick="admin.editCategory(${c.id})">✏️</button>
                        <button onclick="admin.deleteCategory(${c.id})" style="color:red">🗑️</button>
                    </td>
                </tr>
            `,
                          )
                          .join("")
                    : '<tr><td colspan="5">Nenhuma categoria cadastrada.</td></tr>';
            }
            this.renderPagination(
                "categories-pagination",
                this.categoriesMeta,
                (nextPage) => this.loadCategories(nextPage),
            );
            this.updateBulkSectionUi("categories");
        } catch (err) {
            alert(err.message || "Erro ao listar categorias.");
        }
    }

    getCategoriesFilters(page = null) {
        const params = new URLSearchParams();
        params.set("page", String(page || this.categoriesMeta.page || 1));
        params.set("per_page", "10");
        const fields = [
            ["search", "categories-search"],
            ["active", "categories-active-filter"],
            ["sort_by", "categories-sort-by"],
            ["sort_dir", "categories-sort-dir"],
        ];
        fields.forEach(([param, id]) => {
            const value = document.getElementById(id)?.value || "";
            if (value !== "") params.set(param, value);
        });
        return params;
    }

    resetCategoriesFilters() {
        [
            ["categories-search", ""],
            ["categories-active-filter", ""],
            ["categories-sort-by", "sort_order"],
            ["categories-sort-dir", "asc"],
        ].forEach(([id, value]) => {
            const el = document.getElementById(id);
            if (el) el.value = value;
        });
        this.loadCategories(1);
    }

    renderCategoryOptions(selectedId = "") {
        const roots = this.categoriesAll.filter((c) => !c.parent_id);
        const children = this.categoriesAll.filter((c) => c.parent_id);
        let html = '<option value="">Sem pai</option>';
        roots.forEach((root) => {
            html += `<option value="${root.id}" ${String(selectedId) === String(root.id) ? "selected" : ""}>${root.name}</option>`;
            children
                .filter((c) => String(c.parent_id) === String(root.id))
                .forEach((ch) => {
                    html += `<option value="${ch.id}" ${String(selectedId) === String(ch.id) ? "selected" : ""}>— ${ch.name}</option>`;
                });
        });
        return html;
    }

    openCategoryModal() {
        document.getElementById("category-modal").classList.add("active");
        document.getElementById("c-id").value = "";
        document.getElementById("c-name").value = "";
        document.getElementById("c-slug").value = "";
        document.getElementById("c-sort-order").value = "0";
        document.getElementById("c-active").value = "1";
        document.getElementById("c-parent").innerHTML =
            this.renderCategoryOptions("");
    }

    editCategory(id) {
        this.openCategoryModal();
        const c = this.categories.find((x) => x.id == id);
        if (!c) {
            alert("Categoria nao encontrada.");
            this.closeCategoryModal();
            return;
        }
        document.getElementById("c-id").value = c.id;
        document.getElementById("c-name").value = c.name;
        document.getElementById("c-slug").value = c.slug;
        document.getElementById("c-sort-order").value = String(
            Number(c.sort_order || 0),
        );
        document.getElementById("c-active").value = c.active ? "1" : "0";
        document.getElementById("c-parent").innerHTML =
            this.renderCategoryOptions(c.parent_id || "");
    }

    categorySlugFromName(name = "") {
        return String(name || "")
            .normalize("NFD")
            .replace(/[\u0300-\u036f]/g, "")
            .toLowerCase()
            .replace(/[^a-z0-9]+/g, "-")
            .replace(/^-+|-+$/g, "");
    }

    async saveCategory(e) {
        e.preventDefault();
        try {
            const id = document.getElementById("c-id").value;
            const name = document.getElementById("c-name").value.trim();
            if (!name) {
                alert("Informe o nome da categoria.");
                return;
            }

            const slugInput = document.getElementById("c-slug").value.trim();
            const slug = slugInput || this.categorySlugFromName(name);
            const data = {
                name,
                slug,
                parent_id: document.getElementById("c-parent").value || null,
                sort_order: parseInt(
                    document.getElementById("c-sort-order").value || "0",
                    10,
                ),
                active: document.getElementById("c-active").value === "1",
            };
            if (id) {
                await apiPut(`categories/${id}`, data);
            } else {
                await apiPost("categories", data);
            }
            this.closeCategoryModal();
            await this.loadCategories(1);
        } catch (err) {
            alert(err.message || "Erro ao salvar categoria.");
        }
    }

    async deleteCategory(id) {
        if (confirm("Tem certeza?")) {
            try {
                await apiDelete(`categories/${id}`);
                this.bulkSelection.categories.delete(Number(id));
                await this.loadCategories();
            } catch (err) {
                alert(err.message || "Erro ao excluir categoria.");
            }
        }
    }

    closeCategoryModal() {
        document.getElementById("category-modal").classList.remove("active");
    }

    async loadVariations(page = null) {
        const params = this.getVariationsFilters(page);
        const res = await apiGet(`variations?${params.toString()}`);
        this.variations = res.items || [];
        this.variationsMeta = res.meta || this.variationsMeta;
        const tbody = document.getElementById("variations-table-body");
        tbody.innerHTML = this.variations.length
            ? this.variations
                  .map(
                      (v) => `
            <tr>
                <td>
                    <input type="checkbox" data-bulk-section="variations" value="${v.id}" ${this.isBulkSelected("variations", v.id) ? "checked" : ""} onchange="admin.toggleBulkItemSelection('variations', ${v.id}, this.checked)">
                </td>
                <td>${v.name}</td>
                <td>R$ ${Number(v.price_delta).toFixed(2)}</td>
                <td>${v.active ? "Sim" : "Não"}</td>
                <td>
                    <button onclick="admin.editVariation(${v.id})">✏️</button>
                    <button onclick="admin.deleteVariation(${v.id})" style="color:red">🗑️</button>
                </td>
            </tr>
        `,
                  )
                  .join("")
            : '<tr><td colspan="5">Nenhum adicional cadastrado.</td></tr>';
        this.renderPagination(
            "variations-pagination",
            this.variationsMeta,
            (nextPage) => this.loadVariations(nextPage),
        );
        this.updateBulkSectionUi("variations");
    }

    getVariationsFilters(page = null) {
        const params = new URLSearchParams();
        params.set("page", String(page || this.variationsMeta.page || 1));
        params.set("per_page", "10");
        const fields = [
            ["search", "variations-search"],
            ["active", "variations-active-filter"],
            ["sort_by", "variations-sort-by"],
            ["sort_dir", "variations-sort-dir"],
        ];
        fields.forEach(([param, id]) => {
            const value = document.getElementById(id)?.value || "";
            if (value !== "") params.set(param, value);
        });
        params.set("type", "adicional");
        return params;
    }

    resetVariationsFilters() {
        [
            ["variations-search", ""],
            ["variations-active-filter", ""],
            ["variations-sort-by", "id"],
            ["variations-sort-dir", "desc"],
        ].forEach(([id, value]) => {
            const el = document.getElementById(id);
            if (el) el.value = value;
        });
        this.loadVariations(1);
    }

    renderPagination(containerId, meta, onPageChange) {
        const container = document.getElementById(containerId);
        if (!container || !meta) return;

        const page = Number(meta.page || 1);
        const last = Number(meta.last_page || 1);
        const total = Number(meta.total || 0);

        if (last <= 1) {
            container.innerHTML = `<span class="muted">${total} registro(s)</span>`;
            return;
        }

        // Criar controles de paginação mais eficientes
        const pages = [];
        const maxVisible = 5;

        // Sempre mostrar primeira página
        if (page > maxVisible) {
            pages.push(
                '<button class="btn btn-sec btn-sm" data-page="1">1</button>',
            );
            if (page > maxVisible + 1) {
                pages.push('<span class="muted">...</span>');
            }
        }

        // Páginas ao redor da atual
        const start = Math.max(1, page - Math.floor(maxVisible / 2));
        const end = Math.min(last, start + maxVisible - 1);

        for (let i = start; i <= end; i++) {
            if (i === page) {
                pages.push(
                    `<span class="btn btn-primary btn-sm disabled">${i}</span>`,
                );
            } else {
                pages.push(
                    `<button class="btn btn-sec btn-sm" data-page="${i}">${i}</button>`,
                );
            }
        }

        // Sempre mostrar última página
        if (page < last - maxVisible + 1) {
            if (page < last - maxVisible) {
                pages.push('<span class="muted">...</span>');
            }
            pages.push(
                `<button class="btn btn-sec btn-sm" data-page="${last}">${last}</button>`,
            );
        }

        container.innerHTML = `
            <div class="pagination-controls">
                <button class="btn btn-sec btn-sm" ${page <= 1 ? "disabled" : ""} data-page="${page - 1}">
                    <i class="fas fa-chevron-left"></i>
                </button>
                ${pages.join("")}
                <button class="btn btn-sec btn-sm" ${page >= last ? "disabled" : ""} data-page="${page + 1}">
                    <i class="fas fa-chevron-right"></i>
                </button>
                <span class="pagination-info muted">${total} registro(s)</span>
            </div>
        `;

        // Adicionar event listeners com debounce para evitar múltiplas requisições
        let timeoutId = null;
        container.querySelectorAll("button[data-page]").forEach((btn) => {
            btn.addEventListener("click", () => {
                if (timeoutId) clearTimeout(timeoutId);
                timeoutId = setTimeout(() => {
                    const nextPage = Number(btn.getAttribute("data-page"));
                    if (nextPage >= 1 && nextPage <= last) {
                        // Mostrar loading state
                        btn.innerHTML =
                            '<i class="fas fa-spinner fa-spin"></i>';
                        btn.disabled = true;

                        onPageChange(nextPage).finally(() => {
                            // Reset button state
                            setTimeout(() => {
                                btn.disabled = false;
                            }, 500);
                        });
                    }
                }, 150); // Debounce de 150ms
            });
        });
    }

    isBulkSelected(section, id) {
        return Boolean(this.bulkSelection[section]?.has(Number(id)));
    }

    toggleBulkItemSelection(section, id, checked) {
        const bucket = this.bulkSelection[section];
        if (!bucket) return;

        const normalizedId = Number(id);
        if (checked) {
            bucket.add(normalizedId);
        } else {
            bucket.delete(normalizedId);
        }

        this.updateBulkSectionUi(section);
    }

    toggleBulkPageSelection(section, checked) {
        document
            .querySelectorAll(`[data-bulk-section="${section}"]`)
            .forEach((checkbox) => {
                checkbox.checked = checked;
                const normalizedId = Number(checkbox.value);
                if (checked) {
                    this.bulkSelection[section]?.add(normalizedId);
                } else {
                    this.bulkSelection[section]?.delete(normalizedId);
                }
            });

        this.updateBulkSectionUi(section);
    }

    updateBulkSectionUi(section) {
        const checkboxes = Array.from(
            document.querySelectorAll(`[data-bulk-section="${section}"]`),
        );
        const selectedCount = this.bulkSelection[section]?.size || 0;
        const checkedCount = checkboxes.filter(
            (checkbox) => checkbox.checked,
        ).length;
        const selectAll = document.getElementById(`${section}-select-all`);
        const actionButton = document.getElementById(
            `bulk-delete-${section}-btn`,
        );

        if (selectAll) {
            selectAll.checked =
                checkboxes.length > 0 && checkedCount === checkboxes.length;
            selectAll.indeterminate =
                checkedCount > 0 && checkedCount < checkboxes.length;
        }

        if (actionButton) {
            actionButton.disabled = selectedCount === 0;
            actionButton.innerText =
                selectedCount > 0
                    ? `Excluir selecionados (${selectedCount})`
                    : "Excluir selecionados";
        }
    }

    getBulkDeleteConfig(section) {
        return {
            products: {
                endpoint: "products/bulk-delete",
                label: "produto(s)",
                reload: () => this.loadProducts(this.productsMeta.page || 1),
            },
            categories: {
                endpoint: "categories/bulk-delete",
                label: "categoria(s)",
                reload: () =>
                    this.loadCategories(this.categoriesMeta.page || 1),
            },
            variations: {
                endpoint: "variations/bulk-delete",
                label: "variação(ões)",
                reload: () =>
                    this.loadVariations(this.variationsMeta.page || 1),
            },
            coupons: {
                endpoint: "coupons/bulk-delete",
                label: "cupom(ns)",
                reload: () => this.loadCoupons(this.couponsMeta.page || 1),
            },
            orders: {
                endpoint: "orders/bulk-delete",
                label: "pedido(s)",
                reload: () => this.loadOrders(this.ordersMeta.page || 1),
            },
        }[section];
    }

    async deleteSelected(section) {
        const config = this.getBulkDeleteConfig(section);
        if (!config) return;

        const ids = Array.from(this.bulkSelection[section] || []);
        if (ids.length === 0) {
            alert("Selecione ao menos um registro para excluir.");
            return;
        }

        const confirmed = confirm(
            `Excluir ${ids.length} ${config.label} selecionado(s)?`,
        );
        if (!confirmed) return;

        try {
            const response = await apiPost(config.endpoint, { ids });
            const deletedIds = Array.isArray(response.deleted_ids)
                ? response.deleted_ids.map((id) => Number(id))
                : ids;

            deletedIds.forEach((id) => this.bulkSelection[section]?.delete(id));

            await config.reload();

            let message =
                response.message ||
                `${deletedIds.length} registro(s) excluído(s) com sucesso.`;

            if (
                Array.isArray(response.blocked) &&
                response.blocked.length > 0
            ) {
                const blockedSummary = response.blocked
                    .map((item) => `${item.name}: ${item.reason}`)
                    .join("\n");
                message += `\n\nNão excluídas:\n${blockedSummary}`;
            }

            alert(message);
        } catch (err) {
            alert(
                err.message ||
                    "Não foi possível excluir os registros selecionados.",
            );
        } finally {
            this.updateBulkSectionUi(section);
        }
    }

    openVariationModal() {
        document.getElementById("variation-modal").classList.add("active");
        document.getElementById("v-id").value = "";
        document.getElementById("v-name").value = "";
        document.getElementById("v-type").value = "adicional";
        document.getElementById("v-price").value = "0";
        document.getElementById("v-active").value = "1";
    }

    editVariation(id) {
        this.openVariationModal();
        const v = this.variations.find((x) => x.id == id);
        if (!v) {
            alert("Adicional não encontrado.");
            return;
        }
        document.getElementById("v-id").value = v.id;
        document.getElementById("v-name").value = v.name;
        document.getElementById("v-type").value = "adicional";
        document.getElementById("v-price").value = v.price_delta;
        document.getElementById("v-active").value = v.active ? "1" : "0";
    }

    async saveVariation(e) {
        e.preventDefault();
        const id = document.getElementById("v-id").value;
        const name = document.getElementById("v-name").value.trim();
        if (!name) {
            alert("Informe o nome do adicional.");
            return;
        }
        const data = {
            name,
            type: "adicional",
            price_delta: parseFloat(
                document.getElementById("v-price").value || 0,
            ),
            active: document.getElementById("v-active").value === "1" ? 1 : 0,
        };
        if (id) {
            await apiPut(`variations/${id}`, data);
        } else {
            await apiPost("variations", data);
        }
        this.closeVariationModal();
        await this.loadVariations();
    }

    async deleteVariation(id) {
        if (confirm("Tem certeza?")) {
            await apiDelete(`variations/${id}`);
            this.bulkSelection.variations.delete(Number(id));
            await this.loadVariations();
        }
    }

    closeVariationModal() {
        document.getElementById("variation-modal").classList.remove("active");
    }

    async loadStock(page = null) {
        const params = this.getStockFilters(page);
        const res = await apiGet(`stock?${params.toString()}`);
        this.stockMovements = res.items || [];
        this.stockMeta = res.meta || this.stockMeta;
        const tbody = document.getElementById("stock-table-body");
        if (tbody) {
            tbody.innerHTML = this.stockMovements.length
                ? this.stockMovements
                .map(
                    (s) => `
                <tr>
                    <td>${s.product_name || "-"}</td>
                    <td>${s.delta}</td>
                    <td>${s.reason || ""}</td>
                    <td>${new Date(s.created_at).toLocaleDateString()}</td>
                    <td>
                        <button onclick="admin.editStockMovement(${s.id})">✏️</button>
                        <button onclick="admin.deleteStockMovement(${s.id})" style="color:red">🗑️</button>
                    </td>
                </tr>
            `,
                )
                .join("")
                : '<tr><td colspan="5">Nenhuma movimentação encontrada.</td></tr>';
        }
        this.renderPagination("stock-pagination", this.stockMeta, (nextPage) =>
            this.loadStock(nextPage),
        );
    }

    getStockFilters(page = null) {
        const params = new URLSearchParams();
        params.set("page", String(page || this.stockMeta.page || 1));
        params.set("per_page", "10");
        const fields = [
            ["search", "stock-search"],
            ["product_id", "stock-product-filter"],
            ["sort_by", "stock-sort-by"],
            ["sort_dir", "stock-sort-dir"],
        ];
        fields.forEach(([param, id]) => {
            const value = document.getElementById(id)?.value || "";
            if (value !== "") params.set(param, value);
        });
        return params;
    }

    resetStockFilters() {
        [
            ["stock-search", ""],
            ["stock-product-filter", ""],
            ["stock-sort-by", "id"],
            ["stock-sort-dir", "desc"],
        ].forEach(([id, value]) => {
            const el = document.getElementById(id);
            if (el) el.value = value;
        });
        this.loadStock(1);
    }

    async saveStockAdjustment() {
        const product_id = document.getElementById("stock-product").value;
        const delta = parseInt(
            document.getElementById("stock-delta").value || 0,
        );
        const reason = document.getElementById("stock-reason").value;
        await apiPost("stock", { product_id, delta, reason });
        await this.loadStock();
        await this.loadProducts();
        document.getElementById("stock-delta").value = "";
        document.getElementById("stock-reason").value = "";
        alert("Estoque atualizado!");
    }

    openStockModal() {
        document.getElementById("stock-modal").classList.add("active");
    }

    closeStockModal() {
        document.getElementById("stock-modal").classList.remove("active");
    }

    editStockMovement(id) {
        const movement = this.stockMovements.find((item) => Number(item.id) === Number(id));
        if (!movement) {
            alert("Movimentação não encontrada.");
            return;
        }

        const select = document.getElementById("sm-product");
        if (select) {
            select.innerHTML = this.products
                .map(
                    (p) =>
                        `<option value="${p.id}">${p.name} (Estoque: ${p.stock})</option>`,
                )
                .join("");
            select.value = String(movement.product_id);
        }

        document.getElementById("sm-id").value = String(movement.id);
        document.getElementById("sm-delta").value = String(movement.delta);
        document.getElementById("sm-reason").value = movement.reason || "";
        this.openStockModal();
    }

    async saveStockMovement(e) {
        e.preventDefault();
        const id = document.getElementById("sm-id").value;
        const product_id = Number(document.getElementById("sm-product").value || 0);
        const delta = parseInt(document.getElementById("sm-delta").value || 0);
        const reason = document.getElementById("sm-reason").value.trim();

        if (!id || !product_id) {
            alert("Dados inválidos para atualizar movimentação.");
            return;
        }

        await apiPut(`stock/${id}`, { product_id, delta, reason });
        this.closeStockModal();
        await this.loadStock(this.stockMeta.page || 1);
        await this.loadProducts();
        alert("Movimentação atualizada com sucesso!");
    }

    async deleteStockMovement(id) {
        if (!confirm("Tem certeza que deseja excluir esta movimentação?")) return;

        await apiDelete(`stock/${id}`);
        await this.loadStock(this.stockMeta.page || 1);
        await this.loadProducts();
        alert("Movimentação excluída com sucesso!");
    }

    async loadCoupons(page = null) {
        const params = this.getCouponsFilters(page);
        const res = await apiGet(`coupons?${params.toString()}`);
        this.coupons = res.items || [];
        this.couponsMeta = res.meta || this.couponsMeta;
        const tbody = document.getElementById("coupons-table-body");
        tbody.innerHTML = this.coupons.length
            ? this.coupons
                  .map(
                      (c) => `
            <tr>
                <td>
                    <input type="checkbox" data-bulk-section="coupons" value="${c.id}" ${this.isBulkSelected("coupons", c.id) ? "checked" : ""} onchange="admin.toggleBulkItemSelection('coupons', ${c.id}, this.checked)">
                </td>
                <td>${c.code}</td>
                <td>${c.type}</td>
                <td>${Number(c.value).toFixed(2)}</td>
                <td>${c.active ? "Sim" : "Não"}</td>
                <td>
                    <button onclick="admin.editCoupon(${c.id})">✏️</button>
                    <button onclick="admin.deleteCoupon(${c.id})" style="color:red">🗑️</button>
                </td>
            </tr>
        `,
                  )
                  .join("")
            : '<tr><td colspan="6">Nenhum cupom cadastrado.</td></tr>';
        this.renderPagination(
            "coupons-pagination",
            this.couponsMeta,
            (nextPage) => this.loadCoupons(nextPage),
        );
        this.updateBulkSectionUi("coupons");
    }

    getCouponsFilters(page = null) {
        const params = new URLSearchParams();
        params.set("page", String(page || this.couponsMeta.page || 1));
        params.set("per_page", "10");
        const fields = [
            ["search", "coupons-search"],
            ["type", "coupons-type-filter"],
            ["active", "coupons-active-filter"],
            ["sort_by", "coupons-sort-by"],
            ["sort_dir", "coupons-sort-dir"],
        ];
        fields.forEach(([param, id]) => {
            const value = document.getElementById(id)?.value || "";
            if (value !== "") params.set(param, value);
        });
        return params;
    }

    resetCouponsFilters() {
        [
            ["coupons-search", ""],
            ["coupons-type-filter", ""],
            ["coupons-active-filter", ""],
            ["coupons-sort-by", "id"],
            ["coupons-sort-dir", "desc"],
        ].forEach(([id, value]) => {
            const el = document.getElementById(id);
            if (el) el.value = value;
        });
        this.loadCoupons(1);
    }

    openCouponModal() {
        document.getElementById("coupon-modal").classList.add("active");
        document.getElementById("coupon-id").value = "";
        document.getElementById("coupon-code").value = "";
        document.getElementById("coupon-type").value = "percent";
        document.getElementById("coupon-value").value = "";
    }

    editCoupon(id) {
        this.openCouponModal();
        const c = this.coupons.find((x) => x.id == id);
        document.getElementById("coupon-id").value = c.id;
        document.getElementById("coupon-code").value = c.code;
        document.getElementById("coupon-type").value = c.type;
        document.getElementById("coupon-value").value = c.value;
    }

    async saveCoupon(e) {
        e.preventDefault();
        const id = document.getElementById("coupon-id").value;
        const data = {
            code: document.getElementById("coupon-code").value,
            type: document.getElementById("coupon-type").value,
            value: parseFloat(
                document.getElementById("coupon-value").value || 0,
            ),
            active: 1,
        };
        if (id) {
            await apiPut(`coupons/${id}`, data);
        } else {
            await apiPost("coupons", data);
        }
        this.closeCouponModal();
        await this.loadCoupons();
    }

    async deleteCoupon(id) {
        if (confirm("Tem certeza?")) {
            await apiDelete(`coupons/${id}`);
            this.bulkSelection.coupons.delete(Number(id));
            await this.loadCoupons();
        }
    }

    closeCouponModal() {
        document.getElementById("coupon-modal").classList.remove("active");
    }

    async loadOrders(page = null) {
        const params = this.getOrdersFilters(page);
        const res = await apiGet(`orders?${params.toString()}`);
        this.orders = res.items || [];
        this.ordersMeta = res.meta || this.ordersMeta;
        const kitchenWall = document.getElementById("orders-kitchen-wall");
        if (kitchenWall) {
            kitchenWall.innerHTML = this.orders
                .map((o) => {
                    const code = o.order_code || String(o.id).padStart(6, "0");
                    const status = o.status || "";
                    const statusClass = status.replace(/\s+/g, "_");
                    const customerName =
                        o.customer_name || o.customer?.name || "-";
                    const statusLabel = this.humanizeOrderStatus(status);
                    const shippingLabel =
                        o.shipping_method === "pickup"
                            ? "Retirada"
                            : o.shipping_method === "combine"
                              ? "Frete a combinar"
                              : "Entrega";
                    const items = (o.items || [])
                        .map((item) => this.renderOrderPrepItem(item))
                        .join("");

                    return `
                <div class="order-note ${statusClass}" data-order-id="${o.id}">
                    <div class="order-header">
                        <label style="display:flex; align-items:center; gap:8px;">
                            <input type="checkbox" data-bulk-section="orders" value="${o.id}" ${this.isBulkSelected("orders", o.id) ? "checked" : ""} onchange="admin.toggleBulkItemSelection('orders', ${o.id}, this.checked)">
                            <div class="order-code">#${code}</div>
                        </label>
                        <div class="order-customer">${customerName}</div>
                        <div class="order-date">${new Date(o.created_at).toLocaleString("pt-BR")}</div>
                    </div>
                    <div class="order-meta">
                        <span class="order-chip"><strong>Pagamento:</strong> ${o.payment_method || "-"}</span>
                        <span class="order-chip"><strong>Opcao:</strong> ${shippingLabel}</span>
                        <span class="order-chip"><strong>Total:</strong> R$ ${Number(o.total || 0).toFixed(2)}</span>
                    </div>
                    <div class="order-items">
                        ${items || '<div class="order-item"><em>Sem itens</em></div>'}
                    </div>
                    <div class="order-footer">
                        <div class="order-status"><span class="order-status-badge ${statusClass}">${statusLabel}</span></div>
                        <div class="order-actions">
                            <button class="btn btn-primary btn-sm" onclick="admin.viewOrder(${o.id})">Ver Pedido</button>
                            <button class="btn btn-sec btn-sm" onclick="admin.updateOrderStatus(${o.id}, 'em_preparo')">Em preparo</button>
                            <button class="btn btn-sec btn-sm" onclick="admin.updateOrderStatus(${o.id}, 'saiu_para_entrega')">Encaminhar para Entrega</button>
                            <button class="btn btn-sec btn-sm" onclick="admin.updateOrderStatus(${o.id}, 'entregue')">Marcar Entregue</button>
                            <button class="btn btn-sec btn-sm" onclick="admin.openOrderTimeline(${o.id})">Timeline</button>
                            <button class="btn btn-sm" style="background:#fee2e2;" onclick="admin.updateOrderStatus(${o.id}, 'cancelado')">Cancelar</button>
                            <button class="btn btn-sm" style="background:#fee2e2; color:#991b1b;" onclick="admin.deleteOrder(${o.id})">Excluir</button>
                        </div>
                    </div>
                </div>
            `;
                })
                .join("");
        }
        this.renderPagination(
            "orders-pagination",
            this.ordersMeta,
            (nextPage) => this.loadOrders(nextPage),
        );
        this.updateBulkSectionUi("orders");
    }

    humanizeOrderStatus(status) {
        const labels = {
            novo: "Novo",
            pago: "Pago",
            em_preparo: "Em preparo",
            saiu_para_entrega: "Saiu para entrega",
            entregue: "Entregue",
            finalizado: "Finalizado",
            cancelado: "Cancelado",
        };
        return labels[status] || String(status || "-").replaceAll("_", " ");
    }

    parseOrderItemForPrep(item) {
        const rawName = String(item?.name || "").trim();
        const bracketMatch = rawName.match(/^(.*?)\s*\[(.+)\]\s*$/);
        const baseName = bracketMatch ? bracketMatch[1].trim() : rawName;
        const parsedAddons = bracketMatch
            ? bracketMatch[2]
                  .split(",")
                  .map((chunk) => chunk.trim())
                  .filter(Boolean)
            : [];

        const explicitIngredients = String(item?.ingredients || "")
            .split(",")
            .map((chunk) => chunk.trim())
            .filter(Boolean);

        const prepList = explicitIngredients.length
            ? explicitIngredients
            : parsedAddons;

        return {
            quantity: Number(item?.quantity || 0),
            baseName,
            prepList,
            notes: String(item?.notes || "").trim(),
        };
    }

    renderOrderPrepItem(item) {
        const parsed = this.parseOrderItemForPrep(item);
        const prepTags = parsed.prepList
            .map((entry) => `<span class="order-ingredient-tag">${entry}</span>`)
            .join("");

        return `<div class="order-item">
            <div class="order-item-line"><strong>${parsed.quantity}x ${parsed.baseName}</strong></div>
            ${prepTags ? `<div class="order-item-ingredients"><small>Preparo:</small> ${prepTags}</div>` : ""}
            ${parsed.notes ? `<div class="order-item-notes"><small>Obs:</small> ${parsed.notes}</div>` : ""}
        </div>`;
    }

    getOrdersFilters(page = null) {
        const params = new URLSearchParams();
        params.set("page", String(page || this.ordersMeta.page || 1));
        params.set("per_page", "10");
        const fields = [
            ["search", "orders-search"],
            ["status", "orders-status-filter"],
            ["payment_method", "orders-payment-filter"],
            ["date_from", "orders-date-from"],
            ["date_to", "orders-date-to"],
            ["sort_by", "orders-sort-by"],
            ["sort_dir", "orders-sort-dir"],
        ];
        fields.forEach(([param, id]) => {
            const value = document.getElementById(id)?.value || "";
            if (value !== "") params.set(param, value);
        });
        return params;
    }

    resetOrdersFilters() {
        [
            ["orders-search", ""],
            ["orders-status-filter", ""],
            ["orders-payment-filter", ""],
            ["orders-date-from", ""],
            ["orders-date-to", ""],
            ["orders-sort-by", "id"],
            ["orders-sort-dir", "desc"],
        ].forEach(([id, value]) => {
            const el = document.getElementById(id);
            if (el) el.value = value;
        });
        this.loadOrders(1);
    }

    resetReportsFilters() {
        [
            ["report-from", ""],
            ["report-to", ""],
            ["report-status", ""],
            ["report-payment-method", ""],
            ["report-category", ""],
            ["report-driver", ""],
            ["report-delivery-type", ""],
        ].forEach(([id, value]) => {
            const el = document.getElementById(id);
            if (el) el.value = value;
        });
        this.loadReports();
    }

    async updateOrderStatus(id, status) {
        try {
            if (status === "saiu_para_entrega") {
                // Atribuição automática de driver
                await apiPost(`deliveries/${id}/assign-driver`, {});
            } else {
                await apiPut(`orders/${id}`, { status });
            }
            await this.loadOrders();
        } catch (err) {
            alert(
                err.message || "Não foi possível atualizar o status do pedido.",
            );
        }
    }

    async deleteOrder(id) {
        if (!confirm("Tem certeza que deseja excluir este pedido?")) return;

        try {
            await apiDelete(`orders/${id}`);
            this.bulkSelection.orders.delete(Number(id));
            await this.loadOrders(this.ordersMeta.page || 1);
        } catch (err) {
            alert(err.message || "Não foi possível excluir o pedido.");
        }
    }

    openOrderTimeline(orderId) {
        const modal = document.getElementById("order-timeline-modal");
        const title = document.getElementById("timeline-title");
        const body = document.getElementById("timeline-body");
        const order = (this.orders || []).find(
            (item) => Number(item.id) === Number(orderId),
        );
        if (!order || !modal || !title || !body) return;

        const code = order.order_code || String(order.id).padStart(6, "0");
        title.innerText = `Timeline Pedido #${code}`;
        body.innerHTML = this.buildOrderTimeline(order)
            .map(
                (step) => `
                <div class="timeline-item ${step.done ? "done" : ""}">
                    <div class="timeline-dot"></div>
                    <div>
                        <strong>${step.label}</strong>
                        <div class="muted">${step.time || "Aguardando"}</div>
                    </div>
                </div>
            `,
            )
            .join("");

        modal.classList.add("active");
    }

    closeOrderTimelineModal() {
        document
            .getElementById("order-timeline-modal")
            ?.classList.remove("active");
    }

    async viewOrder(orderId) {
        const order = this.orders.find((o) => o.id === orderId);
        if (!order) return;

        const code = order.order_code || String(order.id).padStart(6, "0");
        const status = order.status || "";
        const statusClass = status.replaceAll("_", "-");
        const customerName =
            order.customer_name ||
            order.customer?.name ||
            "Cliente não identificado";
        const customerPhone = order.phone || order.customer?.phone || "N/A";

        let itemsHtml = "";
        if (order.items && order.items.length > 0) {
            itemsHtml = order.items
                .map((item) => {
                    const parsed = this.parseOrderItemForPrep(item);
                    const prepInfo = parsed.prepList.length
                        ? parsed.prepList.join(", ")
                        : "Sem ingredientes especificados";

                    return `
                <div class="order-item-detail">
                    <strong>${parsed.quantity}x ${parsed.baseName}</strong>
                    <div class="item-ingredients">
                        <strong>Ingredientes:</strong> ${prepInfo}
                    </div>
                    ${parsed.notes ? `<div class="item-notes"><strong>Notas:</strong> ${parsed.notes}</div>` : ""}
                    <div class="item-price">R$ ${(Number(item.price || 0) * parsed.quantity).toFixed(2)}</div>
                </div>
            `;
                })
                .join("");
        } else {
            itemsHtml =
                '<div class="order-item-detail"><em>Sem itens</em></div>';
        }

        const total = order.total
            ? `R$ ${parseFloat(order.total).toFixed(2)}`
            : "N/A";

        const body = `
            <div class="order-view-header">
                <div class="order-code">#${code}</div>
                <div class="order-customer">${customerName}</div>
                <div class="order-status ${statusClass}">${this.humanizeOrderStatus(status)}</div>
            </div>
            <div class="order-view-details">
                <div class="detail-row">
                    <strong>Data:</strong> ${new Date(order.created_at).toLocaleString("pt-BR")}
                </div>
                <div class="detail-row">
                    <strong>Endereço:</strong> ${order.address || "N/A"}
                </div>
                <div class="detail-row">
                    <strong>Telefone:</strong> ${customerPhone}
                </div>
                <div class="detail-row">
                    <strong>Pagamento:</strong> ${order.payment_method || "N/A"}
                </div>
                <div class="detail-row">
                    <strong>Total:</strong> ${total}
                </div>
            </div>
            <div class="order-view-items">
                <h4>Itens do Pedido</h4>
                ${itemsHtml}
            </div>
            <div class="order-view-actions">
                <label><strong>Alterar Status:</strong></label>
                <select id="order-status-select" onchange="admin.updateOrderStatusFromModal(${orderId})">
                    <option value="">Selecione...</option>
                    <option value="novo" ${status === "novo" ? "selected" : ""}>Novo</option>
                    <option value="pago" ${status === "pago" ? "selected" : ""}>Pago</option>
                    <option value="em_preparo" ${status === "em_preparo" ? "selected" : ""}>Em Preparo</option>
                    <option value="saiu_para_entrega" ${status === "saiu_para_entrega" ? "selected" : ""}>Saiu para Entrega</option>
                    <option value="entregue" ${status === "entregue" ? "selected" : ""}>Entregue</option>
                    <option value="finalizado" ${status === "finalizado" ? "selected" : ""}>Finalizado</option>
                    <option value="cancelado" ${status === "cancelado" ? "selected" : ""}>Cancelado</option>
                </select>
            </div>
        `;

        document.getElementById("order-view-title").textContent =
            `Pedido #${code}`;
        document.getElementById("order-view-body").innerHTML = body;
        document.getElementById("order-view-modal").classList.add("active");
    }

    closeOrderViewModal() {
        document.getElementById("order-view-modal")?.classList.remove("active");
    }

    async updateOrderStatusFromModal(orderId) {
        const select = document.getElementById("order-status-select");
        const newStatus = select.value;
        if (newStatus) {
            await this.updateOrderStatus(orderId, newStatus);
            // Atualizar o status no modal
            const statusElement = document.querySelector(
                "#order-view-modal .order-status",
            );
            if (statusElement) {
                statusElement.textContent = this.humanizeOrderStatus(newStatus);
                statusElement.className = `order-status ${newStatus.replace(/\s+/g, "_")}`;
            }
            // Recarregar os pedidos para atualizar a parede
            await this.loadOrders();
        }
    }

    buildOrderTimeline(order) {
        const fmt = (value) => {
            if (!value) return "";
            const date = new Date(value);
            if (Number.isNaN(date.getTime())) return String(value);
            return date.toLocaleString("pt-BR");
        };

        const status = String(order.status || "");
        const rank = {
            novo: 1,
            pago: 2,
            em_preparo: 3,
            saiu_para_entrega: 4,
            entregue: 5,
            finalizado: 5,
            cancelado: 99,
        };
        const current = rank[status] || 0;

        return [
            {
                label: "Pedido recebido",
                done: current >= 1,
                time: fmt(order.created_at),
            },
            {
                label: "Pagamento confirmado",
                done:
                    String(order.payment_status || "") === "paid" ||
                    current >= 2,
                time:
                    String(order.payment_status || "") === "paid"
                        ? "Confirmado"
                        : "Pendente",
            },
            {
                label: "Em preparo",
                done: current >= 3,
                time: current >= 3 ? "Iniciado" : "Aguardando",
            },
            {
                label: "Saiu para entrega",
                done: current >= 4,
                time:
                    current >= 4
                        ? fmt(order.delivery_assigned_at) || "Despachado"
                        : "Aguardando",
            },
            {
                label: "Entregue",
                done: current >= 5,
                time:
                    current >= 5
                        ? fmt(order.delivered_at) || "Concluído"
                        : "Aguardando",
            },
            {
                label: "Cancelado",
                done: status === "cancelado",
                time:
                    status === "cancelado"
                        ? fmt(order.cancelled_at) || "Cancelado"
                        : "-",
            },
        ];
    }

    async loadCustomers(page = null) {
        try {
            const params = this.getCustomersFilters(page);
            const res = await apiGet(`customers?${params.toString()}`);
            this.customers = res.items || [];
            this.customersMeta = res.meta || this.customersMeta;
            const tbody = document.getElementById("customers-table-body");
            if (tbody) {
                if (!this.customers.length) {
                    tbody.innerHTML =
                        '<tr><td colspan="7">Nenhum cliente cadastrado.</td></tr>';
                } else {
                    tbody.innerHTML = this.customers
                        .map(
                            (c) => `
                        <tr>
                            <td>${c.name || ""}</td>
                            <td>${c.email || ""}</td>
                            <td>${c.phone || ""}</td>
                            <td>${c.orders_count || 0}</td>
                            <td>R$ ${Number(c.total_spent || 0).toFixed(2)}</td>
                            <td>${c.created_at ? new Date(c.created_at).toLocaleDateString() : "-"}</td>
                            <td>
                                <button onclick="admin.editCustomer(${c.id})">✏️</button>
                                <button onclick="admin.deleteCustomer(${c.id})" style="color:red">🗑️</button>
                            </td>
                        </tr>
                    `,
                        )
                        .join("");
                }
            }
            this.renderPagination(
                "customers-pagination",
                this.customersMeta,
                (nextPage) => this.loadCustomers(nextPage),
            );
        } catch (err) {
            alert(err.message || "Erro ao listar clientes.");
        }
    }

    openCustomerModal(customer = null) {
        document.getElementById("customer-modal")?.classList.add("active");
        document.getElementById("cu-id").value = customer?.id || "";
        document.getElementById("cu-name").value = customer?.name || "";
        document.getElementById("cu-email").value = customer?.email || "";
        document.getElementById("cu-phone").value = customer?.phone || "";
        document.getElementById("cu-password").value = "";
        document.getElementById("cu-loyalty").value = String(
            Number(customer?.loyalty_points || 0),
        );
        document.getElementById("cu-consent").checked = !!customer?.consent_lgpd;
        document.getElementById("cu-marketing").checked =
            !!customer?.marketing_opt_in;
    }

    closeCustomerModal() {
        document.getElementById("customer-modal")?.classList.remove("active");
    }

    editCustomer(id) {
        const customer = this.customers.find((x) => Number(x.id) === Number(id));
        if (!customer) {
            alert("Cliente não encontrado.");
            return;
        }

        this.openCustomerModal(customer);
    }

    async saveCustomer(e) {
        e.preventDefault();

        const id = document.getElementById("cu-id").value;
        const payload = {
            name: document.getElementById("cu-name").value.trim(),
            email: document.getElementById("cu-email").value.trim(),
            phone: document.getElementById("cu-phone").value.trim(),
            password: document.getElementById("cu-password").value,
            loyalty_points: parseInt(
                document.getElementById("cu-loyalty").value || "0",
                10,
            ),
            consent_lgpd: document.getElementById("cu-consent").checked,
            marketing_opt_in: document.getElementById("cu-marketing").checked,
        };

        try {
            if (id) {
                await apiPut(`customers/${id}`, payload);
            } else {
                await apiPost("customers", payload);
            }

            this.closeCustomerModal();
            await this.loadCustomers(1);
        } catch (err) {
            alert(err.message || "Erro ao salvar cliente.");
        }
    }

    async deleteCustomer(id) {
        if (!confirm("Excluir este cliente?")) {
            return;
        }

        try {
            await apiDelete(`customers/${id}`);
            await this.loadCustomers(this.customersMeta.page || 1);
        } catch (err) {
            alert(err.message || "Erro ao excluir cliente.");
        }
    }

    getCustomersFilters(page = null) {
        const params = new URLSearchParams();
        params.set("page", String(page || this.customersMeta.page || 1));
        params.set("per_page", "10");
        const fields = [
            ["search", "customers-search"],
            ["sort_by", "customers-sort-by"],
            ["sort_dir", "customers-sort-dir"],
        ];
        fields.forEach(([param, id]) => {
            const value = document.getElementById(id)?.value || "";
            if (value !== "") params.set(param, value);
        });
        return params;
    }

    resetCustomersFilters() {
        [
            ["customers-search", ""],
            ["customers-sort-by", "id"],
            ["customers-sort-dir", "desc"],
        ].forEach(([id, value]) => {
            const el = document.getElementById(id);
            if (el) el.value = value;
        });
        this.loadCustomers(1);
    }

    async loadImages(page = null) {
        try {
            const params = this.getImagesFilters(page);
            const res = await apiGet(`project-images?${params.toString()}`);
            this.images = res.items || [];
            this.imagesMeta = res.meta || this.imagesMeta;

            const grid = document.getElementById("images-grid-body");
            if (!grid) return;

            if (!this.images.length) {
                grid.innerHTML =
                    '<div class="images-empty">Nenhuma imagem encontrada.</div>';
            } else {
                grid.innerHTML = this.images
                    .map(
                        (image) => `
                        <article class="image-card">
                            <label class="image-card-check" title="Selecionar imagem">
                                <input
                                    type="checkbox"
                                    data-bulk-section="images"
                                    value="${String(image.id || "").replace(/"/g, "&quot;")}"
                                    ${image.id ? "" : "disabled"}
                                    ${image.id && this.isImageSelected(image.id) ? "checked" : ""}
                                    onchange="admin.toggleImageSelection('${String(image.id || "").replace(/'/g, "&#39;")}', this.checked)"
                                >
                            </label>
                            <img class="image-card-preview" src="${image.url}" alt="${image.name || "imagem"}" loading="lazy">
                            <div class="image-card-body">
                                <h4 title="${image.name || "-"}">${image.name || "-"}</h4>
                                <p class="image-card-path" title="${image.url || "-"}">${image.url || "-"}</p>
                                <div class="image-card-meta">
                                    <span>${image.source || "-"}</span>
                                    <span>${this.formatBytes(image.size || 0)}</span>
                                </div>
                                <small>${image.updated_at ? new Date(image.updated_at).toLocaleString("pt-BR") : "-"}</small>
                                <div class="image-card-actions">
                                    ${image.manageable ? `<button class="btn btn-sec" onclick="admin.openImageModal('${String(image.id).replace(/'/g, "&#39;")}')">Editar</button>
                                    <button class="btn" onclick="admin.deleteImage('${String(image.id).replace(/'/g, "&#39;")}')">Excluir</button>` : image.id ? `<button class="btn" onclick="admin.deleteImage('${String(image.id).replace(/'/g, "&#39;")}')">Excluir referencia</button>` : `<span class="muted">Somente referencia do banco</span>`}
                                </div>
                            </div>
                        </article>
                    `,
                    )
                    .join("");
            }

            this.updateImageBulkUi();

            this.renderPagination("images-pagination", this.imagesMeta, (nextPage) =>
                this.loadImages(nextPage),
            );
        } catch (err) {
            alert(err.message || "Erro ao listar imagens.");
        }
    }

    getImagesFilters(page = null) {
        const params = new URLSearchParams();
        params.set("page", String(page || this.imagesMeta.page || 1));
        params.set("per_page", "24");

        const search = document.getElementById("images-search")?.value?.trim() || "";
        const source =
            document.getElementById("images-source-filter")?.value?.trim() ||
            "";

        if (search) params.set("search", search);
        if (source) params.set("source", source);

        return params;
    }

    resetImagesFilters() {
        const search = document.getElementById("images-search");
        const source = document.getElementById("images-source-filter");
        if (search) search.value = "";
        if (source) source.value = "";
        this.imageSelection.clear();
        this.loadImages(1);
    }

    isImageSelected(id) {
        return this.imageSelection.has(String(id));
    }

    toggleImageSelection(id, checked) {
        const normalizedId = String(id || "").trim();
        if (normalizedId === "") return;

        if (checked) {
            this.imageSelection.add(normalizedId);
        } else {
            this.imageSelection.delete(normalizedId);
        }

        this.updateImageBulkUi();
    }

    toggleImagePageSelection(checked) {
        document
            .querySelectorAll('[data-bulk-section="images"]')
            .forEach((checkbox) => {
                checkbox.checked = checked;
                const value = String(checkbox.value || "").trim();
                if (!value) return;
                if (checked) {
                    this.imageSelection.add(value);
                } else {
                    this.imageSelection.delete(value);
                }
            });

        this.updateImageBulkUi();
    }

    updateImageBulkUi() {
        const checkboxes = Array.from(
            document.querySelectorAll('[data-bulk-section="images"]'),
        );
        const checkedCount = checkboxes.filter((checkbox) => checkbox.checked).length;
        const selectableCount = checkboxes.filter((checkbox) => !checkbox.disabled).length;
        const selectedCount = this.imageSelection.size;

        const selectAll = document.getElementById("images-select-all");
        const actionButton = document.getElementById("bulk-delete-images-btn");

        if (selectAll) {
            selectAll.checked = selectableCount > 0 && checkedCount === selectableCount;
            selectAll.indeterminate = checkedCount > 0 && checkedCount < selectableCount;
        }

        if (actionButton) {
            actionButton.disabled = selectedCount === 0;
            actionButton.innerText =
                selectedCount > 0
                    ? `Excluir selecionados (${selectedCount})`
                    : "Excluir selecionados";
        }
    }

    async deleteSelectedImages() {
        const ids = Array.from(this.imageSelection);
        if (ids.length === 0) {
            alert("Selecione ao menos uma imagem para excluir.");
            return;
        }

        if (!confirm(`Excluir ${ids.length} imagem(ns) selecionada(s)?`)) {
            return;
        }

        try {
            const response = await apiPost("project-images/bulk-delete", { ids });
            const deletedIds = Array.isArray(response.deleted_ids)
                ? response.deleted_ids.map((id) => String(id))
                : ids;

            deletedIds.forEach((id) => this.imageSelection.delete(String(id)));

            await this.loadImages(this.imagesMeta.page || 1);

            let message =
                response.message ||
                `${deletedIds.length} imagem(ns) excluida(s) com sucesso.`;

            if (Array.isArray(response.failed) && response.failed.length > 0) {
                const failedSummary = response.failed
                    .map((item) => `${item.id}: ${item.reason}`)
                    .join("\n");
                message += `\n\nFalhas:\n${failedSummary}`;
            }

            alert(message);
        } catch (err) {
            alert(err.message || "Erro ao excluir imagens selecionadas.");
        } finally {
            this.updateImageBulkUi();
        }
    }

    async uploadProjectImage() {
        const fileInput = document.getElementById("img-file");
        const folderInput = document.getElementById("img-folder");
        const sourceInput = document.getElementById("img-source");

        const file = fileInput?.files?.[0];
        if (!file) {
            alert("Selecione uma imagem para enviar.");
            return;
        }

        const validationError = this.validateUploadFile(file);
        if (validationError) {
            alert(validationError);
            return;
        }

        try {
            await apiUpload("project-images", file, {
                folder: folderInput?.value || "misc",
                source: sourceInput?.value || "storage",
            });
            fileInput.value = "";
            await this.loadImages(1);
            alert("Imagem enviada com sucesso.");
        } catch (err) {
            alert(err.message || "Erro ao enviar imagem.");
        }
    }

    openImageModal(id) {
        if (!id) {
            alert("Esta imagem vem apenas do banco e nao pode ser renomeada por aqui.");
            return;
        }

        const image = this.images.find((item) => String(item.id) === String(id));
        if (!image) {
            alert("Imagem nao encontrada.");
            return;
        }

        const defaultFolder = String(image.relative_path || "").includes("/")
            ? String(image.relative_path).split("/").slice(0, -1).join("/")
            : "misc";

        document.getElementById("im-id").value = image.id;
        document.getElementById("im-url").value = image.url || "";
        document.getElementById("im-name").value = image.name || "";
        document.getElementById("im-folder").value = defaultFolder || "misc";
        document.getElementById("image-modal")?.classList.add("active");
    }

    closeImageModal() {
        document.getElementById("image-modal")?.classList.remove("active");
    }

    async saveImage(event) {
        event.preventDefault();

        const id = document.getElementById("im-id").value;
        const name = document.getElementById("im-name").value.trim();
        const folder = document.getElementById("im-folder").value.trim();

        if (!id) {
            alert("Imagem invalida.");
            return;
        }

        if (!name) {
            alert("Informe o nome da imagem.");
            return;
        }

        try {
            await apiPut(`project-images/${encodeURIComponent(id)}`, {
                name,
                folder: folder || "misc",
            });
            this.closeImageModal();
            await this.loadImages(this.imagesMeta.page || 1);
        } catch (err) {
            alert(err.message || "Erro ao atualizar imagem.");
        }
    }

    async deleteImage(id) {
        if (!id) {
            alert("Imagem invalida para exclusao.");
            return;
        }

        if (!confirm("Excluir esta imagem?")) {
            return;
        }

        try {
            await apiDelete(`project-images/${encodeURIComponent(id)}`);
            this.imageSelection.delete(String(id));
            await this.loadImages(this.imagesMeta.page || 1);
        } catch (err) {
            alert(err.message || "Erro ao excluir imagem.");
        }
    }

    openImagePicker(targetInputId, targetPreviewId = "") {
        const targetInput = document.getElementById(targetInputId);
        if (!targetInput) {
            alert("Campo de imagem nao encontrado.");
            return;
        }

        this.imagePicker.targetInputId = targetInputId;
        this.imagePicker.targetPreviewId = targetPreviewId;
        this.imagePicker.page = 1;
        // Sempre listar todas as imagens no picker (storage + public + banco)
        this.imagePicker.onlyProductAssets = false;

        const searchInput = document.getElementById("image-picker-search");
        const sourceSelect = document.getElementById("image-picker-source");
        if (searchInput) searchInput.value = "";
        if (sourceSelect) sourceSelect.value = "";

        document.getElementById("image-picker-modal")?.classList.add("active");
        this.loadImagePicker(1);
    }

    closeImagePicker() {
        document.getElementById("image-picker-modal")?.classList.remove("active");
        this.imagePicker.targetInputId = "";
        this.imagePicker.targetPreviewId = "";
        this.imagePicker.onlyProductAssets = false;
    }

    async loadImagePicker(page = null) {
        const grid = document.getElementById("image-picker-grid");
        if (!grid) return;

        const currentPage = Number(page || this.imagePicker.page || 1);
        const params = new URLSearchParams();
        params.set("page", String(currentPage));
        params.set("per_page", "18");

        const search =
            document.getElementById("image-picker-search")?.value?.trim() || "";
        const source =
            document.getElementById("image-picker-source")?.value?.trim() || "";
        if (search) params.set("search", search);
        if (source) params.set("source", source);

        try {
            const response = await apiGet(`project-images?${params.toString()}`);
            const items = (response.items || []).filter((image) =>
                this.imagePicker.onlyProductAssets
                    ? this.isProductImageUrl(image.url || "")
                    : true,
            );
            this.imagePicker.page = currentPage;
            this.imagePicker.meta = response.meta || this.imagePicker.meta;

            if (!items.length) {
                grid.innerHTML =
                    '<div class="images-empty">Nenhuma imagem encontrada na galeria.</div>';
            } else {
                grid.innerHTML = items
                    .map(
                        (image) => `
                        <article class="image-picker-card">
                            <img class="image-picker-card-preview" src="${image.url}" alt="${image.name || "imagem"}" loading="lazy">
                            <div class="image-picker-card-body">
                                <strong title="${image.name || "-"}">${image.name || "-"}</strong>
                                <small title="${image.url || "-"}">${image.url || "-"}</small>
                                <div class="image-picker-card-meta">
                                    <span>${image.source || "-"}</span>
                                    <span>${this.formatBytes(image.size || 0)}</span>
                                </div>
                                <button type="button" class="btn btn-primary" onclick="admin.selectImageFromPicker('${String(image.url || "").replace(/'/g, "&#39;")}')">Usar imagem</button>
                            </div>
                        </article>
                    `,
                    )
                    .join("");
            }

            this.renderPagination(
                "image-picker-pagination",
                this.imagePicker.meta,
                (nextPage) => this.loadImagePicker(nextPage),
            );
        } catch (err) {
            grid.innerHTML =
                '<div class="images-empty">Nao foi possivel carregar a galeria.</div>';
            alert(err.message || "Erro ao carregar imagens da galeria.");
        }
    }

    selectImageFromPicker(imageUrl) {
        const targetInput = document.getElementById(this.imagePicker.targetInputId);
        if (!targetInput) {
            alert("Campo de destino nao encontrado.");
            return;
        }

        // Permite selecionar qualquer imagem, mesmo fora da pasta de produtos

        targetInput.value = imageUrl;
        targetInput.dispatchEvent(new Event("input", { bubbles: true }));
        targetInput.dispatchEvent(new Event("change", { bubbles: true }));

        if (this.imagePicker.targetPreviewId) {
            this.setPreview(this.imagePicker.targetPreviewId, imageUrl);
        }

        // Mantem os campos de logo sincronizados entre settings e branding.
        if (this.imagePicker.targetInputId === "conf-brand-logo") {
            const genericLogoField = document.getElementById("conf-logo");
            if (genericLogoField) genericLogoField.value = imageUrl;
        }

        if (this.imagePicker.targetInputId === "conf-logo") {
            const brandLogoField = document.getElementById("conf-brand-logo");
            if (brandLogoField) {
                brandLogoField.value = imageUrl;
                brandLogoField.dispatchEvent(new Event("input", { bubbles: true }));
            }
            this.setPreview("brand-logo-preview", imageUrl);
        }

        this.closeImagePicker();
    }

    formatBytes(bytes) {
        const value = Number(bytes || 0);
        if (value < 1024) return `${value} B`;
        if (value < 1024 * 1024) return `${(value / 1024).toFixed(1)} KB`;
        return `${(value / (1024 * 1024)).toFixed(2)} MB`;
    }

    async loadShipping(page = null) {
        const params = this.getShippingFilters(page);
        const res = await apiGet(`shipping-methods?${params.toString()}`);
        this.shipping = res.items || [];
        this.shippingMeta = res.meta || this.shippingMeta;
        const tbody = document.getElementById("shipping-table-body");
        tbody.innerHTML = this.shipping
            .map(
                (s) => `
            <tr>
                <td>${s.name}</td>
                <td>R$ ${Number(s.price).toFixed(2)}</td>
                <td>${s.active ? "Sim" : "Não"}</td>
                <td>
                    <button onclick="admin.editShipping(${s.id})">✏️</button>
                    <button onclick="admin.deleteShipping(${s.id})" style="color:red">🗑️</button>
                </td>
            </tr>
        `,
            )
            .join("");
        this.renderPagination(
            "shipping-pagination",
            this.shippingMeta,
            (nextPage) => this.loadShipping(nextPage),
        );
    }

    getShippingFilters(page = null) {
        const params = new URLSearchParams();
        params.set("page", String(page || this.shippingMeta.page || 1));
        params.set("per_page", "10");
        const fields = [
            ["search", "shipping-search"],
            ["active", "shipping-active-filter"],
            ["sort_by", "shipping-sort-by"],
            ["sort_dir", "shipping-sort-dir"],
        ];
        fields.forEach(([param, id]) => {
            const value = document.getElementById(id)?.value || "";
            if (value !== "") params.set(param, value);
        });
        return params;
    }

    resetShippingFilters() {
        [
            ["shipping-search", ""],
            ["shipping-active-filter", ""],
            ["shipping-sort-by", "id"],
            ["shipping-sort-dir", "desc"],
        ].forEach(([id, value]) => {
            const el = document.getElementById(id);
            if (el) el.value = value;
        });
        this.loadShipping(1);
    }

    openShippingModal() {
        document.getElementById("shipping-modal").classList.add("active");
        document.getElementById("s-id").value = "";
        document.getElementById("s-name").value = "";
        document.getElementById("s-price").value = "";
    }

    editShipping(id) {
        this.openShippingModal();
        const s = this.shipping.find((x) => x.id == id);
        document.getElementById("s-id").value = s.id;
        document.getElementById("s-name").value = s.name;
        document.getElementById("s-price").value = s.price;
    }

    async saveShipping(e) {
        e.preventDefault();
        const id = document.getElementById("s-id").value;
        const data = {
            name: document.getElementById("s-name").value,
            price: parseFloat(document.getElementById("s-price").value || 0),
            active: 1,
        };
        if (id) {
            await apiPut(`shipping-methods/${id}`, data);
        } else {
            await apiPost("shipping-methods", data);
        }
        this.closeShippingModal();
        await this.loadShipping();
    }

    async deleteShipping(id) {
        if (confirm("Tem certeza?")) {
            await apiDelete(`shipping-methods/${id}`);
            await this.loadShipping();
        }
    }

    closeShippingModal() {
        document.getElementById("shipping-modal").classList.remove("active");
    }

    async loadDrivers(page = null) {
        const params = this.getDriversFilters(page);
        const res = await apiGet(`drivers?${params.toString()}`);
        this.drivers = res.items || [];
        this.driversMeta = res.meta || this.driversMeta;
        const driversTableBody = document.getElementById("drivers-table-body");
        if (driversTableBody) {
            driversTableBody.innerHTML = this.drivers
                .map((driver) => {
                    const statusText = Number(driver.active)
                        ? "Ativo"
                        : "Inativo";
                    const statusClass = Number(driver.active)
                        ? "status-active"
                        : "status-inactive";
                    const onlineText = Number(driver.online)
                        ? "Online"
                        : "Offline";
                    const onlineClass = Number(driver.online)
                        ? "status-online"
                        : "status-offline";

                    return `
                    <tr data-driver-id="${driver.id}">
                        <td><strong>${driver.name}</strong></td>
                        <td>${driver.phone || "-"}</td>
                        <td>${driver.vehicle || "-"}</td>
                        <td>${Number(driver.commission_rate || 0).toFixed(2)}%</td>
                        <td><span class="status-badge ${statusClass}">${statusText}</span></td>
                        <td><span class="status-badge ${onlineClass}">${onlineText}</span></td>
                        <td id="driver-deliveries-${driver.id}">Carregando...</td>
                        <td id="driver-revenue-${driver.id}">Carregando...</td>
                        <td id="driver-commission-${driver.id}">Carregando...</td>
                        <td>
                            <div class="action-buttons">
                                <button class="btn btn-sm btn-primary" onclick="admin.editDriver(${driver.id})" title="Editar">
                                    <i class="fa-solid fa-edit"></i>
                                </button>
                                <button class="btn btn-sm ${Number(driver.active) ? "btn-warning" : "btn-success"}" onclick="admin.toggleDriverStatus(${driver.id}, ${Number(driver.active) ? 0 : 1})" title="${Number(driver.active) ? "Desativar" : "Ativar"}">
                                    <i class="fa-solid ${Number(driver.active) ? "fa-ban" : "fa-check"}"></i>
                                </button>
                                <button class="btn btn-sm ${Number(driver.online) ? "btn-secondary" : "btn-info"}" onclick="admin.toggleDriverOnline(${driver.id}, ${Number(driver.online) ? 0 : 1})" title="${Number(driver.online) ? "Colocar Offline" : "Colocar Online"}">
                                    <i class="fa-solid ${Number(driver.online) ? "fa-wifi-slash" : "fa-wifi"}"></i>
                                </button>
                                <button class="btn btn-sm btn-danger" onclick="admin.deleteDriver(${driver.id})" title="Excluir">
                                    <i class="fa-solid fa-trash"></i>
                                </button>
                            </div>
                        </td>
                    </tr>
                    `;
                })
                .join("");
        }

        this.renderPagination(
            "drivers-pagination",
            this.driversMeta,
            (nextPage) => this.loadDrivers(nextPage),
        );

        const periodDrivers = this.filterItemsByOpsPeriod(
            this.drivers,
            "drivers",
            (driver) =>
                driver.last_seen_at || driver.updated_at || driver.created_at,
        );
        const totalDrivers = Number(periodDrivers.length || 0);
        const onlineDrivers = periodDrivers.filter(
            (driver) => Number(driver.online) === 1,
        ).length;
        const deliveriesOnPage = periodDrivers.reduce(
            (acc, driver) => acc + Number(driver.deliveries_count || 0),
            0,
        );
        const activeDrivers = periodDrivers.filter(
            (driver) => Number(driver.active) === 1,
        ).length;
        const avgDeliveries = periodDrivers.length
            ? deliveriesOnPage / periodDrivers.length
            : 0;
        const totalEl = document.getElementById("drivers-kpi-total");
        const onlineEl = document.getElementById("drivers-kpi-online");
        const deliveriesEl = document.getElementById("drivers-kpi-deliveries");
        const activeEl = document.getElementById("drivers-kpi-active");
        const avgEl = document.getElementById("drivers-kpi-avg");
        const periodEl = document.getElementById("drivers-kpi-period");
        if (totalEl) totalEl.innerText = String(totalDrivers);
        if (onlineEl) onlineEl.innerText = String(onlineDrivers);
        if (deliveriesEl) deliveriesEl.innerText = String(deliveriesOnPage);
        if (activeEl) activeEl.innerText = String(activeDrivers);
        if (avgEl) avgEl.innerText = avgDeliveries.toFixed(1).replace(".", ",");
        if (periodEl)
            periodEl.innerText = this.getOpsPeriodLabel(
                this.opsPeriods.drivers,
            );

        this.populateDriverOptions();

        // Aguardar a DOM ser atualizada antes de carregar estatísticas
        requestAnimationFrame(async () => {
            await this.loadDriverDeliveryStats();
        });
    }

    async loadDriverDeliveryStats() {
        // Carregar estatísticas detalhadas de entregas para cada motorista
        for (const driver of this.drivers) {
            try {
                // Buscar entregas finalizadas do motorista no período atual
                const period = this.opsPeriods.drivers || "30d";
                const startDate = this.getPeriodStartDate(period);

                const res = await apiGet(
                    `deliveries?driver_id=${driver.id}&status=entregue&created_at_from=${startDate}&page=1&per_page=100`,
                );
                const completedDeliveries = res.items || [];

                const totalDeliveries = completedDeliveries.length;
                const totalValue = completedDeliveries.reduce(
                    (sum, delivery) => sum + parseFloat(delivery.total || 0),
                    0,
                );
                const commissionRate = parseFloat(driver.commission_rate || 0);
                const commissionValue = (totalValue * commissionRate) / 100;

                const deliveriesCell = document.getElementById(
                    `driver-deliveries-${driver.id}`,
                );
                const revenueCell = document.getElementById(
                    `driver-revenue-${driver.id}`,
                );
                const commissionCell = document.getElementById(
                    `driver-commission-${driver.id}`,
                );

                if (deliveriesCell)
                    deliveriesCell.textContent = totalDeliveries;
                if (revenueCell)
                    revenueCell.textContent = `R$ ${totalValue.toFixed(2)}`;
                if (commissionCell)
                    commissionCell.textContent = `R$ ${commissionValue.toFixed(2)}`;
            } catch (error) {
                console.error(
                    `Erro ao carregar estatísticas do motorista ${driver.id}:`,
                    error,
                );
                const deliveriesCell = document.getElementById(
                    `driver-deliveries-${driver.id}`,
                );
                const revenueCell = document.getElementById(
                    `driver-revenue-${driver.id}`,
                );
                const commissionCell = document.getElementById(
                    `driver-commission-${driver.id}`,
                );

                if (deliveriesCell) deliveriesCell.textContent = "Erro";
                if (revenueCell) revenueCell.textContent = "Erro";
                if (commissionCell) commissionCell.textContent = "Erro";
            }
        }
    }

    getDriversFilters(page = null) {
        const params = new URLSearchParams();
        params.set("page", String(page || this.driversMeta.page || 1));
        params.set("per_page", "10");
        const fields = [
            ["search", "drivers-search"],
            ["online", "drivers-online-filter"],
            ["active", "drivers-active-filter"],
        ];
        fields.forEach(([param, id]) => {
            const value = document.getElementById(id)?.value || "";
            if (value !== "") params.set(param, value);
        });
        return params;
    }

    resetDriversFilters() {
        [
            ["drivers-search", ""],
            ["drivers-online-filter", ""],
            ["drivers-active-filter", ""],
        ].forEach(([id, value]) => {
            const el = document.getElementById(id);
            if (el) el.value = value;
        });
        this.loadDrivers(1);
    }

    populateDriverOptions() {
        const selects = [document.getElementById("deliveries-driver-filter")];
        selects.forEach((selectEl) => {
            if (!selectEl) return;
            const current = selectEl.value;
            selectEl.innerHTML =
                `<option value="">Todos</option>` +
                (this.drivers || [])
                    .map((d) => `<option value="${d.id}">${d.name}</option>`)
                    .join("");
            selectEl.value = current;
        });
    }

    openDriverModal() {
        document.getElementById("driver-modal").classList.add("active");
        document.getElementById("driver-id").value = "";
        document.getElementById("driver-name").value = "";
        document.getElementById("driver-phone").value = "";
        document.getElementById("driver-password").value = "";
        document.getElementById("driver-vehicle").value = "";
        document.getElementById("driver-commission").value = "0";
        document.getElementById("driver-online").checked = false;
        document.getElementById("driver-active").checked = true;
    }

    editDriver(id) {
        const driver = (this.drivers || []).find(
            (item) => Number(item.id) === Number(id),
        );
        if (!driver) return;
        this.openDriverModal();
        document.getElementById("driver-id").value = driver.id;
        document.getElementById("driver-name").value = driver.name || "";
        document.getElementById("driver-phone").value = driver.phone || "";
        document.getElementById("driver-password").value = "";
        document.getElementById("driver-vehicle").value = driver.vehicle || "";
        document.getElementById("driver-commission").value =
            driver.commission_rate || 0;
        document.getElementById("driver-online").checked =
            Number(driver.online) === 1;
        document.getElementById("driver-active").checked =
            Number(driver.active) === 1;
    }

    async saveDriver(e) {
        e.preventDefault();
        const id = document.getElementById("driver-id").value;
        const password = document.getElementById("driver-password").value;
        const payload = {
            name: document.getElementById("driver-name").value,
            phone: document.getElementById("driver-phone").value,
            vehicle: document.getElementById("driver-vehicle").value,
            commission_rate: parseFloat(
                document.getElementById("driver-commission").value || 0,
            ),
            online: document.getElementById("driver-online").checked ? 1 : 0,
            active: document.getElementById("driver-active").checked ? 1 : 0,
        };

        if (!id && !password.trim()) {
            alert("Informe a senha do entregador.");
            return;
        }

        if (password.trim()) {
            payload.password = password;
        }

        if (id) {
            await apiPut(`drivers/${id}`, payload);
        } else {
            await apiPost("drivers", payload);
        }
        this.closeDriverModal();
        await this.loadDrivers(1);
    }

    async deleteDriver(id) {
        if (!confirm("Excluir motorista?")) return;
        await apiDelete(`drivers/${id}`);
        await this.loadDrivers(1);
    }

    async toggleDriverStatus(id, active) {
        await apiPut(`drivers/${id}`, { active: active });
        await this.loadDrivers(1);
    }

    async toggleDriverOnline(id, online) {
        await apiPut(`drivers/${id}`, { online: online });
        await this.loadDrivers(1);
    }

    async generateDriverReport(period) {
        try {
            const periodMap = {
                daily: "today",
                weekly: "7d",
                monthly: "30d",
            };

            const periodKey = periodMap[period] || "30d";
            const startDate = this.getPeriodStartDate(periodKey);

            // Buscar todas as entregas finalizadas no período
            const deliveriesRes = await apiGet(
                `deliveries?status=finalizado&created_at_from=${startDate}&page=1&per_page=1000`,
            );
            const deliveries = deliveriesRes.items || [];

            // Agrupar por motorista
            const driverStats = {};
            for (const delivery of deliveries) {
                if (!delivery.driver_id) continue;

                if (!driverStats[delivery.driver_id]) {
                    driverStats[delivery.driver_id] = {
                        name:
                            delivery.driver_name ||
                            "Motorista não identificado",
                        deliveries: [],
                        totalValue: 0,
                        commissionValue: 0,
                    };
                }

                driverStats[delivery.driver_id].deliveries.push(delivery);
                driverStats[delivery.driver_id].totalValue += parseFloat(
                    delivery.total || 0,
                );
            }

            // Calcular comissões
            for (const driverId in driverStats) {
                const driver = this.drivers.find((d) => d.id == driverId);
                if (driver) {
                    const commissionRate = parseFloat(
                        driver.commission_rate || 0,
                    );
                    driverStats[driverId].commissionRate = commissionRate;
                    driverStats[driverId].commissionValue =
                        (driverStats[driverId].totalValue * commissionRate) /
                        100;
                }
            }

            // Gerar relatório
            this.generateDriverReportPDF(driverStats, period, startDate);
        } catch (error) {
            console.error("Erro ao gerar relatório:", error);
            alert("Erro ao gerar relatório. Tente novamente.");
        }
    }

    generateDriverReportPDF(driverStats, period, startDate) {
        const { jsPDF } = window.jspdf;
        const doc = new jsPDF();

        // Título
        const periodTitles = {
            daily: "Relatório Diário de Entregas",
            weekly: "Relatório Semanal de Entregas",
            monthly: "Relatório Mensal de Entregas",
        };

        doc.setFontSize(18);
        doc.text(periodTitles[period] || "Relatório de Entregas", 20, 20);

        doc.setFontSize(12);
        doc.text(
            `Período: ${new Date(startDate).toLocaleDateString("pt-BR")} - ${new Date().toLocaleDateString("pt-BR")}`,
            20,
            35,
        );
        doc.text(
            `Data de geração: ${new Date().toLocaleDateString("pt-BR")}`,
            20,
            45,
        );

        let yPosition = 65;

        // Cabeçalho da tabela
        doc.setFontSize(10);
        doc.text("Motorista", 20, yPosition);
        doc.text("Entregas", 100, yPosition);
        doc.text("Valor Total", 130, yPosition);
        doc.text("Comissão", 170, yPosition);

        yPosition += 10;
        doc.line(20, yPosition, 190, yPosition);
        yPosition += 5;

        // Dados dos motoristas
        let totalDeliveries = 0;
        let totalValue = 0;
        let totalCommission = 0;

        for (const driverId in driverStats) {
            const stats = driverStats[driverId];

            if (yPosition > 270) {
                doc.addPage();
                yPosition = 20;
            }

            doc.text(stats.name.substring(0, 25), 20, yPosition);
            doc.text(stats.deliveries.length.toString(), 100, yPosition);
            doc.text(`R$ ${stats.totalValue.toFixed(2)}`, 130, yPosition);
            doc.text(`R$ ${stats.commissionValue.toFixed(2)}`, 170, yPosition);

            totalDeliveries += stats.deliveries.length;
            totalValue += stats.totalValue;
            totalCommission += stats.commissionValue;

            yPosition += 8;
        }

        // Totais
        yPosition += 10;
        doc.line(20, yPosition, 190, yPosition);
        yPosition += 10;

        doc.setFont("helvetica", "bold");
        doc.text("TOTAIS:", 20, yPosition);
        doc.text(totalDeliveries.toString(), 100, yPosition);
        doc.text(`R$ ${totalValue.toFixed(2)}`, 130, yPosition);
        doc.text(`R$ ${totalCommission.toFixed(2)}`, 170, yPosition);

        // Salvar PDF
        const fileName = `relatorio-entregas-${period}-${new Date().toISOString().split("T")[0]}.pdf`;
        doc.save(fileName);
    }

    closeDriverModal() {
        document.getElementById("driver-modal").classList.remove("active");
    }

    async loadDeliveries(page = null) {
        if (!this.drivers || !this.drivers.length) {
            await this.loadDrivers(1);
        }
        const params = this.getDeliveriesFilters(page);
        const res = await apiGet(`deliveries?${params.toString()}`);
        this.deliveries = res.items || [];
        this.deliveriesMeta = res.meta || this.deliveriesMeta;
        const deliveriesWall = document.getElementById("deliveries-wall");
        if (deliveriesWall) {
            deliveriesWall.innerHTML = this.deliveries
                .map((order) => {
                    const code =
                        order.order_code || String(order.id).padStart(6, "0");
                    const selectId = `delivery-driver-${order.id}`;
                    const driverOptions = (this.drivers || [])
                        .map(
                            (driver) =>
                                `<option value="${driver.id}" ${Number(order.driver_id) === Number(driver.id) ? "selected" : ""}>${driver.name}</option>`,
                        )
                        .join("");
                    const status = (order.status || "").replaceAll("_", " ");
                    const statusClass = (order.status || "").replaceAll(
                        "_",
                        "-",
                    );
                    return `
                    <div class="delivery-note ${statusClass}" data-order-id="${order.id}">
                        <div class="delivery-header">
                            <div class="delivery-code">#${code}</div>
                            <div class="delivery-customer">${order.customer_name || "-"}</div>
                        </div>
                        <div class="delivery-address">
                            <strong>Endereço:</strong> ${order.address || "-"}
                        </div>
                        <div class="delivery-status">${status}</div>
                        <div class="delivery-driver">
                            <label>Motorista:</label>
                            <select id="${selectId}">
                                <option value="">Sem motorista</option>
                                ${driverOptions}
                            </select>
                        </div>
                        <div class="delivery-actions">
                            <button class="btn btn-primary btn-sm" onclick="admin.assignDriver(${order.id}, '${selectId}')">Vincular</button>
                            <button class="btn btn-sec btn-sm" onclick="admin.viewOrder(${order.id})">Ver Pedido</button>
                        </div>
                    </div>
                    `;
                })
                .join("");
        }

        const periodDeliveries = this.filterItemsByOpsPeriod(
            this.deliveries,
            "deliveries",
            (order) => order.updated_at || order.created_at,
        );
        const totalDeliveries = periodDeliveries.length;
        const unassigned = periodDeliveries.filter(
            (order) => !order.driver_id,
        ).length;
        const onRoute = periodDeliveries.filter(
            (order) => String(order.status) === "saiu_para_entrega",
        ).length;
        const assignedRate = totalDeliveries
            ? Math.round(
                  ((totalDeliveries - unassigned) / totalDeliveries) * 100,
              )
            : 0;
        const completedRate = totalDeliveries
            ? Math.round(
                  (periodDeliveries.filter((order) =>
                      ["entregue", "finalizado"].includes(String(order.status)),
                  ).length /
                      totalDeliveries) *
                      100,
              )
            : 0;
        const totalEl = document.getElementById("deliveries-kpi-total");
        const unassignedEl = document.getElementById(
            "deliveries-kpi-unassigned",
        );
        const onrouteEl = document.getElementById("deliveries-kpi-onroute");
        const assignedEl = document.getElementById("deliveries-kpi-assigned");
        const completedEl = document.getElementById("deliveries-kpi-completed");
        const periodEl = document.getElementById("deliveries-kpi-period");
        if (totalEl) totalEl.innerText = String(totalDeliveries);
        if (unassignedEl) unassignedEl.innerText = String(unassigned);
        if (onrouteEl) onrouteEl.innerText = String(onRoute);
        if (assignedEl) assignedEl.innerText = `${assignedRate}%`;
        if (completedEl) completedEl.innerText = `${completedRate}%`;
        if (periodEl)
            periodEl.innerText = this.getOpsPeriodLabel(
                this.opsPeriods.deliveries,
            );

        this.renderPagination(
            "deliveries-pagination",
            this.deliveriesMeta,
            (nextPage) => this.loadDeliveries(nextPage),
        );
    }

    getDeliveriesFilters(page = null) {
        const params = new URLSearchParams();
        params.set("page", String(page || this.deliveriesMeta.page || 1));
        params.set("per_page", "10");
        const fields = [
            ["search", "deliveries-search"],
            ["status", "deliveries-status-filter"],
            ["driver_id", "deliveries-driver-filter"],
        ];
        fields.forEach(([param, id]) => {
            const value = document.getElementById(id)?.value || "";
            if (value !== "") params.set(param, value);
        });
        return params;
    }

    resetDeliveriesFilters() {
        [
            ["deliveries-search", ""],
            ["deliveries-status-filter", ""],
            ["deliveries-driver-filter", ""],
        ].forEach(([id, value]) => {
            const el = document.getElementById(id);
            if (el) el.value = value;
        });
        this.loadDeliveries(1);
    }

    async assignDriver(orderId, selectId) {
        const driverId = document.getElementById(selectId)?.value;
        if (!driverId) {
            alert("Selecione um motorista antes de vincular.");
            return;
        }
        await apiPut(`deliveries/${orderId}/assign-driver`, {
            driver_id: Number(driverId),
        });
        await this.loadDeliveries(this.deliveriesMeta.page || 1);
    }

    async loadReports() {
        const from = document.getElementById("report-from")?.value || "";
        const to = document.getElementById("report-to")?.value || "";
        const status = document.getElementById("report-status")?.value || "";
        const paymentMethod =
            document.getElementById("report-payment-method")?.value || "";
        const category =
            document.getElementById("report-category")?.value || "";
        const driver = document.getElementById("report-driver")?.value || "";
        const deliveryType =
            document.getElementById("report-delivery-type")?.value || "";

        const params = new URLSearchParams();
        if (from) params.append("from", from);
        if (to) params.append("to", to);
        if (status) params.append("status", status);
        if (paymentMethod) params.append("payment_method", paymentMethod);
        if (category) params.append("category", category);
        if (driver) params.append("driver", driver);
        if (deliveryType) params.append("delivery_type", deliveryType);

        const res = await apiGet(`reports/overview?${params.toString()}`);
        const report = res.data || {};
        const kpis = report.kpis || {};

        const revenue = Number(kpis.total_revenue || 0);
        const orders = Number(kpis.total_orders || 0);
        const avgTicket = Number(kpis.avg_ticket || 0);
        const newCustomers = Number(kpis.new_customers || 0);

        document.getElementById("report-revenue").innerText =
            `R$ ${revenue.toFixed(2)}`;
        document.getElementById("report-orders").innerText = orders;
        document.getElementById("report-avg-ticket").innerText =
            `R$ ${avgTicket.toFixed(2)}`;
        document.getElementById("report-new-customers").innerText =
            String(newCustomers);

        this.renderReportLists(report);
        this.renderReportCharts(report);
    }

    renderReportLists(report) {
        const statusList = document.getElementById("report-status-list");
        const productsList = document.getElementById("report-products-list");

        const statusRows = report.orders_by_status || [];
        statusList.innerHTML = statusRows.length
            ? statusRows
                  .map(
                      (row) => `
                <div class="report-list-item">
                    <span>${row.status}</span>
                    <strong>${row.total}</strong>
                </div>
            `,
                  )
                  .join("")
            : '<div class="muted">Sem dados para o período.</div>';

        const productsRows = report.top_products || [];
        productsList.innerHTML = productsRows.length
            ? productsRows
                  .map(
                      (row) => `
                <div class="report-list-item">
                    <span>${row.name}</span>
                    <strong>${row.qty} un</strong>
                </div>
            `,
                  )
                  .join("")
            : '<div class="muted">Sem dados para o período.</div>';
    }

    renderReportCharts(report) {
        if (typeof Chart === "undefined") return;

        this.destroyReportCharts();

        const salesSeries = report.sales_series || [];
        const lineCtx = document.getElementById("report-line-chart");
        if (lineCtx) {
            this.charts.line = new Chart(lineCtx, {
                type: "line",
                data: {
                    labels: salesSeries.map((x) => x.period),
                    datasets: [
                        {
                            label: "Vendas (R$)",
                            data: salesSeries.map((x) =>
                                Number(x.total_revenue || 0),
                            ),
                            borderColor: "#5b6cff",
                            backgroundColor: "rgba(91, 108, 255, 0.18)",
                            fill: true,
                            tension: 0.25,
                        },
                    ],
                },
                options: { responsive: true, maintainAspectRatio: false },
            });
        }

        const topProducts = report.top_products || [];
        const barCtx = document.getElementById("report-bar-chart");
        if (barCtx) {
            this.charts.bar = new Chart(barCtx, {
                type: "bar",
                data: {
                    labels: topProducts.map((x) => x.name),
                    datasets: [
                        {
                            label: "Unidades",
                            data: topProducts.map((x) => Number(x.qty || 0)),
                            backgroundColor: "#8b5cf6",
                        },
                    ],
                },
                options: { responsive: true, maintainAspectRatio: false },
            });
        }

        const payments = report.payments_breakdown || [];
        const pieCtx = document.getElementById("report-pie-chart");
        if (pieCtx) {
            this.charts.pie = new Chart(pieCtx, {
                type: "pie",
                data: {
                    labels: payments.map((x) => x.payment_method),
                    datasets: [
                        {
                            data: payments.map((x) => Number(x.total || 0)),
                            backgroundColor: [
                                "#5b6cff",
                                "#22c55e",
                                "#f59e0b",
                                "#ef4444",
                                "#14b8a6",
                            ],
                        },
                    ],
                },
                options: { responsive: true, maintainAspectRatio: false },
            });
        }

        const monthly = report.monthly_comparison || [];
        const monthlyCtx = document.getElementById("report-monthly-chart");
        if (monthlyCtx) {
            this.charts.monthly = new Chart(monthlyCtx, {
                type: "bar",
                data: {
                    labels: monthly.map((x) => x.month),
                    datasets: [
                        {
                            label: "Faturamento mensal (R$)",
                            data: monthly.map((x) =>
                                Number(x.total_revenue || 0),
                            ),
                            backgroundColor: "#0ea5e9",
                        },
                    ],
                },
                options: { responsive: true, maintainAspectRatio: false },
            });
        }
    }

    destroyReportCharts() {
        Object.values(this.charts).forEach((chart) => {
            if (chart && typeof chart.destroy === "function") chart.destroy();
        });
        this.charts = {};
    }

    exportReport(format) {
        const params = this.buildReportParams();
        window.open(
            `/api/reports/export/${format}?${params.toString()}`,
            "_blank",
        );
    }

    buildReportParams() {
        const params = new URLSearchParams();
        const fields = [
            ["from", "report-from"],
            ["to", "report-to"],
            ["status", "report-status"],
            ["payment_method", "report-payment-method"],
            ["category", "report-category"],
            ["driver", "report-driver"],
            ["delivery_type", "report-delivery-type"],
        ];
        fields.forEach(([param, elementId]) => {
            const value = document.getElementById(elementId)?.value || "";
            if (value) params.append(param, value);
        });
        return params;
    }

    async testPayment() {
        const token = document.getElementById("mp-token").value;
        await apiPost("payments/mercadopago/preference", { token });
        alert("Preferência simulada com sucesso.");
    }

    clearPaymentsData() {
        // Limpar KPIs
        document.getElementById("payments-kpi-orders").innerText = "0";
        document.getElementById("payments-kpi-total").innerText = "R$ 0,00";
        document.getElementById("payments-kpi-status").innerText = "0 / 0";
        document.getElementById("payments-kpi-approval").innerText = "0%";
        document.getElementById("payments-kpi-avg").innerText = "R$ 0,00";
        document.getElementById("payments-kpi-top-method").innerText = "-";

        // Limpar lista de métodos
        const list = document.getElementById("payments-methods-list");
        if (list) {
            list.innerHTML = "";
        }
    }

    async loadPaymentsSummary() {
        const from = document.getElementById("payments-from")?.value || "";
        const to = document.getElementById("payments-to")?.value || "";

        // Verificar se pelo menos um filtro foi aplicado
        if (!from && !to) {
            // Limpar dados e mostrar mensagem
            this.clearPaymentsData();
            const list = document.getElementById("payments-methods-list");
            if (list) {
                list.innerHTML =
                    '<div class="muted">Selecione um período e clique em "Aplicar filtro" para ver os dados.</div>';
            }
            return;
        }

        const params = new URLSearchParams();
        if (from) params.set("from", from);
        if (to) params.set("to", to);

        const res = await apiGet(`payments/summary?${params.toString()}`);
        const data = res.data || {};
        const kpis = data.kpis || {};
        const settings = data.settings || {};

        const orders = Number(kpis.total_orders || 0);
        const total = Number(kpis.total_amount || 0);
        const paid = Number(kpis.paid_orders || 0);
        const pending = Number(kpis.pending_orders || 0);
        const approvalRate = orders ? Math.round((paid / orders) * 100) : 0;
        const avgOrder = orders ? total / orders : 0;

        const fromEl = document.getElementById("payments-from");
        const toEl = document.getElementById("payments-to");
        if (fromEl && !fromEl.value && data.from) fromEl.value = data.from;
        if (toEl && !toEl.value && data.to) toEl.value = data.to;

        document.getElementById("payments-kpi-orders").innerText =
            String(orders);
        document.getElementById("payments-kpi-total").innerText =
            `R$ ${total.toFixed(2)}`;
        document.getElementById("payments-kpi-status").innerText =
            `${paid} / ${pending}`;

        const topMethod = (data.methods || [])[0];
        const approvalEl = document.getElementById("payments-kpi-approval");
        const avgEl = document.getElementById("payments-kpi-avg");
        const topEl = document.getElementById("payments-kpi-top-method");
        if (approvalEl) approvalEl.innerText = `${approvalRate}%`;
        if (avgEl) avgEl.innerText = `R$ ${avgOrder.toFixed(2)}`;
        if (topEl)
            topEl.innerText = topMethod
                ? `${topMethod.payment_method} (${topMethod.total})`
                : "-";

        const list = document.getElementById("payments-methods-list");
        list.innerHTML =
            (data.methods || [])
                .map(
                    (m) => `
            <div class="report-list-item">
                <span>${m.payment_method}</span>
                <strong>${m.total} pedidos • R$ ${Number(m.amount || 0).toFixed(2)}</strong>
            </div>
        `,
                )
                .join("") || '<div class="muted">Sem dados no período.</div>';

        document.getElementById("payment-pix-active").checked =
            Number(settings.pix_active || 0) === 1;
        document.getElementById("payment-card-active").checked =
            Number(settings.card_active || 0) === 1;
        document.getElementById("payment-cash-active").checked =
            Number(settings.cash_active || 0) === 1;
        document.getElementById("payment-mp-active").checked =
            Number(settings.mp_active || 0) === 1;
        document.getElementById("payment-pix-key").value =
            settings.pix_key || "";
    }

    async savePaymentSettings() {
        await apiPut("payments/settings", {
            pix_active: document.getElementById("payment-pix-active").checked
                ? 1
                : 0,
            card_active: document.getElementById("payment-card-active").checked
                ? 1
                : 0,
            cash_active: document.getElementById("payment-cash-active").checked
                ? 1
                : 0,
            mp_active: document.getElementById("payment-mp-active").checked
                ? 1
                : 0,
            pix_key: document.getElementById("payment-pix-key").value,
        });
        alert("Configurações de pagamento salvas.");
        await this.loadPaymentsSummary();
    }

    async generateBackup() {
        // Validar campos obrigatórios
        const dbHost = document.getElementById("backup-db-host").value.trim();
        const dbPort = document.getElementById("backup-db-port").value.trim();
        const dbName = document.getElementById("backup-db-name").value.trim();
        const dbUser = document.getElementById("backup-db-user").value.trim();
        const dbPassword = document.getElementById("backup-db-password").value;
        const siteUrl = document.getElementById("backup-site-url").value.trim();

        if (!dbHost || !dbName || !dbUser || !siteUrl) {
            alert("Por favor, preencha todos os campos obrigatórios.");
            return;
        }

        // Mostrar progresso
        document.getElementById("backup-progress").style.display = "block";
        document.getElementById("backup-result").style.display = "none";

        try {
            const payload = {
                db_host: dbHost,
                db_port: dbPort,
                db_name: dbName,
                db_user: dbUser,
                db_password: dbPassword,
                site_url: siteUrl,
            };

            const res = await apiPost("public/backup/generate", payload);

            // Esconder progresso
            document.getElementById("backup-progress").style.display = "none";

            if (res.success) {
                // Mostrar resultado de sucesso
                document.getElementById("backup-result").style.display =
                    "block";
                document.getElementById("backup-download-link").href =
                    res.download_url;
                document.getElementById("backup-download-link").innerText =
                    `Baixar ${res.filename}`;
            } else {
                throw new Error(res.message || "Erro desconhecido");
            }
        } catch (error) {
            // Esconder progresso
            document.getElementById("backup-progress").style.display = "none";

            console.error("Erro ao gerar backup:", error);
            alert("Erro ao gerar backup: " + error.message);
        }
    }

    prefillBackup() {
        const dbHost = document.getElementById("bk-db-host");
        const dbName = document.getElementById("bk-db-name");
        const dbUser = document.getElementById("bk-db-user");
        const dbPass = document.getElementById("bk-db-pass");
        const dbPort = document.getElementById("bk-db-port");
        const appEnv = document.getElementById("bk-env");
        const appUrl = document.getElementById("bk-url");
        const projectName = document.getElementById("bk-project");
        const includeDb = document.getElementById("bk-include-db");

        if (dbHost && !dbHost.value) dbHost.value = dbHost.defaultValue || "";
        if (dbName && !dbName.value) dbName.value = dbName.defaultValue || "";
        if (dbUser && !dbUser.value) dbUser.value = dbUser.defaultValue || "";
        if (dbPass && !dbPass.value) dbPass.value = dbPass.defaultValue || "";
        if (dbPort && !dbPort.value) dbPort.value = dbPort.defaultValue || "3306";
        if (appEnv && !appEnv.value) appEnv.value = "local";
        if (appUrl && !appUrl.value) appUrl.value = appUrl.defaultValue || window.location.origin;
        if (projectName && !projectName.value) {
            projectName.value = projectName.defaultValue || "Gourmet System";
        }
        if (
            includeDb &&
            includeDb.checked === false &&
            !includeDb.dataset.userChanged
        ) {
            includeDb.checked = true;
        }

        const envEl = document.getElementById("backup-kpi-env");
        const readyEl = document.getElementById("backup-kpi-ready");
        if (envEl) envEl.innerText = appEnv?.value || "local";
        if (readyEl) readyEl.innerText = "Pronto";
    }

    async generateBuild() {
        const button = document.querySelector(
            '#view-backup button[onclick="admin.generateBuild()"]',
        );
        const includeDatabase =
            document.getElementById("bk-include-db")?.checked !== false;
        const appEnv = document.getElementById("bk-env").value;
        const appUrlField = document.getElementById("bk-url");
        const normalizedAppUrl = this.normalizeBuildUrl(
            appUrlField.value,
            appEnv,
        );
        appUrlField.value = normalizedAppUrl;
        const payload = {
            db_host: document.getElementById("bk-db-host").value,
            db_name: document.getElementById("bk-db-name").value,
            db_user: document.getElementById("bk-db-user").value,
            db_pass: document.getElementById("bk-db-pass").value,
            db_port: document.getElementById("bk-db-port").value,
            app_env: appEnv,
            app_url: normalizedAppUrl,
            project_name: document.getElementById("bk-project").value,
            include_database: includeDatabase,
        };
        const box = document.getElementById("backup-result");
        box.style.display = "block";
        box.innerHTML = `<strong>Gerando arquivos de deploy${includeDatabase ? " com SQL" : " sem SQL"}...</strong>`;

        if (button) {
            button.disabled = true;
            button.innerText = "Gerando...";
        }

        try {
            const res = await apiPost("build/deploy", payload, {
                timeoutMs: 0,
            });

            const resultLinks = [
                `<a href="${res.zip}" target="_blank">Download ZIP</a>`,
                res.sql
                    ? `<a href="${res.sql}" target="_blank">Download SQL</a>`
                    : "<span>Backup SQL não incluído neste build</span>",
                `<a href="${res.env}" target="_blank">.env</a>`,
                `<a href="${res.install}" target="_blank">install.php</a>`,
            ];

            const requiredFilesHtml = Array.isArray(res.required_files)
                ? `<br><strong>Arquivos essenciais no pacote:</strong><br>${res.required_files.map((item) => `- ${item}`).join("<br>")}`
                : "";

            box.innerHTML = `
                <strong>Build gerado:</strong> ${res.build_id}<br>
                ${resultLinks.join("<br>")}
                ${requiredFilesHtml}
            `;
            const lastEl = document.getElementById("backup-kpi-last");
            const readyEl = document.getElementById("backup-kpi-ready");
            if (lastEl) lastEl.innerText = new Date().toLocaleString("pt-BR");
            if (readyEl) readyEl.innerText = "Concluído";

            this.loadBuilds();
        } catch (error) {
            console.error("Erro ao gerar build:", error);
            box.innerHTML = `<strong>Erro ao gerar build:</strong> ${error.message}`;
            alert("Erro ao gerar build: " + error.message);
        } finally {
            if (button) {
                button.disabled = false;
                button.innerText = "Gerar Build Local";
            }
        }
    }

    normalizeBuildUrl(url, appEnv) {
        const trimmedUrl = String(url || "").trim();
        if (!trimmedUrl) {
            return trimmedUrl;
        }

        if (/^https?:\/\//i.test(trimmedUrl)) {
            return trimmedUrl.replace(/\/+$/, "");
        }

        const scheme = appEnv === "local" ? "http://" : "https://";
        return `${scheme}${trimmedUrl.replace(/^\/+/, "").replace(/\/+$/, "")}`;
    }

    async loadBuilds() {
        try {
            const res = await apiGet("builds");
            this.renderBuilds(res.builds.data);
        } catch (error) {
            console.error("Erro ao carregar builds:", error);
            document.getElementById("builds-list").innerHTML =
                '<div class="loading">Erro ao carregar builds</div>';
        }
    }

    renderBuilds(builds) {
        const container = document.getElementById("builds-list");

        if (!builds || builds.length === 0) {
            container.innerHTML =
                '<div class="loading">Nenhum build encontrado</div>';
            return;
        }

        const itemsHtml = builds
            .map((build) => {
                const isComplete =
                    build.zip_generated &&
                    build.env_generated &&
                    build.install_generated;
                const hasError = build.error_message;
                const cssClass = hasError
                    ? "error"
                    : isComplete
                      ? "success"
                      : "";

                const statusBadges = [];
                if (build.sql_generated)
                    statusBadges.push(
                        '<span class="status-badge status-success">SQL</span>',
                    );
                if (build.zip_generated)
                    statusBadges.push(
                        '<span class="status-badge status-success">ZIP</span>',
                    );
                if (build.env_generated)
                    statusBadges.push(
                        '<span class="status-badge status-success">ENV</span>',
                    );
                if (build.install_generated)
                    statusBadges.push(
                        '<span class="status-badge status-success">INSTALL</span>',
                    );
                if (!build.sql_file && !hasError)
                    statusBadges.push(
                        '<span class="status-badge status-pending">SEM SQL</span>',
                    );
                if (hasError)
                    statusBadges.push(
                        '<span class="status-badge status-error">ERRO</span>',
                    );

                const fileLinks = [];
                if (build.sql_file)
                    fileLinks.push(
                        `<a href="${build.download_urls.sql}" target="_blank" class="file-link"><i class="fas fa-database"></i>SQL</a>`,
                    );
                if (build.zip_file)
                    fileLinks.push(
                        `<a href="${build.download_urls.zip}" target="_blank" class="file-link"><i class="fas fa-file-archive"></i>ZIP</a>`,
                    );
                if (build.env_file)
                    fileLinks.push(
                        `<a href="${build.download_urls.env}" target="_blank" class="file-link"><i class="fas fa-cog"></i>ENV</a>`,
                    );
                if (build.install_file)
                    fileLinks.push(
                        `<a href="${build.download_urls.install}" target="_blank" class="file-link"><i class="fas fa-tools"></i>INSTALL</a>`,
                    );

                return `
                <div class="build-item ${cssClass}">
                    <div class="build-header">
                        <label class="build-select-row">
                            <input type="checkbox" class="build-checkbox" value="${build.build_id}" onchange="admin.updateBuildBulkActions()">
                            <span class="build-id">${build.build_id}</span>
                        </label>
                        <div class="build-date">${new Date(build.created_at).toLocaleString("pt-BR")}</div>
                    </div>
                    <div class="build-status">
                        ${statusBadges.join("")}
                    </div>
                    <div class="build-files">
                        ${fileLinks.join("")}
                    </div>
                    ${hasError ? `<div style="color: #ef4444; margin-top: 8px;">Erro: ${build.error_message}</div>` : ""}
                    <div class="build-actions">
                        <button onclick="admin.deleteBuild('${build.build_id}')" class="btn-small btn-danger">Excluir</button>
                    </div>
                </div>
            `;
            })
            .join("");

        container.innerHTML = `
            <div class="builds-toolbar">
                <label class="build-select-row">
                    <input type="checkbox" id="builds-select-all" onchange="admin.toggleAllBuildSelections(this.checked)">
                    <span>Selecionar todos</span>
                </label>
                <button id="bulk-delete-builds-btn" onclick="admin.deleteSelectedBuilds()" class="btn-small btn-danger" disabled>Excluir Selecionados</button>
            </div>
            ${itemsHtml}
        `;

        this.updateBuildBulkActions();
    }

    async deleteBuild(buildId) {
        if (!confirm("Tem certeza que deseja excluir este build?")) return;

        try {
            await apiDelete(`builds/${buildId}`);
            this.loadBuilds();
            alert("Build excluído com sucesso!");
        } catch (error) {
            console.error("Erro ao excluir build:", error);
            alert("Erro ao excluir build");
        }
    }

    toggleAllBuildSelections(checked) {
        document
            .querySelectorAll("#builds-list .build-checkbox")
            .forEach((checkbox) => {
                checkbox.checked = checked;
            });
        this.updateBuildBulkActions();
    }

    updateBuildBulkActions() {
        const checkboxes = Array.from(
            document.querySelectorAll("#builds-list .build-checkbox"),
        );
        const checked = checkboxes.filter((checkbox) => checkbox.checked);
        const selectAll = document.getElementById("builds-select-all");
        const bulkDeleteButton = document.getElementById(
            "bulk-delete-builds-btn",
        );

        if (selectAll) {
            selectAll.checked =
                checkboxes.length > 0 && checked.length === checkboxes.length;
            selectAll.indeterminate =
                checked.length > 0 && checked.length < checkboxes.length;
        }

        if (bulkDeleteButton) {
            bulkDeleteButton.disabled = checked.length === 0;
            bulkDeleteButton.innerText =
                checked.length > 0
                    ? `Excluir Selecionados (${checked.length})`
                    : "Excluir Selecionados";
        }
    }

    async deleteSelectedBuilds() {
        const selectedBuildIds = Array.from(
            document.querySelectorAll("#builds-list .build-checkbox:checked"),
        ).map((checkbox) => checkbox.value);

        if (selectedBuildIds.length === 0) {
            alert("Selecione pelo menos um build para excluir.");
            return;
        }

        const confirmed = confirm(
            `Excluir ${selectedBuildIds.length} build(s) selecionado(s)?`,
        );
        if (!confirmed) return;

        try {
            const response = await apiPost("builds/bulk-delete", {
                build_ids: selectedBuildIds,
            });
            await this.loadBuilds();
            alert(
                `Exclusão concluída. Builds removidos: ${response.deleted_builds || 0}. Arquivos removidos: ${response.deleted_files || 0}.`,
            );
        } catch (error) {
            console.error("Erro ao excluir builds em massa:", error);
            alert("Erro ao excluir builds em massa: " + error.message);
        }
    }

    async clearBuildCache() {
        try {
            await apiPost("builds/clear-cache");
            alert("Cache limpo com sucesso!");
        } catch (error) {
            console.error("Erro ao limpar cache:", error);
            alert("Erro ao limpar cache");
        }
    }

    async cleanupOldBuilds() {
        const confirmed = confirm(
            "Excluir builds antigos quebrados, ZIPs legados e pastas temporárias antigas?",
        );
        if (!confirmed) return;

        try {
            const response = await apiPost("builds/cleanup-old");
            this.loadBuilds();
            alert(
                `Limpeza concluída. Builds removidos: ${response.deleted_builds || 0}. Arquivos removidos: ${response.deleted_files || 0}. Pastas removidas: ${response.deleted_directories || 0}.`,
            );
        } catch (error) {
            console.error("Erro ao limpar arquivos antigos:", error);
            alert("Erro ao limpar arquivos antigos: " + error.message);
        }
    }

    initBackupSection() {
        const includeDb = document.getElementById("bk-include-db");
        if (includeDb && !includeDb.dataset.bound) {
            includeDb.addEventListener("change", () => {
                includeDb.dataset.userChanged = "1";
            });
            includeDb.dataset.bound = "1";
        }
        this.loadBuilds();
    }

    async loadSettings() {
        const res = await apiGet("settings");
        const config = res.data || {};
        document.getElementById("conf-name").value = config.store_name || "";
        document.getElementById("conf-whatsapp").value = config.whatsapp || "";
        document.getElementById("conf-delivery-fee").value =
            config.delivery_fee || "0.00";
        document.getElementById("conf-logo").value = config.logo_url || "";
        document.getElementById("conf-favicon").value =
            config.favicon_url || "";
        const brandLogo = document.getElementById("conf-brand-logo");
        const brandBanner = document.getElementById("conf-brand-banner");
        const logoWidth = document.getElementById("conf-logo-width");
        const logoHeight = document.getElementById("conf-logo-height");
        const logoResponsive = document.getElementById("conf-logo-responsive");
        const logoPosition = document.getElementById("conf-logo-position");
        const logoMargin = document.getElementById("conf-logo-margin");
        const trackPosition = document.getElementById("conf-track-position");
        if (brandLogo) brandLogo.value = config.logo_url || "";
        if (brandBanner) brandBanner.value = config.banner_url || "";
        if (logoWidth) logoWidth.value = config.logo_width || "";
        if (logoHeight) logoHeight.value = config.logo_height || "";
        if (logoResponsive)
            logoResponsive.checked = config.logo_responsive === "1";
        if (logoPosition) logoPosition.value = config.logo_position || "left";
        if (logoMargin) logoMargin.value = config.logo_margin || "";
        if (trackPosition)
            trackPosition.value = config.track_position || "left";
        this.setPreview("brand-logo-preview", config.logo_url || "");
        this.setPreview("brand-banner-preview", config.banner_url || "");
        this.setPreview("favicon-preview", config.favicon_url || "");

        const nameKpi = document.getElementById("settings-kpi-name");
        const waKpi = document.getElementById("settings-kpi-whatsapp");
        const feeKpi = document.getElementById("settings-kpi-fee");
        const logoKpi = document.getElementById("branding-kpi-logo");
        const bannerKpi = document.getElementById("branding-kpi-banner");
        const brandUpdatedKpi = document.getElementById("branding-kpi-updated");
        if (nameKpi) nameKpi.innerText = config.store_name || "Não definido";
        if (waKpi) waKpi.innerText = config.whatsapp || "Não definido";
        if (feeKpi)
            feeKpi.innerText = `R$ ${Number(config.delivery_fee || 0).toFixed(2)}`;
        if (logoKpi) {
            const logoStatus = config.logo_url ? "Configurada" : "Não definida";
            const logoSize =
                config.logo_width && config.logo_height
                    ? ` (${config.logo_width}x${config.logo_height}px)`
                    : "";
            const responsive =
                config.logo_responsive === "1" ? " - Responsiva" : "";
            const position =
                config.logo_position && config.logo_position !== "left"
                    ? ` - ${config.logo_position}`
                    : "";
            logoKpi.innerText = logoStatus + logoSize + responsive + position;
        }
        if (bannerKpi)
            bannerKpi.innerText = config.banner_url
                ? "Configurado"
                : "Não definido";
        if (brandUpdatedKpi)
            brandUpdatedKpi.innerText = new Date().toLocaleString("pt-BR");
    }

    async loadWhatsapp() {
        const res = await apiGet("settings");
        const config = res.data || {};
        document.getElementById("wa-token").value = config.whatsapp_token || "";
        document.getElementById("wa-phone-id").value =
            config.whatsapp_phone_id || "";
        document.getElementById("wa-phone-number").value =
            config.whatsapp_phone_number || "";
        const configured =
            !!config.whatsapp_token &&
            !!config.whatsapp_phone_id &&
            !!config.whatsapp_phone_number;
        const statusEl = document.getElementById("wa-kpi-config");
        const phoneEl = document.getElementById("wa-kpi-phone");
        const updatedEl = document.getElementById("wa-kpi-updated");
        if (statusEl)
            statusEl.innerText = configured ? "Configurado" : "Não configurado";
        if (phoneEl) phoneEl.innerText = config.whatsapp_phone_number || "-";
        if (updatedEl) updatedEl.innerText = new Date().toLocaleString("pt-BR");

        await this.loadWhatsappInbox(this.waMeta.page || 1);
    }

    async saveWhatsapp() {
        await apiPut("settings", {
            whatsapp_token: document.getElementById("wa-token").value,
            whatsapp_phone_id: document.getElementById("wa-phone-id").value,
            whatsapp_phone_number:
                document.getElementById("wa-phone-number").value,
        });
        alert("Credenciais salvas!");
        await this.loadWhatsapp();
    }

    persistWhatsappUsage() {
        localStorage.setItem(
            "admin_whatsapp_usage",
            JSON.stringify(this.waUsage),
        );
    }

    trackWhatsappApiUsage({ calls = 0, sent = 0 } = {}) {
        this.waUsage.api_calls =
            Number(this.waUsage.api_calls || 0) + Number(calls || 0);
        this.waUsage.sent_messages =
            Number(this.waUsage.sent_messages || 0) + Number(sent || 0);
        this.persistWhatsappUsage();
    }

    renderWhatsappConsumption(inbound = 0, outbound = 0) {
        const callsEl = document.getElementById("wa-kpi-api-calls");
        const sentEl = document.getElementById("wa-kpi-api-sent");
        const responseEl = document.getElementById("wa-kpi-response");
        if (callsEl) callsEl.innerText = String(this.waUsage.api_calls || 0);
        if (sentEl) sentEl.innerText = String(this.waUsage.sent_messages || 0);
        const responseRate = inbound
            ? Math.min(Math.round((outbound / inbound) * 100), 100)
            : 0;
        if (responseEl) responseEl.innerText = `${responseRate}%`;
    }

    async loadWhatsappInbox(page = null) {
        const archived = document.getElementById("wa-show-archived")?.checked
            ? 1
            : 0;
        const search = document.getElementById("wa-chat-search")?.value || "";
        const params = new URLSearchParams();
        params.set("archived", String(archived));
        params.set("page", String(page || this.waMeta.page || 1));
        params.set("per_page", "20");
        if (search.trim()) params.set("search", search.trim());

        const res = await apiGet(`admin/messages?${params.toString()}`);
        this.trackWhatsappApiUsage({ calls: 1 });
        this.waMeta = res.meta || this.waMeta;
        const list = document.getElementById("wa-chat-list");
        if (!list) return;

        const items = res.items || [];
        list.innerHTML =
            items
                .map((c) => {
                    const safeName = String(c.name || "Cliente")
                        .replace(/\\/g, "\\\\")
                        .replace(/'/g, "\\'");
                    const activeClass =
                        Number(this.waActiveCustomer) === Number(c.customer_id)
                            ? "active"
                            : "";
                    return `
            <div class="chat-item ${activeClass}" onclick="admin.openWhatsappChat(${c.customer_id}, '${safeName}')">
                <strong>${c.name || "Cliente"} <span class="chat-presence ${this.isRecentlyActive(c.created_at) ? "online" : "offline"}"></span></strong>
                <div class="muted">${c.body || ""}</div>
            </div>
        `;
                })
                .join("") ||
            '<div class="muted" style="padding:12px;">Sem conversas iniciadas no chat.</div>';

        const inbound = items.filter(
            (item) => String(item.sender) === "customer",
        ).length;
        const outbound = items.filter(
            (item) => String(item.sender) === "admin",
        ).length;

        const totalEl = document.getElementById("wa-kpi-conversations");
        const inboundEl = document.getElementById("wa-kpi-inbound");
        const outboundEl = document.getElementById("wa-kpi-outbound");
        if (totalEl)
            totalEl.innerText = String(this.waMeta.total || items.length || 0);
        if (inboundEl) inboundEl.innerText = String(inbound);
        if (outboundEl) outboundEl.innerText = String(outbound);
        this.renderWhatsappConsumption(inbound, outbound);

        this.renderPagination("wa-chat-pagination", this.waMeta, (nextPage) =>
            this.loadWhatsappInbox(nextPage),
        );
    }

    async openWhatsappChat(customerId, name) {
        this.waActiveCustomer = customerId;
        const header = document.getElementById("wa-chat-header");
        if (header) header.innerText = name || "Cliente";

        const res = await apiGet(`admin/messages/${customerId}`);
        this.trackWhatsappApiUsage({ calls: 1 });
        const list = document.getElementById("wa-chat-messages");
        if (!list) return;

        list.innerHTML = (res.items || [])
            .map((m) => `<div class="chat-msg ${m.sender}">${m.body}</div>`)
            .join("");
        list.scrollTop = list.scrollHeight;
        await this.loadWhatsappInbox(this.waMeta.page || 1);
    }

    async sendWhatsappMessage() {
        const text = document.getElementById("wa-chat-text")?.value.trim();
        if (!text || !this.waActiveCustomer) return;
        await apiPost("admin/messages", {
            customer_id: this.waActiveCustomer,
            body: text,
        });
        this.trackWhatsappApiUsage({ calls: 1, sent: 1 });
        document.getElementById("wa-chat-text").value = "";
        await this.openWhatsappChat(
            this.waActiveCustomer,
            document.getElementById("wa-chat-header").innerText,
        );
    }

    async archiveWhatsappChat() {
        if (!this.waActiveCustomer) return;
        await apiPost(`admin/chats/${this.waActiveCustomer}/archive`, {
            archived: 1,
        });
        this.trackWhatsappApiUsage({ calls: 1 });
        await this.loadWhatsappInbox(this.waMeta.page || 1);
    }

    async deleteWhatsappChat() {
        if (!this.waActiveCustomer) return;
        if (!confirm("Excluir conversa do WhatsApp?")) return;
        await apiDelete(`admin/chats/${this.waActiveCustomer}`);
        this.trackWhatsappApiUsage({ calls: 1 });
        this.waActiveCustomer = null;
        const header = document.getElementById("wa-chat-header");
        const body = document.getElementById("wa-chat-messages");
        if (header) header.innerText = "Selecione uma conversa";
        if (body) body.innerHTML = "";
        await this.loadWhatsappInbox(this.waMeta.page || 1);
    }

    reportWhatsappChat() {
        if (!this.waActiveCustomer) return;
        window.open(
            `/api/admin/chats/${this.waActiveCustomer}/report`,
            "_blank",
        );
    }

    async loadChatList(page = null) {
        const archived = document.getElementById("chat-show-archived")?.checked
            ? 1
            : 0;
        const search = document.getElementById("chat-search")?.value || "";
        const params = new URLSearchParams();
        params.set("archived", String(archived));
        params.set("page", String(page || this.chatMeta.page || 1));
        params.set("per_page", "20");
        if (search.trim()) params.set("search", search.trim());

        const res = await apiGet(`admin/messages?${params.toString()}`);
        this.chatMeta = res.meta || this.chatMeta;
        const list = document.getElementById("chat-list");
        const items = res.items || [];
        list.innerHTML =
            items
                .map(
                    (c) => `
            <div class="chat-item" onclick="admin.openChat(${c.customer_id}, '${(c.name || "").replace(/'/g, "\'")}')">
                <strong>${c.name || "Cliente"} <span class="chat-presence ${this.isRecentlyActive(c.message_created_at || c.customer_created_at) ? "online" : "offline"}"></span></strong>
                <div class="muted">${c.body || (c.customer_id ? "Cliente cadastrado - sem mensagens" : "")}</div>
            </div>
        `,
                )
                .join("") ||
            '<div class="muted" style="padding:12px;">Sem conversas.</div>';

        const periodItems = this.filterItemsByOpsPeriod(
            items,
            "chat",
            (chat) => chat.message_created_at || chat.customer_created_at,
        );
        const totalChats = Number(periodItems.length || 0);
        const activeChats = periodItems.filter((c) =>
            this.isRecentlyActive(c.created_at),
        ).length;
        const totalEl = document.getElementById("chat-kpi-total");
        const activeEl = document.getElementById("chat-kpi-active");
        const backlogEl = document.getElementById("chat-kpi-backlog");
        const archivedEl = document.getElementById("chat-kpi-archived");
        const periodEl = document.getElementById("chat-kpi-period");
        const backlog = items.filter(
            (c) => String(c.sender) === "customer",
        ).length;
        if (totalEl) totalEl.innerText = String(totalChats);
        if (activeEl) activeEl.innerText = String(activeChats);
        if (backlogEl) backlogEl.innerText = String(backlog);
        if (archivedEl) archivedEl.innerText = archived ? "Sim" : "Não";
        if (periodEl)
            periodEl.innerText = this.getOpsPeriodLabel(this.opsPeriods.chat);
        this.renderChatSummaryChart(totalChats, activeChats);

        this.renderPagination("chat-pagination", this.chatMeta, (nextPage) =>
            this.loadChatList(nextPage),
        );
    }

    destroyOpsChart(key) {
        const chart = this.opsCharts[key];
        if (chart && typeof chart.destroy === "function") {
            chart.destroy();
        }
        this.opsCharts[key] = null;
    }

    renderChatSummaryChart(total, active) {
        if (typeof Chart === "undefined") return;
        const canvas = document.getElementById("chat-summary-chart");
        if (!canvas) return;
        this.destroyOpsChart("chat");

        const inactive = Math.max(Number(total || 0) - Number(active || 0), 0);
        this.opsCharts.chat = new Chart(canvas, {
            type: "doughnut",
            data: {
                labels: ["Ativas", "Inativas"],
                datasets: [
                    {
                        data: [Number(active || 0), inactive],
                        backgroundColor: ["#22c55e", "#cbd5e1"],
                    },
                ],
            },
            options: { responsive: true, maintainAspectRatio: false },
        });
    }

    renderDeliveriesSummaryChart(items) {
        if (typeof Chart === "undefined") return;
        const canvas = document.getElementById("deliveries-summary-chart");
        if (!canvas) return;
        this.destroyOpsChart("deliveries");

        const statuses = [
            "novo",
            "em_preparo",
            "saiu_para_entrega",
            "entregue",
            "finalizado",
        ];
        const counts = statuses.map(
            (status) =>
                (items || []).filter((order) => String(order.status) === status)
                    .length,
        );

        this.opsCharts.deliveries = new Chart(canvas, {
            type: "bar",
            data: {
                labels: statuses.map((status) => status.replaceAll("_", " ")),
                datasets: [
                    {
                        label: "Pedidos",
                        data: counts,
                        backgroundColor: "#5b6cff",
                    },
                ],
            },
            options: { responsive: true, maintainAspectRatio: false },
        });
    }

    renderDriversSummaryChart(items) {
        if (typeof Chart === "undefined") return;
        const canvas = document.getElementById("drivers-summary-chart");
        if (!canvas) return;
        this.destroyOpsChart("drivers");

        const top = [...(items || [])]
            .sort(
                (a, b) =>
                    Number(b.deliveries_count || 0) -
                    Number(a.deliveries_count || 0),
            )
            .slice(0, 6);

        this.opsCharts.drivers = new Chart(canvas, {
            type: "bar",
            data: {
                labels: top.map((driver) => driver.name || "Motorista"),
                datasets: [
                    {
                        label: "Entregas",
                        data: top.map((driver) =>
                            Number(driver.deliveries_count || 0),
                        ),
                        backgroundColor: "#0ea5e9",
                    },
                ],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                scales: { y: { beginAtZero: true } },
            },
        });
    }

    isRecentlyActive(dateValue) {
        if (!dateValue) return false;
        const ts = new Date(dateValue).getTime();
        if (Number.isNaN(ts)) return false;
        return Date.now() - ts <= 5 * 60 * 1000;
    }

    async openChat(customerId, name) {
        // Open chat in a popup window
        const popup = window.open(
            `/admin/chat/${customerId}`,
            `chat_${customerId}`,
            "width=400,height=600,scrollbars=yes,resizable=yes",
        );

        if (popup) {
            popup.focus();
        }
    }

    async sendAdminChat() {
        const text = document.getElementById("admin-chat-text").value.trim();
        if (!text || !this.activeChatCustomer) return;
        await apiPost("admin/messages", {
            customer_id: this.activeChatCustomer,
            body: text,
        });
        document.getElementById("admin-chat-text").value = "";
        await this.openChat(
            this.activeChatCustomer,
            document.getElementById("admin-chat-header").innerText,
        );
        await this.loadChatList();
    }

    async archiveChat() {
        if (!this.activeChatCustomer) return;
        await apiPost(`admin/chats/${this.activeChatCustomer}/archive`, {
            archived: 1,
        });
        await this.loadChatList();
    }

    async deleteChat() {
        if (!this.activeChatCustomer) return;
        if (!confirm("Excluir conversa?")) return;
        await apiDelete(`admin/chats/${this.activeChatCustomer}`);
        this.activeChatCustomer = null;
        document.getElementById("admin-chat-header").innerText =
            "Selecione uma conversa";
        document.getElementById("admin-chat-messages").innerHTML = "";
        await this.loadChatList();
    }

    reportChat() {
        if (!this.activeChatCustomer) return;
        window.open(
            `/api/admin/chats/${this.activeChatCustomer}/report`,
            "_blank",
        );
    }

    async saveSettings() {
        await apiPut("settings", {
            store_name: document.getElementById("conf-name").value,
            whatsapp: document.getElementById("conf-whatsapp").value,
            delivery_fee: document.getElementById("conf-delivery-fee").value,
            logo_url: document.getElementById("conf-logo").value,
            favicon_url: document.getElementById("conf-favicon").value,
        });
        alert("Configurações salvas!");
        await this.loadSettings();
    }

    async saveBranding() {
        await apiPut("settings", {
            logo_url: document.getElementById("conf-brand-logo").value,
            banner_url: document.getElementById("conf-brand-banner").value,
            logo_width: document.getElementById("conf-logo-width").value,
            logo_height: document.getElementById("conf-logo-height").value,
            logo_responsive: document.getElementById("conf-logo-responsive")
                .checked
                ? "1"
                : "0",
            logo_position: document.getElementById("conf-logo-position").value,
            logo_margin: document.getElementById("conf-logo-margin").value,
            track_position: document.getElementById("conf-track-position")
                .value,
        });
        alert("Configurações de branding salvas!");
        await this.loadSettings();
    }

    // Import functions
    async importProducts() {
        const fileInput = document.getElementById("import-products-file");
        const file = fileInput.files[0];

        if (!file) {
            alert("Selecione um arquivo primeiro.");
            return;
        }

        const formData = new FormData();
        formData.append("file", file);

        try {
            document.getElementById("import-btn").disabled = true;
            document.getElementById("import-btn").innerHTML =
                '<i class="fa-solid fa-spinner fa-spin"></i> Importando...';

            const res = await fetch("/api/products/import", {
                method: "POST",
                body: formData,
                headers: {
                    "X-CSRF-TOKEN":
                        document
                            .querySelector('meta[name="csrf-token"]')
                            ?.getAttribute("content") || "",
                },
            });

            const result = await res.json();

            if (result.success) {
                document.getElementById("import-success-text").innerText =
                    result.message;
                document.getElementById("import-success").style.display =
                    "block";
                document.getElementById("import-error").style.display = "none";
                document.getElementById("import-results").style.display =
                    "block";

                // Reload products list if we're on products page
                if (this.currentView === "products") {
                    await this.loadProducts();
                }
            } else {
                const errorList = document.getElementById("import-error-list");
                errorList.innerHTML = result.errors
                    .map((error) => `<li>${error}</li>`)
                    .join("");
                document.getElementById("import-error").style.display = "block";
                document.getElementById("import-success").style.display =
                    "none";
                document.getElementById("import-results").style.display =
                    "block";
            }
        } catch (err) {
            alert("Erro ao importar produtos: " + err.message);
        } finally {
            document.getElementById("import-btn").disabled = false;
            document.getElementById("import-btn").innerHTML =
                '<i class="fa-solid fa-upload"></i> Importar Produtos';
        }
    }

    async downloadProductTemplate() {
        try {
            const response = await fetch("/api/products/template");
            const blob = await response.blob();
            const url = window.URL.createObjectURL(blob);
            const a = document.createElement("a");
            a.href = url;
            a.download = "produtos_template.csv";
            document.body.appendChild(a);
            a.click();
            window.URL.revokeObjectURL(url);
            document.body.removeChild(a);
        } catch (err) {
            alert("Erro ao baixar template: " + err.message);
        }
    }

    getOpsPeriodLabel(period) {
        if (period === "today") return "Hoje";
        if (period === "30d") return "30 dias";
        return "7 dias";
    }

    loadDriverHub() {
        const frame = document.getElementById("driverhub-frame");
        if (!frame) return;
        const checkEl = document.getElementById("driverhub-kpi-check");
        if (checkEl) checkEl.innerText = new Date().toLocaleString("pt-BR");
        const statusEl = document.getElementById("driverhub-kpi-status");
        if (statusEl) statusEl.innerText = "Online";
    }

    reloadDriverHub() {
        const frame = document.getElementById("driverhub-frame");
        if (!frame) return;
        frame.src = frame.src;
        this.loadDriverHub();
    }

    bindUploads() {
        const logoInput = document.getElementById("upload-logo");
        const bannerInput = document.getElementById("upload-banner");
        const productImageInput = document.getElementById("p-image-file");
        const brandLogoUrl = document.getElementById("conf-brand-logo");
        const brandBannerUrl = document.getElementById("conf-brand-banner");
        const productImageUrl = document.getElementById("p-image");
        const settingsLogoUrl = document.getElementById("conf-logo");
        const faviconUrl = document.getElementById("conf-favicon");

        this.bindElementOnce(brandLogoUrl, "input", "previewBound", (e) =>
            this.setPreview("brand-logo-preview", e.target.value),
        );
        this.bindElementOnce(brandBannerUrl, "input", "previewBound", (e) =>
            this.setPreview("brand-banner-preview", e.target.value),
        );
        this.bindElementOnce(productImageUrl, "input", "previewBound", (e) =>
            this.setPreview("product-image-preview", e.target.value),
        );
        this.bindElementOnce(settingsLogoUrl, "input", "previewBound", (e) =>
            this.setPreview("brand-logo-preview", e.target.value),
        );
        this.bindElementOnce(faviconUrl, "input", "previewBound", (e) =>
            this.setPreview("favicon-preview", e.target.value),
        );

        // Event listeners para atualização do preview da logo
        const logoWidthInput = document.getElementById("conf-logo-width");
        const logoHeightInput = document.getElementById("conf-logo-height");
        const logoResponsiveInput = document.getElementById(
            "conf-logo-responsive",
        );
        const logoPosition = document.getElementById("conf-logo-position");
        const logoMargin = document.getElementById("conf-logo-margin");

        this.bindElementOnce(logoWidthInput, "input", "previewBound", () => {
            const currentUrl = document.getElementById("conf-brand-logo").value;
            if (currentUrl) this.setPreview("brand-logo-preview", currentUrl);
        });
        this.bindElementOnce(logoHeightInput, "input", "previewBound", () => {
            const currentUrl = document.getElementById("conf-brand-logo").value;
            if (currentUrl) this.setPreview("brand-logo-preview", currentUrl);
        });
        this.bindElementOnce(
            logoResponsiveInput,
            "change",
            "previewBound",
            () => {
                const currentUrl =
                    document.getElementById("conf-brand-logo").value;
                if (currentUrl)
                    this.setPreview("brand-logo-preview", currentUrl);
            },
        );
        this.bindElementOnce(logoPosition, "change", "previewBound", () => {
            const currentUrl = document.getElementById("conf-brand-logo").value;
            if (currentUrl) this.setPreview("brand-logo-preview", currentUrl);
        });
        this.bindElementOnce(logoMargin, "input", "previewBound", () => {
            const currentUrl = document.getElementById("conf-brand-logo").value;
            if (currentUrl) this.setPreview("brand-logo-preview", currentUrl);
        });

        this.bindElementOnce(logoInput, "change", "uploadBound", (e) =>
            this.uploadFile(e, "logo"),
        );
        this.bindElementOnce(bannerInput, "change", "uploadBound", (e) =>
            this.uploadFile(e, "banner"),
        );
        this.bindElementOnce(productImageInput, "change", "uploadBound", (e) =>
            this.handleProductImageSelection(e),
        );

        // Upload de favicon
        const faviconInput = document.getElementById("upload-favicon");
        this.bindElementOnce(faviconInput, "change", "uploadBound", (e) =>
            this.uploadFavicon(e),
        );

        // Import products file selection
        const importFileInput = document.getElementById("import-products-file");
        this.bindElementOnce(importFileInput, "change", "importBound", (e) => {
            const file = e.target.files[0];
            const fileNameEl = document.getElementById("import-file-name");
            const importBtn = document.getElementById("import-btn");

            if (file) {
                fileNameEl.textContent = file.name;
                importBtn.disabled = false;
            } else {
                fileNameEl.textContent = "";
                importBtn.disabled = true;
            }
        });
    }

    bindElementOnce(element, eventName, flagName, handler) {
        if (!element || element.dataset[flagName] === "1") {
            return;
        }

        element.addEventListener(eventName, handler);
        element.dataset[flagName] = "1";
    }

    async uploadFile(event, type) {
        const file = event.target.files?.[0];
        if (!file) return;
        const validationError = this.validateUploadFile(file);
        if (validationError) {
            event.target.value = "";
            alert(validationError);
            return;
        }
        const previewId =
            type === "logo" ? "brand-logo-preview" : "brand-banner-preview";
        this.previewLocalFile(file, previewId);
        try {
            const res = await apiUpload("upload", file, {
                folder: "branding",
                setting_key: type === "logo" ? "logo_url" : "banner_url",
            });

            if (type === "logo") {
                document.getElementById("conf-brand-logo").value = res.url;
                const genericLogoField = document.getElementById("conf-logo");
                if (genericLogoField) genericLogoField.value = res.url;
            } else {
                document.getElementById("conf-brand-banner").value = res.url;
            }
            this.setPreview(previewId, res.url);
            await this.loadSettings();
            alert("Upload concluido com sucesso.");
        } catch (err) {
            alert(err.message || "Falha no upload da imagem.");
        } finally {
            event.target.value = "";
        }
    }

    handleProductImageSelection(event) {
        const file = event.target.files?.[0];
        if (!file) return;
        const validationError = this.validateUploadFile(file);
        if (validationError) {
            event.target.value = "";
            alert(validationError);
            return;
        }

        // Keep selected file in input; upload happens on save for consistency.
        document.getElementById("p-image").value = "";
        this.previewLocalFile(file, "product-image-preview");
    }

    async ensureProductImageReadyForSave() {
        const imageInput = document.getElementById("p-image-file");
        const selectedFile = imageInput?.files?.[0] || null;

        if (!selectedFile) {
            return document.getElementById("p-image").value;
        }

        const validationError = this.validateUploadFile(selectedFile);
        if (validationError) {
            alert(validationError);
            return null;
        }

        this.productImageUploadInFlight += 1;
        try {
            const res = await apiUpload("upload", selectedFile, {
                folder: "products",
            });
            document.getElementById("p-image").value = res.url;
            this.setPreview("product-image-preview", res.url);
            if (imageInput) {
                imageInput.value = "";
            }
            return res.url;
        } catch (err) {
            alert(err.message || "Falha no upload da imagem do produto.");
            return null;
        } finally {
            this.productImageUploadInFlight = Math.max(
                0,
                this.productImageUploadInFlight - 1,
            );
        }
    }

    isBrandingImageUrl(url) {
        const path = String(url || "").toLowerCase();
        return (
            path.includes("/uploads/branding/") ||
            path.includes("/storage/uploads/branding/")
        );
    }

    isProductImageUrl(url) {
        const path = String(url || "").toLowerCase();
        return (
            path.includes("/uploads/products/") ||
            path.includes("/storage/uploads/products/")
        );
    }

    async uploadFavicon(event) {
        const file = event.target.files?.[0];
        if (!file) return;
        const validationError = this.validateUploadFile(file);
        if (validationError) {
            event.target.value = "";
            alert(validationError);
            return;
        }
        this.previewLocalFile(file, "favicon-preview");
        try {
            const res = await apiUpload("upload", file, {
                folder: "branding",
                setting_key: "favicon_url",
            });
            document.getElementById("conf-favicon").value = res.url;
            this.setPreview("favicon-preview", res.url);
            await this.loadSettings();
            alert("Favicon enviado com sucesso.");
        } catch (err) {
            alert(err.message || "Falha no upload do favicon.");
        } finally {
            event.target.value = "";
        }
    }

    previewLocalFile(file, previewId) {
        const reader = new FileReader();
        reader.onload = () => {
            this.setPreview(previewId, reader.result || "");
        };
        reader.readAsDataURL(file);
    }

    setPreview(previewId, url) {
        const image = document.getElementById(previewId);
        if (!image) return;
        const errorHint = document.getElementById(`${previewId}-error`);
        const placeholder = document.getElementById(`${previewId}-placeholder`);

        const src = String(url || "").trim();
        if (!src) {
            image.removeAttribute("src");
            image.style.display = "none";
            image.style.width = "";
            image.style.height = "";
            if (errorHint) errorHint.style.display = "none";
            if (placeholder) placeholder.style.display = "flex";
            return;
        }

        if (errorHint) errorHint.style.display = "none";
        if (placeholder) placeholder.style.display = "none";
        image.src = src;
        image.style.display = "block";

        // Aplicar dimensões específicas para logo
        if (previewId === "brand-logo-preview") {
            const width = document.getElementById("conf-logo-width").value;
            const height = document.getElementById("conf-logo-height").value;
            const responsive = document.getElementById(
                "conf-logo-responsive",
            ).checked;

            if (!responsive && width) {
                image.style.width = width + "px";
                image.style.height = height ? height + "px" : "auto";
                image.style.objectFit = "contain";
            } else {
                image.style.width = "auto";
                image.style.height = "auto";
                image.style.maxWidth = "200px";
                image.style.maxHeight = "80px";
            }
        }

        image.onload = () => {
            image.style.display = "block";
            if (errorHint) errorHint.style.display = "none";
            if (placeholder) placeholder.style.display = "none";
        };
        image.onerror = () => {
            image.style.display = "none";
            if (errorHint) errorHint.style.display = "block";
            if (placeholder) placeholder.style.display = "flex";
        };
    }

    validateUploadFile(file) {
        const maxBytes = 10 * 1024 * 1024;
        const allowedTypes = [
            "image/jpeg",
            "image/png",
            "image/webp",
            "image/gif",
            "image/x-icon",
            "image/vnd.microsoft.icon",
        ];
        const allowedExtensions = ["jpg", "jpeg", "png", "webp", "gif", "ico"];
        const fileExtension = String(file.name || "")
            .split(".")
            .pop()
            .toLowerCase();

        if (
            file.type &&
            !allowedTypes.includes(file.type) &&
            !allowedExtensions.includes(fileExtension)
        ) {
            return "Formato nao permitido. Use JPG, PNG, WEBP, GIF ou ICO.";
        }

        if (file.size > maxBytes) {
            return "Imagem muito grande. Limite de 10MB.";
        }

        return "";
    }

    // Chat Functions - Telegram-like interface
    async loadChatList() {
        const res = await apiGet("admin/messages");
        const chatList = document.getElementById("chat-list");
        if (chatList) {
            chatList.innerHTML = (res.items || [])
                .map((chat) => {
                    const lastMessage = chat.messages[chat.messages.length - 1];
                    const unreadCount = chat.messages.filter(
                        (m) => !m.is_read && m.sender !== "admin",
                    ).length;
                    const customerName = chat.customer_name || "Cliente";
                    const initials = customerName
                        .split(" ")
                        .map((n) => n[0])
                        .join("")
                        .toUpperCase()
                        .slice(0, 2);

                    return `
                        <div class="chat-item ${unreadCount > 0 ? "unread" : ""}" onclick="admin.openChat(${chat.customer_id})">
                            <div class="chat-avatar">${initials}</div>
                            <div class="chat-info">
                                <h5>${customerName}</h5>
                                <p>${lastMessage ? lastMessage.body.substring(0, 40) + (lastMessage.body.length > 40 ? "..." : "") : "Nenhuma mensagem"}</p>
                            </div>
                            ${unreadCount > 0 ? `<span class="badge">${unreadCount}</span>` : ""}
                        </div>
                    `;
                })
                .join("");
        }
    }

    async openChat(customerId) {
        this.currentChatCustomerId = customerId;
        const res = await apiGet(`admin/messages/${customerId}`);
        const chatMessages = document.getElementById("chat-messages");
        if (chatMessages) {
            const customerName = res.customer_name || "Cliente";
            const initials = customerName
                .split(" ")
                .map((n) => n[0])
                .join("")
                .toUpperCase()
                .slice(0, 2);

            chatMessages.innerHTML = `
                <div class="chat-header">
                    <div>
                        <h4>${customerName}</h4>
                        <div class="status">Online</div>
                    </div>
                    <button onclick="admin.closeChat()" class="btn btn-sm btn-outline-secondary">
                        <i class="fas fa-times"></i>
                    </button>
                </div>
                <div class="messages-list" id="messages-list">
                    ${res.messages
                        .map((msg) => {
                            const isAdmin = msg.sender === "admin";
                            const senderInitials = isAdmin ? "AD" : initials;
                            const time = new Date(
                                msg.created_at,
                            ).toLocaleTimeString("pt-BR", {
                                hour: "2-digit",
                                minute: "2-digit",
                            });

                            return `
                            <div class="message ${isAdmin ? "admin" : "customer"}">
                                <div class="message-avatar" style="background: ${isAdmin ? "linear-gradient(135deg, #667eea, #764ba2)" : "linear-gradient(135deg, #48bb78, #38a169)"}">${senderInitials}</div>
                                <div class="message-content">${msg.body}</div>
                                <div class="message-time">${time}</div>
                            </div>
                        `;
                        })
                        .join("")}
                </div>
                <div class="message-input">
                    <input type="text" id="chat-input" placeholder="Digite sua mensagem..." onkeypress="admin.handleChatKeyPress(event)">
                    <button onclick="admin.sendChatMessage()" class="btn">
                        <i class="fas fa-paper-plane"></i>
                    </button>
                </div>
            `;
            // Scroll to bottom
            const messagesList = document.getElementById("messages-list");
            messagesList.scrollTop = messagesList.scrollHeight;
        }
    }

    closeChat() {
        document.getElementById("chat-messages").innerHTML = `
            <div class="chat-placeholder">
                <p>Selecione uma conversa para visualizar as mensagens</p>
            </div>
        `;
        this.currentChatCustomerId = null;
    }

    handleChatKeyPress(event) {
        if (event.key === "Enter") {
            this.sendChatMessage();
        }
    }

    async sendChatMessage() {
        const input = document.getElementById("chat-input");
        const message = input.value.trim();
        if (!message || !this.currentChatCustomerId) return;

        await apiPost(`admin/messages`, {
            customer_id: this.currentChatCustomerId,
            body: message,
        });

        input.value = "";
        this.openChat(this.currentChatCustomerId); // Refresh messages
    }
}

window.admin = new Admin();

document.addEventListener("DOMContentLoaded", () => {
    // Configurar event listeners para os links do menu lateral
    document
        .querySelectorAll(".admin-sidebar a[data-section]")
        .forEach((link) => {
            link.addEventListener("click", (e) => {
                e.preventDefault();
                const section = link.getAttribute("data-section");
                if (section) {
                    window.admin.navigate(section, link);
                    history.pushState(null, "", "/admin/" + section);
                }
            });
        });

    // Handle browser back/forward buttons
    window.addEventListener("popstate", (e) => {
        const path = window.location.pathname;
        const match = path.match(/^\/admin\/(.+)$/);
        if (match) {
            const section = match[1];
            window.admin.navigate(section);
        }
    });

    window.admin.init();
});
