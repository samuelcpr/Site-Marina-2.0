# Plano de Refatoração do Repositório

## Objetivo

Reduzir o ruído da raiz do projeto sem apagar histórico útil e sem misturar o fluxo Laravel atual com módulos legados.

## Situação Atual

A raiz do repositório ainda mistura três grupos:

- núcleo Laravel atual
- documentação e scripts auxiliares
- legado técnico, especialmente `phpsimple`

## Etapas sugeridas

### Etapa 1: reorganizar documentação

Centralizar documentação auxiliar em `docs/`, mantendo o README como ponto de entrada.

### Etapa 2: isolar legado

Mover `phpsimple` para uma área dedicada, como:

```text
legacy/phpsimple/
```

Sem alterar o histórico Git, apenas reorganizando o caminho no repositório.

### Etapa 3: classificar scripts auxiliares

Mover scripts de apoio para áreas mais explícitas, por exemplo:

- `scripts/deploy/`
- `scripts/maintenance/`

### Etapa 4: revisar arquivos redundantes

Antes de excluir qualquer item:

- confirmar se ainda há uso operacional
- confirmar se existe referência em documentação atual
- validar se algum deploy manual depende do arquivo

## Risco controlado

O melhor caminho é executar essas mudanças em commits pequenos:

1. mover documentação
2. mover scripts
3. mover legado
4. revisar exclusões

## Próxima ação recomendada

Se for seguir com limpeza estrutural real, a próxima mudança prática deve ser mover `phpsimple` para uma pasta `legacy/` e atualizar a documentação para refletir o novo caminho.
