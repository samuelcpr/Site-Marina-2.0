# Sistema de Backup Automático

## O que existe hoje

O projeto possui suporte a backup automático com:

- comando Artisan para backup do banco
- limpeza automática de backups antigos
- configuração via `config/backup.php`
- registro em tabela de backups
- integração com cron job

## Componentes principais

- `app/Console/Commands/BackupDatabase.php`
- `app/Console/Commands/BackupStatus.php`
- `config/backup.php`
- migration de `backups`

## Comandos disponíveis

Backup:

```bash
php artisan backup:database
php artisan backup:database --cleanup
```

Status:

```bash
php artisan backup:status
php artisan backup:status --details
```

## Variáveis úteis

```env
BACKUP_AUTO_ENABLED=true
BACKUP_SCHEDULE="0 2 * * *"
BACKUP_PATH=backups
BACKUP_RETENTION_DAYS=7
BACKUP_NOTIFICATIONS=false
BACKUP_NOTIFICATION_EMAIL=
BACKUP_FILES_ENABLED=false
```

## Tabela de controle

O sistema mantém a tabela `backups` para registrar arquivo, caminho, tamanho, tipo e timestamps.

## Monitoramento

```bash
php artisan backup:status --details
tail -f storage/logs/laravel.log
du -sh storage/app/public/backups/
```

## Referência complementar

- [HOSTGATOR_SETUP.md](HOSTGATOR_SETUP.md)
- [README.md](README.md)
