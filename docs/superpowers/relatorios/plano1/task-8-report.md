# Task 8 — Telas públicas (relatório)

## Implementação
- `includes/Publico.php` (router/guarda): rotas `^agenda/?$` e `^agenda/(cidades de Tipos::CIDADES)/?$` (init prio 20), query vars `agenda_pagina`/`agenda_cidade`, `filtros_da_requisicao()` (única porta de entrada do GET: só escalares, sanitize_text_field+wp_unslash, whitelist de periodo/preco, datas Y-m-d, categoria existente, q ≤100, pagina ≥1), `redirecionar_cidade()` (301 `?cidade=` → caminho), `redirecionar_local_mesclado()` (301 para destino publicado; senão 404), `bloquear_nao_publicado()` (404 + nocache; `edit_post` pré-visualiza), `template_include`, `pre_get_document_title`, CSS só nas views da agenda (filemtime). Não registra entrar/enviar/meus-eventos.
- `includes/Vista/{Formato,ListaVista,EventoVista,LocalVista}.php` — render (Publico.php ficou ~230 linhas). Datas em pt-BR com arrays próprios (independe do locale do WP).
- `templates/{agenda,evento,local}.php`, `templates/parts/{card,filtros}.php`, `assets/agenda.css` (~60 linhas).
- Consulta (pequeno, com testes): `post_password = ''` no WHERE e `evento_visivel()` false com senha; `agora->setTimezone(wp_timezone())`; filtro `local` (ID; <=0 ⇒ vazio).
- `Plugin::iniciar()` chama `Publico::iniciar()`.
- Alteração extra em `Tipos`: taxonomias `agenda_cidade`/`agenda_categoria` com `query_var => false`. Motivo: `agenda_cidade` (query var exigida pela rota) é também a query var da taxonomia; sem isso a lista viraria um arquivo de taxonomia e o `redirect_canonical` do WP redirecionaria `/agenda/americana/` para `/agenda/cidade/americana/`. Rewrite `agenda/cidade/<slug>` segue funcionando (via taxonomy=&term=). Além disso a consulta principal da lista é curto-circuitada (`posts_pre_query`) — a lista usa só `Consulta`.
- TestConsulta: `set_up` fixa `timezone_string=America/Sao_Paulo` (o normalizador de `agora` tornou isso necessário; o fuso do site em produção).

## TDD
- RED Consulta (Consulta.php stashed): `Tests: 18, Failures: 3` (senha, filtro local, agora UTC). GREEN: `OK (18 tests, 66 assertions)`.
- RED Publico: `Tests: 29, Errors: 29` (`Class MaisBlog\Agenda\Publico not found`).
- GREEN iterativo; achados no caminho: `go_to()` não preenche `$_GET` (tests setam); `set_permalink_structure()` zera as permastructs dos CPTs (set_up chama `Tipos::registrar()`); `get_posts(post_status=any)` exclui `draft` (usei lista explícita de status).
- Suíte completa: `npx @wordpress/env run tests-cli --env-cwd=wp-content/plugins/agenda-maisblog vendor/bin/phpunit` → `OK (155 tests, 624 assertions)`, saída limpa.

## Arquivos
Novos: includes/Publico.php, includes/Vista/*.php (4), templates/ (5), assets/agenda.css, tests/TestPublico.php. Alterados: includes/Consulta.php, includes/Plugin.php, includes/Tipos.php, tests/TestConsulta.php.

## Auto-revisão
- Todo echo/retorno HTML passa por esc_html/esc_attr/esc_url/wpautop(esc_html); links externos só http/https (javascript: descartado) com `rel="nofollow ugc noopener" target="_blank"`; CEP nunca lido pelas views.
- Visitante só alcança evento publicado e sem senha (lista via Consulta, página via guarda); local publicado, sem senha, não mesclado; locais não publicados nem aparecem como link na página do evento.
- URLs só sob /agenda/. Filtros `agora`/`por_pagina` são internos e nunca vão para URLs de paginação/cidade.

## Verificação humana necessária (sem navegador)
1. `wp rewrite flush` (ou reativar o plugin) no site local; abrir /agenda/, /agenda/americana/?periodo=semana&preco=gratuito, ?cidade=sumare (301 para /agenda/sumare/).
2. Visual a 375 px: abas de cidade, formulário (selects 44px), cards, paginação.
3. Páginas de evento (capa, galeria, datas, botão ingresso, mapa) e de local; local mesclado redireciona; evento pendente dá 404 deslogado e preview logado como curador.
4. Título da aba e comportamento com o tema Hello Elementor (get_header/get_footer).

## Preocupações
- Arquivos de taxonomia (`/agenda/cidade/x`, `/agenda/categoria/x`) continuam públicos e usam o template do tema, fora de `Consulta` (listariam eventos com senha). Sugestão: `publicly_queryable=false` nas taxonomias numa próxima task.
- `wp_safe_redirect`+`exit` em `redirecionar_*` testados só via exceção no filtro `wp_redirect`.
- Não foi possível validar o curto-circuito `posts_pre_query`/ausência de 404 do `is_home` em requisição HTTP real (só via go_to).

---

# Rodada de correção 1 (4 Importantes)

## Mudanças
1. **Título do documento**: `Publico::titulo()` devolve `esc_html( wp_strip_all_tags( … ) )` para lista, cidade, evento e local (um único tipo de saída).
2. **URLs de filtros**: novo `Formato::url_com_filtros( $base, $args )` (`rawurlencode` em chave e valor, descarta vazios/não escalares). `url_lista()` o usa, e esta é a origem de paginação, abas de cidade e do 301 `?cidade=`; `esc_url` só na saída.
3. **Lista não é a home**: `parse_query` zera `is_home/is_archive/is_page` na rota; `pre_handle_404` retorna true na rota; `body_class` remove `home`/`blog` e adiciona `agenda-lista` (+ `agenda-cidade-<slug>`).
4. **Vazamento pelo núcleo**: (a) `wp_insert_post_data` zera `post_password` de evento/local; (b) `Publico::bloquear_listagem_nativa()` em `template_redirect` prio 1: `?post_type=`, arquivo do tipo, busca, feed (zera posts da query) e também arquivos de taxonomia `agenda_cidade`/`agenda_categoria` ⇒ 404 (fecha a preocupação anterior; extra além do pedido); (c) `wp_sitemaps_post_types` sem os tipos da agenda; (d) `oembed_request_post_id` (confirmado em `wp-includes/embed.php:687`) devolve 0 para evento não visível e local não publicado/mesclado/com senha. `Publico::local_visivel()` reaproveitado pela guarda do local.
5. Extras: `pagina` ≤ 1000; `filtros_da_requisicao()` agora recebe `$_GET` cru e faz `wp_unslash` uma única vez (callers não unslasham mais).
6. Testes que simulavam senha com `wp_update_post` passaram a usar `Fabrica::forcar_senha()` (UPDATE direto), já que o plugin impede senha pelo caminho normal.

## TDD
- RED (`includes/` em stash): `--filter "TestPublico|TestConsulta"` → `Tests: 58, Errors: 3, Failures: 8` (11 testes novos falhando).
- GREEN: `--filter "TestPublico|TestConsulta|TestTipos"` → ok após ajustar o regex do `&#038;` (wptexturize) no teste do título.
- Suíte completa: `OK (166 tests, 684 assertions)`.
- Testes novos: `test_titulo_do_documento_escapa_titulo_cru`, `test_filtros_sobrevivem_a_paginacao_e_abas_de_cidade`, `test_redirecionamento_de_cidade_mantem_q_intacto`, `test_lista_nao_e_home_do_blog`, `test_senha_e_zerada_ao_salvar_evento_e_local`, `test_listagem_do_tipo_de_post_via_query_string_da_404`, `test_busca_com_post_type_agenda_da_404`, `test_guarda_de_listagem_nao_afeta_lista_nem_evento_nem_blog`, `test_sitemap_nao_lista_tipos_da_agenda`, `test_oembed_nao_resolve_evento_nao_visivel`, `test_filtros_pagina_limitada_e_unslash_uma_vez`.

## Ressalvas
- Feed: a guarda marca 404 e esvazia a query (o `set_404` do núcleo preserva `is_feed`), então o feed sai vazio com status 404; não testado por HTTP real.
- Arquivos de taxonomia agora dão 404 (Plano 3 pode reabri-los via Consulta).
