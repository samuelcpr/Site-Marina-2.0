#!/bin/bash

# Script de Deploy para HostGator - Gourmet System
# Data: $(date)
# Versão: 1.0

echo "🚀 Iniciando preparação para deploy na HostGator..."
echo "=================================================="

# Cores para output
RED='\033[0;31m'
GREEN='\033[0;32m'
YELLOW='\033[1;33m'
NC='\033[0m' # No Color

# Função para log
log() {
    echo -e "${GREEN}[$(date +'%Y-%m-%d %H:%M:%S')] $1${NC}"
}

error() {
    echo -e "${RED}[ERROR] $1${NC}"
}

warning() {
    echo -e "${YELLOW}[WARNING] $1${NC}"
}

# Verificar se estamos no diretório correto
if [ ! -f "artisan" ]; then
    error "Este script deve ser executado na raiz do projeto Laravel"
    exit 1
fi

log "Verificando estrutura do projeto..."

# Verificar arquivos essenciais
essential_files=("artisan" "composer.json" "package.json" "vite.config.js")
for file in "${essential_files[@]}"; do
    if [ ! -f "$file" ]; then
        error "Arquivo essencial não encontrado: $file"
        exit 1
    fi
done

log "Arquivos essenciais verificados ✓"

# Verificar se vendor existe
if [ ! -d "vendor" ]; then
    warning "Diretório vendor não encontrado. Instalando dependências PHP..."
    composer install --no-dev --optimize-autoloader
fi

# Verificar se node_modules existe
if [ ! -d "node_modules" ]; then
    warning "Diretório node_modules não encontrado. Instalando dependências Node..."
    npm install
fi

log "Dependências verificadas ✓"

# Fazer build de produção
log "Executando build de produção..."
if npm run build; then
    log "Build de produção concluído ✓"
else
    error "Falha no build de produção"
    exit 1
fi

# Otimizar Laravel para produção
log "Otimizando Laravel para produção..."
php artisan config:cache
php artisan route:cache
php artisan view:cache
log "Laravel otimizado ✓"

# Configurar permissões
log "Configurando permissões..."
chmod -R 755 storage bootstrap/cache
chmod 644 .env
log "Permissões configuradas ✓"

# Criar arquivo de versão
echo "{
    \"version\": \"1.0.0\",
    \"build_date\": \"$(date)\",
    \"environment\": \"production\",
    \"host\": \"hostgator\",
    \"laravel_version\": \"$(php artisan --version)\",
    \"php_version\": \"$(php --version | head -1)\",
    \"node_version\": \"$(node --version)\",
    \"npm_version\": \"$(npm --version)\"
}" > version.json

log "Arquivo de versão criado ✓"

# Criar diretório temporário para o pacote
TEMP_DIR="/tmp/gourmet_deploy_$(date +%Y%m%d_%H%M%S)"
mkdir -p "$TEMP_DIR"

log "Preparando arquivos para empacotamento..."

# Copiar arquivos essenciais
cp -r app/ "$TEMP_DIR/"
cp -r bootstrap/ "$TEMP_DIR/"
cp -r config/ "$TEMP_DIR/"
cp -r database/ "$TEMP_DIR/"
cp -r public/ "$TEMP_DIR/"
cp -r resources/ "$TEMP_DIR/"
cp -r routes/ "$TEMP_DIR/"
cp -r storage/ "$TEMP_DIR/"
cp -r vendor/ "$TEMP_DIR/"

# Copiar arquivos individuais
cp artisan "$TEMP_DIR/"
cp composer.json "$TEMP_DIR/"
cp composer.lock "$TEMP_DIR/"
cp version.json "$TEMP_DIR/"

# Copiar .env de produção
cp .env.production "$TEMP_DIR/.env"

# Criar arquivo .htaccess para HostGator
cat > "$TEMP_DIR/public/.htaccess" << 'EOF'
<IfModule mod_rewrite.c>
    <IfModule mod_negotiation.c>
        Options -MultiViews -Indexes
    </IfModule>

    RewriteEngine On

    # Handle Authorization Header
    RewriteCond %{HTTP:Authorization} .
    RewriteRule .* - [E=HTTP_AUTHORIZATION:%{HTTP:Authorization}]

    # Redirect Trailing Slashes If Not A Folder...
    RewriteCond %{REQUEST_FILENAME} !-d
    RewriteCond %{REQUEST_URI} (.+)/$
    RewriteRule ^ %1 [L,R=301]

    # Send Requests To Front Controller...
    RewriteCond %{REQUEST_FILENAME} !-d
    RewriteCond %{REQUEST_FILENAME} !-f
    RewriteRule ^ index.php [L]
</IfModule>
EOF

# Criar arquivo de instruções de deploy
cat > "$TEMP_DIR/DEPLOY_INSTRUCTIONS.md" << 'EOF'
# 🍽️ Gourmet System - Instruções de Deploy

## 📋 Pré-requisitos
- PHP 8.2 ou superior
- MySQL 5.7 ou superior
- Servidor web (Apache/Nginx)

## 🚀 Passos para Deploy

### 1. Upload dos Arquivos
- Faça upload de todo o conteúdo desta pasta para a raiz do seu domínio
- Exemplo: `public_html/` para domínios principais

### 2. Configuração do Banco de Dados
- Certifique-se de que o banco já existe na HostGator
- As credenciais já estão configuradas no arquivo `.env`

### 3. Permissões
```bash
chmod -R 755 storage/
chmod -R 755 bootstrap/cache/
chmod 644 .env
```

### 4. Teste
- Acesse seu domínio
- O sistema deve estar funcionando imediatamente

## 🔧 Configurações Importantes

### Banco de Dados
- Host: 162.241.61.228
- Porta: 3306
- Banco: evol7352_placegormet
- Usuário: evol7352_placegormet

### URLs Importantes
- Frontend: /
- Admin: /admin
- API: /api/

## 🆘 Suporte
Em caso de problemas, verifique:
1. Permissões das pastas
2. Configurações do .env
3. Logs do Laravel em `storage/logs/`

---
**Gerado em:** $(date)
**Versão:** 1.0.0
EOF

log "Arquivos preparados ✓"

# Criar o arquivo ZIP final
ZIP_NAME="gourmet_system_deploy_$(date +%Y%m%d_%H%M%S).zip"
cd "$TEMP_DIR"
zip -r "../$ZIP_NAME" . > /dev/null 2>&1
cd - > /dev/null

# Mover ZIP para o diretório do projeto
mv "/tmp/$ZIP_NAME" .

# Limpar diretório temporário
rm -rf "$TEMP_DIR"

log "Pacote de deploy criado com sucesso! ✓"
echo ""
echo "📦 Arquivo gerado: $ZIP_NAME"
echo "📏 Tamanho: $(du -h "$ZIP_NAME" | cut -f1)"
echo ""
echo "🎯 Conteúdo do pacote:"
unzip -l "$ZIP_NAME" | tail -10

echo ""
log "Deploy preparado com sucesso! 🎉"
echo ""
echo "📋 Próximos passos:"
echo "1. Baixe o arquivo: $ZIP_NAME"
echo "2. Faça upload para HostGator"
echo "3. Extraia na pasta public_html"
echo "4. Configure permissões (755 para pastas)"
echo "5. Acesse seu domínio"
echo ""
echo "📖 Instruções completas em: DEPLOY_INSTRUCTIONS.md (dentro do ZIP)"