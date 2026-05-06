class App {
    constructor() {
        this.cart = [];
        this.currentCategory = "all";
        this.config = {};
        this.categories = [];
        this.products = [];
        this.quickAddons = [];
        this.customer = null;
        this.customerCacheKey = "storefront.customer.v1";
        this.catalogCacheKey = "storefront.catalog.v2";
        this.catalogCacheTtlMs = 30 * 60 * 1000;
        this.hasRenderedCatalog = false;
        this.resetCheckoutState();
        // this.init(); // Removido - será chamado no DOMContentLoaded
    }

    resetCheckoutState() {
        this.checkout = {
            mode: null,
            customer: {
                name: "",
                email: "",
                phone: "",
                password: "",
            },
            address: {
                cep: "",
                street: "",
                number: "",
                neighborhood: "",
                complement: "",
            },
            shipping: {
                method: "combine",
                fee: 0,
            },
            payment: {
                method: "Pix",
            },
            communication: {
                whatsapp: true,
            },
            consent: {
                lgpd: false,
                marketing: false,
            },
            lastOrderId: null,
        };
    }

    saveCustomerSession(customer) {
        try {
            if (customer) {
                localStorage.setItem(
                    this.customerCacheKey,
                    JSON.stringify(customer),
                );
            } else {
                localStorage.removeItem(this.customerCacheKey);
            }
        } catch {
            // ignore storage errors
        }
    }

    loadCustomerSession() {
        try {
            const raw = localStorage.getItem(this.customerCacheKey);
            if (!raw) return null;
            const parsed = JSON.parse(raw);
            return parsed && typeof parsed === "object" ? parsed : null;
        } catch {
            return null;
        }
    }

    syncCustomerSession(customer) {
        this.customer = customer || null;
        this.saveCustomerSession(this.customer);
        return this.customer;
    }

    async refreshCustomerSession({ allowCacheFallback = true } = {}) {
        const cachedCustomer = this.loadCustomerSession();

        try {
            const res = await apiGet("public/customer/me", {
                timeoutMs: 8000,
            });
            this.customer = res.authenticated ? res.user : null;
        } catch {
            this.customer = allowCacheFallback ? cachedCustomer : null;
        }

        if (this.customer) {
            this.saveCustomerSession(this.customer);
        } else if (!allowCacheFallback) {
            this.saveCustomerSession(null);
        }

        return this.customer;
    }

    async init() {
        const hasCachedCatalog = this.hydrateCatalogFromCache();

        if (hasCachedCatalog) {
            this.renderCatalog();
        }

        this.customer = this.loadCustomerSession() || this.customer;

        this.setupChat();

        const customerPromise = this.refreshCustomerSession();

        if (hasCachedCatalog) {
            this.loadPublicData()
                .then((loaded) => {
                    if (loaded) {
                        this.renderCatalog();
                    }
                })
                .catch(() => {
                    // Mantem o cache local como fallback silencioso.
                });
            await customerPromise;
            return;
        }

        await Promise.allSettled([this.loadPublicData(), customerPromise]);
        this.renderCatalog();
    }

    async checkCustomerSession() {
        return this.refreshCustomerSession();
    }

    async loadPublicData() {
        try {
            const bootstrapRes = await apiGet("public/bootstrap", {
                timeoutMs: 20000,
            });
            this.setCatalogData({
                config: bootstrapRes?.data?.config || {},
                categories: bootstrapRes?.data?.categories || [],
                products: bootstrapRes?.data?.products || [],
                addons: bootstrapRes?.data?.addons || [],
            });

            // Garante adicionais atualizados mesmo quando o bootstrap está em cache.
            await this.refreshQuickAddons();
            return true;
        } catch {
            const [configRes, categoriesRes, productsRes, addonsRes] =
                await Promise.allSettled([
                    apiGet("public/config", { timeoutMs: 20000 }),
                    apiGet("public/categories", { timeoutMs: 20000 }),
                    apiGet("public/products", { timeoutMs: 20000 }),
                    apiGet("public/addons", { timeoutMs: 20000 }),
                ]);

            const nextConfig =
                configRes.status === "fulfilled"
                    ? configRes.value.data || {}
                    : {};
            const nextCategories =
                categoriesRes.status === "fulfilled"
                    ? categoriesRes.value.items || []
                    : [];
            const nextProducts =
                productsRes.status === "fulfilled"
                    ? productsRes.value.items || []
                    : [];
            const nextAddons =
                addonsRes.status === "fulfilled"
                    ? addonsRes.value.items || []
                    : [];

            if (
                nextCategories.length ||
                nextProducts.length ||
                Object.keys(nextConfig).length
            ) {
                this.setCatalogData({
                    config: nextConfig,
                    categories: nextCategories,
                    products: nextProducts,
                    addons: nextAddons,
                });

                await this.refreshQuickAddons();
                return true;
            }

            return false;
        }
    }

    hydrateCatalogFromCache() {
        try {
            const raw = localStorage.getItem(this.catalogCacheKey);
            if (!raw) return false;

            const parsed = JSON.parse(raw);
            if (!parsed || !parsed.data) return false;
            if (parsed.expiresAt && Date.now() > Number(parsed.expiresAt)) {
                localStorage.removeItem(this.catalogCacheKey);
                return false;
            }

            this.config = parsed.data.config || {};
            this.categories = parsed.data.categories || [];
            this.products = parsed.data.products || [];
            this.quickAddons = parsed.data.addons || [];

            return (
                Array.isArray(this.categories) && Array.isArray(this.products)
            );
        } catch {
            return false;
        }
    }

    setCatalogData(data) {
        this.config = data.config || {};
        this.categories = data.categories || [];
        this.products = data.products || [];
        this.quickAddons = data.addons || [];

        try {
            localStorage.setItem(
                this.catalogCacheKey,
                JSON.stringify({
                    updatedAt: Date.now(),
                    expiresAt: Date.now() + this.catalogCacheTtlMs,
                    data: {
                        config: this.config,
                        categories: this.categories,
                        products: this.products,
                        addons: this.quickAddons,
                    },
                }),
            );
        } catch {
            // Ignora indisponibilidade do storage.
        }
    }

    renderCatalog() {
        this.renderHeader();
        this.renderCategories();
        this.renderQuickAddons();
        this.renderProducts();
        this.hasRenderedCatalog = true;
    }

    renderQuickAddons() {
        const list = document.getElementById("addons-list");
        if (!list) return;

        const currencyFormatter = new Intl.NumberFormat("pt-BR", {
            style: "currency",
            currency: "BRL",
        });

        if (!Array.isArray(this.quickAddons) || this.quickAddons.length === 0) {
            list.innerHTML = '<li class="addon-empty">Nenhum adicional disponível.</li>';
            return;
        }

        list.innerHTML = this.quickAddons
            .map(
                (addon) => `
                <li>
                    <button class="addon-add-btn" onclick="app.addQuickAddonToCart(${addon.id})">+</button>
                    <span class="addon-name">${this.escapeHtml(addon.name)}</span>
                    <strong class="addon-price">${currencyFormatter.format(Number(addon.price || 0))}</strong>
                </li>
            `,
            )
            .join("");
    }

    async refreshQuickAddons() {
        try {
            const addonsRes = await apiGet("public/addons", { timeoutMs: 15000 });
            const items = Array.isArray(addonsRes?.items) ? addonsRes.items : [];
            this.quickAddons = items;
            this.setCatalogData({
                config: this.config,
                categories: this.categories,
                products: this.products,
                addons: this.quickAddons,
            });
        } catch {
            // Mantém os adicionais já carregados como fallback.
        }
    }

    addQuickAddonToCart(addonId) {
        const addon = this.quickAddons.find((item) => item.id == addonId);
        if (!addon) return;

        const cartKey = `quick-addon:${addon.id}`;
        const existing = this.cart.find((item) => item.key === cartKey);

        if (existing) {
            existing.qty++;
        } else {
            this.cart.push({
                id: addon.id,
                key: cartKey,
                name: addon.name,
                price: Number(addon.price || 0),
                qty: 1,
                addons: [],
            });
        }

        this.updateCartUI();
        this.showToast(`+1 ${addon.name} adicionado!`);
    }

    escapeHtml(value) {
        return String(value ?? "")
            .replace(/&/g, "&amp;")
            .replace(/</g, "&lt;")
            .replace(/>/g, "&gt;")
            .replace(/\"/g, "&quot;")
            .replace(/'/g, "&#39;");
    }

    escapeAttr(value) {
        return this.escapeHtml(value);
    }

    normalizeWhatsappNumber(value) {
        return String(value ?? "").replace(/\D/g, "");
    }

    applyFavicon(url) {
        if (!url) return;

        const ensureLink = (rel) => {
            let link = document.querySelector(`link[rel='${rel}']`);
            if (!link) {
                link = document.createElement("link");
                link.rel = rel;
                document.head.appendChild(link);
            }
            link.href = url;
        };

        ensureLink("icon");
        ensureLink("shortcut icon");
    }

    renderHeader() {
        const logo = this.config.logo_url || "";
        const name = this.config.store_name || "Cardápio Digital";
        const banner = this.config.banner_url || "";
        const favicon = this.config.favicon_url || this.config.logo_url || "";

        // Aplicar favicon dinamicamente
        this.applyFavicon(favicon);

        // Aplicar configurações da logo
        const logoElement = document.getElementById("brand-logo");
        const headerContent = document.querySelector(".header-content");

        if (logoElement) {
            logoElement.src = logo;

            // Aplicar dimensões se especificadas
            if (this.config.logo_width) {
                logoElement.style.width = this.config.logo_width + "px";
                logoElement.style.maxWidth = this.config.logo_width + "px";
            } else {
                logoElement.style.width = "";
                logoElement.style.maxWidth = "";
            }

            if (this.config.logo_height) {
                logoElement.style.height = this.config.logo_height + "px";
                logoElement.style.maxHeight = this.config.logo_height + "px";
            } else {
                logoElement.style.height = "";
                logoElement.style.maxHeight = "";
            }

            // Aplicar margem se especificada
            if (this.config.logo_margin) {
                logoElement.style.margin = this.config.logo_margin + "px";
            } else {
                logoElement.style.margin = "";
            }

            // Aplicar comportamento responsivo
            if (
                this.config.logo_responsive === "1" ||
                this.config.logo_responsive === true
            ) {
                logoElement.style.width = "auto";
                logoElement.style.maxWidth = "100%";
                logoElement.style.height = "auto";
            }
        }

        // Aplicar posicionamento horizontal
        if (headerContent) {
            headerContent.classList.remove(
                "logo-left",
                "logo-center",
                "logo-right",
            );
            headerContent.classList.remove(
                "track-left",
                "track-center",
                "track-right",
                "track-hidden",
            );
            if (this.config.logo_position === "left") {
                headerContent.classList.add("logo-left");
            } else if (this.config.logo_position === "center") {
                headerContent.classList.add("logo-center");
            } else if (this.config.logo_position === "right") {
                headerContent.classList.add("logo-right");
            }
            if (this.config.track_position === "left") {
                headerContent.classList.add("track-left");
            } else if (this.config.track_position === "center") {
                headerContent.classList.add("track-center");
            } else if (this.config.track_position === "right") {
                headerContent.classList.add("track-right");
            } else if (this.config.track_position === "hidden") {
                headerContent.classList.add("track-hidden");
            }
        }

        document.getElementById("brand-name").innerText = name;
        document.getElementById("hero").style.backgroundImage = banner
            ? `url('${banner}')`
            : "none";
        const track = document.getElementById("track-order");
        if (track) {
            const lastId = localStorage.getItem("lastOrderId");
            track.href = lastId
                ? `/track?id=${encodeURIComponent(lastId)}`
                : "/track";
        }
    }

    renderCategories() {
        let html = `<li class="active" onclick="app.setCategory('all', this)">Todos</li>`;
        const roots = this.categories.filter((c) => !c.parent_id);
        const children = this.categories.filter((c) => c.parent_id);
        roots.forEach((root) => {
            html += `<li onclick="app.setCategory(${root.id}, this)">${this.escapeHtml(root.name)}</li>`;
            children
                .filter((c) => String(c.parent_id) === String(root.id))
                .forEach((ch) => {
                    html += `<li class="subcat" onclick="app.setCategory(${ch.id}, this)">- ${this.escapeHtml(ch.name)}</li>`;
                });
        });
        document.getElementById("category-list").innerHTML = html;
    }

    setCategory(id, el) {
        this.currentCategory = id;
        document
            .querySelectorAll("#category-list li")
            .forEach((li) => li.classList.remove("active"));
        el.classList.add("active");
        if (typeof el.scrollIntoView === "function") {
            el.scrollIntoView({
                behavior: "smooth",
                block: "nearest",
                inline: "center",
            });
        }
        this.renderProducts();
    }

    renderProducts() {
        let products = [...this.products];
        const search = document
            .getElementById("search-input")
            .value.toLowerCase();

        if (this.currentCategory !== "all" && !search) {
            products = products.filter(
                (p) => p.category_id == this.currentCategory,
            );
        }

        if (search) {
            products = products.filter((p) =>
                p.name.toLowerCase().includes(search),
            );
        }

        const grid = document.getElementById("products-grid");
        if (!products.length) {
            grid.innerHTML =
                '<p class="empty-msg">Nenhum produto disponível.</p>';
            return;
        }

        const groupedProducts = {};
        products.forEach((product) => {
            const categoryId = String(product.category_id || "uncategorized");
            if (!groupedProducts[categoryId]) {
                groupedProducts[categoryId] = [];
            }
            groupedProducts[categoryId].push(product);
        });

        const placeholderSvg = encodeURIComponent(
            `<svg xmlns="http://www.w3.org/2000/svg" width="400" height="300"><rect width="100%" height="100%" fill="#f3f4f6"/><text x="50%" y="50%" dominant-baseline="middle" text-anchor="middle" fill="#9ca3af" font-size="16" font-family="Arial">Sem imagem</text></svg>`,
        );
        const placeholder = `data:image/svg+xml;charset=UTF-8,${placeholderSvg}`;
        const currencyFormatter = new Intl.NumberFormat("pt-BR", {
            style: "currency",
            currency: "BRL",
        });

        let html = "";
        const orderedCategoryIds = this.categories
            .map((category) => String(category.id))
            .filter((categoryId) => groupedProducts[categoryId]?.length);

        Object.keys(groupedProducts).forEach((categoryId) => {
            if (!orderedCategoryIds.includes(categoryId)) {
                orderedCategoryIds.push(categoryId);
            }
        });

        orderedCategoryIds.forEach((categoryId) => {
            const category = this.categories.find(
                (item) => String(item.id) === categoryId,
            );
            const categoryName = category?.name || "Categoria";
            const categoryProducts = groupedProducts[categoryId] || [];
            const safeCategoryName = this.escapeHtml(categoryName);

            html += `<section class="category-section">`;
            html += `<div class="category-header"><h2 class="category-title">${safeCategoryName}</h2></div>`;
            html += '<div class="products-grid">';

            categoryProducts.forEach((p) => {
                const price = currencyFormatter.format(Number(p.price || 0));
                const safeName = this.escapeHtml(p.name || "Produto");
                const safeDescription = this.escapeHtml(p.description || "");
                const safeIngredients = this.escapeHtml(p.ingredients || "");
                const safeImageUrl = this.escapeAttr(
                    p.image_url || placeholder,
                );
                html += `
                <div class="product-card">
                    <div class="img-wrapper">
                        <img src="${safeImageUrl}" alt="${safeName}" loading="lazy" decoding="async" onerror="this.onerror=null;this.src='${placeholder}'">
                    </div>
                    <div class="p-info">
                        <h4>${safeName}</h4>
                        <p class="desc">${safeDescription}</p>
                        ${p.ingredients ? `<p class="ingredients">Ingredientes: ${safeIngredients}</p>` : ""}
                        <div class="p-footer">
                            <span class="price">${price}</span>
                            <button onclick="app.addToCart(${p.id}, this)" class="btn-add">
                                Adicionar
                            </button>
                        </div>
                    </div>
                </div>
            `;
            });

            html += "</div></section>";
        });

        grid.innerHTML = html;
    }

    filterProducts() {
        this.renderProducts();
    }

    selectedAddonsFromButton(buttonEl) {
        if (!buttonEl || typeof buttonEl.closest !== "function") {
            return [];
        }

        const card = buttonEl.closest(".product-card");
        if (!card) return [];

        return Array.from(card.querySelectorAll("input[data-addon-id]:checked"))
            .map((input) => ({
                id: Number(input.dataset.addonId || 0),
                name: String(input.dataset.addonName || "Adicional"),
                type: String(input.dataset.addonType || ""),
                price_delta: Number(input.dataset.addonDelta || 0),
            }))
            .filter((addon) => addon.id > 0);
    }

    addToCart(id, buttonEl = null) {
        const product = this.products.find((p) => p.id == id);
        if (!product) return;

        const basePrice = Number(product.price || 0);
        const addons = this.selectedAddonsFromButton(buttonEl).sort(
            (a, b) => a.id - b.id,
        );
        const addonsDelta = addons.reduce(
            (acc, addon) => acc + Number(addon.price_delta || 0),
            0,
        );
        const unitPrice = basePrice + addonsDelta;
        const cartKey = `${id}:${addons.map((addon) => addon.id).join(",")}`;

        const existing = this.cart.find((item) => item.key === cartKey);
        const normalized = {
            ...product,
            key: cartKey,
            base_price: basePrice,
            addons,
            price: unitPrice,
        };

        if (existing) {
            existing.qty++;
        } else {
            this.cart.push({ ...normalized, qty: 1 });
        }

        this.updateCartUI();
        this.showToast(
            `+1 ${product.name}${addons.length ? " com adicionais" : ""} adicionado!`,
        );

        if (buttonEl) {
            const card = buttonEl.closest(".product-card");
            if (card) {
                card.querySelectorAll("input[data-addon-id]:checked").forEach(
                    (input) => {
                        input.checked = false;
                    },
                );
            }
        }
    }

    updateCartUI() {
        document.getElementById("cart-count").innerText = this.cart.reduce(
            (acc, item) => acc + item.qty,
            0,
        );

        const itemsHtml = this.cart
            .map(
                (item) => `
            <div class="cart-item">
                <div class="c-info">
                    <h4>${item.name}</h4>
                    ${item.addons?.length ? `<small class="cart-addons">${item.addons.map((addon) => this.escapeHtml(addon.name)).join(", ")}</small>` : ""}
                    <span>R$ ${Number(item.price || 0).toFixed(2)}</span>
                </div>
                <div class="c-qty">
                    <button onclick="app.changeQty('${this.escapeAttr(item.key || String(item.id))}', -1)">-</button>
                    <span>${item.qty}</span>
                    <button onclick="app.changeQty('${this.escapeAttr(item.key || String(item.id))}', 1)">+</button>
                </div>
            </div>
        `,
            )
            .join("");

        const itemsTotal = this.cart.reduce(
            (acc, item) => acc + item.price * item.qty,
            0,
        );
        const deliveryFee = Number(this.config.delivery_fee || 0);
        const total = itemsTotal + deliveryFee;

        document.getElementById("cart-items").innerHTML =
            itemsHtml || '<p class="empty-msg">Carrinho vazio</p>';
        const feeEl = document.getElementById("cart-fee");
        if (feeEl) {
            feeEl.innerText = `R$ ${deliveryFee.toFixed(2)}`;
        }
        document.getElementById("cart-total").innerText =
            `R$ ${total.toFixed(2)}`;
    }

    changeQty(key, delta) {
        const item = this.cart.find(
            (i) => String(i.key || i.id) === String(key),
        );
        if (!item) return;
        item.qty += delta;
        if (item.qty <= 0) {
            this.cart = this.cart.filter(
                (i) => String(i.key || i.id) !== String(key),
            );
        }
        this.updateCartUI();
    }

    toggleCart() {
        document.getElementById("cart-modal").classList.toggle("active");
    }

    toggleLoginModal() {
        const modal = document.getElementById("login-modal");
        modal.classList.toggle("active");
        if (modal.classList.contains("active")) {
            this.switchLoginRole();
        }
    }

    openLoginOrProfile() {
        if (this.customer) {
            this.openProfileModal();
        } else {
            this.toggleLoginModal();
        }
    }

    openProfileModal() {
        if (!this.customer) return;
        document.getElementById("profile-name").innerText =
            this.customer.name || "Cliente";
        document.getElementById("profile-phone").innerText =
            this.customer.phone || "";
        const points = Number(this.customer.loyalty_points || 0);
        const coupons = Math.floor(points / 100);
        document.getElementById("profile-points").innerText = String(points);
        document.getElementById("profile-coupons").innerText = String(coupons);
        document.getElementById("profile-modal").classList.add("active");
    }

    closeProfileModal() {
        document.getElementById("profile-modal").classList.remove("active");
    }

    switchLoginRole() {
        const role = document.getElementById("login-role").value;
        const isCustomer = role === "customer";
        document.getElementById("login-phone-field").style.display = isCustomer
            ? "block"
            : "none";
        document.getElementById("login-email-field").style.display = isCustomer
            ? "none"
            : "block";
        document.getElementById("login-email").required = role === "admin";
        document.getElementById("login-phone").required = isCustomer;
        document.getElementById("login-register-btn").style.display = isCustomer
            ? "block"
            : "none";
    }

    openRegisterModal() {
        document.getElementById("register-modal").classList.add("active");
    }

    closeRegisterModal() {
        document.getElementById("register-modal").classList.remove("active");
    }

    async handleLogin(e) {
        e.preventDefault();
        const role = document.getElementById("login-role").value;
        const email = document.getElementById("login-email").value;
        const phone = document.getElementById("login-phone").value;
        const password = document.getElementById("login-password").value;
        if (role === "admin") {
            if (!email || !password) return;
        } else {
            if (!phone || !password) return;
        }
        try {
            if (role === "admin") {
                await apiPost("login", { email, password });
                window.location.assign("./admin.php");
                return;
            }
            await apiPost("public/customers/login", { phone, password });
            await this.refreshCustomerSession();
            this.toggleLoginModal();
            this.showToast("Login realizado!");
        } catch (err) {
            alert(err.message || "Falha no login.");
        }
    }

    async handleRegister(e) {
        e.preventDefault();
        const name = document.getElementById("r-name").value;
        const email = document.getElementById("r-email").value;
        const phone = document.getElementById("r-phone").value;
        const password = document.getElementById("r-password").value;
        const consent = document.getElementById("r-consent").checked;
        if (!name || !phone || !password) return;
        if (!consent) {
            alert("Você precisa aceitar o tratamento de dados (LGPD).");
            return;
        }
        try {
            await apiPost("public/customers/register", {
                email,
                phone,
                name,
                password,
                consent_lgpd: 1,
            });
            await this.refreshCustomerSession();
            this.closeRegisterModal();
            this.showToast("Cadastro realizado!");
        } catch (err) {
            alert(err.message || "Falha no cadastro.");
        }
    }

    async logoutCustomer() {
        await apiPost("public/customer/logout");
        this.syncCustomerSession(null);
        this.closeProfileModal();
        this.showToast("Você saiu.");
    }

    async openCheckout() {
        if (this.cart.length === 0) return alert("Adicione itens ao carrinho.");
        this.toggleCart();
        this.resetCheckoutState();

        await this.refreshCustomerSession();

        if (this.customer) {
            this.checkout.mode = "customer";
            this.checkout.customer = this.getCheckoutCustomer();
            this.openAddressModal();
            return;
        }

        this.openModal("checkout-identify-modal");
    }

    openModal(id) {
        document.getElementById(id).classList.add("active");
    }

    closeModal(id) {
        document.getElementById(id).classList.remove("active");
    }

    closeCheckoutFlow(resetCart = false) {
        [
            "checkout-identify-modal",
            "checkout-login-modal",
            "checkout-register-modal",
            "checkout-address-modal",
            "checkout-payment-modal",
            "checkout-communication-modal",
            "checkout-consent-modal",
            "checkout-review-modal",
            "checkout-success-modal",
        ].forEach((id) => this.closeModal(id));
        if (resetCart) {
            this.cart = [];
            this.updateCartUI();
        }
    }

    setCheckoutMode(mode) {
        this.checkout.mode = mode;
    }

    continueIdentify() {
        if (!this.checkout.mode) {
            alert("Selecione uma opcao para continuar.");
            return;
        }
        this.closeModal("checkout-identify-modal");
        if (this.checkout.mode === "login") {
            this.openModal("checkout-login-modal");
        } else {
            this.openModal("checkout-register-modal");
        }
    }

    async handleCheckoutLogin(e) {
        e.preventDefault();
        const identifier = document
            .getElementById("checkout-login-identifier")
            .value.trim();
        const password = document.getElementById(
            "checkout-login-password",
        ).value;
        if (!identifier || !password) return;

        const payload = { password };
        if (identifier.includes("@")) {
            payload.email = identifier;
        } else {
            payload.phone = identifier;
        }

        try {
            await apiPost("public/customers/login", payload);
            await this.refreshCustomerSession();
            this.checkout.mode = "customer";
            this.checkout.customer = this.getCheckoutCustomer();
            this.closeModal("checkout-login-modal");
            this.openAddressModal();
        } catch (err) {
            alert(err.message || "Falha no login.");
        }
    }

    async handleCheckoutRegister(e) {
        e.preventDefault();
        const customer = {
            name: document.getElementById("checkout-register-name").value,
            email: document.getElementById("checkout-register-email").value,
            phone: document.getElementById("checkout-register-phone").value,
            password: document.getElementById("checkout-register-password")
                .value,
        };
        if (!customer.name || !customer.phone || !customer.password) {
            alert("Preencha os dados obrigatorios.");
            return;
        }
        try {
            await apiPost("public/customers/register", {
                email: customer.email,
                phone: customer.phone,
                name: customer.name,
                password: customer.password,
                consent_lgpd: 1,
            });
            await this.refreshCustomerSession();
            this.checkout.mode = "customer";
            this.checkout.customer = this.getCheckoutCustomer(customer);
            this.closeModal("checkout-register-modal");
            this.openAddressModal();
        } catch (err) {
            alert(err.message || "Falha no cadastro.");
        }
    }

    openAddressModal() {
        const activeCustomer = this.getCheckoutCustomer();
        if (activeCustomer) {
            this.checkout.customer = activeCustomer;
        }
        this.fillCustomerFields();
        this.setShippingMode(this.checkout.shipping.method || "combine");
        this.openModal("checkout-address-modal");
    }

    getDeliveryFee() {
        const fee = Number(this.config.delivery_fee || 0);
        return Number.isFinite(fee) ? fee : 0;
    }

    setShippingMode(mode) {
        this.checkout.shipping.method = mode;
        const fee = this.getDeliveryFee();
        this.checkout.shipping.fee = mode === "delivery" ? fee : 0;
        ["delivery", "pickup", "combine"].forEach((value) => {
            const input = document.querySelector(
                `input[name='checkout-shipping'][value='${value}']`,
            );
            if (input) {
                input.checked = value === mode;
            }
        });
        const hint = document.getElementById("checkout-fee");
        if (hint) {
            let message = "Taxa do entregador: R$ 0,00 (retirada no local)";
            if (mode === "delivery") {
                message = `Taxa do entregador: R$ ${fee.toFixed(2)}`;
            }
            if (mode === "combine") {
                message =
                    "Taxa do entregador: a combinar (definida após confirmação)";
            }
            hint.textContent = message;
        }
        const addressFields = document.querySelectorAll("[data-address-field]");
        addressFields.forEach((field) => {
            field.style.display = mode === "pickup" ? "none" : "block";
        });
        [
            "checkout-cep",
            "checkout-number",
            "checkout-street",
            "checkout-neighborhood",
        ].forEach((id) => {
            const el = document.getElementById(id);
            if (!el) return;
            el.required = mode !== "pickup";
        });
    }

    getShippingLabel(mode = this.checkout.shipping.method) {
        if (mode === "pickup") return "Retirada";
        if (mode === "combine") return "Frete a combinar";
        return "Entrega";
    }

    fillCustomerFields() {
        const lock = Boolean(this.customer);
        const fields = {
            "checkout-name": this.checkout.customer.name,
            "checkout-email": this.checkout.customer.email,
            "checkout-phone": this.checkout.customer.phone,
        };
        Object.entries(fields).forEach(([id, value]) => {
            const el = document.getElementById(id);
            if (!el) return;
            el.value = value || "";
            el.readOnly = lock;
        });
    }

    async lookupCep() {
        const cep = document
            .getElementById("checkout-cep")
            .value.replace(/\D/g, "");
        if (cep.length < 8) return;
        try {
            const res = await fetch(`https://viacep.com.br/ws/${cep}/json/`);
            const data = await res.json();
            if (data.erro) return;
            if (data.logradouro) {
                document.getElementById("checkout-street").value =
                    data.logradouro;
            }
            if (data.bairro) {
                document.getElementById("checkout-neighborhood").value =
                    data.bairro;
            }
        } catch {
            // ignore lookup errors
        }
    }

    handleCheckoutAddress(e) {
        e.preventDefault();
        const mode =
            document.querySelector("input[name='checkout-shipping']:checked")
                ?.value || "delivery";
        this.setShippingMode(mode);
        this.checkout.customer = {
            name: document.getElementById("checkout-name").value,
            email: document.getElementById("checkout-email").value,
            phone: document.getElementById("checkout-phone").value,
            password: this.checkout.customer.password,
        };
        this.checkout.address = {
            cep: document.getElementById("checkout-cep").value,
            street: document.getElementById("checkout-street").value,
            number: document.getElementById("checkout-number").value,
            neighborhood: document.getElementById("checkout-neighborhood")
                .value,
            complement: document.getElementById("checkout-complement").value,
        };
        this.closeModal("checkout-address-modal");
        this.openPaymentModal();
    }

    openPaymentModal() {
        const methodSelect = document.getElementById("checkout-payment-method");
        if (methodSelect) {
            methodSelect.value = this.checkout.payment.method || "Pix";
        }
        this.togglePixHint();
        this.openModal("checkout-payment-modal");
    }

    handleCheckoutPayment(e) {
        e.preventDefault();
        this.checkout.payment.method = document.getElementById(
            "checkout-payment-method",
        ).value;
        this.closeModal("checkout-payment-modal");
        this.openModal("checkout-communication-modal");
    }

    togglePixHint() {
        const method = document.getElementById("checkout-payment-method").value;
        document.getElementById("pix-hint").style.display =
            method === "Pix" ? "block" : "none";
    }

    handleCheckoutCommunication() {
        // Forçar acompanhamento via WhatsApp — única opção disponível
        this.checkout.communication.whatsapp = true;
        this.closeModal("checkout-communication-modal");
        this.openModal("checkout-consent-modal");
    }

    handleCheckoutConsent() {
        const consent = document.getElementById("checkout-consent").checked;
        const marketing = document.getElementById("checkout-marketing").checked;
        if (!consent) {
            alert("Voce precisa aceitar o tratamento de dados (LGPD).");
            return;
        }
        this.checkout.consent = { lgpd: consent, marketing };
        this.closeModal("checkout-consent-modal");
        this.renderReview();
        this.openModal("checkout-review-modal");
    }

    editCheckoutStep(step) {
        this.closeModal("checkout-review-modal");
        if (step === "address") this.openAddressModal();
        if (step === "payment") this.openPaymentModal();
    }

    renderReview() {
        const list = document.getElementById("checkout-review");
        const addressText = this.formatAddress();
        const items = this.cart
            .map(
                (item) =>
                    `${item.qty}x ${item.name}${item.addons?.length ? ` [${item.addons.map((addon) => addon.name).join(", ")}]` : ""} (R$ ${(item.price * item.qty).toFixed(2)})`,
            )
            .join("<br>");
        const total = this.calculateTotal();
        const feeText = `R$ ${Number(this.checkout.shipping.fee || 0).toFixed(2)}`;
        const shippingLabel = this.getShippingLabel();
        list.innerHTML = `
            <div class="review-item">
                <strong>Itens do carrinho</strong>
                <span>${items || "Carrinho vazio"}</span>
            </div>
            <div class="review-item">
                <strong>Endereco de entrega</strong>
                <span>${addressText}</span>
            </div>
            <div class="review-item">
                <strong>Opcao</strong>
                <span>${shippingLabel}</span>
            </div>
            <div class="review-item">
                <strong>Taxa do entregador</strong>
                <span>${feeText}</span>
            </div>
            <div class="review-item">
                <strong>Pagamento</strong>
                <span>${this.checkout.payment.method}</span>
            </div>
            <div class="review-item">
                <strong>Total</strong>
                <span>R$ ${total.toFixed(2)}</span>
            </div>
        `;
    }

    calculateTotal() {
        const itemsTotal = this.cart.reduce(
            (acc, item) => acc + item.price * item.qty,
            0,
        );
        const deliveryFee = Number(this.checkout.shipping.fee || 0);
        return itemsTotal + deliveryFee;
    }

    formatAddress() {
        const addr = this.checkout.address;
        if (this.checkout.shipping.method === "pickup") {
            return "Retirada no local";
        }
        const parts = [
            addr.street,
            addr.number,
            addr.neighborhood,
            addr.complement,
            addr.cep ? `CEP ${addr.cep}` : "",
        ].filter(Boolean);
        return parts.join(", ");
    }

    async confirmCheckout() {
        const btn = document.querySelector(
            "#checkout-review-modal .btn-primary",
        );
        const originalText = btn.textContent;
        btn.textContent = "Enviando...";
        btn.disabled = true;

        try {
            await this.refreshCustomerSession();
            if (!this.customer) {
                throw new Error("Voce precisa estar logado para continuar.");
            }

            // Se o cliente optou por finalizar via WhatsApp, não criar pedido via API
            // Enviar mensagem para o número configurado ou usar fallback solicitado
            if (this.checkout.communication.whatsapp) {
                const msg = this.buildWhatsappMessage();
                const target = this.config.whatsapp || "556293667729";
                const phone = this.normalizeWhatsappNumber(target);
                const url = `https://wa.me/${phone}?text=${encodeURIComponent(msg)}`;
                window.open(url, "_blank");
            } else {
                const orderRes = await apiPost("public/orders", {
                    customer: {
                        name: this.checkout.customer.name,
                        email: this.checkout.customer.email,
                        phone: this.checkout.customer.phone,
                        consent_lgpd: 1,
                        marketing_opt_in: this.checkout.consent.marketing ? 1 : 0,
                    },
                    items: this.cart.map((item) => ({
                        product_id: item.id,
                        name: `${item.name}${item.addons?.length ? ` [${item.addons.map((addon) => addon.name).join(", ")}]` : ""}`,
                        quantity: item.qty,
                        price: item.price,
                    })),
                    payment_method: this.checkout.payment.method,
                    shipping_method: this.checkout.shipping.method,
                    address: this.formatAddress(),
                    delivery_fee: Number(this.checkout.shipping.fee || 0),
                });

                if (orderRes?.order_code || orderRes?.order_id) {
                    const code =
                        orderRes.order_code ||
                        String(orderRes.order_id).padStart(6, "0");
                    this.checkout.lastOrderId = code;
                    localStorage.setItem("lastOrderId", String(code));
                }
            }

            this.cart = [];
            this.updateCartUI();

            this.closeModal("checkout-review-modal");
            this.renderSuccess();
            this.openModal("checkout-success-modal");
        } catch (err) {
            alert(err.message || "Erro ao finalizar pedido.");
        } finally {
            btn.textContent = originalText;
            btn.disabled = false;
        }
    }

    getCheckoutCustomer(fallback = null) {
        const customer =
            this.customer || this.loadCustomerSession() || fallback;

        if (!customer) {
            return {
                name: this.checkout.customer.name || "",
                email: this.checkout.customer.email || "",
                phone: this.checkout.customer.phone || "",
                password: this.checkout.customer.password || "",
            };
        }

        return {
            name: customer.name || this.checkout.customer.name || "",
            email: customer.email || this.checkout.customer.email || "",
            phone: customer.phone || this.checkout.customer.phone || "",
            password: this.checkout.customer.password || "",
        };
    }

    buildWhatsappMessage() {
        const total = this.calculateTotal();
        const itemsText = this.cart
            .map(
                (item) =>
                    `• ${item.qty}x ${item.name} (R$ ${(item.price * item.qty).toFixed(2)})`,
            )
            .join("\n");
        const trackingId = this.checkout.lastOrderId || "";
        const trackingUrl = trackingId
            ? `${window.location.origin}/track?id=${trackingId}`
            : `${window.location.origin}/track`;
        return (
            `*NOVO PEDIDO - ${this.config.store_name || "Loja"}*\n\n` +
            `👤 *Cliente:* ${this.checkout.customer.name}\n` +
            `📍 *Endereco:* ${this.formatAddress()}\n` +
            `🚚 *Opcao:* ${this.getShippingLabel()}\n` +
            `💳 *Pagamento:* ${this.checkout.payment.method}\n\n` +
            `*ITENS:*\n${itemsText}\n\n` +
            `🚚 *Taxa de entrega: R$ ${Number(this.checkout.shipping.fee || 0).toFixed(2)}*\n` +
            `💰 *TOTAL: R$ ${total.toFixed(2)}*\n` +
            `🧾 *Pedido:* ${trackingId || "-"}\n` +
            `📍 *Acompanhar:* ${trackingUrl}`
        );
    }

    renderSuccess() {
        const info = document.getElementById("checkout-success-info");
        const orderId = this.checkout.lastOrderId || "-";
        const tracking = this.checkout.communication.whatsapp
            ? "WhatsApp"
            : "Site";
        info.innerHTML = `
            <div class="review-item">
                <strong>Numero do pedido</strong>
                <span>${orderId}</span>
            </div>
            <div class="review-item">
                <strong>Acompanhamento</strong>
                <span>${tracking}</span>
            </div>
        `;
    }

    goToTrack() {
        const orderId =
            this.checkout.lastOrderId || localStorage.getItem("lastOrderId");
        if (orderId) {
            window.location.assign(`./track.php?id=${orderId}`);
            return;
        }
        window.location.assign("./track.php");
    }

    forgotPassword() {
        this.showToast("Fale com o suporte para recuperar sua senha.");
    }

    showToast(msg) {
        const t = document.getElementById("toast");
        t.innerText = msg;
        t.className = "show";
        setTimeout(() => {
            t.className = t.className.replace("show", "");
        }, 3000);
    }

    setupChat() {
        this.loadChat();
        setInterval(() => this.loadChat(true), 15000);
    }

    async loadChat(silent = false) {
        const badge = document.getElementById("chat-badge");
        try {
            const res = await apiGet("public/customer/messages");
            const items = (res.items || []).reverse();
            const list = document.getElementById("chat-messages");
            list.innerHTML =
                items
                    .map(
                        (m) => `
                <div class="chat-msg ${m.sender}">${m.body}</div>
            `,
                    )
                    .join("") ||
                '<div class="chat-msg system">Sem mensagens.</div>';

            const lastCount = Number(localStorage.getItem("chatCount") || 0);
            if (items.length > lastCount) {
                badge.hidden = false;
                badge.textContent = String(items.length - lastCount);
            } else {
                badge.hidden = true;
            }
            localStorage.setItem("chatCount", String(items.length));
        } catch (err) {
            if (!silent) {
                document.getElementById("chat-messages").innerHTML =
                    '<div class="chat-msg system">Faça login no pedido para usar o chat.</div>';
            }
        }
    }

    toggleChat() {
        const modal = document.getElementById("chat-modal");
        modal.classList.toggle("active");
        if (modal.classList.contains("active")) {
            const badge = document.getElementById("chat-badge");
            badge.hidden = true;
        }
    }

    async sendChat() {
        const input = document.getElementById("chat-text");
        const text = input.value.trim();
        if (!text) return;
        await apiPost("public/customer/messages", { body: text });
        input.value = "";
        this.loadChat();
    }
}

const app = new App();

document.addEventListener("DOMContentLoaded", () => {
    console.log("DOM loaded, initializing app");
    app.init();
});
