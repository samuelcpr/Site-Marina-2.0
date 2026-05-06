# Arquitetura Técnica

## Visão Geral

O sistema está estruturado em Laravel 11 com frontend híbrido em Blade + JavaScript puro. O backend expõe páginas web e endpoints JSON consumidos pelo storefront público, painel administrativo e módulo do entregador.

Em produção, a aplicação usa MySQL remoto e sessão persistida em banco.

## Stack Técnica

- Backend: Laravel 11
- PHP mínimo: `^8.2`
- Frontend: Blade, JavaScript puro, Vite e TailwindCSS
- Testes E2E: Cypress e Playwright
- Banco principal: MySQL
- Autenticação: sessão web para admin, cliente e entregador

Dependências base:

- [composer.json](../composer.json)
- [package.json](../package.json)

## Organização da Aplicação

### Camada web

As páginas públicas e administrativas são definidas em [routes/web.php](../routes/web.php):

- `/` exibe a loja
- `/admin` e `/admin/{section}` exibem o painel administrativo
- `/delivery` exibe a tela operacional de entregas
- `/driver` e `/entregador` exibem a interface do entregador
- `/track` exibe o rastreio do pedido

O painel admin é resolvido por [app/Http/Controllers/Admin/AdminPanelController.php](../app/Http/Controllers/Admin/AdminPanelController.php), que normaliza aliases de seções como `produtos`, `categorias`, `backup`, `branding`, `settings` e `driverhub`.

### Frontend público

O storefront usa [public/js/app.js](../public/js/app.js) para:

- carregar configurações da loja
- carregar categorias
- carregar produtos
- verificar sessão do cliente
- renderizar cabeçalho, vitrine e fluxo de pedido

Esse frontend consome principalmente:

- `GET /api/public/config`
- `GET /api/public/categories`
- `GET /api/public/products`
- `POST /api/public/orders`

Logo, banner, favicon e layout do header são aplicados dinamicamente com base na tabela `settings`.

### Frontend administrativo

O painel usa [public/js/admin.js](../public/js/admin.js) como controlador principal do SPA administrativo.

Funções centrais:

- autenticação por sessão
- navegação entre seções do admin
- carregamento de listas paginadas
- envio de CRUDs via API
- uploads de branding e imagens de produto
- geração de builds e backups

O arquivo [public/js/api.js](../public/js/api.js) centraliza `GET`, `POST`, `PUT`, `DELETE` e upload com `fetch`, `credentials: include` e tratamento de timeout.

## API

As rotas da API estão em [routes/api.php](../routes/api.php).

### API pública

Atende a vitrine, autenticação do cliente, criação de pedido e rastreio:

- `GET /api/public/config`
- `GET /api/public/categories`
- `GET /api/public/products`
- `POST /api/public/customers/register`
- `POST /api/public/customers/login`
- `POST /api/public/orders`
- `GET /api/public/orders/{orderId}`

### API administrativa

Fica protegida pelo middleware `require.admin` e cobre:

- configurações
- upload de imagens
- CRUD de produtos
- CRUD de categorias
- CRUD de variações
- CRUD de cupons
- clientes
- pedidos
- fretes
- estoque
- relatórios
- pagamentos
- chat administrativo
- entregadores
- geração de builds e backups

### API do entregador

Existe fluxo separado para entregadores com autenticação própria e acesso a pedidos disponíveis, pedidos atribuídos e atualização de status.

### Proteção e sessão

O sistema trabalha com middlewares específicos para:

- admin
- cliente
- entregador

Como a sessão roda em banco, a tabela `sessions` precisa existir no ambiente.

## Banco de Dados

### Banco atual

O ambiente publicado usa MySQL remoto. O repositório nao inclui credenciais reais, então qualquer novo ambiente precisa ajustar o `.env` manualmente.

Exemplo mínimo:

```env
APP_NAME="Cardapio Digital"
APP_ENV=local
APP_DEBUG=true
APP_URL=http://127.0.0.1:8000

DB_CONNECTION=mysql
DB_HOST=SEU_HOST
DB_PORT=3306
DB_DATABASE=SEU_BANCO
DB_USERNAME=SEU_USUARIO
DB_PASSWORD=SUA_SENHA

SESSION_DRIVER=database
SESSION_LIFETIME=120
SESSION_ENCRYPT=false
SESSION_PATH=/
SESSION_DOMAIN=null
```

### Tabelas principais

O núcleo do banco é criado em [database/migrations/2026_03_01_000000_create_core_tables.php](../database/migrations/2026_03_01_000000_create_core_tables.php):

- `admins`: usuários do painel administrativo
- `settings`: configuração chave/valor da loja
- `categories`: categorias e subcategorias
- `products`: catálogo principal
- `variations`: variações e adicionais
- `product_variations`: relação N:N entre produtos e variações
- `coupons`: cupons promocionais
- `customers`: clientes cadastrados
- `orders`: pedidos
- `order_items`: itens do pedido
- `shipping_methods`: métodos de frete
- `stock_movements`: histórico de estoque
- `messages`: mensagens entre cliente e operação

Migrations posteriores adicionam:

- `drivers`
- campos extras de pedido, ETA e vínculo com driver
- `builds`
- `backups`
- `sessions`

### Comunicação backend x banco

O backend usa:

- Eloquent Models em [app/Models](../app/Models)
- Query Builder direto em controllers
- repositório de relatórios em [app/Repositories/ReportsRepository.php](../app/Repositories/ReportsRepository.php)

Houve adaptações para tolerar diferenças entre schema local e remoto, especialmente em colunas opcionais e agregações SQL.

## Regras de Negócio

As regras base estão em [REGRAS_NEGOCIO.md](../REGRAS_NEGOCIO.md). Resumo do comportamento atual:

### Pedidos

- status inicial: `novo`
- preparo: `em_preparo`
- entrega: `saiu_para_entrega`
- conclusão: `finalizado` ou `entregue`
- cancelamento: `cancelado`

### Entregadores

- apenas entregadores ativos e online entram no fluxo operacional
- há atribuição automática e manual
- o entregador atualiza status do pedido no módulo próprio

### Pagamentos

- pedidos online dependem de confirmação de pagamento conforme o método
- configurações de pagamento são mantidas no admin

### Catálogo

- produtos podem ser agrupados por categoria e subcategoria
- produtos aceitam imagem, ingredientes, estoque, preço e status ativo
- existe importação CSV para produtos
- branding da loja fica salvo em `settings`

### Uploads

Uploads administrativos de logo, banner, favicon e imagens de produto passam pelo endpoint `/api/upload` e são persistidos no disco público do Laravel, com URL pública em `/storage/...`.

## Painel Administrativo

O painel centraliza:

- dashboard operacional
- produtos
- categorias
- variações
- estoque
- cupons
- pedidos
- clientes
- frete
- relatórios
- pagamentos
- WhatsApp/chat
- entregas
- motoristas
- branding
- configurações gerais
- backup e geração de build/deploy

Ele renderiza seções dentro de [resources/views/admin.blade.php](../resources/views/admin.blade.php) e se apoia em chamadas AJAX para a API.

## Estrutura do Repositório

Pontos relevantes do repositório atual:

- o sistema principal atual é o Laravel
- a pasta `phpsimple` ainda existe como legado e referência histórica
- há documentação de deploy e backup que não faz parte do fluxo mínimo de execução local
- o README principal foi reduzido para onboarding, enquanto este arquivo concentra a arquitetura detalhada

Classificação de legado e apoio:

- [docs/LEGADO.md](LEGADO.md)
