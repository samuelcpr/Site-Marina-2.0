<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Http\Controllers\Api\PaymentsController;
use Illuminate\Http\Request;

class GenerateBackupCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'backup:generate
                            {--db_host=localhost : Database host}
                            {--db_port=3306 : Database port}
                            {--db_name= : Database name (required)}
                            {--db_user=root : Database user}
                            {--db_password= : Database password}
                            {--site_url= : Site URL (required)}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Generate a production-ready backup for HostGator deployment';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $this->info('Starting backup generation...');

        // Get parameters
        $dbHost = $this->option('db_host');
        $dbPort = $this->option('db_port');
        $dbName = $this->option('db_name');
        $dbUser = $this->option('db_user');
        $dbPassword = $this->option('db_password');
        $siteUrl = $this->option('site_url');

        // Validate required parameters
        if (!$dbName) {
            $this->error('Database name is required. Use --db_name=your_database_name');
            return 1;
        }

        if (!$siteUrl) {
            $this->error('Site URL is required. Use --site_url=https://yourdomain.com');
            return 1;
        }

        $this->info("Configuration:");
        $this->line("  Database Host: {$dbHost}");
        $this->line("  Database Port: {$dbPort}");
        $this->line("  Database Name: {$dbName}");
        $this->line("  Database User: {$dbUser}");
        $this->line("  Site URL: {$siteUrl}");

        try {
            // Create request with parameters
            $request = new Request();
            $request->merge([
                'db_host' => $dbHost,
                'db_port' => $dbPort,
                'db_name' => $dbName,
                'db_user' => $dbUser,
                'db_password' => $dbPassword,
                'site_url' => $siteUrl,
            ]);

            // Execute backup
            $controller = new PaymentsController();
            $response = $controller->generateBackup($request);

            $data = $response->getData();

            if ($data->success) {
                $this->info('✅ Backup generated successfully!');
                $this->line("📁 File: {$data->filename}");
                $this->line("🔗 Download URL: {$data->download_url}");
                $this->line("💡 Message: {$data->message}");

                // Show file size
                $backupPath = storage_path('app/public/backups/' . $data->filename);
                if (file_exists($backupPath)) {
                    $size = filesize($backupPath);
                    $this->line("📊 Size: " . $this->formatBytes($size));
                }

                return 0;
            } else {
                $this->error('❌ Backup generation failed: ' . ($data->message ?? 'Unknown error'));
                return 1;
            }
        } catch (\Exception $e) {
            $this->error('❌ Error: ' . $e->getMessage());
            return 1;
        }
    }

    /**
     * Format bytes into human readable format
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
