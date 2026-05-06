# Deploy

## Visão Geral

Este projeto Laravel pode rodar em dois cenários principais:

- desenvolvimento local
- hospedagem web com banco MySQL remoto

O sistema publicado hoje usa banco remoto. Por isso, ao baixar o repositório, o passo crítico é configurar corretamente o `.env` antes de iniciar a aplicação.

## Requisitos de Produção

- PHP 8.2 ou superior
- Composer
- MySQL
- extensão `zip` habilitada no PHP
- permissões de escrita em `storage` e `bootstrap/cache`
- suporte a `mysqldump` se for usar os backups SQL do sistema

## Variáveis Mínimas do .env

Exemplo de configuração base:

```env
APP_NAME="Cardapio Digital"
APP_ENV=production
APP_DEBUG=false
APP_URL=https://seu-dominio.com.br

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
SESSION_DOMAIN=.seu-dominio.com.br

FILESYSTEM_DISK=public
```

## Deploy Manual em Hospedagem Compartilhada

### 1. Publicar os arquivos

Faça upload do projeto para a hospedagem e mantenha a estrutura esperada pelo Laravel.

Se a hospedagem usar `public_html`, o conteúdo público deve apontar para o diretório `public`, ou o pacote gerado pelo admin deve ser usado conforme o formato de hospedagem compartilhada.

### 2. Instalar dependências

```bash
composer install --no-dev --optimize-autoloader
```

### 3. Configurar o ambiente

Crie o `.env` a partir do `.env.example` e ajuste:

- `APP_URL`
- credenciais do banco
- domínio de sessão
- disco público

### 4. Gerar chave da aplicação

```bash
php artisan key:generate
```

### 5. Rodar migrations

```bash
php artisan migrate --force
```

### 6. Criar storage link

```bash
php artisan storage:link
```

### 7. Otimizar caches

```bash
php artisan config:cache
php artisan route:cache
php artisan view:cache
```

## Deploy Local para Teste

Fluxo recomendado:

```bash
composer install
npm install
cp .env.example .env
php artisan key:generate
php artisan migrate
php artisan db:seed
php artisan storage:link
php artisan serve --host=127.0.0.1 --port=8000
```

Para frontend em desenvolvimento:

```bash
npm run dev
```

Para build de produção local:

```bash
npm run build
```

## Geração de Pacote pelo Admin

O sistema possui gerador de build/deploy no painel admin, atendido por [app/Http/Controllers/Api/BuildController.php](../app/Http/Controllers/Api/BuildController.php).

Esse fluxo pode gerar:

- ZIP do projeto
- arquivo `.env`
- `install.php`
- dump SQL opcional

O empacotamento atual já considera:

- formato para hospedagem compartilhada
- diretórios de runtime do Laravel
- exclusão de artefatos de desenvolvimento pesados
- inclusão de uploads persistidos

## Uploads e Storage no Deploy

O projeto usa o disco público do Laravel para arquivos persistidos do sistema, especialmente:

- logo
- banner
- favicon
- imagens de produto

Esses arquivos são servidos em `/storage/...` e dependem de:

- `FILESYSTEM_DISK=public`
- `php artisan storage:link`

Em builds recentes, o processo de deploy também considera uploads legados para evitar perda de imagens no pacote gerado.

## Banco Remoto

Ao usar banco remoto em hospedagem:

- confirme host, porta, database, usuário e senha
- confirme acesso remoto liberado pelo provedor, quando aplicável
- valide a tabela `sessions`, pois o sistema usa `SESSION_DRIVER=database`

## Backups e Cron

Há suporte a backup de banco por comando Artisan. O material anterior de backup continua documentado em [docs/backup/HOSTGATOR_SETUP.md](backup/HOSTGATOR_SETUP.md).

Exemplo de rotina cron em hospedagem:

```bash
/usr/local/bin/php /home/SEU_USUARIO/public_html/artisan backup:database --cleanup
```

## Troubleshooting

### Aplicação sobe, mas não autentica

Verifique:

- `.env` correto
- `APP_URL`
- `SESSION_DOMAIN`
- tabela `sessions`

### Imagens não aparecem

Verifique:

- `php artisan storage:link`
- permissões em `storage`
- `FILESYSTEM_DISK=public`

### Erro em views compiladas ou cache

Execute:

```bash
php artisan view:clear
php artisan config:clear
php artisan cache:clear
```

### Erro de permissão

Garanta escrita em:

- `storage`
- `bootstrap/cache`

## Arquivos Relacionados

- [README.md](../README.md)
- [docs/ARQUITETURA.md](ARQUITETURA.md)
- [REGRAS_NEGOCIO.md](../REGRAS_NEGOCIO.md)
- [docs/backup/HOSTGATOR_SETUP.md](backup/HOSTGATOR_SETUP.md)
