# Refatoração e organização do +blog — desenho

Aprovado pelo Danillo em 22/12/2026 ("de resto manda bala").

## Por quê
O sistema funciona, mas cresceu em sessões paralelas: o bot está na `main` e os plugins em outra branch,
há funções repetidas, restos do Google Sheets e documentação antiga. A avaliação também achou bugs reais
e uma chave do Coolify versionada em repositório público.

## Objetivos
1. Corrigir segurança e bugs, com testes.
2. Ter uma só linha de código (bot + plugins).
3. Centralizar Telegram, arquivos de estado e configurações; dividir os arquivos grandes.
4. Arquivar o que é antigo e deixar as instruções iguais à realidade.

## Fora do escopo
- Refatorar o interior dos plugins WordPress.
- Mudar textos, prompts, modelos, regras editoriais ou visual das artes.
- Reescrever o histórico do git (a chave exposta é resolvida por revogação).

## O que seria fracasso
Parar o pipeline em produção, mudar o conteúdo gerado ou perder cards pendentes.

## Restrições
- Comandos do `crontab`, nomes `execution/run_*.py`, `callback_data` dos botões e nomes/formatos dos arquivos
  em `.tmp/` não mudam: existem cards e estado vivos em produção.
- O deploy automático está ligado na `main`: push nela só com OK explícito do Danillo.

## Abordagens
- **Gradual, com testes a cada passo (escolhida):** menor risco e cada passo pode ser desfeito.
- Reescrever do zero: resultado mais limpo, mas arrisca um sistema em produção.
- Só limpar arquivos: rápido, mas deixa os bugs e a duplicação.
