# CHECKPOINT: Agenda da Comunidade +blog (plugin `agenda-maisblog` 0.3.8), 09/12/2026, fim do dia

**Estado:** o plugin 0.3.8 está **em produção** (maisblog.com.br), instalado e atualizado por Novamira com SHA-1 conferido. Os commits estão só no computador, na branch `feature/agenda-maisblog`: **não enviados ao GitHub e não mesclados**. O último é `7f691ee`. A suíte local tem 942 testes verdes.

**Método de trabalho (pedido do Danillo):** o **Opus planeja e o Sonnet executa**, sempre.
- Cada versão tem um plano em `docs/superpowers/plans/2026-12-09-agenda-0NN-*.md`, de 033 a 038.
- O Sonnet roda a suíte completa depois da última mudança, publica por Novamira, confere com curl e Playwright e faz o commit local.
- O Opus revisa as capturas e reporta.

## O que entrou hoje, depois da instalação da 0.3.1
| Versão | O que mudou |
|---|---|
| 0.3.2 | Botão "Divulgue grátis na agenda" na lista. O envio é aberto a qualquer pessoa, com código por e-mail; os curadores aprovam. |
| 0.3.3 | Botões amarelos com texto preto, formulário de envio em seções e e-mail do código com o visual do +blog. A capa é enquadrada sozinha em 16:9 (fundo desfocado) e o mínimo caiu para 200 px de lado. |
| 0.3.4 | Contato só por e-mail. Aviso para quem abre o painel logado como organizador. "Conectado como… · Sair" nas páginas da comunidade. Campos de preço só ao marcar "Pago", com aviso da taxa. Página `/agenda/como-divulgar/`. |
| 0.3.5 | Carrossel de destaques no topo, por data (o mais próximo primeiro). Janela de 30 dias antes do evento até o dia dele. Campo "Começa em" no painel. Teto técnico de 10 destaques. |
| 0.3.6 | Tela **"Revisar evento"** para curadores: prévia, "O que conferir" e botões Aprovar, Recusar e Editar. Editor limpo para curadores, sem AIOSEO, LiteSpeed nem Schema. Acabamento da página "Como divulgar". |
| 0.3.7 | Evento primeiro no celular. Faixa de divulgação depois do 3º card. |
| 0.3.8 | Refino de UX: respiro no topo e "+ Divulgar" amarelo. Filtros numa folha que sobe de baixo no celular e em linha no computador. Chips de filtro ativo com ×. "Dados do evento" no painel em seções, sempre na coluna principal. Sumaré tirado de todos os textos. **Critério medido em produção:** o primeiro card aparece na primeira tela em 390×844 e 375×667. |

## Regras de negócio decididas hoje (Danillo)
- **Evento gratuito:** divulgação grátis.
- **Evento pago:** 1 ingresso inteira.
- **Destaque na cidade:** 2 ingressos inteira.
- **Destaque na região:** 3 ingressos inteira.
- **Exemplo:** com ingresso de R$ 40, fica R$ 40, R$ 80 ou R$ 120.
- A cobrança é feita **por fora**: "se aprovado, enviamos por e-mail os dados para pagamento". Evento pago e pedido de patrocínio **só o Danillo** vê e aprova; isso já existia (`Patrocinio::restrito`).
- **Destaque:** carrossel por data, sem rodízio; a janela começa **30 dias antes** do evento e vai até o dia dele. Fica só no topo da agenda; a home do blog não muda.
- **Sumaré** está fora da agenda, em todo texto e nas cidades. O pipeline de posts do blog continua citando Sumaré, porque fica fora do escopo da agenda.
- **Fluxo:** Opus planeja, Sonnet executa.

## Em produção agora
- 1 evento real publicado: "Pocket Show Matuto S.A.", em 10/12 às 18h, Nova Odessa.
- Ainda não há nenhum destaque ativo, então o carrossel não aparece.
- Contato: falamais@maisblog.com.br. O WhatsApp continua gravado nas configurações, mas não é exibido.
- 2FA do SG Security está ligado para administrator, editor e agenda_curador.
- O backup de antes da instalação está em `/home/u670065603/backups-agenda/20261209-1735.sql.gz`.

## Pendências para amanhã
1. **O Danillo testar a 0.3.8 de verdade:**
   - a lista no celular, com os filtros e os chips;
   - o painel com "Dados do evento" na coluna principal;
   - a tela Revisar.
2. **Conferir o editor com a conta de um curador real em produção.** No ambiente local não há AIOSEO nem Schema, então não dá para ver se sobra alguma caixa deles.
3. **Fluxo do evento pago ainda em aberto:** hoje o evento pago aprovado entra na agenda na hora. Falta decidir se ele só deve aparecer depois do pagamento.
4. **AIOSEO:** colocar `agenda_evento` no sitemap e escrever a description e o OG de `/agenda/`. Precisa da autorização do Danillo, porque é configuração de outro plugin.
5. Cadastrar os curadores (Usuários › Adicionar novo › "Curador da Agenda").
6. Teste de fumaça (§8 do checklist): destaque ao vivo e o .ics num calendário de verdade.
7. Depois do lançamento:
   - migrar o evento do The Events Calendar e desativar o plugin;
   - enviar o sitemap ao Search Console;
   - lembretes de LGPD, contados de 09/12/2026.
8. Decidir se a branch vai para o GitHub (push) e para a `main`.

## Como retomar
- **Testes:** com o Docker Desktop aberto, em `wordpress/agenda-maisblog/`:
  - `npx @wordpress/env start`;
  - `npx @wordpress/env run tests-cli --env-cwd=wp-content/plugins/agenda-maisblog vendor/bin/phpunit` (cerca de 942 testes, de 8 a 12 minutos).
- **wp-env local:**
  - usuários de teste `curadora` e `dono`, com senha `password`;
  - eventos de teste e tema twentytwentyone.
- **Deploy:**
  - os scripts `deployNNN.cjs` e `purge.json` ficam no scratchpad da sessão. Se ele tiver sido limpo, recrie pelo padrão: `execute-php` com base64 e `sha1_file` por arquivo, e depois `do_action('litespeed_purge_all')`;
  - o comando é `novamira --site maisblog.com.br run novamira/execute-php --input @arquivo.json --json --yes`.
- **Capturas:** Playwright com `channel:'chrome'`.
- **Documentos:**
  - planos 033 a 038 em `docs/superpowers/plans/`;
  - spec em `docs/superpowers/specs/2026-11-28-agenda-comunidade-design.md`;
  - checkpoint longo em `docs/superpowers/plans/2026-11-28-agenda-CHECKPOINT.md`.

## Regras do ambiente
- Não tocar no n8n, no Postgres do n8n nem em serviços do Coolify de outros projetos.
- Não mudar configurações de outros plugins sem autorização.
- Não aprovar nem recusar eventos em produção sem o Danillo.
- Tokens nunca vão para commit.

## Registro 044: agenda automática a partir dos releases (11/12/2026)
- **Plugin 0.3.16 em produção.** Término opcional: sem fim, a ocorrência vai até 00:00 do dia seguinte e o site mostra só o início. Rotas `POST /wp-json/agenda/v1/importar`, `importar/{id}/publicar` e `importar/{id}/descartar` (cap `agenda_curar`). Backup: `/home/u670065603/backups-agenda/plugin-0.3.15-pre044-20261211-175820/`. As versões 0.3.13 a 0.3.15 vieram de outra sessão (login por e-mail, resumo do evento).
- **Bot no Coolify:** a branch `main` está no commit `daaa2ff`, com redeploy feito em 11/12. Um passo novo no `run_releases.py`, logo depois de `extrair_fatos`, lê os eventos do release com IA, filtra por código, cria um rascunho na agenda e manda o card no Telegram com [Publicar na agenda] e [Descartar].
- **Regras e operação:** ver `directives/release-to-agenda.md`.
- **Branches:** `feature/agenda-maisblog` no GitHub está em `e938728`, com o plugin e o pipeline juntos. A `main` recebeu só o pipeline, por cherry-pick.
- **Pendente:** validar a primeira rodada real do cron, que roda em dias úteis das 8h às 18h. Nos releases de 11/12, conferir se aparecem cards duplicados dos 4 eventos cadastrados à mão (6661 a 6664). Se aparecerem, é só descartar.
