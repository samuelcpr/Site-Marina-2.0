# Legado e Organização do Repositório

## Objetivo

Este documento separa o que hoje é núcleo operacional do sistema Laravel do que permanece no repositório como apoio, histórico, referência visual ou legado técnico.

Nada descrito aqui foi removido automaticamente. O objetivo é deixar claro o papel de cada área antes de qualquer limpeza estrutural.

## Núcleo Atual do Sistema

Estes diretórios e arquivos fazem parte do fluxo principal atual do projeto Laravel:

- [app](../app)
- [bootstrap](../bootstrap)
- [config](../config)
- [database](../database)
- [public](../public)
- [resources](../resources)
- [routes](../routes)
- [tests](../tests)
- [composer.json](../composer.json)
- [package.json](../package.json)
- [vite.config.js](../vite.config.js)
- [cypress.config.js](../cypress.config.js)
- [playwright.config.js](../playwright.config.js)
- [phpunit.xml](../phpunit.xml)

Também fazem parte do fluxo vivo os documentos criados para operação e onboarding:

- [README.md](../README.md)
- [docs/ARQUITETURA.md](ARQUITETURA.md)
- [docs/DEPLOY.md](DEPLOY.md)
- [REGRAS_NEGOCIO.md](../REGRAS_NEGOCIO.md)

## Material de Apoio Operacional

Estes arquivos ainda podem ser úteis, mas não são parte direta da execução da aplicação:

- [docs/backup/HOSTGATOR_SETUP.md](backup/HOSTGATOR_SETUP.md)
- [docs/backup/README.md](backup/README.md)
- [docs/backup/SISTEMA.md](backup/SISTEMA.md)
- [docs/local/README.md](local/README.md)
- [docs/local/START_PHP.md](local/START_PHP.md)
- [docs/github/PUBLISH.md](github/PUBLISH.md)
- [deploy.sh](../deploy.sh)

Esses arquivos funcionam como instruções auxiliares de ambiente, backup, publicação e operação.

## Módulo Legado

### phpsimple

A pasta [phpsimple](../phpsimple) representa uma implementação anterior ou paralela, fora do fluxo Laravel principal.

Ela contém:

- páginas PHP próprias
- API própria em PHP simples
- assets próprios
- material de design, referência e captura de tela

Arquivos de destaque no módulo legado:

- [phpsimple/README.md](../phpsimple/README.md)
- [phpsimple/README_DESIGN.md](../phpsimple/README_DESIGN.md)
- [phpsimple/REFERENCIAS.md](../phpsimple/REFERENCIAS.md)
- [phpsimple/SCREENSHOTS.md](../phpsimple/SCREENSHOTS.md)

Estado atual:

- útil como referência histórica
- não é a base principal do sistema atual
- não deve ser confundido com o fluxo de execução Laravel descrito no README principal

## Bibliotecas Não-Laravel Ainda Presentes

### lib

A pasta [lib](../lib) contém [lib/fpdf.php](../lib/fpdf.php), que pode estar sendo usada por rotinas auxiliares de relatório/exportação ou legado. Ela não representa a estrutura padrão do Laravel, mas faz parte do projeto versionado atual.

## Arquivos Locais, Sensíveis ou de Teste

Estes itens existem no diretório de trabalho local, mas estão fora do versionamento principal por `.gitignore` ou devem continuar tratados como locais:

- `.env` e backups de `.env`
- [ADMIN_CREDENTIALS.md](../ADMIN_CREDENTIALS.md)
- `cookies.txt`
- `*.zip`, `*.tar.gz`, `*.sql`
- imagens e CSVs de teste
- artefatos temporários e runtime em `storage`

## Classificação Prática da Raiz do Repositório

### Deve permanecer no fluxo principal

- estrutura Laravel principal
- documentação ativa de uso, arquitetura e deploy
- testes automatizados
- assets do frontend atual

### Pode permanecer como apoio, mas fora do foco principal

- documentação de backup e ambiente local
- scripts auxiliares de deploy
- material de publicação Git

### Deve ser tratado como legado documentado

- pasta `phpsimple`
- materiais visuais e referências históricas desse módulo

## Proposta de Limpeza Futura

Se quiser reduzir ruído no repositório sem perder informação, a próxima etapa recomendada é reorganizar, não apagar de imediato.

### Opção 1: mover legados para uma área dedicada

Estrutura sugerida:

- `legacy/phpsimple/`
- `legacy/docs/`

Isso deixaria a raiz do projeto focada no Laravel atual.

### Opção 2: mover apoio operacional para docs/

Arquivos candidatos:

- documentação auxiliar já movida para `docs/backup/`, `docs/local/` e `docs/github/`
- scripts de apoio ainda na raiz

Próximos alvos naturais:

- `scripts/deploy/`
- `scripts/maintenance/`

### Opção 3: remover do repositório apenas o que for redundante

Antes de remover qualquer arquivo, vale confirmar:

- se ainda há uso operacional real
- se existe referência cruzada em documentação atual
- se algum deploy manual depende desses scripts

## Recomendação Atual

O repositório já está publicável e funcional, mas ainda mistura:

- núcleo Laravel atual
- documentação operacional
- material legado

O caminho mais seguro daqui é uma limpeza por reorganização em commits pequenos, começando por documentação e só depois avaliando mover o módulo `phpsimple` para uma área de legado.
