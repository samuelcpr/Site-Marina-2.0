<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PaymentsController extends Controller
{
    public function summary(Request $request)
    {
        $from = trim((string)$request->query('from', ''));
        $to = trim((string)$request->query('to', ''));

        if ($from === '') {
            $from = now()->startOfMonth()->toDateString();
        }
        if ($to === '') {
            $to = now()->toDateString();
        }

        $base = DB::table('orders')
            ->where('created_at', '>=', $from . ' 00:00:00')
            ->where('created_at', '<=', $to . ' 23:59:59');

        $kpisQuery = clone $base;
        $kpis = (array)$kpisQuery
            ->selectRaw('COUNT(*) as total_orders')
            ->selectRaw('COALESCE(SUM(total), 0) as total_amount')
            ->selectRaw("SUM(CASE WHEN payment_status = 'paid' THEN 1 ELSE 0 END) as paid_orders")
            ->selectRaw("SUM(CASE WHEN payment_status <> 'paid' OR payment_status IS NULL THEN 1 ELSE 0 END) as pending_orders")
            ->first();

        $methodsQuery = clone $base;
        $methods = $methodsQuery
            ->selectRaw("COALESCE(NULLIF(TRIM(payment_method), ''), 'nao_informado') as payment_method")
            ->selectRaw('COUNT(*) as total')
            ->selectRaw('COALESCE(SUM(total), 0) as amount')
            ->groupBy('payment_method')
            ->orderByDesc('total')
            ->get();

        $settingsRows = DB::table('settings')
            ->whereIn('setting_key', [
                'payment_pix_active',
                'payment_card_active',
                'payment_cash_active',
                'payment_mp_active',
                'payment_pix_key',
            ])
            ->get();

        $settings = [];
        foreach ($settingsRows as $row) {
            $settings[$row->setting_key] = $row->setting_value;
        }

        return response()->json([
            'success' => true,
            'data' => [
                'from' => $from,
                'to' => $to,
                'kpis' => [
                    'total_orders' => (int)($kpis['total_orders'] ?? 0),
                    'total_amount' => (float)($kpis['total_amount'] ?? 0),
                    'paid_orders' => (int)($kpis['paid_orders'] ?? 0),
                    'pending_orders' => (int)($kpis['pending_orders'] ?? 0),
                ],
                'methods' => $methods,
                'settings' => [
                    'pix_active' => (int)($settings['payment_pix_active'] ?? 1),
                    'card_active' => (int)($settings['payment_card_active'] ?? 1),
                    'cash_active' => (int)($settings['payment_cash_active'] ?? 1),
                    'mp_active' => (int)($settings['payment_mp_active'] ?? 1),
                    'pix_key' => (string)($settings['payment_pix_key'] ?? ''),
                ],
            ],
        ]);
    }

    public function saveSettings(Request $request)
    {
        $map = [
            'payment_pix_active' => (string)(int)$request->input('pix_active', 1),
            'payment_card_active' => (string)(int)$request->input('card_active', 1),
            'payment_cash_active' => (string)(int)$request->input('cash_active', 1),
            'payment_mp_active' => (string)(int)$request->input('mp_active', 1),
            'payment_pix_key' => trim((string)$request->input('pix_key', '')),
        ];

        foreach ($map as $key => $value) {
            DB::table('settings')->updateOrInsert(
                ['setting_key' => $key],
                ['setting_value' => $value]
            );
        }

        return response()->json(['success' => true]);
    }

    public function generateBackup(Request $request)
    {
        $request->validate([
            'db_host' => 'required|string',
            'db_port' => 'required|string',
            'db_name' => 'required|string',
            'db_user' => 'required|string',
            'db_password' => 'nullable|string',
            'site_url' => 'required|url',
        ]);

        $data = $request->all();

        try {
            // Fazer build do projeto antes de criar o backup
            // $this->buildProjectForProduction();

            // Criar arquivo ZIP diretamente
            $zipPath = storage_path('app/public/backups/backup_' . date('Y-m-d_H-i-s') . '.zip');
            $zip = new \ZipArchive();

            if ($zip->open($zipPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
                throw new \Exception('Não foi possível criar o arquivo ZIP');
            }

            $basePath = base_path();

            // Adicionar arquivos essenciais ao ZIP
            $essentialFiles = [
                'artisan',
                'composer.json',
                'composer.lock',
                'README.md',
            ];

            foreach ($essentialFiles as $file) {
                $filePath = $basePath . '/' . $file;
                if (file_exists($filePath)) {
                    $zip->addFile($filePath, $file);
                }
            }

            // Adicionar diretórios essenciais
            $essentialDirs = [
                'app',
                'config',
                'public',
                'routes',
                'bootstrap/cache',
            ];

            foreach ($essentialDirs as $dir) {
                $this->addDirToZip($zip, $basePath . '/' . $dir, $dir);
            }

            // Criar .env para produção
            $envContent = $this->generateEnvContent($data);
            $zip->addFromString('.env', $envContent);

            $zip->close();

            // Retornar URL para download
            $zipFilename = basename($zipPath);
            $downloadUrl = url('storage/backups/' . $zipFilename);

            return response()->json([
                'success' => true,
                'download_url' => $downloadUrl,
                'filename' => $zipFilename,
                'message' => 'Backup gerado com sucesso!'
            ]);
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()]);
        }
    }

    private function addDirToZip($zip, $dir, $zipDir)
    {
        if (!is_dir($dir)) return;

        $dirHandle = opendir($dir);
        while (($file = readdir($dirHandle)) !== false) {
            if ($file === '.' || $file === '..') continue;

            $filePath = $dir . '/' . $file;
            $zipFilePath = $zipDir . '/' . $file;

            if (is_dir($filePath)) {
                // Pular diretórios grandes ou desnecessários
                if (in_array($file, ['vendor', 'node_modules', 'storage', 'tests', '.git'])) {
                    continue;
                }
                $zip->addEmptyDir($zipFilePath);
                $this->addDirToZip($zip, $filePath, $zipFilePath);
            } else {
                $zip->addFile($filePath, $zipFilePath);
            }
        }
        closedir($dirHandle);
    }

    private function copyProjectFiles($projectDir)
    {
        $basePath = base_path();

        // Para teste, vamos copiar apenas arquivos essenciais
        $essentialFiles = [
            'artisan',
            'composer.json',
            'composer.lock',
            'README.md',
        ];

        $essentialDirs = [
            'app',
            'config',
            'public',
            'routes',
        ];

        // Copiar arquivos essenciais
        foreach ($essentialFiles as $file) {
            $source = $basePath . '/' . $file;
            $dest = $projectDir . '/' . $file;
            if (file_exists($source)) {
                copy($source, $dest);
            }
        }

        // Copiar diretórios essenciais usando cp
        foreach ($essentialDirs as $dir) {
            $source = $basePath . '/' . $dir;
            $dest = $projectDir . '/' . $dir;
            if (is_dir($source)) {
                $command = "cp -r " . escapeshellarg($source) . " " . escapeshellarg(dirname($dest)) . " 2>/dev/null || true";
                exec($command);
            }
        }

        \Log::info('Essential files copied');
    }

    private function copyDirectory($source, $dest, $excludePaths)
    {
        // Usar cp -r para copiar diretórios
        $excludeArgs = '';
        foreach ($excludePaths as $exclude) {
            $excludeArgs .= " --exclude='" . $exclude . "'";
        }

        $command = "cp -r " . escapeshellarg($source) . " " . escapeshellarg($dest) . " 2>/dev/null || true";
        exec($command, $output, $returnCode);

        // Se o cp falhar, tentar mkdir e copy manual
        if (!is_dir($dest)) {
            exec("mkdir -p " . escapeshellarg($dest), $output, $returnCode);
            if ($returnCode === 0) {
                $this->manualCopyDirectory($source, $dest, $excludePaths);
            }
        }
    }

    private function manualCopyDirectory($source, $dest, $excludePaths)
    {
        $dir = opendir($source);
        while (($file = readdir($dir)) !== false) {
            if ($file === '.' || $file === '..') continue;

            $sourcePath = $source . '/' . $file;
            $destPath = $dest . '/' . $file;

            // Verificar se deve excluir
            $shouldExclude = false;
            foreach ($excludePaths as $exclude) {
                if (strpos($sourcePath, '/' . $exclude) !== false) {
                    $shouldExclude = true;
                    break;
                }
            }

            if ($shouldExclude) continue;

            if (is_dir($sourcePath)) {
                if (!is_dir($destPath)) {
                    mkdir($destPath, 0755, true);
                }
                $this->manualCopyDirectory($sourcePath, $destPath, $excludePaths);
            } else {
                copy($sourcePath, $destPath);
            }
        }
        closedir($dir);
    }

    private function configureForProduction($projectDir, $data)
    {
        // Criar .env para produção
        $envContent = $this->generateEnvContent($data);
        file_put_contents($projectDir . '/.env', $envContent);

        // Modificar config/database.php se necessário
        // Por enquanto, manter como está, pois o .env será usado
    }

    private function buildProjectForProduction()
    {
        $basePath = base_path();

        // Instalar dependências do Node.js
        $npmInstall = 'npm install 2>&1';
        exec($npmInstall, $output, $returnCode);
        if ($returnCode !== 0) {
            \Log::warning('npm install failed', ['output' => $output]);
        }

        // Fazer build do frontend
        $npmBuild = 'npm run build 2>&1';
        exec($npmBuild, $output, $returnCode);
        if ($returnCode !== 0) {
            \Log::warning('npm run build failed', ['output' => $output]);
        }

        // Otimizar Laravel para produção (usando .env atual)
        $commands = [
            'php artisan config:cache',
            'php artisan route:cache',
            'php artisan view:cache',
        ];

        foreach ($commands as $command) {
            exec($command . ' 2>&1', $output, $returnCode);
            if ($returnCode !== 0) {
                \Log::warning($command . ' failed', ['output' => $output]);
            }
        }

        \Log::info('Project built for production');
    }

    private function generateEnvContent($data)
    {
        return <<<ENV
APP_NAME="Sistema Gourmet"
APP_ENV=production
APP_KEY=base64:YOUR_APP_KEY_HERE
APP_DEBUG=false
APP_URL={$data['site_url']}

LOG_CHANNEL=stack
LOG_DEPRECATIONS_CHANNEL=null
LOG_LEVEL=error

DB_CONNECTION=mysql
DB_HOST={$data['db_host']}
DB_PORT={$data['db_port']}
DB_DATABASE={$data['db_name']}
DB_USERNAME={$data['db_user']}
DB_PASSWORD={$data['db_password']}

BROADCAST_DRIVER=log
CACHE_DRIVER=file
FILESYSTEM_DISK=local
QUEUE_CONNECTION=sync
SESSION_DRIVER=file
SESSION_LIFETIME=120

MEMCACHED_HOST=127.0.0.1

REDIS_HOST=127.0.0.1
REDIS_PASSWORD=null
REDIS_PORT=6379

MAIL_MAILER=smtp
MAIL_HOST=mailhog
MAIL_PORT=1025
MAIL_USERNAME=null
MAIL_PASSWORD=null
MAIL_ENCRYPTION=null
MAIL_FROM_ADDRESS="hello@example.com"
MAIL_FROM_NAME="\${APP_NAME}"

AWS_ACCESS_KEY_ID=
AWS_SECRET_ACCESS_KEY=
AWS_DEFAULT_REGION=us-east-1
AWS_BUCKET=
AWS_USE_PATH_STYLE_ENDPOINT=false

PUSHER_APP_ID=
PUSHER_APP_KEY=
PUSHER_APP_SECRET=
PUSHER_HOST=
PUSHER_PORT=443
PUSHER_SCHEME=https
PUSHER_APP_CLUSTER=mt1

VITE_PUSHER_APP_KEY="\${PUSHER_APP_KEY}"
VITE_PUSHER_HOST="\${PUSHER_HOST}"
VITE_PUSHER_PORT="\${PUSHER_PORT}"
VITE_PUSHER_SCHEME="\${PUSHER_SCHEME}"
VITE_PUSHER_APP_CLUSTER="\${PUSHER_APP_CLUSTER}"
ENV;
    }

    private function createZip($tempDir, $projectDir)
    {
        $zipPath = storage_path('app/public/backups/backup_' . date('Y-m-d_H-i-s') . '.zip');

        $zip = new \ZipArchive();
        if ($zip->open($zipPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            throw new \Exception('Não foi possível criar o arquivo ZIP');
        }

        $this->addDirectoryToZip($zip, $projectDir, '');
        $zip->close();

        return $zipPath;
    }

    private function addDirectoryToZip($zip, $dir, $zipDir)
    {
        $dirHandle = opendir($dir);
        while (($file = readdir($dirHandle)) !== false) {
            if ($file === '.' || $file === '..') continue;

            $filePath = $dir . '/' . $file;
            $zipFilePath = $zipDir . $file;

            if (is_dir($filePath)) {
                $zip->addEmptyDir($zipFilePath . '/');
                $this->addDirectoryToZip($zip, $filePath, $zipFilePath . '/');
            } else {
                $zip->addFile($filePath, $zipFilePath);
            }
        }
        closedir($dirHandle);
    }

    private function deleteDirectory($dir)
    {
        if (!is_dir($dir)) return;

        $files = array_diff(scandir($dir), ['.', '..']);
        foreach ($files as $file) {
            $path = $dir . '/' . $file;
            if (is_dir($path)) {
                $this->deleteDirectory($path);
            } else {
                unlink($path);
            }
        }
        rmdir($dir);
    }

    public function mercadopagoPreference(Request $request)
    {
        return response()->json([
            'success' => true,
            'message' => 'Integracao Mercado Pago pronta para configurar SDK.',
            'payload' => $request->all(),
        ]);
    }
}
