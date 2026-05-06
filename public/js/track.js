const track = {
    storageKey: "track.lastOrderId",
    autoRefreshKey: "track.autoRefreshEnabled",
    refreshTimer: null,
    currentOrderId: "",
    isLookingUp: false,
    autoRefreshEnabled: true,
    lastUpdatedAt: null,
    init() {
        this.autoRefreshEnabled = this.resolveAutoRefreshEnabled();
        const id = this.resolveInitialOrderId();
        const input = document.getElementById("order-id");
        if (input) {
            input.addEventListener("input", (event) => {
                event.target.value = this.normalizeOrderId(event.target.value);
            });
            input.addEventListener("keydown", (event) => {
                if (event.key === "Enter") {
                    event.preventDefault();
                    this.lookup();
                }
            });
        }

        if (id) {
            document.getElementById("order-id").value = id;
            this.lookup();
        }

        this.renderLiveState();
        this.startAutoRefresh();
    },
    resolveAutoRefreshEnabled() {
        const raw = localStorage.getItem(this.autoRefreshKey);
        if (raw === null) return true;
        return raw === "1";
    },
    persistAutoRefreshEnabled() {
        localStorage.setItem(this.autoRefreshKey, this.autoRefreshEnabled ? "1" : "0");
    },
    resolveInitialOrderId() {
        const params = new URLSearchParams(window.location.search);
        const fromQuery = this.normalizeOrderId(params.get("id") || "");
        if (fromQuery) {
            this.persistOrderId(fromQuery);
            return fromQuery;
        }

        const fromStorage = this.normalizeOrderId(
            localStorage.getItem(this.storageKey) || "",
        );
        if (fromStorage) {
            this.updateUrl(fromStorage);
            return fromStorage;
        }

        return "";
    },
    normalizeOrderId(value) {
        return String(value || "")
            .replace(/\s+/g, "")
            .replace(/[^a-zA-Z0-9_-]/g, "")
            .slice(0, 20);
    },
    persistOrderId(id) {
        localStorage.setItem(this.storageKey, id);
        this.updateUrl(id);
    },
    updateUrl(id) {
        const url = new URL(window.location.href);
        if (id) {
            url.searchParams.set("id", id);
        } else {
            url.searchParams.delete("id");
        }
        window.history.replaceState({}, "", url.toString());
    },
    getLiveStatusElements() {
        return {
            status: document.getElementById("track-live-status"),
            toggle: document.getElementById("toggle-live"),
        };
    },
    renderLiveState(kind = "default") {
        const { status, toggle } = this.getLiveStatusElements();
        if (!status || !toggle) return;

        status.classList.remove("is-live", "is-paused", "is-warning");
        const lastText = this.lastUpdatedAt
            ? `Ultima: ${this.lastUpdatedAt.toLocaleTimeString("pt-BR")}`
            : "Sem atualizacao recente";

        if (!this.autoRefreshEnabled) {
            status.textContent = `Atualizacao automatica pausada - ${lastText}`;
            status.classList.add("is-paused");
            toggle.textContent = "Retomar atualizacao";
            return;
        }

        if (kind === "warning") {
            status.textContent = `Falha na ultima atualizacao automatica - ${lastText}`;
            status.classList.add("is-warning");
        } else {
            status.textContent = `Atualizacao automatica ativa - ${lastText}`;
            status.classList.add("is-live");
        }

        toggle.textContent = "Pausar atualizacao";
    },
    toggleAutoRefresh() {
        this.autoRefreshEnabled = !this.autoRefreshEnabled;
        this.persistAutoRefreshEnabled();

        if (this.autoRefreshEnabled) {
            this.startAutoRefresh(true);
        } else {
            this.stopAutoRefresh();
            this.renderLiveState();
        }
    },
    stopAutoRefresh() {
        if (this.refreshTimer) {
            clearInterval(this.refreshTimer);
            this.refreshTimer = null;
        }
    },
    startAutoRefresh(forceRefresh = false) {
        this.stopAutoRefresh();
        this.renderLiveState();

        if (!this.autoRefreshEnabled) return;

        if (forceRefresh) {
            const id = this.normalizeOrderId(
                document.getElementById("order-id")?.value || "",
            );
            if (id) {
                this.lookup(true);
            }
        }

        this.refreshTimer = setInterval(() => {
            if (document.hidden) return;
            const id = this.normalizeOrderId(
                document.getElementById("order-id")?.value || "",
            );
            if (!id) return;
            this.lookup(true);
        }, 8000);
    },
    async lookup(silent = false) {
        const id = this.normalizeOrderId(
            document.getElementById("order-id")?.value || "",
        );
        if (!id) return;
        if (this.isLookingUp) return;

        this.isLookingUp = true;
        this.currentOrderId = id;
        this.persistOrderId(id);

        try {
            const res = await apiGet(`public/orders/${id}?_t=${Date.now()}`);
            const data = res.data;
            const statusMap = {
                novo: "Pedido recebido",
                pago: "Pagamento aprovado",
                em_preparo: "Em preparo",
                saiu_para_entrega: "Saiu para entrega",
                entregue: "Entregue",
                finalizado: "Finalizado",
                cancelado: "Cancelado",
            };
            const statusBadgeMap = {
                novo: "bg-secondary",
                pago: "bg-info text-dark",
                em_preparo: "bg-primary",
                saiu_para_entrega: "bg-warning text-dark",
                entregue: "bg-success",
                finalizado: "bg-success",
                cancelado: "bg-danger",
            };
            const statusLabel = statusMap[data.status] || data.status;
            const statusBadge = statusBadgeMap[data.status] || "bg-secondary";
            const eta = data.eta_minutes ? `${data.eta_minutes} min` : "-";
            const etaAt = data.eta_updated_at
                ? new Date(data.eta_updated_at)
                : null;
            const etaText = etaAt
                ? `${eta} (atualizado ${etaAt.toLocaleString()})`
                : eta;
            const code = data.order_code || String(data.id).padStart(6, "0");
            const name = data.customer_name || "Cliente";
            const position = data.queue_position
                ? `${data.queue_position}º na fila`
                : "-";
            const items = (data.items || [])
                .map(
                    (item) =>
                        `${item.quantity}x ${item.name} (R$ ${Number(item.price || 0).toFixed(2)})`,
                )
                .join("<br>");
            const total = Number(data.total || 0);
            const fee = Number(data.delivery_fee || 0);
            const shipping =
                data.shipping_method === "pickup"
                    ? "Retirada"
                    : data.shipping_method === "combine"
                      ? "Frete a combinar"
                      : "Entrega";
            const address = data.address || "Retirada no local";
            this.lastUpdatedAt = new Date();
            this.renderLiveState();
            document.getElementById("track-result").innerHTML = `
                <div class="card">
                    <h3>Pedido ${code}</h3>
                    <p>Cliente: <strong>${name}</strong></p>
                    <p>Status: <span class="badge ${statusBadge}">${statusLabel}</span></p>
                    <p>Posicao na fila: ${position}</p>
                    <p>Previsao de chegada: ${etaText}</p>
                    <hr>
                    <h4 class="section-title">Dados da compra</h4>
                    <p><strong>Opcao:</strong> ${shipping}</p>
                    <p><strong>Endereco:</strong> ${address}</p>
                    <p><strong>Taxa do entregador:</strong> R$ ${fee.toFixed(2)}</p>
                    <p><strong>Itens:</strong><br>${items || "-"}</p>
                    <p class="total-line"><strong>Total:</strong> R$ ${total.toFixed(2)}</p>
                    <small>Atualizado em ${this.lastUpdatedAt.toLocaleTimeString("pt-BR")}</small>
                </div>
            `;
        } catch (err) {
            if (silent && this.autoRefreshEnabled) {
                this.renderLiveState("warning");
            }
            if (!silent) {
                document.getElementById("track-result").innerHTML =
                    `<p class="error">${err.message}</p>`;
            }
        } finally {
            this.isLookingUp = false;
        }
    },
};

track.init();
