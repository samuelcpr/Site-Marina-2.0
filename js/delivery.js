const delivery = {
    map: null,
    marker: null,
    polling: null,
    init() {
        this.map = L.map("map").setView([-23.5505, -46.6333], 12);
        L.tileLayer("https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png", {
            attribution: "&copy; OpenStreetMap contributors",
        }).addTo(this.map);
    },
    showWorkPanel(driver) {
        document
            .getElementById("delivery-login-panel")
            ?.classList.add("hidden");
        document
            .getElementById("delivery-work-panel")
            ?.classList.remove("hidden");
        const welcome = document.getElementById("delivery-welcome");
        if (welcome) {
            welcome.textContent = `Olá, ${driver?.name || "entregador"}`;
        }
    },
    showLoginPanel() {
        document
            .getElementById("delivery-login-panel")
            ?.classList.remove("hidden");
        document.getElementById("delivery-work-panel")?.classList.add("hidden");
        this.stopPolling();
    },
    async logout() {
        try {
            await apiPost("public/driver/logout", {});
        } catch {
            // ignore
        }
        this.showLoginPanel();
    },
    startPolling() {
        if (this.polling) clearInterval(this.polling);
        this.polling = setInterval(async () => {
            try {
                // Verificar se ainda está autenticado antes de atualizar
                const meResponse = await apiGet("public/driver/me");
                if (meResponse.authenticated) {
                    await this.loadOrders();
                } else {
                    // Sessão expirada, parar polling
                    this.stopPolling();
                }
            } catch (err) {
                // Em caso de erro, parar polling para evitar spam
                this.stopPolling();
            }
        }, 12000); // Atualizar a cada 12 segundos
    },
    stopPolling() {
        if (this.polling) {
            clearInterval(this.polling);
            this.polling = null;
        }
    },
    async login() {
        const phone = document.getElementById("d-email").value; // reusing email field for phone
        const password = document.getElementById("d-pass").value;
        console.log("Tentando login com telefone:", phone);
        try {
            const response = await apiPost("public/driver/login", {
                phone,
                password,
            });
            console.log("Resposta do login:", response);
            if (response.success) {
                this.showWorkPanel(response.driver || {});
                console.log("Login bem-sucedido, testando sessão...");

                // Testar se a sessão está funcionando imediatamente
                try {
                    const testResponse = await apiGet("public/driver/me");
                    console.log("Teste de sessão:", testResponse);
                    if (testResponse.authenticated) {
                        console.log("Sessão OK, carregando pedidos...");
                        await this.loadOrders();
                        this.startPolling();
                    } else {
                        alert(
                            "Erro: Sessão não foi estabelecida corretamente.",
                        );
                    }
                } catch (testErr) {
                    console.error("Erro no teste de sessão:", testErr);
                    alert(
                        "Erro ao verificar sessão: " +
                            (testErr.message || "Erro desconhecido"),
                    );
                }
            } else {
                alert(
                    "Erro no login: " +
                        (response.message || "Credenciais inválidas"),
                );
            }
        } catch (err) {
            console.error("Erro no login:", err);
            alert("Erro no login: " + (err.message || "Credenciais inválidas"));
        }
    },
    async loadOrders() {
        console.log("Iniciando loadOrders...");
        try {
            // Carregar pedidos disponíveis e pedidos do driver usando a API correta
            console.log("Fazendo chamadas para API...");
            const [availableRes, myOrdersRes] = await Promise.all([
                apiGet("public/driver/available-orders"),
                apiGet("public/driver/my-orders"),
            ]);
            console.log("Respostas da API:", { availableRes, myOrdersRes });

            const availableOrders = availableRes.items || [];
            const myOrders = myOrdersRes.items || [];

            const list = document.getElementById("orders-list");

            if (!availableOrders.length && !myOrders.length) {
                list.innerHTML = "<p>Sem pedidos disponíveis para entrega.</p>";
                return;
            }

            let html = "";

            // Pedidos aceitos pelo driver (em andamento)
            if (myOrders.length > 0) {
                html +=
                    '<h3 style="margin:20px 0 10px; color:#2563eb;">Minhas Entregas</h3>';
                html += myOrders
                    .map(
                        (o) => `
                    <div class="card" style="border-left: 4px solid #2563eb;">
                        <strong>${o.order_code || String(o.id).padStart(6, "0")}</strong>
                        <div>${o.customer_name || "Cliente"}</div>
                        <div class="muted">${o.address || ""}</div>
                        <div class="muted">Status: ${o.status.replace(/_/g, " ")}</div>
                        <div class="muted">Taxa: R$ ${Number(o.delivery_fee || 0).toFixed(2)}</div>
                        <div class="muted">Total: R$ ${Number(o.total || 0).toFixed(2)}</div>
                        <div style="margin:8px 0; display:flex; gap:8px; flex-wrap:wrap;">
                            ${o.status !== "finalizado" ? '<button class="btn btn-success" onclick="delivery.completeOrder(' + o.id + ')">Finalizar Entrega</button>' : '<span class="badge success">Entrega Finalizada</span>'}
                            <button class="btn" onclick="delivery.showOnMap('${encodeURIComponent(o.address || "")}', ${o.id})">Ver no mapa</button>
                        </div>
                    </div>
                `,
                    )
                    .join("");
            }

            // Pedidos disponíveis
            if (availableOrders.length > 0) {
                html +=
                    '<h3 style="margin:20px 0 10px; color:#059669;">Pedidos Disponíveis</h3>';
                html += availableOrders
                    .map(
                        (o) => `
                    <div class="card">
                        <strong>${o.order_code || String(o.id).padStart(6, "0")}</strong>
                        <div>${o.customer_name || "Cliente"}</div>
                        <div class="muted">${o.address || ""}</div>
                        <div class="muted">Taxa: R$ ${Number(o.delivery_fee || 0).toFixed(2)}</div>
                        <div class="muted">Total: R$ ${Number(o.total || 0).toFixed(2)}</div>
                        <div style="margin:8px 0; display:flex; gap:8px; flex-wrap:wrap;">
                            <button class="btn btn-primary" onclick="delivery.acceptOrder(${o.id})">Aceitar Entrega</button>
                            <button class="btn" onclick="delivery.showOnMap('${encodeURIComponent(o.address || "")}', ${o.id})">Ver no mapa</button>
                        </div>
                    </div>
                `,
                    )
                    .join("");
            }

            list.innerHTML = html;
        } catch (err) {
            if (err.message && err.message.includes("autenticado")) {
                alert("Sessão expirada. Faça login novamente.");
                this.showLoginPanel();
            } else {
                alert(
                    "Erro ao carregar pedidos: " +
                        (err.message || "Erro desconhecido"),
                );
            }
        }
    },
    async acceptOrder(orderId) {
        try {
            await apiPost(`public/driver/orders/${orderId}/accept`, {});
            alert("Entrega aceita com sucesso!");
            await this.loadOrders();
        } catch (err) {
            alert(
                "Erro ao aceitar entrega: " +
                    (err.message || "Erro desconhecido"),
            );
        }
    },
    async completeOrder(orderId) {
        try {
            await apiPut(`public/driver/orders/${orderId}/status`, {
                status: "finalizado",
            });
            alert("Entrega finalizada com sucesso!");
            await this.loadOrders();
        } catch (err) {
            alert(
                "Erro ao finalizar entrega: " +
                    (err.message || "Erro desconhecido"),
            );
        }
    },
    async showOnMap(encodedAddress, id) {
        const address = decodeURIComponent(encodedAddress);
        if (!address) return;
        const url = `https://nominatim.openstreetmap.org/search?format=json&q=${encodeURIComponent(address)}`;
        const res = await fetch(url);
        const data = await res.json();
        if (!data || !data.length) {
            document.getElementById("map-info").innerText =
                "Endereço não encontrado.";
            return;
        }
        const { lat, lon } = data[0];
        const pos = [parseFloat(lat), parseFloat(lon)];
        if (this.marker) this.map.removeLayer(this.marker);
        this.marker = L.marker(pos).addTo(this.map);
        this.map.setView(pos, 15);
        document.getElementById("map-info").innerText =
            `Pedido #${id} - ${address}`;
    },
};

delivery.init();
