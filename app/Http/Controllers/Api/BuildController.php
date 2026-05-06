<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Build;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Database\Connection;
use ZipArchive;

class BuildController extends Controller
{
    private const MAX_ARTIFACT_SIZE_BYTES = 524288000;

    public function deploy(Request $request)
    {
        @set_time_limit(0);
        @ini_set('max_execution_time', '0');
        @ini_set('memory_limit', '1024M');

        try {
            $request->merge([
                'db_host' => $this->normalizeBuildDbHost(
                    $request->input('db_host'),
                    $request->input('app_env')
                ),
                'app_url' => $this->normalizeAppUrl(
                    $request->input('app_url'),
                    $request->input('app_env')
                ),
            ]);

            $data = $request->validate([
                'db_host' => 'required|string',
                'db_name' => 'required|string',
                'db_user' => 'required|string',
                'db_pass' => 'nullable|string',
                'db_port' => 'required|string',
                'app_env' => 'required|string',
                'app_url' => 'required|url',
                'project_name' => 'required|string',
                'include_database' => 'nullable|boolean',
            ]);

            $data['include_database'] = $request->boolean('include_database', true);

            $buildId = 'build_' . date('Ymd_His') . '_' . Str::random(4);

            // Criar registro do build
            $build = Build::create([
                'build_id' => $buildId,
                'project_name' => $data['project_name'],
                'app_env' => $data['app_env'],
                'app_url' => $data['app_url'],
                'db_host' => $data['db_host'],
                'db_name' => $data['db_name'],
                'db_user' => $data['db_user'],
                'db_port' => $data['db_port'],
            ]);

            try {
                $sqlFile = null;
                if ($data['include_database']) {
                    $sqlFile = $this->generateSqlBackup($data);
                    $build->update([
                        'sql_file' => $sqlFile,
                        'sql_generated' => true,
                    ]);
                }

                $envFile = $this->generateEnvFile($data);
                $build->update([
                    'env_file' => $envFile,
                    'env_generated' => true,
                ]);

                $installFile = $this->generateInstallFile($data);
                $build->update([
                    'install_file' => $installFile,
                    'install_generated' => true,
                ]);

                // Gerar ZIP do projeto
                $zipFile = $this->generateProjectZip($data, $envFile, $installFile);
                $build->update([
                    'zip_file' => $zipFile,
                    'zip_generated' => true,
                    'generated_at' => now(),
                ]);

                return response()->json([
                    'success' => true,
                    'build_id' => $buildId,
                    'zip' => url('/storage/' . $zipFile),
                    'sql' => $sqlFile ? url('/storage/' . $sqlFile) : null,
                    'env' => url('/storage/' . $envFile),
                    'install' => url('/storage/' . $installFile),
                    'include_database' => $data['include_database'],
                    'required_files' => $this->deploymentRequiredFiles(),
                ]);
            } catch (\Exception $e) {
                $build->update([
                    'error_message' => $e->getMessage()
                ]);

                return response()->json([
                    'success' => false,
                    'message' => 'Erro ao gerar build: ' . $e->getMessage(),
                    'build_id' => $buildId,
                ], 500);
            }
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Erro crítico: ' . $e->getMessage()
            ], 500);
        }
    }

    public function index()
    {
        $builds = Build::orderBy('created_at', 'desc')->paginate(20);
        return response()->json([
            'success' => true,
            'builds' => $builds
        ]);
    }

    public function show($id)
    {
        $build = Build::where('build_id', $id)->firstOrFail();
        return response()->json([
            'success' => true,
            'build' => $build
        ]);
    }

    public function destroy($id)
    {
        $build = Build::where('build_id', $id)->firstOrFail();

        $this->deleteBuildFiles($build);

        $build->delete();

        return response()->json([
            'success' => true,
            'message' => 'Build removido com sucesso'
        ]);
    }

    public function bulkDestroy(Request $request)
    {
        $data = $request->validate([
            'build_ids' => 'required|array|min:1',
            'build_ids.*' => 'required|string',
        ]);

        $builds = Build::query()
            ->whereIn('build_id', $data['build_ids'])
            ->get();

        $deletedBuilds = 0;
        $deletedFiles = 0;

        foreach ($builds as $build) {
            /** @var Build $build */
            $deletedFiles += $this->deleteBuildFiles($build);
            $build->delete();
            $deletedBuilds++;
        }

        return response()->json([
            'success' => true,
            'message' => 'Builds removidos com sucesso',
            'deleted_builds' => $deletedBuilds,
            'deleted_files' => $deletedFiles,
        ]);
    }

    public function clearCache()
    {
        // Limpar cache de configuração
        Artisan::call('config:clear');
        Artisan::call('cache:clear');
        Artisan::call('view:clear');

        return response()->json([
            'success' => true,
            'message' => 'Cache limpo com sucesso'
        ]);
    }

    public function cleanupOld()
    {
        $deletedBuilds = 0;
        $deletedFiles = 0;
        $deletedDirectories = 0;

        $legacyBuilds = Build::query()
            ->where(function ($query) {
                $query->where('zip_file', 'like', 'gourmet_system_deploy_%')
                    ->orWhere('zip_file', 'like', 'deploy_%');
            })
            ->get();

        foreach ($legacyBuilds as $build) {
            $deletedFiles += $this->deleteBuildFiles($build);
            Build::query()->where('id', $build->id)->delete();
            $deletedBuilds++;
        }

        foreach (glob(storage_path('app/public/deploy_*.zip')) ?: [] as $filePath) {
            if (is_file($filePath) && @unlink($filePath)) {
                $deletedFiles++;
            }
        }

        foreach (glob(base_path('gourmet_system_deploy_*.zip')) ?: [] as $filePath) {
            if (is_file($filePath) && @unlink($filePath)) {
                $deletedFiles++;
            }
        }

        foreach (glob(storage_path('app/temp_backup_*')) ?: [] as $directoryPath) {
            if (is_dir($directoryPath) && File::deleteDirectory($directoryPath)) {
                $deletedDirectories++;
            }
        }

        foreach (glob(storage_path('app/temp_build_*')) ?: [] as $directoryPath) {
            if (is_dir($directoryPath) && File::deleteDirectory($directoryPath)) {
                $deletedDirectories++;
            }
        }

        return response()->json([
            'success' => true,
            'message' => 'Arquivos antigos removidos com sucesso',
            'deleted_builds' => $deletedBuilds,
            'deleted_files' => $deletedFiles,
            'deleted_directories' => $deletedDirectories,
        ]);
    }

    private function generateSqlBackup($data)
    {
        $host = $data['db_host'] ?? env('DB_HOST', 'localhost');
        $user = $data['db_user'] ?? env('DB_USERNAME', 'root');
        $pass = $data['db_pass'] ?? env('DB_PASSWORD', '');
        $name = $data['db_name'] ?? env('DB_DATABASE', '');
        $port = $data['db_port'] ?? env('DB_PORT', '3306');

        $filename = 'backup_' . date('Ymd_His') . '.sql';
        $relativePath = $this->artifactRelativePath($filename);
        $path = storage_path('app/public/' . $relativePath);
        $errorPath = storage_path('app/backup_sql_error.log');

        $this->ensureArtifactDirectoryExists();

        $command = $this->buildMysqlDumpCommand(
            $host,
            $user,
            $pass,
            $port,
            $name,
            $path,
            $errorPath,
        );

        $output = [];
        $return = 127;
        exec($command, $output, $return);

        if ($return !== 0 || !file_exists($path) || filesize($path) === 0) {
            $errorMessage = file_exists($errorPath)
                ? trim((string) file_get_contents($errorPath))
                : implode(' ', $output);

            // Fallback para exportação SQL via PDO, útil quando mysqldump não está disponível.
            $this->exportDatabaseSqlFallback(
                $data,
                $path,
                $errorMessage,
            );
        }

        $this->assertArtifactSizeWithinLimit($path, 'backup SQL');

        if (file_exists($errorPath)) {
            @unlink($errorPath);
        }

        return $relativePath;
    }

    private function exportDatabaseSqlFallback(array $data, string $outputPath, string $dumpError): void
    {
        $this->withTemporaryMysqlConnection($data, function (Connection $connection) use ($outputPath, $dumpError): void {
            $pdo = $connection->getPdo();
            $database = (string) $connection->getDatabaseName();

            $sql = [];
            $sql[] = '-- Backup gerado por fallback SQL (sem mysqldump)';
            $sql[] = '-- Erro original mysqldump: ' . str_replace(["\n", "\r"], ' ', trim($dumpError));
            $sql[] = '-- Data: ' . date('Y-m-d H:i:s');
            $sql[] = 'SET FOREIGN_KEY_CHECKS=0;';
            $sql[] = 'SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";';
            $sql[] = 'SET AUTOCOMMIT = 0;';
            $sql[] = 'START TRANSACTION;';
            $sql[] = 'USE `' . str_replace('`', '``', $database) . '`;';
            $sql[] = '';

            $tables = $connection->select('SHOW FULL TABLES WHERE Table_type = "BASE TABLE"');
            foreach ($tables as $tableRow) {
                $tableName = (string) array_values((array) $tableRow)[0];
                $quotedTable = '`' . str_replace('`', '``', $tableName) . '`';

                $createTable = $connection->selectOne('SHOW CREATE TABLE ' . $quotedTable);
                $createData = (array) $createTable;
                $createSql = (string) ($createData['Create Table'] ?? array_values($createData)[1] ?? '');

                $sql[] = 'DROP TABLE IF EXISTS ' . $quotedTable . ';';
                $sql[] = $createSql . ';';

                $rows = $connection->table($tableName)->orderByRaw('1')->get();
                foreach ($rows as $row) {
                    $values = [];
                    foreach ((array) $row as $value) {
                        $values[] = $value === null ? 'NULL' : $pdo->quote((string) $value);
                    }
                    $sql[] = 'INSERT INTO ' . $quotedTable . ' VALUES (' . implode(', ', $values) . ');';
                }

                $sql[] = '';
            }

            $views = $connection->select('SHOW FULL TABLES WHERE Table_type = "VIEW"');
            foreach ($views as $viewRow) {
                $viewName = (string) array_values((array) $viewRow)[0];
                $quotedView = '`' . str_replace('`', '``', $viewName) . '`';

                $createView = $connection->selectOne('SHOW CREATE VIEW ' . $quotedView);
                $createData = (array) $createView;
                $createSql = (string) ($createData['Create View'] ?? array_values($createData)[1] ?? '');

                $sql[] = 'DROP VIEW IF EXISTS ' . $quotedView . ';';
                $sql[] = $createSql . ';';
                $sql[] = '';
            }

            $sql[] = 'COMMIT;';
            $sql[] = 'SET FOREIGN_KEY_CHECKS=1;';

            file_put_contents($outputPath, implode("\n", $sql));
        });
    }

    private function withTemporaryMysqlConnection(array $data, callable $callback): void
    {
        $connectionName = 'build_export_' . Str::random(8);

        config([
            'database.connections.' . $connectionName => [
                'driver' => 'mysql',
                'host' => $data['db_host'],
                'port' => $data['db_port'],
                'database' => $data['db_name'],
                'username' => $data['db_user'],
                'password' => $data['db_pass'] ?? '',
                'charset' => 'utf8mb4',
                'collation' => 'utf8mb4_unicode_ci',
                'prefix' => '',
                'strict' => true,
                'engine' => null,
            ],
        ]);

        try {
            DB::purge($connectionName);
            $connection = DB::connection($connectionName);
            $connection->getPdo();
            $callback($connection);
        } finally {
            DB::disconnect($connectionName);
            DB::purge($connectionName);
            config(['database.connections.' . $connectionName => null]);
        }
    }

    private function deploymentRequiredFiles(): array
    {
        return [
            'index.php',
            '.htaccess',
            '.env',
            'install.php',
            'artisan',
            'bootstrap/',
            'vendor/',
            'app/',
            'config/',
            'database/migrations/',
            'routes/',
            'resources/views/',
            'public/build/',
            'public/css/',
            'public/js/',
            'storage/uploads/',
        ];
    }

    private function generateProjectZip($data, string $envFile, string $installFile)
    {
        $filename = 'deploy_' . date('Ymd_His') . '.zip';
        $zipRelativePath = $this->artifactRelativePath($filename);
        $path = storage_path('app/public/' . $zipRelativePath);

        $this->ensureArtifactDirectoryExists();

        $zip = new ZipArchive();
        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new \Exception('Erro ao criar ZIP do projeto');
        }

        $basePath = base_path();
        $excludedPaths = [
            'node_modules',
            '.git',
            'docker',
            'cypress',
            'playwright',
            'phpsimple',
            'tests',
            'lib',
            'public/storage',
            'storage/app/backups',
            'storage/app/private',
            'storage/logs',
            'storage/framework/cache',
            'storage/framework/views',
            'storage/framework/sessions',
            'storage/app/public',
            '.vscode',
            'resources/css',
            'resources/js',
            'database/factories',
            'database/seeders',
        ];

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator(
                $basePath,
                \FilesystemIterator::SKIP_DOTS,
            ),
            \RecursiveIteratorIterator::SELF_FIRST,
            \RecursiveIteratorIterator::CATCH_GET_CHILD,
        );

        foreach ($iterator as $file) {
            $absolutePath = $file->getPathname();
            if (!is_readable($absolutePath)) {
                continue;
            }

            $entryRelativePath = ltrim(str_replace($basePath, '', $absolutePath), DIRECTORY_SEPARATOR);

            if ($entryRelativePath === '') {
                continue;
            }

            $shouldSkip = false;
            foreach ($excludedPaths as $excludedPath) {
                if ($entryRelativePath === $excludedPath || str_starts_with($entryRelativePath, $excludedPath . DIRECTORY_SEPARATOR)) {
                    $shouldSkip = true;
                    break;
                }
            }

            if (
                !$shouldSkip &&
                preg_match('#^storage/app/temp_(backup|build)_#', $entryRelativePath)
            ) {
                $shouldSkip = true;
            }

            if (
                !$shouldSkip &&
                preg_match('#(^|/)deploy_\d{8}_\d{6}\.zip$#', $entryRelativePath)
            ) {
                $shouldSkip = true;
            }

            if (
                !$shouldSkip &&
                preg_match('#(^|/)gourmet_system_deploy_\d{8}_\d{6}\.zip$#', $entryRelativePath)
            ) {
                $shouldSkip = true;
            }

            if (
                !$shouldSkip &&
                preg_match('#\.(zip|tar|gz|tgz|rar|7z|mp4|mov|avi|mkv)$#i', $entryRelativePath)
            ) {
                $shouldSkip = true;
            }

            if (
                !$shouldSkip &&
                preg_match('#(^|/)(Dockerfile|docker-compose\.yml|cypress\.config\.js|playwright\.config\.js|phpunit\.xml|package\.json|package-lock\.json|postcss\.config\.js|tailwind\.config\.js|vite\.config\.js|cookies\.txt|image\.png)$#i', $entryRelativePath)
            ) {
                $shouldSkip = true;
            }

            if (
                !$shouldSkip &&
                preg_match('#(^|/)(README[^/]*\.md|BACKUP[^/]*\.md|REGRAS_NEGOCIO\.md|startar-php\.md|ADMIN_CREDENTIALS\.md)$#i', $entryRelativePath)
            ) {
                $shouldSkip = true;
            }

            if (
                !$shouldSkip &&
                preg_match('#(^|/)\.env(\.|$)#', $entryRelativePath) &&
                $entryRelativePath !== '.env.example'
            ) {
                $shouldSkip = true;
            }

            if (
                !$shouldSkip &&
                $entryRelativePath === 'database/database.sqlite'
            ) {
                $shouldSkip = true;
            }

            if ($shouldSkip) {
                continue;
            }

            $zipEntryPath = $entryRelativePath;

            if ($entryRelativePath === 'public/index.php') {
                $zip->addFromString('index.php', $this->buildHostedIndexPhp());
                continue;
            }

            if ($entryRelativePath === 'public/.htaccess') {
                $zip->addFile($absolutePath, '.htaccess');
                continue;
            }

            if (str_starts_with($entryRelativePath, 'public/')) {
                $zipEntryPath = substr($entryRelativePath, strlen('public/'));
            }

            if ($file->isDir()) {
                if ($zipEntryPath !== '') {
                    $zip->addEmptyDir($zipEntryPath);
                }
                continue;
            }

            if (@is_file($absolutePath)) {
                $zip->addFile($absolutePath, $zipEntryPath);
            }
        }

        foreach ($this->hostedRuntimeDirectories() as $directory) {
            $zip->addEmptyDir($directory);
        }

        $this->addUploadedAssetsToZip($zip);

        $zip->addFile(storage_path('app/public/' . $envFile), '.env');
        $zip->addFile(storage_path('app/public/' . $installFile), 'install.php');

        if ($zip->close() !== true) {
            @unlink($path);
            throw new \Exception('Erro ao finalizar ZIP do projeto');
        }

        if (!file_exists($path) || filesize($path) === 0) {
            throw new \Exception('Erro ao gerar ZIP do projeto');
        }

        $this->assertArtifactSizeWithinLimit($path, 'ZIP do projeto');

        return $zipRelativePath;
    }

    private function generateEnvFile($data)
    {
        $envContent = $this->buildEnvContent($data);

        $filename = '.env_' . date('Ymd_His');
        $relativePath = $this->artifactRelativePath($filename);
        $this->ensureArtifactDirectoryExists();
        Storage::disk('public')->put($relativePath, $envContent);

        return $relativePath;
    }

    private function generateInstallFile($data)
    {
        $installContent = $this->buildInstallContent($data);

        $filename = 'install_' . date('Ymd_His') . '.php';
        $relativePath = $this->artifactRelativePath($filename);
        $this->ensureArtifactDirectoryExists();
        Storage::disk('public')->put($relativePath, $installContent);

        return $relativePath;
    }

    private function artifactRelativePath(string $filename): string
    {
        return 'builds/' . $filename;
    }

    private function ensureArtifactDirectoryExists(): void
    {
        Storage::disk('public')->makeDirectory('builds');
    }

    private function normalizeAppUrl(?string $appUrl, ?string $appEnv): ?string
    {
        $normalized = trim((string) $appUrl);
        if ($normalized === '') {
            return $appUrl;
        }

        if (!preg_match('#^https?://#i', $normalized)) {
            $scheme = $appEnv === 'local' ? 'http://' : 'https://';
            $normalized = $scheme . ltrim($normalized, '/');
        }

        return rtrim($normalized, '/');
    }

    private function normalizeBuildDbHost(?string $dbHost, ?string $appEnv): string
    {
        $normalizedHost = trim((string) $dbHost);
        $configuredHost = trim((string) config('database.connections.mysql.host', env('DB_HOST', 'localhost')));

        if ($normalizedHost === '') {
            $normalizedHost = $configuredHost !== '' ? $configuredHost : '127.0.0.1';
        }

        if (($appEnv ?? 'local') === 'local' && $this->isLoopbackHost($normalizedHost) && !$this->isLoopbackHost($configuredHost)) {
            return $configuredHost;
        }

        if ($this->isLoopbackHost($normalizedHost)) {
            return '127.0.0.1';
        }

        return $normalizedHost;
    }

    private function isLoopbackHost(string $host): bool
    {
        $normalized = strtolower(trim($host));

        return in_array($normalized, ['localhost', '127.0.0.1', '::1'], true);
    }

    private function buildMysqlDumpCommand(
        string $host,
        string $user,
        ?string $pass,
        string $port,
        string $name,
        string $outputPath,
        string $errorPath,
    ): string {
        $parts = [
            'mysqldump',
            '--protocol=TCP',
            '--host=' . escapeshellarg($host),
            '--user=' . escapeshellarg($user),
            '--password=' . escapeshellarg((string) $pass),
            '--port=' . escapeshellarg($port),
            '--single-transaction',
            '--quick',
            escapeshellarg($name),
            '> ' . escapeshellarg($outputPath),
            '2> ' . escapeshellarg($errorPath),
        ];

        return implode(' ', $parts);
    }

    private function buildEnvContent(array $data): string
    {
        $isLocal = ($data['app_env'] ?? 'local') === 'local';

        $envContent = "APP_NAME=\"{$data['project_name']}\"\n";
        $envContent .= "APP_ENV={$data['app_env']}\n";
        $envContent .= "APP_KEY=" . env('APP_KEY', '') . "\n";
        $envContent .= 'APP_DEBUG=' . ($isLocal ? 'true' : 'false') . "\n";
        $envContent .= 'APP_TIMEZONE=' . env('APP_TIMEZONE', 'America/Sao_Paulo') . "\n";
        $envContent .= "APP_URL={$data['app_url']}\n\n";
        $envContent .= 'APP_LOCALE=' . env('APP_LOCALE', 'pt_BR') . "\n";
        $envContent .= 'APP_FALLBACK_LOCALE=' . env('APP_FALLBACK_LOCALE', 'pt_BR') . "\n";
        $envContent .= 'APP_FAKER_LOCALE=' . env('APP_FAKER_LOCALE', 'pt_BR') . "\n\n";
        $envContent .= 'DB_CONNECTION=mysql' . "\n";
        $envContent .= "DB_HOST={$data['db_host']}\n";
        $envContent .= "DB_PORT={$data['db_port']}\n";
        $envContent .= "DB_DATABASE={$data['db_name']}\n";
        $envContent .= "DB_USERNAME={$data['db_user']}\n";
        $envContent .= "DB_PASSWORD={$data['db_pass']}\n\n";
        $envContent .= 'SESSION_DRIVER=' . ($isLocal ? 'file' : env('SESSION_DRIVER', 'database')) . "\n";
        $envContent .= 'SESSION_LIFETIME=' . env('SESSION_LIFETIME', '120') . "\n";
        $envContent .= 'SESSION_ENCRYPT=' . env('SESSION_ENCRYPT', 'false') . "\n";
        $envContent .= 'SESSION_PATH=' . env('SESSION_PATH', '/') . "\n";
        $envContent .= 'SESSION_DOMAIN=' . ($isLocal ? 'null' : env('SESSION_DOMAIN', '')) . "\n\n";
        $envContent .= 'BROADCAST_CONNECTION=' . env('BROADCAST_CONNECTION', 'log') . "\n";
        $envContent .= 'FILESYSTEM_DISK=' . env('FILESYSTEM_DISK', 'local') . "\n";
        $envContent .= 'QUEUE_CONNECTION=' . env('QUEUE_CONNECTION', 'database') . "\n";
        $envContent .= 'CACHE_STORE=' . ($isLocal ? 'file' : env('CACHE_STORE', 'database')) . "\n";
        $envContent .= 'CACHE_PREFIX=' . env('CACHE_PREFIX', '') . "\n";

        return $envContent;
    }

    private function buildInstallContent(array $data): string
    {
        $appUrl = $data['app_url'];

        return <<<PHP
<?php
header('Content-Type: text/plain; charset=utf-8');

echo "Deploy preparado para hospedagem compartilhada.\n\n";
echo "Passos recomendados:\n";
echo "1. Extraia este pacote dentro de public_html.\n";
echo "2. Verifique se o arquivo .env ficou na raiz do projeto.\n";
echo "3. Execute composer install --no-dev --optimize-autoloader.\n";
echo "4. Importe o SQL mais recente no banco (quando disponível).\n";
echo "5. Execute php artisan key:generate --force apenas se APP_KEY estiver vazio.\n";
echo "6. Execute php artisan migrate --force --no-interaction para aplicar atualizações pendentes.\n";
echo "7. Garanta permissão de escrita em storage e bootstrap/cache.\n";
echo "8. Acesse {$appUrl}.\n";
PHP;
    }

    private function buildHostedIndexPhp(): string
    {
        return <<<'PHP'
<?php

use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

foreach ([
    __DIR__.'/storage/logs',
    __DIR__.'/storage/framework/cache',
    __DIR__.'/storage/framework/views',
    __DIR__.'/storage/framework/sessions',
    __DIR__.'/bootstrap/cache',
] as $directory) {
    if (!is_dir($directory)) {
        @mkdir($directory, 0775, true);
    }
}

if (file_exists($maintenance = __DIR__.'/storage/framework/maintenance.php')) {
    require $maintenance;
}

require __DIR__.'/vendor/autoload.php';

(require_once __DIR__.'/bootstrap/app.php')
    ->handleRequest(Request::capture());
PHP;
    }

    private function hostedRuntimeDirectories(): array
    {
        return [
            'storage/logs/',
            'storage/framework/cache/',
            'storage/framework/views/',
            'storage/framework/sessions/',
            'bootstrap/cache/',
        ];
    }

    private function addUploadedAssetsToZip(ZipArchive $zip): void
    {
        $this->addDirectoryContentsToZip($zip, public_path('uploads'), 'uploads');
        $this->addDirectoryContentsToZip($zip, storage_path('app/public/uploads'), 'storage/uploads');
    }

    private function addDirectoryContentsToZip(ZipArchive $zip, string $sourceDirectory, string $zipBasePath): void
    {
        if (!is_dir($sourceDirectory)) {
            return;
        }

        try {
            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator(
                    $sourceDirectory,
                    \FilesystemIterator::SKIP_DOTS,
                ),
                \RecursiveIteratorIterator::SELF_FIRST,
                \RecursiveIteratorIterator::CATCH_GET_CHILD,
            );
        } catch (\Throwable $exception) {
            return;
        }

        foreach ($iterator as $entry) {
            $absolutePath = $entry->getPathname();
            if (!is_readable($absolutePath)) {
                continue;
            }

            $relativePath = ltrim(str_replace($sourceDirectory, '', $absolutePath), DIRECTORY_SEPARATOR);
            $zipEntryPath = trim($zipBasePath . '/' . str_replace(DIRECTORY_SEPARATOR, '/', $relativePath), '/');

            if ($entry->isDir()) {
                $zip->addEmptyDir($zipEntryPath);
                continue;
            }

            if (@is_file($absolutePath)) {
                $zip->addFile($absolutePath, $zipEntryPath);
            }
        }
    }

    private function assertArtifactSizeWithinLimit(string $path, string $label): void
    {
        $size = @filesize($path);
        if ($size === false || $size <= self::MAX_ARTIFACT_SIZE_BYTES) {
            return;
        }

        @unlink($path);

        throw new \Exception(sprintf(
            'O %s excedeu o limite de 500 MB (gerado: %.2f MB).',
            $label,
            $size / 1024 / 1024,
        ));
    }

    private function deleteBuildFiles($build): int
    {
        $deletedFiles = 0;

        foreach (['sql_file', 'zip_file', 'env_file', 'install_file'] as $field) {
            $relativePath = $build->{$field};
            if ($relativePath && Storage::disk('public')->exists($relativePath)) {
                Storage::disk('public')->delete($relativePath);
                $deletedFiles++;
            }
        }

        return $deletedFiles;
    }
}
