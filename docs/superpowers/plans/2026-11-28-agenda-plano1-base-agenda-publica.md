# Agenda +blog — Plano 1: Base + Agenda Pública — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Plugin WordPress `agenda-maisblog` com eventos, locais, cidades, categorias, recorrência, agenda pública filtrável, página de evento/local e cadastro de eventos pelo curador no painel (gratuitos; pagos só com `agenda_patrocinio`), com registro de ações.

**Architecture:** Plugin próprio, sem dependência do The Events Calendar. Evento e local são post types; cidade e categoria são taxonomias; datas ficam na tabela `{prefix}agenda_ocorrencias` (uma linha por data) e toda leitura pública passa por uma única classe (`Consulta`). Telas públicas são rotas próprias sob `/agenda/` com templates do plugin envoltos no header/footer do tema (Hello Elementor).

**Tech Stack:** PHP 8.2, WordPress 7.1 (mínimo 6.9), PHPUnit 9.6 + yoast/phpunit-polyfills 2.x, `@wordpress/env` (Docker) para ambiente local e testes.

**Spec:** `docs/superpowers/specs/2026-11-28-agenda-comunidade-design.md`

**Planos seguintes (fora deste):** Plano 2 — login sem senha, formulário público, fila de curadoria, edição pendente, e-mails. Plano 3 — patrocínio/destaques, calendário mês/semana, .ics, JSON-LD, sitemap, WP Rocket, visual definitivo, migração do evento do TEC, instalação em produção.

## Global Constraints

- Código em `wordpress/agenda-maisblog/` neste repositório; namespace PHP `MaisBlog\Agenda`; text domain `agenda-maisblog`; prefixo de hooks/options/meta `agenda_` (meta privadas `_agenda_`).
- Cabeçalho do plugin: `Requires at least: 6.9`, `Requires PHP: 8.1`.
- Fuso: sempre `wp_timezone()` (o site é `America/Sao_Paulo`); datas no banco em horário local do site, formato `Y-m-d H:i:s`.
- Cidades fixas, exatamente: `Americana` (slug `americana`), `Santa Bárbara d'Oeste` (`santa-barbara-doeste`), `Nova Odessa` (`nova-odessa`), `Sumaré` (`sumare`).
- Categorias iniciais: Show, Teatro, Festa, Infantil, Gastronomia, Esporte, Cultura, Curso/Oficina, Feira.
- Todas as URLs públicas sob `/agenda/` (`/evento/` e `/eventos/` pertencem ao The Events Calendar, ativo em produção).
- Capabilities: `agenda_curar` (papel `agenda_curador` + `administrator` + `editor`); `agenda_patrocinio` **nunca** em papel — só concedida ao usuário via `$user->add_cap()`.
- Limite de recorrência: última ocorrência ≤ primeira + 12 meses.
- Descrição de evento em texto puro (`sanitize_textarea_field`); links externos renderizados com `rel="nofollow ugc"`.
- **Nada é instalado/ativado em produção neste plano.** Todo teste roda no wp-env local. Não alterar o plugin Novamira nem o The Events Calendar.
- Toda ação de curador grava em `{prefix}agenda_log`.

## Review Focus

1. Evento que cruza a meia-noite (show 22h–02h) → fim no dia seguinte, aparece em "hoje" do dia em que começa. Teste na Task 3.
2. "Hoje" consultado às 23h50 e às 00:10 respeita o fuso do site, não UTC. Teste na Task 5.
3. Evento com todas as datas canceladas → continua com página (selo Cancelado), mas não aparece na listagem por período. Teste na Task 5.
4. Busca sem acento/caixa ("musica" acha "Música ao vivo"). Teste na Task 5.
5. Regerar a série (curador muda o horário) não "descancela" datas já canceladas. Teste na Task 4.

---

## File Structure

```
wordpress/agenda-maisblog/
├── agenda-maisblog.php            cabeçalho, constantes, require, hooks de ativação
├── composer.json / phpunit.xml.dist / .wp-env.json / .gitignore
├── includes/
│   ├── Plugin.php                 liga todos os hooks
│   ├── Instalador.php             tabelas, papéis/caps, termos iniciais
│   ├── Tipos.php                  post types, taxonomias, status, meta, rewrites
│   ├── Recorrencia.php            regra → lista de datas (PHP puro)
│   ├── Ocorrencias.php            CRUD da tabela de ocorrências
│   ├── Periodo.php                "hoje", "fim-de-semana"… → intervalo
│   ├── Consulta.php               ÚNICA leitura pública
│   ├── Log.php                    registro de ações
│   ├── Locais.php                 mesclar locais
│   ├── Cron.php                   tarefa diária
│   ├── Publico.php                rotas /agenda/*, template_include, 404 de não publicado
│   └── Admin/
│       ├── EventoMetabox.php      campos do evento + regras de salvar
│       └── LocalMetabox.php       campos do local + ação mesclar
├── templates/  agenda.php · evento.php · local.php · parts/card.php · parts/filtros.php
├── assets/     agenda.css · admin.js
└── tests/      bootstrap.php · Test*.php
```

---

### Task 1: Esqueleto, ambiente de testes, instalação (tabelas, papéis, termos)

**Files:**
- Create: `wordpress/agenda-maisblog/agenda-maisblog.php`, `includes/Plugin.php`, `includes/Instalador.php`, `composer.json`, `phpunit.xml.dist`, `.wp-env.json`, `.gitignore`, `tests/bootstrap.php`, `tests/TestInstalador.php`

**Interfaces:**
- Produces: `Instalador::ativar(): void` (idempotente); `Instalador::tabela_ocorrencias(): string`; `Instalador::tabela_log(): string`; constantes `AGENDA_MAISBLOG_VERSAO`, `AGENDA_MAISBLOG_DIR`, `AGENDA_MAISBLOG_URL`; `Plugin::iniciar(): void`.

- [ ] **Step 1: Ambiente.** `.wp-env.json` = `{"core": null, "phpVersion": "8.2", "plugins": ["."]}`. `composer.json` com dev-deps `phpunit/phpunit:^9.6`, `yoast/phpunit-polyfills:^2.0`. `phpunit.xml.dist` aponta para `tests/`, bootstrap `tests/bootstrap.php`, que carrega `getenv('WP_TESTS_DIR')/includes/functions.php`, registra o plugin em `muplugins_loaded`, chama `Instalador::ativar()` após carregar e inclui `includes/bootstrap.php` do WP. `.gitignore`: `vendor/`.
  Pré-requisito: Docker Desktop aberto.
  Run (na pasta do plugin): `npx @wordpress/env start` e `npx @wordpress/env run tests-cli --env-cwd=wp-content/plugins/agenda-maisblog composer install`
  Expected: ambiente sobe em http://localhost:8888, composer instala sem erro.

- [ ] **Step 2: Teste que falha** — `tests/TestInstalador.php`:

```php
public function test_ativar_cria_tabelas() {
    global $wpdb;
    $this->assertSame( Instalador::tabela_ocorrencias(), $wpdb->get_var( "SHOW TABLES LIKE '" . Instalador::tabela_ocorrencias() . "'" ) );
    $this->assertSame( Instalador::tabela_log(), $wpdb->get_var( "SHOW TABLES LIKE '" . Instalador::tabela_log() . "'" ) );
}
public function test_papeis_e_caps() {
    $this->assertNotNull( get_role( 'agenda_curador' ) );
    $this->assertNotNull( get_role( 'agenda_organizador' ) );
    foreach ( [ 'agenda_curador', 'administrator', 'editor' ] as $r ) {
        $this->assertTrue( get_role( $r )->has_cap( 'agenda_curar' ) );
    }
    foreach ( wp_roles()->roles as $slug => $_ ) {
        $this->assertFalse( get_role( $slug )->has_cap( 'agenda_patrocinio' ), $slug );
    }
    $this->assertFalse( get_role( 'agenda_organizador' )->has_cap( 'agenda_curar' ) );
}
public function test_ativar_duas_vezes_nao_duplica() {
    Instalador::ativar(); Instalador::ativar();
    $this->assertCount( 4, get_terms( [ 'taxonomy' => 'agenda_cidade', 'hide_empty' => false ] ) );
    $this->assertCount( 9, get_terms( [ 'taxonomy' => 'agenda_categoria', 'hide_empty' => false ] ) );
}
```

- [ ] **Step 3: Rodar e ver falhar.**
  Run: `npx @wordpress/env run tests-cli --env-cwd=wp-content/plugins/agenda-maisblog vendor/bin/phpunit --filter TestInstalador`
  Expected: FAIL (classe `Instalador` inexistente).

- [ ] **Step 4: Implementar `Instalador::ativar()`** com `dbDelta`:
  - `agenda_ocorrencias`: `id BIGINT UNSIGNED AUTO_INCREMENT PK, evento_id BIGINT UNSIGNED NOT NULL, inicio DATETIME NOT NULL, fim DATETIME NOT NULL, cancelada TINYINT(1) NOT NULL DEFAULT 0, KEY evento_id, KEY inicio`.
  - `agenda_log`: `id BIGINT UNSIGNED AUTO_INCREMENT PK, ator_user_id BIGINT UNSIGNED NOT NULL, acao VARCHAR(40) NOT NULL, tipo_entidade VARCHAR(20) NOT NULL, entidade_id BIGINT UNSIGNED NOT NULL, dados LONGTEXT NULL, created_at DATETIME NOT NULL, KEY entidade (tipo_entidade, entidade_id), KEY ator_user_id`.
  - Papel `agenda_curador` (label "Curador da Agenda"): `read`, `agenda_curar`, `upload_files`. Papel `agenda_organizador` (label "Organizador da Agenda"): `read`. `agenda_curar` adicionada a `administrator` e `editor`.
  - Termos das Global Constraints (cria só se o slug não existir) — exige que `Tipos::registrar()` rode antes (chamar dentro de `ativar()`).
  - `update_option('agenda_maisblog_versao', AGENDA_MAISBLOG_VERSAO)`; `flush_rewrite_rules()`.

- [ ] **Step 5: Rodar e ver passar.** Mesmo comando. Expected: PASS (3 testes). (A Task 2 cria `Tipos`; implementar o mínimo de `Tipos::registrar()` com as duas taxonomias já aqui, e completar na Task 2.)

- [ ] **Step 6: Commit** — `git add wordpress/agenda-maisblog && git commit -m "feat(agenda): esqueleto do plugin, tabelas, papéis e termos iniciais"`

---

### Task 2: Post types, taxonomias, status e meta

**Files:**
- Create/Modify: `includes/Tipos.php`; Test: `tests/TestTipos.php`

**Interfaces:**
- Produces:
  - Post types `agenda_evento` (rewrite `agenda/evento`) e `agenda_local` (rewrite `agenda/local`); ambos `public => true`, `exclude_from_search => true`, `show_in_rest => false`, `capability_type => ['agenda_item','agenda_itens']`, `map_meta_cap => true`; caps primitivas (`edit_agenda_itens`, `publish_agenda_itens`, `edit_others_agenda_itens`, `delete_agenda_itens`…) concedidas a quem tem `agenda_curar` (adicionar em `Instalador`).
  - Taxonomias `agenda_cidade` e `agenda_categoria` (não hierárquicas na UI, `show_in_rest => false`); só `agenda_curar` gerencia categoria; cidade **não** pode ganhar termo novo (bloquear `pre_insert_term` para `agenda_cidade` após a instalação).
  - Status `agenda_rejeitado` (não público, `exclude_from_search`).
  - Meta do evento (`register_post_meta`, `single`, com sanitize): `_agenda_local_id` int · `_agenda_gratuito` bool · `_agenda_preco` string (ex. "R$ 20 a R$ 40") · `_agenda_link_ingresso` url · `_agenda_classificacao` string (`livre|10|12|14|16|18`) · `_agenda_instagram` url · `_agenda_site` url · `_agenda_galeria` int[] (até 4 IDs) · `_agenda_regra` array (formato da Task 3) · `_agenda_cancelado` bool · `_agenda_encerrado` bool · `_agenda_enviado_por_nome` string · `_agenda_enviado_por_contato` string · `_agenda_pediu_patrocinio` bool · `_agenda_nivel_patrocinio` string (`nenhum|patrocinado|destaque_cidade|destaque_regional`) · `_agenda_patrocinio_ate` date · `_agenda_patrocinio_obs` string · `_agenda_motivo_rejeicao` string · `_agenda_aprovado_por` int · `_agenda_aprovado_em` datetime.
  - Meta do local: `_agenda_cep`, `_agenda_rua`, `_agenda_numero`, `_agenda_complemento`, `_agenda_bairro` (strings), cidade via taxonomia `agenda_cidade` também no local, `_agenda_mesclado_em` int.
  - `Tipos::CIDADES` (array slug ⇒ nome, das Global Constraints).

- [ ] **Step 1: Testes que falham:**
  - `test_post_types_registrados_com_rewrite_agenda` — `get_post_type_object('agenda_evento')->rewrite['slug'] === 'agenda/evento'`, idem `agenda/local`; `exclude_from_search` true; `show_in_rest` false.
  - `test_nao_cria_cidade_nova` — `wp_insert_term('Campinas','agenda_cidade')` retorna `WP_Error`.
  - `test_meta_sanitiza_url` — `update_post_meta($id,'_agenda_link_ingresso','javascript:alert(1)')` → `get_post_meta` vazio; `https://sympla.com.br/x` preservado.
  - `test_organizador_nao_edita_evento` — usuário `agenda_organizador`: `current_user_can('edit_post',$evento)` false; curador: true.
- [ ] **Step 2: Rodar** `--filter TestTipos` → FAIL.
- [ ] **Step 3: Implementar `Tipos::registrar(): void`** (em `init`) com o acima.
- [ ] **Step 4: Rodar** → PASS.
- [ ] **Step 5: Commit** `feat(agenda): post types, taxonomias, status e meta`

---

### Task 3: Motor de recorrência

**Files:** Create `includes/Recorrencia.php`; Test `tests/TestRecorrencia.php` (pode estender `PHPUnit\Framework\TestCase`, sem WP).

**Interfaces:**
- Produces: `Recorrencia::gerar(array $regra, \DateTimeZone $tz): array` → lista ordenada de `['inicio' => 'Y-m-d H:i:s', 'fim' => 'Y-m-d H:i:s']`; lança `\InvalidArgumentException` com mensagem em português quando inválida. `Recorrencia::validar(array $regra, \DateTimeZone $tz): ?string` (mensagem de erro ou null).
- Formato da regra (valores ISO: dia da semana 1=seg … 7=dom; datas `Y-m-d`; horas `H:i`):
  - `{"tipo":"unico","data":"2026-12-05","hora_inicio":"20:00","hora_fim":"23:00"}`
  - `{"tipo":"semanal","dias":[4,5],"hora_inicio":"20:00","hora_fim":"23:00","de":"2026-12-01","ate":"2027-02-28"}`
  - `{"tipo":"mensal","ordem":1,"dia_semana":5,"hora_inicio":"21:00","hora_fim":"02:00","de":"2026-12-01","ate":"2027-06-30"}` — `ordem` 1–4 ou `-1` (última).
  - `{"tipo":"avulsas","datas":[{"data":"2026-12-05","hora_inicio":"20:00","hora_fim":"22:00"}, …]}`
- Regras: `hora_fim <= hora_inicio` ⇒ fim no dia seguinte. `ate` obrigatório em semanal/mensal. Última ocorrência ≤ primeira + 12 meses, senão erro `"A repetição pode durar no máximo 12 meses."`. Zero ocorrências ⇒ erro `"Nenhuma data gerada para essa repetição."`. Máximo 20 datas avulsas.

- [ ] **Step 1: Testes que falham:**
  - `test_unico` → 1 item `2026-12-05 20:00:00`–`2026-12-05 23:00:00`.
  - `test_cruza_meia_noite` → único 22:00–02:00 em 05/12 ⇒ fim `2026-12-06 02:00:00`.
  - `test_semanal_quinta_e_sexta` → de 2026-12-01 até 2026-12-14 ⇒ inícios 03/12, 04/12, 10/12, 11/12.
  - `test_mensal_primeira_sexta` → dez/2026 a fev/2027 ⇒ 04/12/2026, 01/01/2027, 05/02/2027.
  - `test_mensal_ultima_sexta` (`ordem:-1`) dez/2026 ⇒ 25/12/2026.
  - `test_avulsas_ordenadas` → entradas fora de ordem saem ordenadas.
  - `test_limite_12_meses` → semanal de 2026-12-01 a 2027-12-02 lança com a mensagem exata; até 2027-12-01 passa.
  - `test_sem_ate_falha`, `test_mais_de_20_avulsas_falha`.
- [ ] **Step 2: Rodar** `--filter TestRecorrencia` → FAIL.
- [ ] **Step 3: Implementar** com `DateTimeImmutable` no `$tz` recebido.
- [ ] **Step 4: Rodar** → PASS.
- [ ] **Step 5: Commit** `feat(agenda): motor de recorrência`

---

### Task 4: Repositório de ocorrências

**Files:** Create `includes/Ocorrencias.php`; Test `tests/TestOcorrencias.php`

**Interfaces:**
- Consumes: `Recorrencia::gerar`, `Instalador::tabela_ocorrencias()`.
- Produces:
  - `Ocorrencias::sincronizar(int $evento_id, array $datas): void` — substitui as linhas do evento pelas `$datas`; **preserva `cancelada=1`** para qualquer nova data cujo início cai no mesmo **dia** (`Y-m-d`) de uma linha cancelada (o horário pode ter mudado).
  - `Ocorrencias::do_evento(int $evento_id, bool $so_futuras = false): array` (objetos `{id, evento_id, inicio, fim, cancelada}`), ordenado por `inicio`.
  - `Ocorrencias::cancelar(int $ocorrencia_id): void` / `Ocorrencias::cancelar_serie(int $evento_id): void` (marca todas e seta `_agenda_cancelado`).
  - `Ocorrencias::ultima_data(int $evento_id): ?string`.
  - `Ocorrencias::apagar_do_evento(int $evento_id): void` (ligado a `before_delete_post`).

- [ ] **Step 1: Testes que falham:** `test_sincronizar_substitui`; `test_regerar_preserva_cancelada` (semanal com 10/12 cancelada; regera a série com horário 21:00 em vez de 20:00 ⇒ a de 10/12 continua cancelada, as demais não); `test_cancelar_serie_marca_todas_e_meta`; `test_apagar_post_apaga_ocorrencias`.
- [ ] **Step 2: Rodar** → FAIL. **Step 3: Implementar** com `$wpdb->prepare`. **Step 4: Rodar** → PASS.
- [ ] **Step 5: Commit** `feat(agenda): repositório de ocorrências`

---

### Task 5: Período e Consulta pública única

**Files:** Create `includes/Periodo.php`, `includes/Consulta.php`; Test `tests/TestPeriodo.php`, `tests/TestConsulta.php`

**Interfaces:**
- Produces:
  - `Periodo::intervalo(string $periodo, \DateTimeImmutable $agora, ?string $de = null, ?string $ate = null): array{0:string,1:string}`. Valores: `hoje` (agora → 23:59:59 de hoje); `fim-de-semana` (sexta 00:00 → domingo 23:59:59 da semana corrente; se já é sex/sáb/dom, começa em agora); `semana` (agora → domingo 23:59:59); `mes` (agora → último dia do mês 23:59:59); `intervalo` (`$de 00:00` → `$ate 23:59:59`, máx. 366 dias); `proximos` (padrão: agora → +90 dias). Inválido ⇒ `proximos`.
  - `Consulta::ocorrencias(array $f): array{itens: array, total: int}` — `$f` aceita `cidade` (slug), `periodo`, `de`, `ate`, `categoria` (slug), `preco` (`gratuito|pago`), `q` (texto), `pagina` (1+), `por_pagina` (padrão 20), `agora` (DateTimeImmutable, para testes). Cada item: `{ocorrencia_id, evento_id, inicio, fim, cancelada, titulo, permalink, cidade, local_nome, gratuito, preco, capa_url}`.
  - Regras fixas: só `post_status = 'publish'` do tipo `agenda_evento`; exclui ocorrência `cancelada=1` e evento `_agenda_cancelado`; inclui ocorrência em andamento (`fim >= início do intervalo` e `inicio <= fim do intervalo`); ordena por `inicio` ASC; busca em título e descrição, insensível a caixa e acento (usar colação `utf8mb4_unicode_ci`/`_0900_ai_ci` do `$wpdb` com `LIKE` em ambos os lados após `remove_accents()` no termo — o construtor confirma a colação no wp-env).
  - `Consulta::evento_visivel(int $evento_id): bool` — `publish` (cancelado e encerrado **são** visíveis; pendente, rascunho e `agenda_rejeitado` não).

- [ ] **Step 1: Testes que falham (`TestPeriodo`):** `test_hoje_as_2350_e_0010` (com `agora` em `America/Sao_Paulo` 2026-12-04 23:50 ⇒ fim `2026-12-04 23:59:59`; 2026-12-05 00:10 ⇒ início `2026-12-05 00:10:00`); `test_fim_de_semana_numa_terca` (terça 01/12 ⇒ 04/12 00:00 → 06/12 23:59:59); `test_fim_de_semana_no_sabado` (início = agora); `test_mes`; `test_intervalo_maior_que_366_dias_e_cortado`; `test_periodo_invalido_vira_proximos`.
- [ ] **Step 2: Testes que falham (`TestConsulta`)** com fábrica auxiliar `criar_evento(array $args): int` em `tests/Fabrica.php` (cria post, termos, meta, regra e chama `Ocorrencias::sincronizar`):
  - `test_so_publicados` — pendente, rascunho e rejeitado não aparecem; publicado aparece.
  - `test_filtro_cidade_categoria_preco` — 3 eventos variados, cada filtro retorna o esperado.
  - `test_cancelado_some_da_lista_mas_pagina_visivel` — série cancelada: 0 itens; `evento_visivel()` true.
  - `test_ocorrencia_cancelada_some` — semanal com uma data cancelada: lista sem ela.
  - `test_show_cruzando_meia_noite_aparece_em_hoje` — 22:00–02:00, `agora` 23:30 ⇒ aparece em `hoje`.
  - `test_busca_sem_acento` — "Música ao vivo no Moon" achado por `q=musica`.
  - `test_paginacao` — 25 ocorrências ⇒ página 2 tem 5, `total` 25.
- [ ] **Step 3: Rodar** → FAIL. **Step 4: Implementar** (`$wpdb->prepare`, JOIN ocorrências × posts × term_relationships). **Step 5: Rodar** → PASS.
- [ ] **Step 6: Commit** `feat(agenda): período e consulta pública única`

---

### Task 6: Registro (log) e metabox do evento no painel (cadastro pelo curador)

**Files:** Create `includes/Log.php`, `includes/Admin/EventoMetabox.php`, `assets/admin.js`; Test `tests/TestLog.php`, `tests/TestEventoMetabox.php`

**Interfaces:**
- Consumes: `Recorrencia::validar/gerar`, `Ocorrencias::sincronizar/cancelar/cancelar_serie`.
- Produces:
  - `Log::registrar(int $ator, string $acao, string $tipo, int $entidade_id, array $dados = []): void`; `Log::da_entidade(string $tipo, int $id): array` (mais recente primeiro). Ações usadas neste plano: `cadastrado_por_curador`, `editado`, `cancelado_data`, `cancelado_serie`, `local_mesclado`, `encerrado`.
  - `EventoMetabox::salvar(int $post_id, array $dados, int $ator): true|\WP_Error` — chamada pelo `save_post_agenda_evento` (com nonce) e testável direto. Faz: sanitização de todos os campos da Task 2; valida regra (`Recorrencia::validar`); exige cidade (1 termo), local, capa (`_thumbnail_id`); **se `gratuito=false` e o `$ator` não tem `agenda_patrocinio` ⇒ `WP_Error('agenda_pago_sem_permissao', 'Evento pago só pode ser cadastrado em nome de terceiros pelo Danillo.')` e o post volta para `draft`**; em sucesso sincroniza ocorrências e grava log (`cadastrado_por_curador` na primeira publicação com `_agenda_enviado_por_nome`, depois `editado` com antes/depois dos campos mudados); seta `_agenda_aprovado_por` e `_agenda_aprovado_em` na primeira publicação.
  - Metabox com os campos (incluindo editor da regra: tipo + campos de cada tipo) e lista de ocorrências com botão "Cancelar esta data" e "Cancelar evento inteiro"; ambos com `confirm()` em `admin.js` com texto `Tem certeza que quer cancelar o evento "<título>"?` / `Tem certeza que quer cancelar a data de <dd/mm/aaaa>?`, e ação via `admin-post.php` com nonce + `agenda_curar`, gravando log.
  - Campos de patrocínio **não** aparecem neste plano (Plano 3).

- [ ] **Step 1: Testes que falham:**
  - `TestLog::test_registrar_e_ler` (JSON de `dados` volta como array).
  - `TestEventoMetabox::test_curador_cadastra_gratuito` — publica, gera ocorrências, log `cadastrado_por_curador` com ator e `enviado_por_nome`.
  - `test_curador_nao_cadastra_pago` — retorna `WP_Error` com o código, post em `draft`, sem ocorrências.
  - `test_usuario_com_patrocinio_cadastra_pago` — admin com `add_cap('agenda_patrocinio')` ⇒ sucesso.
  - `test_regra_invalida_retorna_erro` — mensagem de 12 meses propagada.
  - `test_edicao_gera_log_com_diferencas` — muda horário ⇒ log `editado` com `antes`/`depois`.
  - `test_cancelar_data_exige_cap` — handler com organizador ⇒ `wp_die`/sem efeito; com curador ⇒ cancela e loga.
- [ ] **Step 2: Rodar** → FAIL. **Step 3: Implementar.** **Step 4: Rodar** → PASS.
- [ ] **Step 5: Verificação manual** em http://localhost:8888/wp-admin (usuário `admin`/`password`): criar evento semanal gratuito como curador, cancelar uma data (diálogo de confirmação aparece), tentar pago como curador (erro exibido).
- [ ] **Step 6: Commit** `feat(agenda): cadastro de eventos pelo curador, cancelamento e registro`

---

### Task 7: Locais — metabox e mesclagem

**Files:** Create `includes/Locais.php`, `includes/Admin/LocalMetabox.php`; Test `tests/TestLocais.php`

**Interfaces:**
- Produces: `Locais::mesclar(int $de, int $para, int $ator): true|\WP_Error` — move `_agenda_local_id` de todos os eventos de `$de` para `$para`, seta `_agenda_mesclado_em = $para` em `$de`, muda `$de` para `draft`, loga `local_mesclado`; erro se `$de === $para` ou algum não for `agenda_local`. `Locais::buscar(string $termo, int $limite = 10): array` (por nome, sem acento — usado no Plano 2). Redirecionamento 301 da URL do local mesclado para o destino (em `Publico`, Task 8, lendo `_agenda_mesclado_em`).
- Metabox do local: CEP, rua, número, complemento, bairro, cidade (uma das 4); ação "Mesclar com…" (select de locais) com `confirm()`.

- [ ] **Step 1: Testes que falham:** `test_mesclar_move_eventos`; `test_mesclar_mesmo_local_erro`; `test_buscar_sem_acento` ("teatro arena" acha "Teatro de Arena").
- [ ] **Step 2: Rodar** → FAIL. **Step 3: Implementar.** **Step 4: Rodar** → PASS.
- [ ] **Step 5: Commit** `feat(agenda): locais e mesclagem`

---

### Task 8: Telas públicas — agenda, cidade, evento, local

**Files:** Create `includes/Publico.php`, `templates/agenda.php`, `templates/evento.php`, `templates/local.php`, `templates/parts/card.php`, `templates/parts/filtros.php`, `assets/agenda.css`; Test `tests/TestPublico.php`

**Interfaces:**
- Consumes: `Consulta::ocorrencias`, `Consulta::evento_visivel`, `Ocorrencias::do_evento`, `Tipos::CIDADES`.
- Produces:
  - Rewrites: `^agenda/?$` e `^agenda/(americana|santa-barbara-doeste|nova-odessa|sumare)/?$` → query var `agenda_pagina=lista` (+ `agenda_cidade`). Rotas `agenda/evento/<slug>` e `agenda/local/<slug>` vêm dos post types. Reservar `agenda/entrar`, `agenda/enviar`, `agenda/meus-eventos` (Plano 2) — não registrar ainda.
  - Filtros por GET: `periodo`, `de`, `ate`, `categoria`, `preco`, `q`, `pagina` (cidade vem do caminho; `?cidade=` redireciona 301 para o caminho).
  - `Publico::render_lista(array $f): string` (HTML do miolo, testável); templates usam `get_header()`/`get_footer()` do tema.
  - Página do evento: título, capa + galeria, descrição (`wpautop(esc_html())`), próximas datas (canceladas riscadas com "Cancelada"), local com endereço e link `https://www.google.com/maps/search/?api=1&query=<endereço urlencoded>`, gratuito/preço, botão ingresso, Instagram/site com `rel="nofollow ugc noopener" target="_blank"`, selo **Cancelado** se `_agenda_cancelado`, selo **Encerrado** se `_agenda_encerrado`.
  - `Publico::bloquear_nao_publicado()` em `template_redirect`: evento/local sem `evento_visivel` e sem `edit_post` do usuário ⇒ 404. Local com `_agenda_mesclado_em` ⇒ 301 para o destino.
  - `<title>` da lista por cidade: "Agenda de <Cidade> — +blog"; página sem resultados mostra "Nenhum evento encontrado para esse filtro." e link "ver todos".
  - CSS mínimo, mobile primeiro, cores via variáveis CSS (`--agenda-rosa: #FF3EB5; --agenda-lima: #C8E600;`, identidade atual do +blog) — visual definitivo no Plano 3.

- [ ] **Step 1: Testes que falham:**
  - `test_rota_cidade` — `$this->go_to('/agenda/americana/')` ⇒ `get_query_var('agenda_pagina') === 'lista'` e `agenda_cidade === 'americana'`.
  - `test_render_lista_mostra_publicado_e_nao_pendente` (títulos no HTML).
  - `test_render_lista_vazia_mensagem`.
  - `test_evento_pendente_404_para_visitante` e `test_evento_pendente_visivel_para_curador`.
  - `test_link_externo_nofollow_ugc` (HTML do template do evento contém `rel="nofollow ugc noopener"`).
  - `test_local_mesclado_redireciona` (captura `wp_redirect` via filtro e checa 301 + URL destino).
- [ ] **Step 2: Rodar** → FAIL. **Step 3: Implementar.** **Step 4: Rodar** → PASS.
- [ ] **Step 5: Verificação manual** em http://localhost:8888/agenda/ e `/agenda/americana/?periodo=semana&preco=gratuito` com 5 eventos de exemplo; conferir no celular (DevTools 375px) que a lista é legível.
- [ ] **Step 6: Commit** `feat(agenda): agenda pública, páginas de evento e local`

---

### Task 9: Tarefa diária (encerrar eventos)

**Files:** Create `includes/Cron.php`; Modify `agenda-maisblog.php` (agendar na ativação, desagendar na desativação); Test `tests/TestCron.php`

**Interfaces:**
- Produces: hook `agenda_maisblog_diario` (diário, 03:00 horário do site); `Cron::executar(\DateTimeImmutable $agora): int` (quantos encerrou) — marca `_agenda_encerrado = 1` em evento `publish` cuja `Ocorrencias::ultima_data()` < `$agora`, loga `encerrado` (ator 0). Idempotente. (Plano 3 acrescenta expiração de patrocínio; Plano 2 o lembrete de pendentes.)

- [ ] **Step 1: Testes que falham:** `test_encerra_passado_nao_futuro`; `test_idempotente` (segunda execução retorna 0, sem log duplicado).
- [ ] **Step 2: Rodar** → FAIL. **Step 3: Implementar.** **Step 4: Rodar** → PASS.
- [ ] **Step 5: Suíte completa:** `npx @wordpress/env run tests-cli --env-cwd=wp-content/plugins/agenda-maisblog vendor/bin/phpunit` → todos PASS.
- [ ] **Step 6: Commit** `feat(agenda): tarefa diária de encerramento`

---

## Ao terminar o Plano 1

- Plugin funciona no wp-env local; nada foi para produção.
- Próximo: Plano 2 (comunidade), escrito a partir do mesmo spec, consumindo `Consulta`, `Ocorrencias`, `Log`, `EventoMetabox::salvar`, `Locais::buscar` e as rotas reservadas em `Publico`.
