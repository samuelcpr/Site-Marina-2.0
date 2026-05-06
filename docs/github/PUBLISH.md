# Publicação no GitHub

## Estado Atual

- a pasta `laravel` foi preparada como repositório Git próprio
- arquivos sensíveis e artefatos locais foram excluídos do fluxo principal por `.gitignore`

## Fluxo básico

```bash
git init -b main
git add .
git status
git commit -m "Initial Laravel project import"
git remote add origin <URL_DO_REPOSITORIO_GITHUB>
git push -u origin main
```

## Antes do push

Confirme que não estão entrando no commit:

- `.env`
- `ADMIN_CREDENTIALS.md`
- `cookies.txt`
- arquivos `.zip`, `.tar.gz` e `.sql`
- imagens e CSVs locais de teste

## Observação

Se também houver necessidade de publicar a pasta pai fora de `laravel`, isso deve ser tratado em outro repositório ou em outra estratégia de versionamento.
