# HostGator e Cron de Backup

## Objetivo

Configurar backup automático do banco em hospedagem compartilhada, especialmente em cenários de HostGator com acesso a cron job e PHP CLI.

## Comando recomendado

```bash
/usr/local/bin/php /home/SEU_USUARIO/public_html/artisan backup:database --cleanup
```

## Agendamento sugerido

- minuto: `0`
- hora: `2`
- dia: `*`
- mês: `*`
- dia da semana: `*`

Expressão cron completa:

```bash
0 2 * * * /usr/local/bin/php /home/SEU_USUARIO/public_html/artisan backup:database --cleanup
```

## Verificação manual

```bash
cd /home/SEU_USUARIO/public_html
/usr/local/bin/php artisan backup:database --cleanup
```

Arquivos esperados:

```bash
/home/SEU_USUARIO/public_html/storage/app/public/backups/
```

## Variáveis úteis no .env

```env
BACKUP_RETENTION_DAYS=30
```

## Monitoramento

Logs do Laravel:

```bash
tail -f /home/SEU_USUARIO/public_html/storage/logs/laravel.log
```

Backups recentes:

```bash
ls -la /home/SEU_USUARIO/public_html/storage/app/public/backups/
```

## Troubleshooting

### Erro de permissão

```bash
chmod -R 755 /home/SEU_USUARIO/public_html/storage
```

### Erro de mysqldump

Confirme as credenciais do banco no `.env`.

### Espaço em disco

Monitore o uso do disco no painel da hospedagem e ajuste a retenção.
