<!DOCTYPE html>
<html lang="pt-BR">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Portal do Entregador</title>
  <link rel="stylesheet" href="/css/driver.css">
</head>
<body>
  <header class="topbar">
    <h1>Portal do Entregador</h1>
    <a class="btn" href="{{ url('/') }}">Voltar à loja</a>
  </header>

  <main class="layout">
    <section class="panel" id="driver-login-panel">
      <h2>Entrar como entregador</h2>
      <div class="form">
        <input type="text" id="driver-phone" placeholder="Telefone do entregador (ex: 5511991110001)">
        <input type="password" id="driver-password" placeholder="Senha do entregador">
        <button class="btn primary" onclick="driverPortal.login()">Entrar</button>
      </div>
      <p class="muted">Apenas motoristas ativos no painel admin podem acessar e captar pedidos.</p>
    </section>

    <section class="panel hidden" id="driver-work-panel">
      <div class="driver-head">
        <h2 id="driver-welcome">Olá, entregador</h2>
        <button class="btn" onclick="driverPortal.logout()">Sair</button>
      </div>

      <div class="columns">
        <div class="card-column">
          <h3>Pedidos disponíveis</h3>
          <p class="muted">Captação em tempo real, por ordem de chegada.</p>
          <div id="available-orders" class="list"></div>
        </div>

        <div class="card-column">
          <h3>Minhas entregas</h3>
          <p class="muted">Atualize status, ETA e conclua a corrida.</p>
          <div id="my-orders" class="list"></div>
        </div>
      </div>
    </section>
  </main>

  <script src="/js/api.js"></script>
  <script src="/js/driver.js"></script>
</body>
</html>
