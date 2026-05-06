<!DOCTYPE html>
<html lang="pt-BR">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Acompanhar Pedido</title>
  <link rel="stylesheet" href="/css/track.css">
</head>
<body>
  <header class="topbar">
    <h1>Acompanhar Pedido</h1>
    <a class="btn" href="{{ url('/') }}">Voltar ao cardápio</a>
  </header>

  <main class="panel">
    <label>Digite o código do pedido (6 dígitos)</label>
    <div class="row">
      <input type="text" id="order-id" placeholder="Ex: 000123">
      <button class="btn primary" onclick="track.lookup()">Buscar</button>
    </div>
    <div class="track-tools">
      <span id="track-live-status" class="live-status">Atualizacao automatica ativa</span>
      <button type="button" id="toggle-live" class="btn ghost" onclick="track.toggleAutoRefresh()">Pausar atualizacao</button>
    </div>
    <div id="track-result" class="result"></div>
  </main>

  <script src="/js/api.js"></script>
  <script src="/js/track.js"></script>
</body>
</html>
