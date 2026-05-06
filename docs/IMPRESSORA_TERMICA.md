# Integração de Impressora Térmica

## Visão Geral

Sistema de impressão automática para impressoras térmicas USB genéricas (modelo CW-5890C, 58mm) integrado ao painel administrativo.

## Funcionalidades

- **Auto-impressão**: Imprime automaticamente quando novos pedidos são recebidos
- **Notificações visuais**: Alerta no painel admin quando chega novo pedido
- **Alarme sonoro**: Som de notificação para novos pedidos
- **Configuração por desktop**: Cada computador pode ter sua própria impressora configurada
- **Suporte ESC/POS**: Comandos padrão para impressoras térmicas

## Configuração

### 1. Conectar a Impressora (Linux)

Conecte a impressora térmica via USB. O sistema deve detectar automaticamente em:
- `/dev/usb/lp0` (mais comum)
- `/dev/usb/lp1`
- `/dev/lp0`
- `/dev/lp1`

### 2. Configurar Permissões

```bash
# Adicionar usuário ao grupo lp
sudo usermod -a -G lp www-data

# Dar permissão de escrita no dispositivo
sudo chmod 666 /dev/usb/lp0
```

### 3. Configurar no Painel Admin

1. Acesse **Configurações** no painel admin
2. Vá até a seção **Impressora Térmica**
3. Clique em **"Atualizar Dispositivos"** para listar impressoras disponíveis
4. Selecione o dispositivo da impressora
5. Escolha a largura do papel (58mm ou 80mm)
6. Clique em **"Testar Impressão"** para verificar
7. Clique em **"Salvar Configuração"**

## Como Funciona

### Fluxo de Novo Pedido

1. Cliente faz pedido na loja
2. Sistema cria pedido no banco de dados
3. **Auto-impressão**: Pedido é enviado automaticamente para todas as impressoras configuradas
4. **Notificação**: Painel admin exibe alerta visual
5. **Alarme**: Som de notificação é tocado
6. Polling verifica novos pedidos a cada 10 segundos

### Desktop ID

Cada computador/browser recebe um ID único (Desktop ID) salvo no localStorage. Isso permite:
- Configurar impressoras diferentes por computador
- Múltiplos pontos de impressão
- Rastreamento de qual desktop imprimiu qual pedido

## API Endpoints

### Listar Impressoras
```
GET /api/printer/list
```

### Configurar Impressora
```
POST /api/printer/configure
{
  "device_path": "/dev/usb/lp0",
  "paper_width": 58,
  "desktop_id": "desktop_123..."
}
```

### Obter Configuração
```
GET /api/printer/config?desktop_id=desktop_123...
```

### Testar Impressão
```
POST /api/printer/test
{
  "device_path": "/dev/usb/lp0",
  "paper_width": 58
}
```

### Imprimir Pedido
```
POST /api/printer/print/{orderId}
{
  "desktop_id": "desktop_123..."
}
```

### Registrar Desktop
```
POST /api/printer/register-desktop
{
  "desktop_id": "desktop_123..."
}
```

### Remover Configuração
```
DELETE /api/printer/config
{
  "desktop_id": "desktop_123..."
}
```

## Estrutura do Cupom

O cupom impresso contém:
- Nome da loja
- Código do pedido
- Data e hora
- Dados do cliente (nome, telefone)
- Endereço (se entrega)
- Método de pagamento
- Lista de itens com quantidades e preços
- Subtotal, frete e total
- Status atual do pedido

## Solução de Problemas

### Impressora não é detectada
- Verifique se a impressora está conectada via USB
- Confirme as permissões do dispositivo (`ls -l /dev/usb/lp0`)
- Tente outros caminhos: `/dev/lp0`, `/dev/lp1`

### Erro "Sem permissão"
```bash
sudo chmod 666 /dev/usb/lp0
sudo chown www-data:www-data /dev/usb/lp0
```

### Não imprime automaticamente
- Verifique se a impressora está configurada no painel admin
- Confirme que o Desktop ID está correto
- Verifique os logs do Laravel: `storage/logs/laravel.log`

### Alarme não toca
- Verifique se o navegador permite autoplay de áudio
- Clique em qualquer lugar da página para permitir áudio
- Verifique o console do navegador por erros

## Personalização

### Alterar som de notificação

Edite o arquivo `js/admin.js` e substitua o base64 do áudio:
```javascript
initNotificationSound() {
    this.notificationSound = new Audio('data:audio/wav;base64,SEU_AUDIO_BASE64');
    this.notificationSound.loop = true;
    this.notificationSound.volume = 0.5;
}
```

### Alterar intervalo de polling

Edite o arquivo `js/admin.js`:
```javascript
startOrderPolling() {
    // Altere 10000 para o valor desejado em milissegundos
    this.orderPollingTimer = setInterval(async () => {
        await this.checkNewOrders();
    }, 10000);
}
```

## Arquivos Modificados

- `app/Services/ThermalPrinterService.php` - Classe de comunicação ESC/POS
- `app/Http/Controllers/Api/PrinterController.php` - Controller da API
- `app/Http/Controllers/Api/PublicController.php` - Auto-impressão no createOrder
- `routes/api.php` - Rotas da API
- `js/admin.js` - Sistema de notificação e gerenciamento
- `css/admin.css` - Estilos das notificações
- `resources/views/admin/sections/settings.blade.php` - UI de configuração

## Requisitos

- Linux (para acesso direto ao dispositivo USB)
- PHP 8.0+
- Laravel
- Permissões de escrita em `/dev/usb/lp*` ou `/dev/lp*`

## Notas Técnicas

- Usa comandos ESC/POS padrão para impressoras térmicas
- Suporta larguras de 58mm e 80mm
- Cache de configurações por 30 dias
- Não falha o pedido se a impressão falhar
- Polling de 10 segundos para novos pedidos
- Cada desktop tem configuração independente
