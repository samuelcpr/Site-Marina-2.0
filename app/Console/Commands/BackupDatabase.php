<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class BackupDatabase extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'backup:database {--cleanup : Remove backups older than 7 days}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Generate automatic database backup';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $this->info('🚀 Iniciando backup automático do banco de dados...');

        try {
            // Verificar se backups automáticos estão habilitados
            if (!config('backup.database.auto_backup')) {
                $this->warn('⚠️  Backups automáticos estão desabilitados na configuração');
                return 0;
            }

            // Configurações do banco
            $host = env('DB_HOST', 'localhost');
            $user = env('DB_USERNAME');
            $pass = env('DB_PASSWORD');
            $name = env('DB_DATABASE');
            $port = env('DB_PORT', '3306');

            // Nome do arquivo de backup
            $timestamp = date('Y-m-d_H-i-s');
            $filename = "backup_auto_{$timestamp}.sql";
            $backupPath = config('backup.database.path', 'backups');
            $path = storage_path('app/public/' . $backupPath . '/' . $filename);

            // Criar diretório se não existir
            $backupDir = dirname($path);
            if (!is_dir($backupDir)) {
                mkdir($backupDir, 0755, true);
            }

            $this->info("📁 Gerando backup: {$filename}");

            // Construir comando mysqldump baseado na configuração
            $command = sprintf(
                'mysqldump -h%s -u%s -p%s -P%s',
                escapeshellarg($host),
                escapeshellarg($user),
                escapeshellarg($pass),
                escapeshellarg($port)
            );

            // Adicionar opções baseadas na configuração
            $types = config('backup.database.types', []);

            if ($types['structure'] ?? true) {
                $command .= ' --no-data'; // Incluir estrutura
            }

            if ($types['data'] ?? true) {
                $command .= ' --no-create-info'; // Incluir dados
            }

            if ($types['routines'] ?? true) {
                $command .= ' --routines'; // Incluir procedures e functions
            }

            if ($types['triggers'] ?? true) {
                $command .= ' --triggers'; // Incluir triggers
            }

            $command .= ' --single-transaction ' . escapeshellarg($name) . ' > ' . escapeshellarg($path);

            exec($command, $output, $returnCode);

            if ($returnCode !== 0) {
                throw new \Exception('Erro ao executar mysqldump: ' . implode(' ', $output));
            }

            // Verificar se o arquivo foi criado
            if (!file_exists($path)) {
                throw new \Exception('Arquivo de backup não foi criado');
            }

            $fileSize = filesize($path);
            $this->info("✅ Backup gerado com sucesso: {$filename} (" . $this->formatBytes($fileSize) . ")");

            // Registrar no banco (opcional - criar tabela backups se necessário)
            try {
                DB::table('backups')->insert([
                    'filename' => $filename,
                    'path' => $backupPath . '/' . $filename,
                    'size' => $fileSize,
                    'type' => 'auto',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            } catch (\Exception $e) {
                $this->warn('⚠️  Não foi possível registrar no banco: ' . $e->getMessage());
            }

            // Limpeza de backups antigos se solicitado
            if ($this->option('cleanup')) {
                $this->cleanupOldBackups();
            }

            $this->info('🎉 Backup automático concluído!');

        } catch (\Exception $e) {
            $this->error('❌ Erro ao gerar backup: ' . $e->getMessage());
            return 1;
        }

        return 0;
    }

    /**
     * Remove backups antigos baseado na configuração de retenção
     */
    private function cleanupOldBackups()
    {
        $this->info('🧹 Limpando backups antigos...');

        $backupPath = config('backup.database.path', 'backups');
        $backupDir = storage_path('app/public/' . $backupPath);
        $retentionDays = config('backup.database.retention_days', 7);

        if (!is_dir($backupDir)) {
            $this->warn('⚠️  Diretório de backups não existe');
            return;
        }

        $files = glob($backupDir . '/backup_auto_*.sql');

        $deletedCount = 0;
        $deletedSize = 0;
        $retentionTime = strtotime("-{$retentionDays} days");

        foreach ($files as $file) {
            $fileTime = filemtime($file);

            if ($fileTime < $retentionTime) {
                $fileSize = filesize($file);
                if (unlink($file)) {
                    $deletedCount++;
                    $deletedSize += $fileSize;

                    // Remover do banco também
                    try {
                        $filename = basename($file);
                        DB::table('backups')->where('filename', $filename)->delete();
                    } catch (\Exception $e) {
                        // Ignorar erro
                    }
                }
            }
        }

        if ($deletedCount > 0) {
            $this->info("🗑️  Removidos {$deletedCount} backups antigos (" . $this->formatBytes($deletedSize) . ")");
        } else {
            $this->info('✨ Nenhum backup antigo para remover');
        }
    }

    /**
     * Formatar bytes em formato legível
     */
    private function formatBytes($bytes)
    {
        $units = ['B', 'KB', 'MB', 'GB'];
        $i = 0;

        while ($bytes >= 1024 && $i < count($units) - 1) {
            $bytes /= 1024;
            $i++;
        }

        return round($bytes, 2) . ' ' . $units[$i];
    }
}
