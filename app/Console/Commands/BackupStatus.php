<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class BackupStatus extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'backup:status {--details : Show detailed information}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Check backup status and information';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $this->info('📊 Status dos Backups');
        $this->line('========================');

        // Verificar configuração
        $autoBackup = config('backup.database.auto_backup');
        $this->info("Backups automáticos: " . ($autoBackup ? '✅ Habilitado' : '❌ Desabilitado'));

        $retentionDays = config('backup.database.retention_days');
        $this->info("Retenção: {$retentionDays} dias");

        $backupPath = config('backup.database.path');
        $this->info("Diretório: storage/app/public/{$backupPath}");

        $this->line('');

        // Verificar diretório
        $backupDir = storage_path('app/public/' . $backupPath);
        if (!is_dir($backupDir)) {
            $this->error("❌ Diretório de backups não existe: {$backupDir}");
            return 1;
        }

        // Listar arquivos de backup
        $files = glob($backupDir . '/backup_auto_*.sql');
        $totalFiles = count($files);
        $totalSize = 0;

        $this->info("📁 Arquivos encontrados: {$totalFiles}");

        if ($totalFiles > 0) {
            // Calcular tamanho total
            foreach ($files as $file) {
                $totalSize += filesize($file);
            }

            $this->info("💾 Espaço total usado: " . $this->formatBytes($totalSize));

            // Backup mais recente
            $latestFile = '';
            $latestTime = 0;

            foreach ($files as $file) {
                $fileTime = filemtime($file);
                if ($fileTime > $latestTime) {
                    $latestTime = $fileTime;
                    $latestFile = $file;
                }
            }

            $this->info("🕒 Último backup: " . date('d/m/Y H:i:s', $latestTime));
            $this->info("📄 Arquivo: " . basename($latestFile));

            // Verificar backups antigos
            $oldFiles = 0;
            $retentionTime = strtotime("-{$retentionDays} days");

            foreach ($files as $file) {
                if (filemtime($file) < $retentionTime) {
                    $oldFiles++;
                }
            }

            if ($oldFiles > 0) {
                $this->warn("⚠️  {$oldFiles} backup(s) antigo(s) para limpeza");
            } else {
                $this->info("✅ Nenhum backup antigo para limpeza");
            }
        }

        $this->line('');

        // Verificar registros no banco
        try {
            $backupRecords = DB::table('backups')->count();
            $this->info("🗄️  Registros no banco: {$backupRecords}");

            if ($this->option('details') && $backupRecords > 0) {
                $this->line('');
                $this->info('📋 Últimos 5 backups registrados:');

                $recentBackups = DB::table('backups')
                    ->orderBy('created_at', 'desc')
                    ->limit(5)
                    ->get();

                foreach ($recentBackups as $backup) {
                    $this->line("  - {$backup->filename} ({$this->formatBytes($backup->size)}) - {$backup->created_at}");
                }
            }
        } catch (\Exception $e) {
            $this->warn('⚠️  Não foi possível verificar registros no banco: ' . $e->getMessage());
        }

        $this->line('');
        $this->info('✅ Verificação concluída');

        return 0;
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