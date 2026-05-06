<!DOCTYPE html>
<html lang="pt-BR">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    @php
    $storeName = \Illuminate\Support\Facades\DB::table('settings')->where('setting_key', 'store_name')->value('setting_value') ?: 'Place Gourmet Massas';
    $siteLogo = \Illuminate\Support\Facades\DB::table('settings')->where('setting_key', 'logo_url')->value('setting_value') ?: '';
    $siteBanner = \Illuminate\Support\Facades\DB::table('settings')->where('setting_key', 'banner_url')->value('setting_value') ?: '';
    @endphp
    <title>{{ $storeName }}</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    @php
    $siteFavicon = \Illuminate\Support\Facades\DB::table('settings')->where('setting_key', 'favicon_url')->value('setting_value')
    ?: $siteLogo
    ?: '';
    @endphp
    @if($siteFavicon)
    <link rel="icon" type="image/png" href="{{ $siteFavicon }}">
    <link rel="shortcut icon" type="image/png" href="{{ $siteFavicon }}">
    @endif
    <link rel="stylesheet" href="{{ \App\Support\VersionedAsset::url('css/style.css') }}">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
</head>

<body>

    <header id="main-header">
        <div class="container header-content">
            <img src="{{ $siteLogo }}" alt="Logo" id="brand-logo" class="logo">
            <span class="mobile-brand-name">{{ $storeName }}</span>

            <div class="header-right">
                <div class="header-actions">
                    <button class="login-link" type="button" onclick="app.openLoginOrProfile()" title="Login" aria-label="Login">
                        <i class="fa-solid fa-user"></i>
                    </button>
                    <button id="cart-btn" onclick="app.toggleCart()">
                        <i class="fa-solid fa-basket-shopping"></i>
                        <span id="cart-count">0</span>
                    </button>
                </div>
                <a id="track-order" class="track-tag" href="{{ url('/track') }}" target="_blank" rel="noopener">
                    <i class="fa-solid fa-truck"></i> Acompanhar pedido
                </a>
            </div>
        </div>
    </header>

    <section id="hero" class="hero" @if($siteBanner) style="background-image: url('{{ $siteBanner }}')" @endif>
        <div class="hero-overlay">
            <h1 id="brand-name">{{ $storeName }}</h1>
            <p>Peça agora e receba no conforto de casa.</p>
        </div>
    </section>

    <div class="container main-layout store-shell">
        <aside class="sidebar">
            <div class="search-box">
                <input type="text" id="search-input" placeholder="Buscar produtos..." onkeyup="app.filterProducts()">
                <i class="fa-solid fa-search"></i>
            </div>
            <h3>Categorias</h3>
            <ul id="category-list">
            </ul>

            <div class="sidebar-addons">
                <h3>Adicionais</h3>
                <ul id="addons-list"></ul>
            </div>
        </aside>

        <main class="products-area">
            <div id="products-grid" class="products-sections">
            </div>
        </main>
    </div>

    <div id="cart-modal" class="modal">
        <div class="modal-content right-slide">
            <div class="modal-header">
                <h2>Seu Pedido</h2>
                <button onclick="app.toggleCart()" class="close-btn">&times;</button>
            </div>
            <div id="cart-items" class="cart-body">
            </div>
            <div class="cart-footer">
                <div class="total-row">
                    <span>Taxa de entrega:</span>
                    <span id="cart-fee">R$ 0,00</span>
                </div>
                <div class="total-row">
                    <span>Total:</span>
                    <span id="cart-total">R$ 0,00</span>
                </div>
                <button onclick="app.openCheckout()" class="btn btn-primary full-width">Finalizar Pedido</button>
            </div>
        </div>
    </div>

    <div id="checkout-identify-modal" class="modal center flow-modal">
        <div class="modal-content card">
            <div class="modal-header">
                <h2>Identificação</h2>
                <button onclick="app.closeCheckoutFlow()" class="close-btn">&times;</button>
            </div>
            <p class="muted">Você já possui cadastro?</p>
            <div class="form-group">
                <label class="checkbox">
                    <input type="radio" name="checkout-account" value="login" onchange="app.setCheckoutMode('login')">
                    Já tenho conta
                </label>
                <label class="checkbox">
                    <input type="radio" name="checkout-account" value="register" onchange="app.setCheckoutMode('register')">
                    Sou novo cliente
                </label>
            </div>
            <div class="flow-actions">
                <button class="btn btn-primary full-width" onclick="app.continueIdentify()">Continuar</button>
            </div>
        </div>
    </div>

    <div id="checkout-login-modal" class="modal center flow-modal">
        <div class="modal-content card">
            <div class="modal-header">
                <h2>Login</h2>
                <button onclick="app.closeCheckoutFlow()" class="close-btn">&times;</button>
            </div>
            <form id="checkout-login-form" onsubmit="app.handleCheckoutLogin(event)">
                <div class="form-group">
                    <label>Telefone ou e-mail</label>
                    <input type="text" id="checkout-login-identifier" placeholder="5511999999999 ou email@dominio.com" required>
                </div>
                <div class="form-group">
                    <label>Senha</label>
                    <input type="password" id="checkout-login-password" required>
                </div>
                <div class="flow-actions">
                    <button type="submit" class="btn btn-primary full-width">Entrar</button>
                    <button type="button" class="btn-link" onclick="app.forgotPassword()">Esqueci minha senha</button>
                </div>
            </form>
        </div>
    </div>

    <div id="checkout-register-modal" class="modal center flow-modal">
        <div class="modal-content card">
            <div class="modal-header">
                <h2>Cadastro rápido</h2>
                <button onclick="app.closeCheckoutFlow()" class="close-btn">&times;</button>
            </div>
            <p class="muted">Seus dados serão usados apenas para processar o pedido.</p>
            <form id="checkout-register-form" onsubmit="app.handleCheckoutRegister(event)">
                <div class="form-group">
                    <label>Nome completo</label>
                    <input type="text" id="checkout-register-name" required>
                </div>
                <div class="form-group">
                    <label>E-mail (opcional)</label>
                    <input type="email" id="checkout-register-email">
                </div>
                <div class="form-group">
                    <label>WhatsApp</label>
                    <input type="text" id="checkout-register-phone" placeholder="5511999999999" required>
                </div>
                <div class="form-group">
                    <label>Criar senha</label>
                    <input type="password" id="checkout-register-password" required>
                </div>
                <div class="flow-actions">
                    <button type="submit" class="btn btn-primary full-width">Continuar para entrega</button>
                </div>
            </form>
        </div>
    </div>

    <div id="checkout-address-modal" class="modal center flow-modal">
        <div class="modal-content card">
            <div class="modal-header">
                <h2>Endereço de entrega</h2>
                <button onclick="app.closeCheckoutFlow()" class="close-btn">&times;</button>
            </div>
            <form id="checkout-address-form" onsubmit="app.handleCheckoutAddress(event)">
                <div class="mb-3">
                    <label class="form-label">Opção de entrega</label>
                    <div class="shipping-toggle">
                        <div class="form-check">
                            <input class="form-check-input" type="radio" name="checkout-shipping" value="pickup" id="pickup-radio" onchange="app.setShippingMode('pickup')">
                            <label class="form-check-label" for="pickup-radio">
                                Retirar na loja (sem taxa)
                            </label>
                        </div>
                        <div class="form-check">
                            <input class="form-check-input" type="radio" name="checkout-shipping" value="combine" id="combine-radio" checked onchange="app.setShippingMode('combine')">
                            <label class="form-check-label" for="combine-radio">
                                Frete a combinar (taxa definida após contato)
                            </label>
                        </div>
                    </div>
                    <div id="checkout-fee" class="form-text">Taxa do entregador: R$ 0,00</div>
                </div>
                <div class="mb-3">
                    <label for="checkout-name" class="form-label">Nome completo</label>
                    <input type="text" class="form-control" id="checkout-name" required>
                </div>
                <div class="mb-3">
                    <label for="checkout-email" class="form-label">E-mail (opcional)</label>
                    <input type="email" class="form-control" id="checkout-email">
                </div>
                <div class="mb-3">
                    <label for="checkout-phone" class="form-label">WhatsApp</label>
                    <input type="text" class="form-control" id="checkout-phone" placeholder="5511999999999" required>
                </div>
                <div class="row" data-address-field>
                    <div class="col-md-6 mb-3">
                        <label for="checkout-cep" class="form-label">CEP</label>
                        <input type="text" class="form-control" id="checkout-cep" required onblur="app.lookupCep()">
                    </div>
                    <div class="col-md-6 mb-3">
                        <label for="checkout-number" class="form-label">Número</label>
                        <input type="text" class="form-control" id="checkout-number" required>
                    </div>
                </div>
                <div class="mb-3" data-address-field>
                    <label for="checkout-street" class="form-label">Rua</label>
                    <input type="text" class="form-control" id="checkout-street" required>
                </div>
                <div class="mb-3" data-address-field>
                    <label for="checkout-neighborhood" class="form-label">Bairro</label>
                    <input type="text" class="form-control" id="checkout-neighborhood" required>
                </div>
                <div class="mb-3" data-address-field>
                    <label for="checkout-complement" class="form-label">Complemento (opcional)</label>
                    <input type="text" class="form-control" id="checkout-complement">
                </div>
                <div class="d-grid">
                    <button type="submit" class="btn btn-primary">Continuar</button>
                </div>
            </form>
        </div>
    </div>

    <div id="checkout-payment-modal" class="modal center flow-modal">
        <div class="modal-content card">
            <div class="modal-header">
                <h2>Forma de pagamento</h2>
                <button onclick="app.closeCheckoutFlow()" class="close-btn">&times;</button>
            </div>
            <form id="checkout-payment-form" onsubmit="app.handleCheckoutPayment(event)">
                <div class="mb-3">
                    <label for="checkout-payment-method" class="form-label">Pagamento</label>
                    <select class="form-select" id="checkout-payment-method" onchange="app.togglePixHint()">
                        <option value="Pix">Pix</option>
                        <option value="Dinheiro">Dinheiro</option>
                        <option value="Cartão">Cartão</option>
                    </select>
                </div>
                <p class="form-text" id="pix-hint" style="display:none;">Após o envio do pedido, você receberá a chave Pix.</p>
                <div class="d-grid">
                    <button type="submit" class="btn btn-primary">Continuar</button>
                </div>
            </form>
        </div>
    </div>

    <div id="checkout-communication-modal" class="modal center flow-modal">
        <div class="modal-content card">
            <div class="modal-header">
                <h2>Acompanhamento do pedido</h2>
                <button onclick="app.closeCheckoutFlow()" class="close-btn">&times;</button>
            </div>
            <p class="text-muted">Deseja receber atualizações do pedido pelo WhatsApp?</p>
            <div class="mb-3">
                <div class="form-check">
                    <input class="form-check-input" type="radio" name="checkout-whatsapp" value="yes" id="whatsapp-yes" checked>
                    <label class="form-check-label" for="whatsapp-yes">
                        Sim, quero receber atualizações
                    </label>
                </div>
                <div class="form-check">
                    <input class="form-check-input" type="radio" name="checkout-whatsapp" value="no" id="whatsapp-no">
                    <label class="form-check-label" for="whatsapp-no">
                        Não, acompanhar pelo site
                    </label>
                </div>
            </div>
            <div class="d-grid">
                <button class="btn btn-primary" onclick="app.handleCheckoutCommunication()">Continuar</button>
            </div>
        </div>
    </div>

    <div id="checkout-consent-modal" class="modal center flow-modal">
        <div class="modal-content card">
            <div class="modal-header">
                <h2>Consentimentos</h2>
                <button onclick="app.closeCheckoutFlow()" class="close-btn">&times;</button>
            </div>
            <p class="text-muted">Seus dados são protegidos e usados apenas para fins de compra e comunicação do pedido.</p>
            <div class="mb-3">
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" id="checkout-consent" required>
                    <label class="form-check-label" for="checkout-consent">
                        Concordo com o tratamento dos meus dados pessoais (LGPD)
                    </label>
                </div>
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" id="checkout-marketing">
                    <label class="form-check-label" for="checkout-marketing">
                        Desejo receber promoções e vouchers
                    </label>
                </div>
            </div>
            <div class="d-grid">
                <button class="btn btn-primary" onclick="app.handleCheckoutConsent()">Continuar</button>
            </div>
        </div>
    </div>

    <div id="checkout-review-modal" class="modal center flow-modal">
        <div class="modal-content card">
            <div class="modal-header">
                <h2>Revisar pedido</h2>
                <button onclick="app.closeCheckoutFlow()" class="close-btn">&times;</button>
            </div>
            <div id="checkout-review" class="review-list"></div>
            <div class="flow-actions">
                <button class="btn" onclick="app.editCheckoutStep('address')">Editar</button>
                <button class="btn btn-primary full-width" onclick="app.confirmCheckout()">Confirmar e enviar pedido</button>
            </div>
        </div>
    </div>

    <div id="checkout-success-modal" class="modal center flow-modal">
        <div class="modal-content card">
            <div class="modal-header">
                <h2>Pedido confirmado</h2>
                <button onclick="app.closeCheckoutFlow()" class="close-btn">&times;</button>
            </div>
            <p class="muted">Pedido enviado com sucesso!</p>
            <div id="checkout-success-info" class="review-list"></div>
            <div class="flow-actions">
                <button class="btn" onclick="app.goToTrack()">Acompanhar pedido</button>
                <button class="btn btn-primary full-width" onclick="app.closeCheckoutFlow(true)">Voltar ao cardápio</button>
            </div>
        </div>
    </div>

    <div id="login-modal" class="modal center">
        <div class="modal-content card">
            <div class="modal-header">
                <h2>Entrar</h2>
                <button onclick="app.toggleLoginModal()" class="close-btn">&times;</button>
            </div>
            <form id="login-form" onsubmit="app.handleLogin(event)">
                <div class="form-group">
                    <label>Sou</label>
                    <select id="login-role" onchange="app.switchLoginRole()">
                        <option value="customer">Cliente</option>
                        <option value="admin">Admin</option>
                    </select>
                </div>
                <div class="form-group" id="login-email-field">
                    <label>E-mail</label>
                    <input type="email" id="login-email" required>
                </div>
                <div class="form-group" id="login-phone-field">
                    <label>Telefone</label>
                    <input type="text" id="login-phone" placeholder="5511999999999" required>
                </div>
                <div class="form-group">
                    <label>Senha</label>
                    <input type="password" id="login-password" required>
                </div>
                <button type="submit" id="login-submit" class="btn btn-primary full-width">Entrar</button>
                <button type="button" id="login-register-btn" class="btn-link" onclick="app.openRegisterModal()" style="display:none;">Cadastrar</button>
            </form>
        </div>
    </div>

    <div id="register-modal" class="modal center">
        <div class="modal-content card">
            <div class="modal-header">
                <h2>Cadastro de Cliente</h2>
                <button onclick="app.closeRegisterModal()" class="close-btn">&times;</button>
            </div>
            <form id="register-form" onsubmit="app.handleRegister(event)">
                <div class="form-group">
                    <label>Nome</label>
                    <input type="text" id="r-name" required>
                </div>
                <div class="form-group">
                    <label>E-mail (opcional)</label>
                    <input type="email" id="r-email">
                </div>
                <div class="form-group">
                    <label>Telefone</label>
                    <input type="text" id="r-phone" placeholder="5511999999999" required>
                </div>
                <div class="form-group">
                    <label>Senha</label>
                    <input type="password" id="r-password" required>
                </div>
                <div class="form-group">
                    <label class="checkbox">
                        <input type="checkbox" id="r-consent" required>
                        Concordo com o tratamento de dados pessoais (LGPD).
                    </label>
                </div>
                <button type="submit" class="btn btn-primary full-width">Cadastrar</button>
            </form>
        </div>
    </div>

    <div id="profile-modal" class="modal center">
        <div class="modal-content card">
            <div class="modal-header">
                <h2>Meu Perfil</h2>
                <button onclick="app.closeProfileModal()" class="close-btn">&times;</button>
            </div>
            <div class="profile-body">
                <div class="profile-item">
                    <strong id="profile-name">Cliente</strong>
                    <span id="profile-phone" class="muted"></span>
                </div>
                <div class="profile-card">
                    <div>
                        <div class="label">Pontos</div>
                        <div class="value" id="profile-points">0</div>
                    </div>
                    <div>
                        <div class="label">Cupons</div>
                        <div class="value" id="profile-coupons">0</div>
                    </div>
                </div>
                <div class="profile-actions">
                    <a class="btn btn-primary" id="profile-track" href="{{ url('/track') }}">Acompanhar pedido</a>
                    <button class="btn" onclick="app.logoutCustomer()">Sair</button>
                </div>
            </div>
        </div>
    </div>

    <div id="toast">Item adicionado!</div>

    <button id="chat-fab" class="chat-fab" onclick="app.toggleChat()" aria-label="Chat do pedido">
        <i class="fa-solid fa-headset"></i>
        <span id="chat-badge" class="chat-badge" hidden>1</span>
    </button>

    <div id="chat-modal" class="chat-modal">
        <div class="chat-card">
            <div class="chat-header">
                <strong>Atendimento</strong>
                <button class="chat-close" onclick="app.toggleChat()">&times;</button>
            </div>
            <div id="chat-messages" class="chat-messages"></div>
            <div class="chat-input">
                <input type="text" id="chat-text" placeholder="Digite sua mensagem">
                <button class="btn btn-primary" onclick="app.sendChat()">Enviar</button>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="{{ \App\Support\VersionedAsset::url('js/api.js') }}"></script>
    <script src="{{ \App\Support\VersionedAsset::url('js/app.js') }}"></script>
</body>

</html>