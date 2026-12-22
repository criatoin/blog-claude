# Agenda +blog — Plano 3: visual, calendário, destaques, SEO e lançamento — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: superpowers:executing-plans. **Execução DIRETA (decisão do dono, 09/12/2026):** a sessão (Sonnet) implementa as tasks ela mesma, em ordem, **sem subagentes e sem revisão a cada task**. TDD em toda task de código: teste falhando → código → suíte → commit. Rodar SEMPRE a suíte completa antes do commit. Ao fim, UMA revisão final em sessão nova no Opus (`/model opus`), roteiro em `docs/REVISAO-FINAL-PLANO3.md`. Steps usam checkbox (`- [ ]`): marcar ao concluir. **Task 1 tem portão do dono: PARAR depois dela até ele aprovar o protótipo.**

**Goal:** dar à agenda pública o visual aprovado pelo dono (lista com faixa da semana e cartões, calendário mês e semana, página do evento com .ics), os três níveis de destaque pago, SEO de evento, os endurecimentos registrados nos Planos 1–2 e deixar o pacote pronto para instalar no site (instalação só com autorização).

**Architecture:** tudo continua no plugin `wordpress/agenda-maisblog/`. Toda leitura pública passa por `Consulta` (só `publish`, sem senha, ocorrência não cancelada): o calendário, os destaques, o .ics, o JSON-LD e o sitemap são **consumidores de `Consulta`**, nunca consultas próprias de eventos. O visual vive em tokens CSS (`assets/agenda.css`) + partes em `templates/parts/` + montagem em `includes/Vista/`.

**Tech Stack:** WordPress ≥ 6.9, PHP ≥ 8.1, PHPUnit no wp-env (Docker), CSS puro (sem framework), JS mínimo sem dependências.

**Spec:** `docs/superpowers/specs/2026-11-28-agenda-comunidade-design.md` (§5 níveis de patrocínio, §10 agenda pública, §13 itens 7–10). Briefing visual: `docs/superpowers/design/briefing-visual-agenda.md` (+ `referencias/`). Estado e decisões: `docs/CHECKPOINT.md`, `docs/superpowers/plans/2026-11-28-agenda-CHECKPOINT.md` (checklist de lançamento), registro do Plano 2 (Rulings R1–R7).

**Como rodar testes** (de `wordpress/agenda-maisblog/`, Docker Desktop aberto): `npx @wordpress/env start`; `$T` = `npx @wordpress/env run tests-cli --env-cwd=wp-content/plugins/agenda-maisblog vendor/bin/phpunit` (`--filter <Classe|teste>`). A suíte completa leva ~10 min: rode em segundo plano. Hoje: 771 testes verdes.

## Global Constraints

- **Nada vai ao site de produção** sem autorização explícita do dono (Danillo) dada na sessão. Nenhum comando contra `maisblog.com.br`, Hostinger, Coolify ou n8n nas Tasks 1–8. Respeitar o CLAUDE.md global (n8n, Postgres do n8n e serviços de outros projetos são intocáveis).
- **Regra central:** nada não aprovado sai para o público. Toda superfície nova (grade, destaques, .ics, JSON-LD, sitemap) lê só via `Consulta` / `Consulta::evento_visivel`.
- Paleta: roxo `#5F1EB2`, rosa `#FF66C4`, lima `#DCDF00`, preto `#000000`, branco `#FFFFFF`, grafite `#232323`. Texto sobre cor com contraste ≥ 4,5:1 (WCAG AA); alvo de toque ≥ 44 px; foco visível; mobile primeiro (375 px).
- Cidades fixas: `Tipos::CIDADES` (americana, santa-barbara-doeste, nova-odessa, sumare). Categorias: termos de `agenda_categoria` (cultura, curso-oficina, esporte, feira, festa, gastronomia, infantil, show, teatro).
- Publicidade identificada (CONAR): todo evento com nível ≠ `nenhum` mostra o selo **"Patrocinado"** no card, no destaque e na página.
- Destaque obedece período, categoria, gratuito/pago e busca; só a regra de cidade muda (regional em qualquer cidade; de cidade só com aquela cidade no filtro). Validade nunca passa da última ocorrência.
- Fuso: `wp_timezone()` (America/Sao_Paulo, sem horário de verão). Datas no banco em horário local `Y-m-d H:i:s`.
- Texto de interface em português do Brasil, i18n `agenda-maisblog`; tudo escapado na saída (`esc_html`, `esc_attr`, `esc_url`, `wp_json_encode` com `JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT`).
- Links informados pelo público: `rel="nofollow ugc noopener"` (já em `Formato::link_externo`; reutilizar).
- Bump `AGENDA_MAISBLOG_VERSAO` (e o cabeçalho `Version:`) para `0.3.0` na Task 8.
- Commits com `Co-Authored-By` conforme a sessão; nunca commitar `tokens.txt`, `.env` nem imagens soltas da raiz.

## Review Focus

1. **Vazamento por superfície nova:** evento pendente, rejeitado, privado, com senha, na lixeira, ou com a data cancelada aparecendo na grade mês/semana, nos destaques, no .ics, no JSON-LD ou no sitemap ⇒ nunca aparece; .ics/JSON-LD de não publicado = 404 igual a inexistente. Testes: Task 3 `test_grade_so_mostra_publicado`, Task 4 `test_destaque_so_de_publicado_e_nao_cancelado`, Task 5 `test_ics_de_nao_publicado_e_404`, Task 6 `test_sitemap_sem_pendente_privado_ou_com_senha`.
2. **Destaque fora do filtro:** destaque regional do mês que vem com filtro "hoje", destaque de Americana com filtro Sumaré, destaque com validade vencida, destaque cuja categoria/preço/busca não casa ⇒ não aparece no topo. Testes: Task 4.
3. **Datas na borda:** evento 22:00–02:00 (atravessa a meia-noite), evento de vários dias, mês que começa no sábado, último dia do mês, navegação de dezembro para janeiro ⇒ grade correta e .ics com horário certo (UTC = local + 3 h). Testes: Task 3 e Task 5.
4. **Injeção nas saídas novas:** título com `</script>`, `"`, quebra de linha, vírgula e ponto-e-vírgula ⇒ JSON-LD continua um único bloco válido; .ics com escape RFC 5545 (`\\`, `\;`, `\,`, `\n`) e sem CRLF injetado. Testes: Task 5 `test_ics_escapa_e_dobra_linhas`, Task 6 `test_json_ld_nao_quebra_com_script_no_titulo`.
5. **Cache servindo coisa errada:** WP Rocket guardando `/agenda/entrar|enviar|meus-eventos` (página pessoal) ou mantendo a lista antiga depois de aprovar/cancelar ⇒ páginas da comunidade nunca em cache; lista e evento limpos em `agenda_maisblog_conteudo_mudou`. Testes: Task 8 `test_paginas_da_comunidade_fora_do_cache`, `test_conteudo_mudou_limpa_evento_e_lista`.

---

## File Structure

```
docs/superpowers/design/
├── direcao-visual-agenda.md           NOVO (Task 1): tokens, fonte, componentes, decisões aprovadas
└── prototipo/index.html               NOVO (Task 1): protótipo clicável estático (dados fictícios)
wordpress/agenda-maisblog/
├── assets/agenda.css                  REESCRITO (Task 2): tokens + componentes
├── assets/agenda.js                   NOVO (Task 5): copiar link / compartilhar (progressivo, opcional)
├── includes/
│   ├── Consulta.php                   (Task 2 campos do item; Task 3 no_intervalo + where comum; Task 4 nível)
│   ├── Calendario.php                 NOVO (Task 3): montagem das grades (puro, sem HTML)
│   ├── Destaques.php                  NOVO (Task 4): quem vai ao topo para um filtro
│   ├── Ics.php                        NOVO (Task 5)
│   ├── Seo.php                        NOVO (Task 6): JSON-LD, sitemap, descrição
│   ├── Integracoes/Cache.php          NOVO (Task 8): WP Rocket
│   ├── Admin/PatrocinioMetabox.php    NOVO (Task 4): só o dono
│   ├── Admin/Configuracoes.php        NOVO (Task 8): contato público e cabeçalho de IP (só o dono)
│   ├── Vista/CalendarioVista.php      NOVO (Task 3)
│   └── (modificados) Publico.php · Patrocinio.php · Vista/ListaVista.php · Vista/EventoVista.php · Vista/Formato.php
│       · EventoDados.php · Lembretes.php · Comunidade/Upload.php · Comunidade/Login.php · Comunidade/Limite.php · Plugin.php
├── templates/parts/ card.php · filtros.php (mod.) · semana.php · visoes.php · destaque.php (NOVOS)
└── tests/ TestListaVista.php · TestCalendario.php · TestDestaques.php · TestPatrocinioMetabox.php · TestIcs.php
           · TestSeo.php · TestEndurecimento.php · TestCache.php · TestConfiguracoes.php (NOVOS) + existentes
docs/superpowers/plans/2026-12-09-agenda-lancamento-checklist.md   NOVO (Task 8)
docs/REVISAO-FINAL-PLANO3.md                                        (já escrito junto com este plano)
```

Dependências: 1 → 2 → 3, 4, 5; 2 → 6; 7 independente (pode ir a qualquer momento depois da 1); 3, 4, 5, 6, 7 → 8.

---

### Task 1: Direção visual e protótipo clicável — PORTÃO DO DONO

**Files:**
- Create: `docs/superpowers/design/direcao-visual-agenda.md`, `docs/superpowers/design/prototipo/index.html`

**Interfaces:**
- Produces (para as Tasks 2–5, gravado no `direcao-visual-agenda.md`): lista de tokens CSS `--agenda-*` com valores; fonte (família + fallback + pesos; carregamento: arquivo local em `assets/fonts/` ou pilha do sistema — nunca Google Fonts por CDN sem decisão do dono, LGPD); cor de cada uma das 9 categorias (fundo + texto, contraste medido); nomes BEM dos componentes (`agenda__card`, `agenda__card-data`, `agenda__semana`, `agenda__visoes`, `agenda__destaque`, `agenda__grade`, `agenda__selo--patrocinado`, …); quantos destaques no topo; primeiro dia da semana nas grades.

- [ ] **Step 1:** Ler o briefing e as 4 referências (`docs/superpowers/design/referencias/*.png`). Escrever `direcao-visual-agenda.md`: princípio (clean e atrativo, mobile primeiro), tokens, tipografia proposta **com o motivo**, cores por categoria com a razão de contraste de cada par (calcular; mínimo 4,5:1), espaçamentos, raios, estados (foco, hover, vazio, cancelado, encerrado, gratuito, patrocinado).
- [ ] **Step 2:** Construir `prototipo/index.html` autocontido (CSS e JS inline, dados fictícios de Americana/SBO/Nova Odessa/Sumaré, sem rede externa), com troca de telas: (a) lista: botões de cidade, faixa da semana (7 dias, toque escolhe o dia, rola na horizontal no celular), destaque no topo (até a quantidade proposta), cartões com data grande sobre a foto, selo "Gratuito", selo "Patrocinado", cor da categoria, alternador Lista · Mês · Semana; (b) mês: grade com até 3 eventos por dia e "+N"; (c) semana: 7 colunas no desktop, dias empilhados no celular; (d) página do evento: hero, bloco de data, próximas datas, local com mapa, ingresso, "Adicionar ao calendário", compartilhar (WhatsApp, copiar link); (e) estados: vazio, cancelado, encerrado. Conferir em 375 px e em 1280 px.
- [ ] **Step 3:** Publicar o protótipo como artefato privado (ferramenta `claude-artifacts`, `publish_files` com o `index.html`; chamar `guide` antes) e mandar o link ao dono junto com as perguntas: (1) fonte; (2) cores das categorias; (3) quantos destaques no topo e rodízio (proposta: até 3, rodízio diário estável); (4) semana começa no domingo ou na segunda; (5) R4 — depois do primeiro acesso ir direto para "Enviar evento" em vez de "Meus eventos (em breve)"; (6) R5 — mostrar o motivo da rejeição na tela de edição do evento rejeitado.
- [ ] **Step 4: PARAR.** Não começar a Task 2 sem a aprovação. Ao receber, registrar no topo de `direcao-visual-agenda.md`: "Aprovado pelo dono em DD/MM/AAAA" + as respostas (1)–(6) e os ajustes pedidos; aplicar os ajustes no protótipo.
- [ ] **Step 5: Commit** `docs(agenda): direcao visual e prototipo aprovados (plano 3, task 1)`

---

### Task 2: Tokens, cartão, faixa da semana e alternador de visões (lista)

**Files:**
- Modify: `assets/agenda.css` (reescrever com os tokens aprovados), `templates/parts/card.php`, `templates/parts/filtros.php`, `includes/Vista/ListaVista.php`, `includes/Vista/Formato.php`, `includes/Consulta.php` (`item()`), `includes/Publico.php` (`filtros_da_requisicao`)
- Create: `templates/parts/semana.php`, `templates/parts/visoes.php`, `tests/TestListaVista.php`
- Se aprovado R4: `includes/Comunidade/Links.php` (`normalizar_volta` cai em `Links::enviar()`), testes que fixam o padrão antigo (`grep -rn "meus_eventos()" tests`). Se aprovado R5: `includes/Vista/EnvioVista.php` mostra `_agenda_motivo_rejeicao` (escapado) na edição de evento `agenda_rejeitado` do próprio autor.

**Interfaces:**
- Consumes: decisões da Task 1.
- Produces:
  - `Consulta::item()` ganha `categoria` (slug ou `''`), `categoria_nome`, `dia` (`Y-m-d` do início). Nenhum campo existente muda.
  - `Publico::filtros_da_requisicao()` aceita `visao` ∈ `lista|mes|semana` (outro valor ⇒ ausente = lista), `mes` (`Y-m`, válido estrito) e `semana` (`Y-m-d`, válido estrito). Esses três NÃO vão para `Consulta`.
  - `Formato::url_lista( ?string $cidade, array $args )` passa a preservar `visao`, `mes`, `semana`.
  - Partes: `semana.php` (variáveis `$f`, `$cidade`, `$hoje` `Y-m-d`), `visoes.php` (`$f`, `$cidade`).

- [ ] **Step 1: Testes que falham** em `TestListaVista`: `test_card_tem_bloco_de_data_dia_e_mes` (ex.: `20` e `dez` para 2026-12-20); `test_card_tem_classe_da_categoria` (`agenda__card--cat-show`); `test_card_sem_categoria_nao_quebra`; `test_selo_gratuito_e_preco`; `test_faixa_da_semana_tem_7_dias_a_partir_de_hoje` (7 links `periodo=intervalo&de=D&ate=D`, cidade preservada no caminho); `test_dia_escolhido_marcado_com_aria_current`; `test_alternador_preserva_filtros_e_marca_visao_atual` (`aria-current="page"`); `test_visao_invalida_vira_lista`; `test_mes_e_semana_invalidos_sao_ignorados` (`2026-13`, `2026-02-30`); `test_item_da_consulta_traz_categoria_e_dia`. Se R4/R5 aprovados: `test_depois_do_perfil_vai_para_enviar`, `test_edicao_de_rejeitado_mostra_o_motivo_escapado` (motivo com `<b>` sai como texto).
- [ ] **Step 2: Rodar** `$T --filter 'TestListaVista|TestPublico|TestConsulta'` → FAIL nos novos.
- [ ] **Step 3: Implementar.** CSS só com tokens (`var(--agenda-*)`); nenhum valor de cor solto fora do bloco de tokens. Cartão: data grande sobre a foto (ou sobre fundo da categoria quando não há capa), título, horário, local · cidade, selos. Faixa da semana: `<nav aria-label="Dias da semana">`, rolagem horizontal com `scroll-snap` no celular. Alternador: links (não botões JS). Fonte conforme a Task 1 (se arquivo local, `@font-face` com `font-display: swap` em `assets/fonts/`).
- [ ] **Step 4: Rodar** `$T` (suíte completa) → PASS. Conferir ao vivo em http://localhost:8888/agenda/ em 375 px e 1280 px contra o protótipo.
- [ ] **Step 5: Commit** `feat(agenda): visual da lista - tokens, cartao, faixa da semana e alternador`

---

### Task 3: Calendário mês e semana

**Files:**
- Create: `includes/Calendario.php`, `includes/Vista/CalendarioVista.php`, `tests/TestCalendario.php`
- Modify: `includes/Consulta.php`, `includes/Vista/ListaVista.php` (desvia para `CalendarioVista` quando `visao` ≠ lista), `assets/agenda.css`

**Interfaces:**
- Consumes: `visao`, `mes`, `semana` (Task 2); `Consulta::item()`.
- Produces:
  - `Consulta::no_intervalo( array $f, string $ini, string $fim, int $limite = 500 ): array` → `{itens: array, total: int, cortado: bool}`; mesmos filtros de `ocorrencias()` (cidade, categoria, preco, q, local), ignora `periodo/de/ate/pagina`. Extrair o montador de WHERE para `public static function condicoes( array $f, string $ini, string $fim ): ?array` (`@internal`: só `Consulta`, `Calendario` e `Destaques` usam; devolve os fragmentos SQL já preparados; null = filtro impossível ⇒ vazio), usado por `ocorrencias()` e `no_intervalo()`. `ocorrencias()` não muda de comportamento (os testes atuais provam).
  - `Calendario::mes( string $ym, array $f, \DateTimeImmutable $agora ): array` → `{inicio: Y-m-d, semanas: array<array<dia>>, anterior: Y-m, proximo: Y-m, cortado: bool}`; `dia` = `{data: Y-m-d, do_mes: bool, hoje: bool, itens: array}`.
  - `Calendario::semana( string $ymd, array $f, \DateTimeImmutable $agora ): array` → `{dias: array<dia> (7), anterior: Y-m-d, proximo: Y-m-d, cortado: bool}`.
  - `Calendario::dias_da_ocorrencia( string $inicio, string $fim ): string[]` — datas `Y-m-d` em que a ocorrência aparece.
  - Primeiro dia da semana: o aprovado na Task 1 (constante `Calendario::PRIMEIRO_DIA`, 0 = domingo, 1 = segunda).

Regras: a ocorrência aparece em cada data de `date(inicio)` até `date(fim)`, **exceto** a data final quando `fim` termina antes das 06:00 (madrugada: 22:00–02:00 aparece só no dia do início). Mês sem `mes` válido ⇒ mês atual; navegação limitada a 12 meses para trás e 12 para frente de `agora` (fora disso ⇒ mês atual), links de navegação com `rel="nofollow"`. Célula mostra até 3 eventos e "+N mais" com link para a lista daquele dia (`periodo=intervalo&de=D&ate=D`). `cortado` = o limite de 500 foi atingido (a vista avisa "Mostrando parte dos eventos; use os filtros").

- [ ] **Step 1: Testes que falham** (`TestCalendario`): `test_mes_dezembro_2026_tem_semanas_completas` (primeira célula e última conforme `PRIMEIRO_DIA`; 2026-12-01 é terça); `test_dias_fora_do_mes_marcados`; `test_evento_madrugada_so_no_dia_do_inicio` (22:00→02:00); `test_evento_de_tres_dias_aparece_nos_tres`; `test_navegacao_dezembro_para_janeiro_e_volta`; `test_mes_alem_de_12_meses_vira_mes_atual`; `test_grade_so_mostra_publicado` (pendente, privado, com senha, lixeira, data cancelada e evento cancelado não aparecem); `test_filtros_de_cidade_categoria_preco_e_busca_valem_na_grade`; `test_celula_mostra_3_e_mais_n_com_link_do_dia`; `test_semana_tem_7_dias_e_navega`; `test_limite_marca_cortado` (filtro `agenda_maisblog_calendario_limite` = 2); `test_no_intervalo_e_ocorrencias_dao_o_mesmo_where` (mesmos filtros ⇒ mesmos IDs); `test_vista_mes_tem_tabela_acessivel` (`<table>` com `<caption>` e `<th scope="col">`, ou grade com `role="grid"` — conforme a Task 1).
- [ ] **Step 2: Rodar** `$T --filter 'TestCalendario|TestConsulta'` → FAIL.
- [ ] **Step 3: Implementar.** `Calendario` não gera HTML (só arrays); `CalendarioVista::mes(array $f): string` e `::semana(array $f): string` usam `Formato::parte`. No celular a semana vira lista de dias empilhados (CSS).
- [ ] **Step 4: Rodar** `$T` → PASS; conferir ao vivo `/agenda/?visao=mes` e `/agenda/americana/?visao=semana`.
- [ ] **Step 5: Commit** `feat(agenda): calendario em grade mensal e semanal`

---

### Task 4: Níveis de destaque (patrocinado / cidade / regional)

**Files:**
- Create: `includes/Destaques.php`, `includes/Admin/PatrocinioMetabox.php`, `templates/parts/destaque.php`, `tests/TestDestaques.php`, `tests/TestPatrocinioMetabox.php`
- Modify: `includes/Patrocinio.php`, `includes/Consulta.php` (`item()` ganha `patrocinado`), `templates/parts/card.php`, `includes/Vista/ListaVista.php`, `includes/Vista/CalendarioVista.php`, `includes/Vista/EventoVista.php` (selo), `includes/Plugin.php`

**Interfaces:**
- Consumes: metas já registradas em `Tipos.php`: `_agenda_nivel_patrocinio` (`nenhum|patrocinado|destaque_cidade|destaque_regional`), `_agenda_patrocinio_ate` (data `Y-m-d`), `_agenda_patrocinio_obs`; `Patrocinio::e_dono`, `Patrocinio::pode_ver`; `Consulta::condicoes` (Task 3).
- Produces:
  - `Patrocinio::nivel_efetivo( int $evento_id, \DateTimeImmutable $agora ): string` — o nível gravado; `nenhum` se `ate` < hoje. A restrição (`Patrocinio::restrito`) NÃO muda com a validade (o evento continua só do dono — decisão 14a).
  - `Destaques::para( array $f, \DateTimeImmutable $agora ): array` — itens no formato de `Consulta::item()` (uma ocorrência por evento: a próxima dentro do filtro), no máximo `Destaques::MAXIMO` (valor aprovado na Task 1; filtro `agenda_maisblog_destaques_maximo`).
  - `PatrocinioMetabox::salvar( int $post_id, array $post, int $ator ): bool` — grava nível/validade/observação.
  - Log: `Log::registrar( $ator, 'patrocinio', 'evento', $id, [ 'nivel' => …, 'ate' => … ] )` (sem a observação).

Regras de `Destaques::para`: só eventos com `nivel_efetivo` ∈ {`destaque_regional`, `destaque_cidade`}; regional entra com qualquer cidade no filtro; de cidade só quando `$f['cidade']` é a cidade do evento; precisa ter ocorrência dentro do intervalo do filtro e casar categoria/preço/busca (mesmas condições de `Consulta`); regional antes de cidade; rodízio estável por dia: ordenar por `md5( Y-m-d de agora . '|' . evento_id )` dentro de cada nível (mesma ordem o dia todo, boa para cache). O destaque **também** continua na lista normal (o topo é vitrine, não remoção). Ao salvar, `ate` acima da última ocorrência é reduzido a ela; `ate` vazio = até a última ocorrência.

Metabox: aparece e salva **só** para `Patrocinio::e_dono( $ator )` (nonce próprio `agenda_patrocinio_<id>`); para os outros não aparece e POST forjado não grava. REST/XML-RPC/campos personalizados já não gravam (metas registradas com `show_in_rest => false` e `auth_callback => __return_false` em `Tipos.php`); o teste só fixa isso.

- [ ] **Step 1: Testes que falham.** `TestDestaques`: `test_regional_aparece_em_todas_as_cidades`; `test_destaque_de_cidade_so_com_a_cidade_no_filtro`; `test_destaque_do_mes_que_vem_nao_aparece_com_filtro_hoje`; `test_destaque_vencido_nao_aparece` (`ate` ontem); `test_destaque_obedece_categoria_preco_e_busca`; `test_destaque_so_de_publicado_e_nao_cancelado`; `test_regional_antes_de_cidade_e_maximo_respeitado`; `test_rodizio_estavel_no_mesmo_dia_e_muda_em_outro` (com 5 regionais e máximo 3); `test_patrocinado_nao_vai_ao_topo_mas_tem_selo`; `test_card_e_pagina_mostram_selo_patrocinado_nos_tres_niveis`; `test_destaque_aparece_no_topo_da_lista_e_das_grades`. `TestPatrocinioMetabox`: `test_so_o_dono_ve_a_caixa`; `test_curador_e_admin_sem_cap_nao_gravam_por_post_forjado`; `test_nonce_invalido_nao_grava`; `test_validade_reduzida_a_ultima_ocorrencia`; `test_nivel_invalido_vira_nenhum`; `test_log_sem_observacao`; `test_rest_nao_altera_nivel_para_nao_dono`.
- [ ] **Step 2: Rodar** `$T --filter 'TestDestaques|TestPatrocinioMetabox'` → FAIL.
- [ ] **Step 3: Implementar.** Selo com texto "Patrocinado" (classe `agenda__selo--patrocinado`), legível sem cor.
- [ ] **Step 4: Rodar** `$T` → PASS; conferir ao vivo: dono marca um evento como destaque regional e outro como destaque de Americana; visitante vê o topo certo em `/agenda/`, `/agenda/americana/` e `/agenda/sumare/`.
- [ ] **Step 5: Commit** `feat(agenda): niveis de destaque e caixa de patrocinio do dono`

---

### Task 5: Página do evento, "Adicionar ao calendário" (.ics) e compartilhar

**Files:**
- Create: `includes/Ics.php`, `assets/agenda.js`, `tests/TestIcs.php`
- Modify: `includes/Vista/EventoVista.php` (hero, bloco de data, selos, próximas datas, ações), `includes/Publico.php` (rota e entrega do .ics; enfileirar `agenda.js` só na página do evento), `assets/agenda.css`, `tests/TestPublico.php` ou `tests/TestEventoVista.php`

**Interfaces:**
- Consumes: `Consulta::evento_visivel`, `Ocorrencias::do_evento( int, bool $so_futuras )`, `Formato::endereco`.
- Produces:
  - Rota `^agenda/evento/([^/]+)/ics/?$` → `index.php?agenda_evento=$matches[1]&agenda_ics=1` (`agenda_ics` em `query_vars`; aceito só quando a regra casada é essa, como `sanear_requisicao` já faz com as outras).
  - `Ics::evento( int $evento_id, \DateTimeImmutable $agora ): ?string` — `null` se não visível ou sem ocorrência futura não cancelada.
  - `Ics::url( int $evento_id ): string`.
  - Entrega: `Content-Type: text/calendar; charset=utf-8`, `Content-Disposition: attachment; filename="<slug>.ics"`, `X-Robots-Tag: noindex`; `null` ⇒ 404 do tema (mesmo de inexistente).

Formato .ics (RFC 5545): `BEGIN:VCALENDAR`, `VERSION:2.0`, `PRODID:-//maisblog//agenda//PT-BR`, `CALSCALE:GREGORIAN`, `METHOD:PUBLISH`; um `VEVENT` por ocorrência futura não cancelada (teto 50): `UID:agenda-<ocorrencia_id>@<host do site>`, `DTSTAMP` (UTC), `DTSTART`/`DTEND` em UTC com `Z` (local → UTC via `wp_timezone()`), `SUMMARY`, `LOCATION` (nome do local, endereço), `URL` (permalink), `DESCRIPTION` (texto puro, até 500 caracteres); escape de `\` `;` `,` e quebra de linha como `\n`; linhas terminadas em CRLF e dobradas a 75 octetos sem partir caractere UTF-8; evento cancelado inteiro ⇒ sem .ics (null).

Página: hero com capa, bloco de data (próxima data), selos (Patrocinado, Gratuito, Cancelado, Encerrado), "Adicionar ao calendário" (link para o .ics; oculto se `Ics::evento` = null), compartilhar: link `https://wa.me/?text=<título + URL codificados>` e botão "Copiar link" (JS progressivo; sem JS o botão não aparece).

- [ ] **Step 1: Testes que falham** (`TestIcs`): `test_ics_tem_um_vevent_por_ocorrencia_futura`; `test_ics_horario_em_utc` (20:00 local ⇒ `T230000Z`); `test_ics_madrugada_termina_no_dia_seguinte`; `test_ics_sem_datas_canceladas_nem_passadas`; `test_ics_de_evento_cancelado_e_null`; `test_ics_de_nao_publicado_e_404` (pendente, rejeitado, privado, com senha, inexistente: mesma resposta via `go_to`/rota); `test_ics_escapa_e_dobra_linhas` (título `Show; com, vírgula \ e` + quebra de linha; toda linha ≤ 75 octetos; nenhum CR/LF solto dentro de valor); `test_uid_estavel`; `test_rota_ics_nao_e_sequestrada_por_query_string` (`?agenda_ics=1` em outra URL não entrega .ics). Página: `test_pagina_tem_link_do_ics_e_compartilhar_whatsapp_codificado`; `test_sem_ics_sem_botao`; `test_selo_patrocinado_na_pagina`.
- [ ] **Step 2: Rodar** `$T --filter 'TestIcs|TestPublico'` → FAIL.
- [ ] **Step 3: Implementar.**
- [ ] **Step 4: Rodar** `$T` → PASS; ao vivo: baixar o .ics de um evento e importar no Google Agenda (ou conferir o arquivo) — horário certo.
- [ ] **Step 5: Commit** `feat(agenda): pagina do evento com .ics e compartilhar`

---

### Task 6: SEO — JSON-LD de evento, sitemap e descrição

**Files:**
- Create: `includes/Seo.php`, `tests/TestSeo.php`
- Modify: `includes/Publico.php` (tirar a exclusão do sitemap do núcleo para `agenda_evento`/`agenda_local`, `fora_do_sitemap`), `includes/Plugin.php`

**Interfaces:**
- Consumes: `Consulta::evento_visivel`, `Publico::local_visivel`, `Ocorrencias::do_evento`, `Formato::endereco`, `Patrocinio::nivel_efetivo` (não entra no JSON-LD).
- Produces:
  - `Seo::json_ld( int $evento_id, \DateTimeImmutable $agora ): ?array` — `null` se não visível. Impressão em `wp_head` só na página do evento, como `<script type="application/ld+json">` com `wp_json_encode( $dados, JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES )`.
  - `Seo::descricao( int $evento_id ): string` — até 155 caracteres do texto (data · local · cidade + início da descrição); impressa como `<meta name="description">` **só se o AIOSEO não estiver ativo** (`! defined( 'AIOSEO_VERSION' )`); com AIOSEO, nada (ele gera a dele; conferir no lançamento).
  - Sitemap do núcleo: `agenda_evento` e `agenda_local` de volta, com `wp_sitemaps_posts_query_args` forçando `post_status = publish` e `has_password = false` para esses dois tipos.

JSON-LD (`schema.org/Event`): `@context`, `@type: Event`, `name`, `description` (texto puro), `startDate`/`endDate` da próxima ocorrência (ou da última, se encerrado) em ISO 8601 com fuso (`2026-12-20T20:00:00-03:00`), `eventStatus` (`https://schema.org/EventCancelled` se `_agenda_cancelado`, senão `EventScheduled`), `eventAttendanceMode: OfflineEventAttendanceMode`, `location` (`Place` com `name` e `PostalAddress`: `streetAddress`, `addressLocality` = cidade, `addressRegion: SP`, `postalCode`, `addressCountry: BR`), `image` (URL da capa, se houver), `url`, `offers` (gratuito ⇒ `price: 0`, `priceCurrency: BRL`; pago ⇒ número extraído de `_agenda_preco` quando houver um claro, senão sem `price`; `url` = link do ingresso, se houver). Sem dados pessoais (nada de `enviado_por_*`, organizador pessoa física).

- [ ] **Step 1: Testes que falham** (`TestSeo`): `test_json_ld_campos_basicos_e_fuso`; `test_json_ld_cancelado`; `test_json_ld_gratuito_preco_zero`; `test_json_ld_preco_texto_sem_numero_sem_price`; `test_json_ld_nao_quebra_com_script_no_titulo` (título `</script><script>alert(1)</script>` ⇒ um só `<script type="application/ld+json">` e `json_decode` do conteúdo devolve o título original); `test_json_ld_sem_dados_pessoais`; `test_json_ld_nao_sai_em_nao_publicado`; `test_sitemap_lista_evento_e_local_publicados`; `test_sitemap_sem_pendente_privado_ou_com_senha`; `test_descricao_so_sem_aioseo` (simular com constante em processo separado ou filtro `agenda_maisblog_aioseo_ativo`).
- [ ] **Step 2: Rodar** `$T --filter TestSeo` → FAIL.
- [ ] **Step 3: Implementar.**
- [ ] **Step 4: Rodar** `$T` → PASS; ao vivo: `curl -s http://localhost:8888/wp-sitemap.xml` lista os provedores; validar o JSON-LD de um evento copiando-o no validador do schema.org (opcional, manual).
- [ ] **Step 5: Commit** `feat(agenda): json-ld de evento, sitemap e descricao`

---

### Task 7: Endurecimentos registrados nos Planos 1–2

**Files:**
- Create: `tests/TestEndurecimento.php`
- Modify: `includes/Comunidade/Login.php`, `includes/EventoDados.php`, `includes/Comunidade/Upload.php`, `includes/Lembretes.php`, `includes/Comunidade/Limite.php`, `includes/Plugin.php` (ganchos)

**Interfaces:**
- Consumes: `Organizador::sem_senha( int $id ): bool`, `Organizador::bloqueado( int $id ): bool`, `Upload::estranhos`, `Patrocinio::pode_ver`, `Emails::lembrete`.
- Produces (nenhuma assinatura pública nova além de):
  - `EventoDados::versao()` passa a incluir `md5( post_title . '|' . post_content . '|' . _thumbnail_id )` no token (Task 13 M5: Quick Edit e troca de capa por AJAX invalidam o link "Aprovar" antigo).
  - `Login::recusar_senha_do_organizador( $confere, $senha, $hash, $user_id )` no filtro `check_password` (prioridade 10): devolve `false` quando `Organizador::sem_senha( $user_id )` ou `Organizador::bloqueado( $user_id )` (oráculo de tempo da 8b-p2). Manter as defesas atuais; só acrescentar.
  - `Upload::guardar_destaque_ajax()` em `wp_ajax_set-post-thumbnail` (prioridade 0): se o `thumbnail_id` for upload da comunidade estranho ao evento (`Upload::estranhos`) ou o evento não for visível ao usuário (`Patrocinio::pode_ver`), responde `wp_send_json_error` / `wp_die( -1 )` como o núcleo faz sem permissão.

Itens:
1. `check_password` para organizador (timing).
2. `versao` com título/conteúdo/capa.
3. `set-post-thumbnail` não devolve HTML de anexo alheio.
4. `Lembretes::candidatos`: tirar o `LIMIT 200` antes do filtro por destinatário (percorrer em lotes de `Cron::lote()` até o fim, teto 2000).
5. Capa mínima 800×450 conferida **depois** da rotação EXIF (`Upload::processar`).
6. `Limite`: falha ao gravar no banco ⇒ recusa (fecha), não libera.

- [ ] **Step 1: Testes que falham** (`TestEndurecimento`): `test_check_password_falso_para_organizador_e_verdadeiro_para_curador`; `test_versao_muda_com_titulo_conteudo_e_capa`; `test_ajax_destaque_recusa_upload_alheio` e `test_ajax_destaque_de_evento_restrito_para_nao_dono`; `test_lembrete_do_dono_inclui_restrito_mesmo_com_300_nao_restritos_antes`; `test_capa_rotacionada_que_fica_estreita_e_recusada` (JPEG 800×450 com EXIF Orientation 6); `test_limite_fecha_quando_o_banco_falha` (filtro `query` devolvendo erro para o UPDATE/INSERT do contador).
- [ ] **Step 2: Rodar** `$T --filter TestEndurecimento` → FAIL.
- [ ] **Step 3: Implementar** um item por vez, rodando o teste dele.
- [ ] **Step 4: Rodar** `$T` → PASS (todos os testes existentes de login/upload/curadoria/lembretes continuam verdes).
- [ ] **Step 5: Commit** `fix(agenda): endurecimentos registrados (senha do organizador, versao, destaque ajax, lembrete, exif, limite)`

---

### Task 8: Preparação do lançamento (código + checklist) — sem tocar o site

**Files:**
- Create: `includes/Integracoes/Cache.php`, `includes/Admin/Configuracoes.php`, `tests/TestCache.php`, `tests/TestConfiguracoes.php`, `docs/superpowers/plans/2026-12-09-agenda-lancamento-checklist.md`
- Modify: `includes/Plugin.php`, `agenda-maisblog.php` (versão `0.3.0`), `docs/CHECKPOINT.md`, `docs/superpowers/plans/2026-11-28-agenda-CHECKPOINT.md`

**Interfaces:**
- Consumes: ação `agenda_maisblog_conteudo_mudou( int $evento_id )`; filtros `agenda_maisblog_contato_email`, `agenda_maisblog_contato_whatsapp`, `agenda_maisblog_ip`.
- Produces:
  - `Cache::uris_fora_do_cache( array $uris ): array` no filtro `rocket_cache_reject_uri` (acrescenta `/agenda/(entrar|enviar|meus-eventos)/(.*)` e `/agenda/evento/(.*)/ics/?`).
  - `Cache::limpar( int $evento_id ): void` na ação `agenda_maisblog_conteudo_mudou`: se existir `rocket_clean_post`, limpa o evento, o local e `/agenda/` + as 4 páginas de cidade (`rocket_clean_files`); sem WP Rocket, não faz nada. As páginas da comunidade já mandam cabeçalhos sem cache e `DONOTCACHEPAGE` (`Paginas::sem_cache`); a exclusão no WP Rocket é a segunda camada.
  - Página "Agenda › Configurações" (só `Patrocinio::e_dono`): opções `agenda_maisblog_contato_email` (e-mail válido), `agenda_maisblog_contato_whatsapp` (só dígitos, 10–13), `agenda_maisblog_cabecalho_ip` ∈ {`REMOTE_ADDR`, `HTTP_CF_CONNECTING_IP`, `HTTP_X_REAL_IP`, `HTTP_X_FORWARDED_FOR`} (padrão `REMOTE_ADDR`); os filtros existentes passam a ler essas opções quando preenchidas (`X-Forwarded-For` ⇒ primeiro IP válido da lista).

- [ ] **Step 1: Testes que falham:** `TestCache`: `test_paginas_da_comunidade_fora_do_cache`; `test_conteudo_mudou_limpa_evento_e_lista` (funções `rocket_*` falsas definidas no teste, contando chamadas); `test_sem_wp_rocket_nada_acontece`. `TestConfiguracoes`: `test_so_o_dono_ve_e_salva`; `test_email_invalido_nao_salva`; `test_whatsapp_normalizado`; `test_contato_usa_a_opcao`; `test_ip_pelo_cabecalho_escolhido` (inclui `X-Forwarded-For: lixo, 203.0.113.9` ⇒ `203.0.113.9`); `test_cabecalho_fora_da_lista_ignorado`.
- [ ] **Step 2: Rodar** `$T --filter 'TestCache|TestConfiguracoes'` → FAIL. **Step 3: Implementar.** **Step 4: Rodar** `$T` → PASS.
- [ ] **Step 5: Escrever `2026-12-09-agenda-lancamento-checklist.md`** (roteiro para a sessão de instalação, que só acontece com autorização do dono): backup (arquivos + banco) e plano de volta; versões (WordPress, PHP ≥ 8.1, GD com WebP, fileinfo, `upload_max_filesize` ≥ 5M, `post_max_size` ≥ 26M, memória); conflitos a conferir ANTES de ativar: página `/agenda/` existente, rotas do The Events Calendar, Elementor Theme Builder (`template_include`), AIOSEO (sitemap, títulos, descrição), colação do banco (busca sem acento); como gerar o zip (sem `tests/`, `vendor/`, `.wp-env.json`, `phpunit.xml.dist`, `composer.*`); ativar, salvar links permanentes; Configurações: contato, cabeçalho de IP (descobrir qual a Hostinger envia com um teste de `$_SERVER`); WP Rocket (exclusões conferidas, limpar cache); `DISABLE_WP_CRON` + cron do sistema de hora em hora; WP Mail SMTP entregando; uploads sem listagem (`curl -I …/wp-content/uploads/AAAA/MM/` = 403); papéis: lista de curadores do dono, cap `agenda_patrocinio` só no usuário do dono; **2FA da equipe** com Wordfence Login Security (instalar só com autorização, exigir para administrator, editor e agenda_curador); texto do aviso de privacidade; teste de fumaça (o roteiro ao vivo da revisão do Plano 2: código → envio com foto → aprovar → `/agenda/`; rejeitar; evento pago invisível para curador comum; .ics; grade; destaque); migração do evento existente e desativação do TEC só com autorização; prazos LGPD (rotinas de 24 m e 12 m antes de 12 meses do lançamento).
- [ ] **Step 6:** Atualizar `docs/CHECKPOINT.md` (máx. 25 linhas: Plano 3 pronto, aguardando revisão final no Opus e depois autorização para instalar) e o checklist acumulado do CHECKPOINT longo.
- [ ] **Step 7: Commit** `feat(agenda): integracao com cache, configuracoes do dono e checklist de lancamento (0.3.0)`

**PARAR.** Próximo passo: revisão final em sessão nova no Opus (`docs/REVISAO-FINAL-PLANO3.md`). A instalação é outra sessão, só com autorização explícita do dono.
