const driverPortal = {
    polling: null,

    async init() {
        try {
            const res = await apiGet("public/driver/me");
            if (res.authenticated) {
                this.showWorkPanel(res.driver);
                await this.refresh();
                this.startPolling();
            }
        } catch {
            this.showLoginPanel();
        }
    },

    showLoginPanel() {
        document
            .getElementById("driver-login-panel")
            ?.classList.remove("hidden");
        document.getElementById("driver-work-panel")?.classList.add("hidden");
        if (this.polling) {
            clearInterval(this.polling);
            this.polling = null;
        }
    },

    showWorkPanel(driver) {
        document.getElementById("driver-login-panel")?.classList.add("hidden");
        document
            .getElementById("driver-work-panel")
            ?.classList.remove("hidden");
        const welcome = document.getElementById("driver-welcome");
        if (welcome) {
            welcome.textContent = `Olá, ${driver?.name || "entregador"}`;
        }
    },

    startPolling() {
        if (this.polling) clearInterval(this.polling);
        this.polling = setInterval(() => this.refresh(true), 12000);
    },

    async login() {
        const phone = document.getElementById("driver-phone")?.value || "";
        const password =
            document.getElementById("driver-password")?.value || "";
        if (!phone.trim()) {
            alert("Informe o telefone do entregador.");
            return;
        }
        if (!password.trim()) {
            alert("Informe a senha do entregador.");
            return;
        }

        try {
            const res = await apiPost("public/driver/login", {
                phone,
                password,
            });
            this.showWorkPanel(res.driver || {});
            await this.refresh();
            this.startPolling();
        } catch (err) {
            alert(err.message || "Não foi possível entrar.");
        }
    },

    async logout() {
        try {
            await apiPost("public/driver/logout", {});
        } catch {
            // ignore
        }
        this.showLoginPanel();
    },

    async refresh(silent = false) {
        try {
            const [available, mine] = await Promise.all([
                apiGet("public/driver/available-orders"),
                apiGet("public/driver/my-orders"),
            ]);

            this.renderAvailable(available.items || []);
            this.renderMine(mine.items || []);
        } catch (err) {
            if (!silent) {
                alert(err.message || "Falha ao atualizar pedidos.");
            }
            if (
                String(err.message || "")
                    .toLowerCase()
                    .includes("autenticado")
            ) {
                this.showLoginPanel();
            }
        }
    },

    renderAvailable(items) {
        const box = document.getElementById("available-orders");
        if (!box) return;

        if (!items.length) {
            box.innerHTML =
                '<div class="muted">Sem pedidos disponíveis no momento.</div>';
            return;
        }

        box.innerHTML = items
            .map((order) => {
                const code =
                    order.order_code || String(order.id).padStart(6, "0");
                return `
          <article class="order-card">
            <h4>Pedido ${code} <span class="badge available">Disponível</span></h4>
            <div class="order-row"><strong>Cliente:</strong> ${order.customer_name || "-"}</div>
            <div class="order-row"><strong>Endereço:</strong> ${order.address || "-"}</div>
            <div class="order-row"><strong>Total:</strong> R$ ${Number(order.total || 0).toFixed(2)}</div>
            <div class="order-row"><strong>Taxa entrega:</strong> R$ ${Number(order.delivery_fee || 0).toFixed(2)}</div>
            <div class="order-actions">
              <button class="btn primary" onclick="driverPortal.acceptOrder(${order.id})">Captar pedido</button>
            </div>
          </article>
        `;
            })
            .join("");
    },

    renderMine(items) {
        const box = document.getElementById("my-orders");
        if (!box) return;

        if (!items.length) {
            box.innerHTML =
                '<div class="muted">Você ainda não captou pedidos.</div>';
            return;
        }

        box.innerHTML = items
            .map((order) => {
                const code =
                    order.order_code || String(order.id).padStart(6, "0");
                const badge = ["entregue", "finalizado"].includes(order.status)
                    ? '<span class="badge done">Finalizado</span>'
                    : '<span class="badge onroute">Em rota</span>';

                return `
          <article class="order-card">
            <h4>Pedido ${code} ${badge}</h4>
            <div class="order-row"><strong>Cliente:</strong> ${order.customer_name || "-"}</div>
            <div class="order-row"><strong>Endereço:</strong> ${order.address || "-"}</div>
            <div class="order-row"><strong>Status:</strong> ${(order.status || "").replaceAll("_", " ")}</div>
            <div class="order-row"><strong>ETA atual:</strong> ${order.eta_minutes ? `${order.eta_minutes} min` : "-"}</div>
            <div class="order-actions">
              <select id="driver-status-${order.id}">
                <option value="saiu_para_entrega" ${order.status === "saiu_para_entrega" ? "selected" : ""}>Saiu para entrega</option>
                <option value="entregue" ${order.status === "entregue" ? "selected" : ""}>Entregue</option>
                <option value="finalizado" ${order.status === "finalizado" ? "selected" : ""}>Finalizado</option>
              </select>
              <input type="number" id="driver-eta-${order.id}" min="0" placeholder="ETA (min)" value="${order.eta_minutes ?? ""}">
              <button class="btn" onclick="driverPortal.updateStatus(${order.id})">Atualizar</button>
            </div>
          </article>
        `;
            })
            .join("");
    },

    async acceptOrder(orderId) {
        try {
            await apiPost(`public/driver/orders/${orderId}/accept`, {});
            await this.refresh();
        } catch (err) {
            alert(err.message || "Não foi possível captar o pedido.");
        }
    },

    async updateStatus(orderId) {
        const status = document.getElementById(
            `driver-status-${orderId}`,
        )?.value;
        const etaValue = document.getElementById(
            `driver-eta-${orderId}`,
        )?.value;

        const payload = { status };
        if (etaValue !== "") {
            payload.eta_minutes = Number(etaValue);
        }

        try {
            await apiPut(`public/driver/orders/${orderId}/status`, payload);
            await this.refresh();
        } catch (err) {
            alert(err.message || "Falha ao atualizar status.");
        }
    },
};

driverPortal.init();
