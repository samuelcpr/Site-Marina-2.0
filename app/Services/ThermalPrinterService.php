<?php

namespace App\Services;

use Illuminate\Support\Facades\Log;

class ThermalPrinterService
{
    private string $devicePath;
    private ?resource $printerHandle = null;
    private int $paperWidth = 58; // 58mm

    public function __construct(string $devicePath = '/dev/usb/lp0')
    {
        $this->devicePath = $devicePath;
    }

    /**
     * Define o caminho do dispositivo da impressora
     */
    public function setDevicePath(string $devicePath): self
    {
        $this->devicePath = $devicePath;
        return $this;
    }

    /**
     * Define a largura do papel em mm (58 ou 80)
     */
    public function setPaperWidth(int $width): self
    {
        $this->paperWidth = $width;
        return $this;
    }

    /**
     * Abre conexão com a impressora
     */
    public function open(): bool
    {
        if (!file_exists($this->devicePath)) {
            Log::error("Impressora não encontrada: {$this->devicePath}");
            return false;
        }

        if (!is_writable($this->devicePath)) {
            Log::error("Sem permissão para escrever na impressora: {$this->devicePath}");
            return false;
        }

        $this->printerHandle = fopen($this->devicePath, 'wb');
        
        if ($this->printerHandle === false) {
            Log::error("Falha ao abrir impressora: {$this->devicePath}");
            return false;
        }

        return true;
    }

    /**
     * Fecha conexão com a impressora
     */
    public function close(): void
    {
        if ($this->printerHandle !== null) {
            fclose($this->printerHandle);
            $this->printerHandle = null;
        }
    }

    /**
     * Envia comando para a impressora
     */
    private function send(string $command): bool
    {
        if ($this->printerHandle === null) {
            Log::error("Impressora não está aberta");
            return false;
        }

        $result = fwrite($this->printerHandle, $command);
        
        if ($result === false) {
            Log::error("Falha ao escrever na impressora");
            return false;
        }

        return true;
    }

    /**
     * Comandos ESC/POS básicos
     */
    private function initialize(): string
    {
        return "\x1B\x40"; // ESC @ - Inicializa impressora
    }

    private function alignLeft(): string
    {
        return "\x1B\x61\x00"; // ESC a 0 - Alinhamento esquerdo
    }

    private function alignCenter(): string
    {
        return "\x1B\x61\x01"; // ESC a 1 - Alinhamento centro
    }

    private function alignRight(): string
    {
        return "\x1B\x61\x02"; // ESC a 2 - Alinhamento direito
    }

    private function boldOn(): string
    {
        return "\x1B\x45\x01"; // ESC E 1 - Negrito on
    }

    private function boldOff(): string
    {
        return "\x1B\x45\x00"; // ESC E 0 - Negrito off
    }

    private function doubleHeightOn(): string
    {
        return "\x1D\x21\x11"; // GS ! 17 - Altura dupla
    }

    private function doubleHeightOff(): string
    {
        return "\x1D\x21\x00"; // GS ! 0 - Normal
    }

    private function feed(int $lines = 1): string
    {
        return str_repeat("\x0A", $lines); // LF - Line feed
    }

    private function cut(): string
    {
        return "\x1D\x56\x00"; // GS V 0 - Corte total
    }

    private function partialCut(): string
    {
        return "\x1D\x56\x01"; // GS V 1 - Corte parcial
    }

    /**
     * Formata texto para largura do papel
     */
    private function formatLine(string $text, int $maxChars = 32): string
    {
        $maxChars = $this->paperWidth === 80 ? 48 : 32;
        return mb_strimwidth($text, 0, $maxChars, '');
    }

    /**
     * Imprime texto com alinhamento
     */
    public function printText(string $text, string $align = 'left'): bool
    {
        $alignment = match($align) {
            'center' => $this->alignCenter(),
            'right' => $this->alignRight(),
            default => $this->alignLeft()
        };

        return $this->send($alignment . $text . "\n");
    }

    /**
     * Imprime linha separadora
     */
    public function printSeparator(): bool
    {
        $separator = str_repeat('-', $this->paperWidth === 80 ? 48 : 32);
        return $this->send($separator . "\n");
    }

    /**
     * Imprime cupom de pedido completo
     */
    public function printOrderReceipt(array $orderData): bool
    {
        if (!$this->open()) {
            return false;
        }

        try {
            // Inicializa impressora
            $this->send($this->initialize());

            // Cabeçalho
            $this->send($this->alignCenter());
            $this->send($this->doubleHeightOn());
            $this->send($this->boldOn());
            $this->send($this->formatLine($orderData['store_name'] ?? 'SISTEMA') . "\n");
            $this->send($this->boldOff());
            $this->send($this->doubleHeightOff());
            $this->send($this->feed(1));

            // Código do pedido
            $this->send($this->alignCenter());
            $this->send($this->boldOn());
            $this->send("PEDIDO #" . ($orderData['order_code'] ?? $orderData['id']) . "\n");
            $this->send($this->boldOff());
            $this->send($this->feed(1));

            // Data e hora
            $this->send($this->alignLeft());
            $this->send("Data: " . date('d/m/Y H:i') . "\n");
            $this->send($this->feed(1));

            // Dados do cliente
            if (!empty($orderData['customer'])) {
                $this->send($this->boldOn() . "CLIENTE:\n" . $this->boldOff());
                $this->send($this->formatLine($orderData['customer']['name'] ?? '') . "\n");
                if (!empty($orderData['customer']['phone'])) {
                    $this->send($this->formatLine($orderData['customer']['phone']) . "\n");
                }
                $this->send($this->feed(1));
            }

            // Endereço (se entrega)
            if (!empty($orderData['address']) && $orderData['delivery_type'] !== 'pickup') {
                $this->send($this->boldOn() . "ENDEREÇO:\n" . $this->boldOff());
                $this->send(wordwrap($orderData['address'], 32, "\n", true) . "\n");
                $this->send($this->feed(1));
            }

            // Método de pagamento
            $this->send($this->boldOn() . "PAGAMENTO:\n" . $this->boldOff());
            $this->send($this->formatLine($orderData['payment_method'] ?? '') . "\n");
            $this->send($this->formatLine("Status: " . ($orderData['payment_status'] ?? '')) . "\n");
            $this->send($this->feed(1));

            // Separador
            $this->printSeparator();

            // Itens
            $this->send($this->boldOn() . "ITENS:\n" . $this->boldOff());
            
            if (!empty($orderData['items'])) {
                foreach ($orderData['items'] as $item) {
                    $qty = $item['quantity'] ?? 1;
                    $name = $item['name'] ?? '';
                    $price = $item['price'] ?? 0;
                    $total = $qty * $price;

                    // Nome do produto
                    $this->send($qty . "x " . $this->formatLine($name) . "\n");
                    
                    // Preço unitário e total
                    $priceFormatted = number_format($price, 2, ',', '.');
                    $totalFormatted = number_format($total, 2, ',', '.');
                    $this->send("   R$ " . $priceFormatted . " = R$ " . $totalFormatted . "\n");
                }
            }

            $this->send($this->feed(1));

            // Separador
            $this->printSeparator();

            // Totais
            $this->send($this->alignRight());
            $this->send($this->boldOn());
            
            $subtotal = $orderData['total'] ?? 0;
            $deliveryFee = $orderData['delivery_fee'] ?? 0;
            $total = $subtotal + $deliveryFee;

            $this->send("Subtotal: R$ " . number_format($subtotal, 2, ',', '.') . "\n");
            if ($deliveryFee > 0) {
                $this->send("Frete:    R$ " . number_format($deliveryFee, 2, ',', '.') . "\n");
            }
            $this->send($this->doubleHeightOn());
            $this->send("TOTAL:    R$ " . number_format($total, 2, ',', '.') . "\n");
            $this->send($this->doubleHeightOff());
            $this->send($this->boldOff());
            $this->send($this->feed(2));

            // Status atual
            $this->send($this->alignCenter());
            $this->send($this->boldOn());
            $this->send("STATUS: " . strtoupper($orderData['status'] ?? '') . "\n");
            $this->send($this->boldOff());
            $this->send($this->feed(2));

            // Rodapé
            $this->send($this->alignCenter());
            $this->send("Obrigado pela preferência!\n");
            $this->send($this->feed(3));

            // Corte
            $this->send($this->cut());

            return true;

        } catch (\Exception $e) {
            Log::error("Erro ao imprimir cupom: " . $e->getMessage());
            return false;

        } finally {
            $this->close();
        }
    }

    /**
     * Testa conexão com impressora
     */
    public function testConnection(): bool
    {
        if (!$this->open()) {
            return false;
        }

        try {
            $this->send($this->initialize());
            $this->send($this->alignCenter());
            $this->send($this->boldOn());
            $this->send("TESTE DE IMPRESSORA\n");
            $this->send($this->boldOff());
            $this->send($this->feed(3));
            $this->send($this->cut());
            return true;

        } catch (\Exception $e) {
            Log::error("Erro no teste de impressora: " . $e->getMessage());
            return false;

        } finally {
            $this->close();
        }
    }

    /**
     * Lista dispositivos USB disponíveis (Linux)
     */
    public static function listUsbPrinters(): array
    {
        $printers = [];
        
        // Busca dispositivos USB comuns
        $possiblePaths = [
            '/dev/usb/lp0',
            '/dev/usb/lp1',
            '/dev/usb/lp2',
            '/dev/lp0',
            '/dev/lp1',
            '/dev/lp2',
        ];

        foreach ($possiblePaths as $path) {
            if (file_exists($path)) {
                $printers[] = [
                    'path' => $path,
                    'writable' => is_writable($path),
                ];
            }
        }

        return $printers;
    }
}
