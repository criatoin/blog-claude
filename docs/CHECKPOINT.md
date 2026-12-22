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

## Registro 044: agenda automática a partir dos releases (11/12/2026, fim do dia)

**Em uma frase:** cada release que chega por e-mail vira, sozinho, um rascunho na agenda e um card no Telegram com [Publicar na agenda] / [Descartar]. Nada vai ao ar sem o clique do Danillo.

### O que foi feito hoje (11/12)
1. **0.3.12 (manhã):**
   - formulário de repetição mais claro ("Qual semana", dicas por tipo, pares lado a lado);
   - saiu o bloco "Como calcular" de `/agenda/como-divulgar/`;
   - foi corrigido o espaçamento De/Até.
2. **Lançamento:** item "Agenda" no menu do cabeçalho (menu 46, item 6658). Foram publicados à mão 4 eventos gratuitos tirados de releases, com aprovação do Danillo:
   - 6661 Show solidário de Natal;
   - 6662 Exposição Carolina Maria de Jesus;
   - 6663 Mostra "Caminhos da Cultura";
   - 6664 Trem Iluminado.
   Também foram criados 2 locais: 6659 Praça Comendador Müller e 6660 Museu da Imigração.
3. **0.3.13 a 0.3.15:** feitas por outra sessão (login só com e-mail, resumo do evento).
4. **0.3.16, a agenda automática:** desenho em `docs/superpowers/specs/2026-12-11-agenda-automatica-releases-design.md` e plano em `docs/superpowers/plans/2026-12-11-agenda-automatica-releases.md`. A execução foi feita em 8 etapas pelo Sonnet, com revisão em cada uma e uma revisão final do Opus.

### Como funciona
- **Plugin (site):**
  - **Término opcional:** sem término, a ocorrência vai até 00:00 do dia seguinte e o site mostra só o início.
  - **Rotas novas:** `POST /wp-json/agenda/v1/importar`, `importar/{id}/publicar` e `importar/{id}/descartar`, protegidas pela cap `agenda_curar`.
  - **Repetição do mesmo release:** a mesma `chave` não duplica o evento.
  - **Falha de validação:** não deixa lixo no site.
  - **Local:** é casado pelo nome normalizado na cidade; se não existe, é criado.
- **Pipeline (bot):**
  - O passo novo fica em `run_releases.py`, logo depois de `extrair_fatos`.
  - A IA extrai os eventos (1 chamada por release) e o código decide: só gratuito, só as 3 cidades, sem política (programas da Prefeitura podem entrar), com data, início e local.
  - Preço não informado entra com alerta.
  - Release sem foto não entra; chega um aviso para cadastrar pelo painel.
  - O controle por e-mail fica em `.tmp/agenda_processados.json`, com no máximo 3 tentativas em `.tmp/agenda_tentativas.json`.
  - Os cards ficam em `.tmp/pending_agenda.json`.
  - Detalhes: `directives/release-to-agenda.md`.

### Onde está cada coisa
- **Produção (site):** plugin 0.3.16. Backup de antes: `/home/u670065603/backups-agenda/plugin-0.3.15-pre044-20261211-175820/`.
- **Produção (bot):** o Coolify `blog-telegram-bot` builda a branch **`main`**, que está no commit `daaa2ff`. O redeploy foi feito às 17h de 11/12 e o bot subiu sem erro.
- **GitHub:**
  - a `main` recebeu só os commits do pipeline (cherry-pick);
  - a `feature/agenda-maisblog` tem o plugin e o pipeline juntos, mais o trabalho da outra sessão.
- **Pasta local:** a branch está atrás do GitHub e tem mudanças sem commit da outra sessão (`EventoVista.php`, `TestSeoAgenda.php`, `.gitignore`). Fazer `git pull` só depois que ela terminar.
- **Testes:** plugin com 1031 OK; Python da `main` com 189 OK.

### Decisões tomadas no caminho
- **Versão 0.3.16:** a outra sessão já tinha publicado a 0.3.15. Em produção foi trocado só o número no arquivo principal.
- **Evento descartado não volta:** não gera card de novo e, se alguém tentar publicá-lo, a resposta é "já foi descartado".
- **Bloqueio político:** "partido" solto saiu da lista, porque barrava "Partido Alto" (samba). Ficaram "partido político" e "filiação partidária".
- **Preço recusado:** R$, pago, inteira, meia-entrada.
- **Preço aceito:** gratuito, grátis, livre, entrada franca, "Valor: gratuito" e "gratuito, retirada de ingressos".
- **Término esquisito:** "22h às 19h" vira "término não informado"; "22h às 2h" vale; término igual ao início é descartado.
- **Card perdido:** um rascunho sem card ganha o card na rodada seguinte.
- **Autorização:** os botões da agenda só respondem ao chat do Danillo.
- **Erros do site:**
  - senha ou permissão errada (401/403), instabilidade e 5xx: tenta de novo, até 3 vezes;
  - outras recusas: viram aviso no Telegram e o e-mail é dado como tratado.
- **Teste real:** fica para a próxima rodada do cron em produção, e não um teste local. Os cards de um teste local ficariam fora do alcance do bot.

### Erros encontrados e corrigidos antes de ir ao ar
- **Caminho dos cards pendentes:** era relativo à pasta de execução. O cron e o bot rodam em pastas diferentes, então todo clique daria "já processado". Hoje o caminho é ancorado no projeto.
- **Evento só com rua, sem nome do local:** o site recusava. Hoje o nome vira "rua, número".
- **Limpeza do site para não administradores:** a Guarda bloqueava. Hoje a limpeza usa o filtro `agenda_maisblog_permitir_exclusao`.
- **SystemExit do Telegram:** sem `TELEGRAM_CHAT_ID`, podia derrubar o cron. Hoje é capturado.

### Pendências
1. **Segunda-feira, 8h (primeira rodada real; o cron roda em dias úteis das 8h às 18h):**
   - conferir se chegam os cards e se os botões funcionam;
   - se vier card repetido dos 4 eventos cadastrados à mão, descartar.
2. **Opcional:** rodar o pipeline uma vez dentro do container para validar antes. Exige o ok do Danillo.
3. **Pontos menores conhecidos:**
   - foto reenviada a cada nova tentativa (no máximo 2 órfãs na mídia);
   - aviso de recusa que pode repetir até 3 vezes;
   - corrida rara no arquivo de cards entre o cron e um clique.
4. **Itens que já estavam pendentes:**
   - sitemap do AIOSEO (precisa de autorização);
   - curadores;
   - juntar `feature/agenda-maisblog` na `main`;
   - Carnaval SBO quando sair o horário.
5. **Outra sessão:** fazer o commit do `EventoVista.php` que está em produção.

## 14/12/2026 — 0.3.18: rota do carrossel semanal do Instagram
- **Plugin 0.3.18 em produção:** publicado por Novamira com SHA-1 conferido. A rota nova é `GET /wp-json/agenda/v1/semana?de&ate`, autenticada com `agenda_curar`, e devolve os eventos públicos que começam na janela, agrupados por evento, com `primeira_data`, `ultima_data` e `cortado`.
- **Commits:** `f5ff337` e `0e7b08f`, na branch `feature/agenda-maisblog`. A suíte tem 1042 testes verdes.
- **Bot:** o carrossel é feito por `run_carrossel_semanal.py`. Roda toda quinta às 9h, tem o botão "Gerar de novo" e está na `main` `91d8bbb`, já com deploy. A diretiva é `directives/carrossel_agenda.md`, e o desenho fica em `docs/superpowers/specs/2026-12-14-carrossel-agenda-semanal-design.md`.

## 14/12/2026 — 0.3.19: schema e lastmod do sitemap
- **lastmod dos termos (`Sitemap.php`):** o AIOSEO 5.0.5.1 grava `1970-01-01` em toda categoria sem filhas (a consulta dele só traz o ID do termo, então `$term->count` vem vazio e o cálculo olha só as filhas). O filtro `aioseo_sitemap_term` agora recalcula o lastmod inválido (vazio ou anterior a 2000) com o `post_modified_gmt` do post publicado mais recente do termo e das filhas (uma consulta por termo). Termo sem post fica sem lastmod (o AIOSEO omite a tag vazia). Vale para `category` e `post_tag`. Lastmod válido não é tocado.
- **Breadcrumb (`SeoPaginas.php`):** o SASWP montava o 2º item de evento e de local como `/agenda_evento/` ou `/agenda_local/` (404). O filtro `saswp_modify_breadcrumb_output` troca esse item por "Agenda" (`/agenda/`) só nas páginas de `agenda_evento` e `agenda_local`.
- **Event (`Seo.php`):** `offers` ganha `url` (o link do ingresso, se houver; senão a página do evento), `availability` = InStock e `validFrom` = data de publicação do evento. **Não há `organizer` nem `performer`:** o plugin não guarda realizador nem atrações estruturados (só site e Instagram do evento), então nada foi inventado. Para ter `organizer`, é preciso criar o campo "Realizador" no formulário de envio.
- **Produção:** antes de publicar, os arquivos de produção foram comparados com a base do git (SHA-1, sem CRLF): idênticos.

## 15/12/2026 — 0.3.20: carrossel na home
- **Plugin 0.3.20 em produção** (Novamira, SHA-1 conferido, LiteSpeed purgado). `[agenda_proximos]` ganhou `formato="carrossel"` (padrão continua `grade`, HTML igual ao de antes). No carrossel: máximo 12 e padrão 10 itens; título só se vier preenchido; trilho com scroll-snap, setas em `assets/proximos.js` (só enfileirado nesse formato), card novo `templates/parts/card-carrossel.php` no visual do template 2581, botão amarelo "Ver mais eventos" para `/agenda/`. Suíte: 1061 testes, 5777 asserções, verde.
- **Home (post 229):** inseridos, antes do divider "Mais Recentes" (e9c98a4), um divider "Agenda" (0c11533) e o shortcode `[agenda_proximos formato="carrossel" quantidade="10" titulo="" botao="Ver mais eventos"]` (8e57d50). Removida a seção antiga 03734a2 (a grade do shortcode, que já estava escondida em todos os aparelhos). Atenção: essa seção tinha uma segunda coluna (b31fb7a) com o banner "Sua empresa aqui" (slides 83f5039, link /contato/), também escondido, que saiu junto. Para restaurar, use o backup abaixo.
- **Backups:** `docs/backups/backup-home-229-2026-12-15.json` (post_meta inteiro da 229) e, no servidor, `/home/u670065603/backups-agenda/plugin-0.3.19-pre0320-20261215-150312/` (3 arquivos do plugin, `home-229-elementor_data.json` e `home-229-postmeta.json`).
- **Verificação:** Playwright (chrome) em 1366, 820 e 390: 3, 2 e 1 card visíveis, sem rolagem horizontal da página, setas funcionam no computador, botão leva a `/agenda/`.

## 15/12/2026 — 0.3.21: setas do carrossel fora dos cards
- **Plugin 0.3.21 em produção** (Novamira, SHA-1 conferido, LiteSpeed purgado). No computador (>=1025px) o `.agenda__carrossel` reserva 56px de cada lado (padding) para as setas, que ficam fora do trilho (left/right 0) e centradas na altura da imagem 16:9 (`container-type: inline-size` + `cqw`; fallback top 28%). A seta esquerda não cobre mais o selo de data. Abaixo de 1025px nada muda. Só `assets/agenda.css` e a versão. Backup: `/home/u670065603/backups-agenda/plugin-0.3.20-pre0321-20261215-154417/`.

## 15/12/2026 — Banners fase 2: no ar (plugin `maisblog-banners` 1.0.0 + agenda 0.3.22)
- **Plugin novo** `wordpress/maisblog-banners/` (shortcode `[maisblog_banner slot grupo formato]`, 6 campanhas x 3 formatos, sorteio no navegador, CSS escopado em `.mb-ban`, zoom por faixa de largura). Gerador em `tools/build.py` (`python tools/build.py` refaz `templates/` e `assets/css/banners.css`). Testes: `npx @wordpress/env run tests-cli --env-cwd=wp-content/plugins/maisblog-banners vendor/bin/phpunit` (19 testes; wp-env próprio nas portas 8890/8891).
- **Elementor:** home 229 (só `home-meio` toin e `home-lateral` blog; topo e fim removidos a pedido do dono, home será redesenhada), post 51 (`post-faixa` toin, `post-lateral` blog), arquivo 222 (`arquivo-faixa` toin, `arquivo-lateral` blog). Backups em `docs/backups/backup-elementor-<id>-2026-12-15.json` e `/home/u670065603/backups-banners/20261215-211259/`.
- **Agenda 0.3.22:** rodapé TOIN (`slot="agenda"`, rodape) no fim da lista e do evento; fora de enviar/login/como divulgar. Suíte: 1064 testes verdes.
- Template Elementor 666 ("Arquivo Post", seção salva sem condições) ainda cita as GIFs; não é global, não foi mexido.
