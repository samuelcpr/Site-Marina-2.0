<!DOCTYPE html>
<html lang="pt-BR">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Entrega - GourmetSystem</title>
  <link rel="stylesheet" href="/css/delivery.css">
  <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />
</head>
<body>
  <header class="topbar">
    <h1>Central do Entregador</h1>
    <a class="btn" href="{{ url('/admin') }}">Voltar ao Admin</a>
  </header>

  <main class="layout">
    <section class="panel" id="delivery-login-panel">
      <h2>Login do Entregador</h2>
      <div class="form">
        <input type="text" id="d-email" placeholder="Telefone do entregador (ex: 5511991110001)">
        <input type="password" id="d-pass" placeholder="Senha do entregador">
        <button class="btn primary" onclick="delivery.login()">Entrar</button>
      </div>
      <p class="muted">Apenas motoristas ativos no painel admin podem acessar e captar pedidos.</p>
    </section>

    <section class="panel hidden" id="delivery-work-panel">
      <div class="driver-head">
        <h2 id="delivery-welcome">Olá, entregador</h2>
        <button class="btn" onclick="delivery.logout()">Sair</button>
      </div>

      <h2>Pedidos para entrega</h2>
      <div id="orders-list" class="list"></div>
    </section>

    <section class="map-panel">
      <div id="map"></div>
      <div class="map-info" id="map-info">Selecione um pedido para ver o endereço.</div>
    </section>
  </main>

  <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
  <script src="/js/api.js"></script>
  <script src="/js/delivery.js"></script>
</body>
</html>
