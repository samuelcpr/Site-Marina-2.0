# Start com Docker

## Subida completa (app + banco)

Este projeto foi dockerizado para manter as mesmas credenciais de banco entre aplicação e MySQL.

1. copie o arquivo de ambiente: `cp .env.example .env`
2. se quiser usar outras credenciais, altere no `.env` os campos `DB_DATABASE`, `DB_USERNAME` e `DB_PASSWORD`
3. suba os containers: `docker compose up -d --build`

Com isso:

- app: `http://localhost:8000`
- mysql exposto no host: `127.0.0.1:3310`
- credenciais do MySQL: as mesmas do `.env`

## Comandos uteis

```bash
docker compose ps
docker compose logs -f app
docker compose exec app php artisan migrate
docker compose down
```

## Rodar sem Docker (opcional)

Se quiser manter app no host e somente banco em container:

1. suba apenas o banco: `docker compose up -d db`
2. no `.env`, use `DB_HOST=127.0.0.1` e `DB_PORT=3310`
3. mantenha `DB_DATABASE`, `DB_USERNAME` e `DB_PASSWORD` iguais aos definidos para o serviço `db`
4. inicie o Laravel localmente: `php artisan serve --host=127.0.0.1 --port=8000`
