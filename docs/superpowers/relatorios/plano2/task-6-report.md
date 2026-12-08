# Task 6 report — rotas da comunidade, links e papel do organizador

Commit: `cb986d0 feat(agenda): rotas da comunidade e papel do organizador` (base bdc7241). Status: DONE_WITH_CONCERNS (minor notes below).

## Built
- `Publico`: `REGRA_COMUNIDADE`, `PAGINAS_COMUNIDADE`, regra registrada em `registrar_rotas` (a `verificar_versao` 0.2.0 -> 0.2.1 faz o flush), `sanear_requisicao` aceita a página só quando a regra casou E o caminho confere, `e_pagina_agenda(?WP_Query)` usado em flags/404/consulta principal (consulta recebida) e em template/título/enfileirar (global). `redirecionar_cidade`, `classes_do_corpo`, `filtros_atuais` seguem com `e_lista()`.
- `Comunidade\Links` (todas as URLs; `volta_segura` só `/agenda/enviar|meus-eventos` do próprio site, rejeita externo, `//`, `\`, controle/CRLF, traversal, `%2e%2e`, host diferente mesmo com mesma porta; descarta fragmento).
- `Comunidade\Paginas` (`template_redirect` prio 5, `sem_cache`, `render` por filtro, `noindex` via `wp_robots`, `atual()`); POST só dispara `agenda_maisblog_post_{pagina}` depois da guarda de acesso.
- `Comunidade\Organizador` conforme o brief (PAPEL, e_conta_da_equipe(int|string), criar_novo, tornar_organizador, e_so_organizador, perfil_completo, salvar_perfil, bloqueado, bloquear, bloquear_painel, sem_barra). `templates/comunidade.php`, `Fabrica::organizador`, versão 0.2.1 (header + constante). `TestPublico::test_nao_registra_rotas_do_plano_2` removido (contradiz a task; substituído por `test_rotas_das_tres_paginas`).
- Decisões do dono respeitadas: equipe nunca vira organizador; organizador nunca chega ao painel (admin_init, exceto ajax) nem vê barra; opt-in `novidades` opcional, desmarcado por padrão, `agenda_optin_em` só quando marcado (e apagado ao desmarcar); aceite de privacidade obrigatório (data mantida no reenvio).

## TDD
- RED: `$T --filter 'TestPaginasComunidade|TestOrganizador'` -> `Tests: 27, Assertions: 12, Errors: 19, Failures: 7` (classes `Links/Paginas/Organizador` e `Publico::e_pagina_agenda` inexistentes; hooks/robots/rota ausentes).
- GREEN: mesmo filtro + TestPublico -> `OK (71 tests, 460 assertions)`; suíte completa -> `OK (328 tests, 1635 assertions)`, saída limpa.
- Mutações (removida a proteção, teste falhou, restaurada): caminho livre em `normalizar_volta` (4 falhas); host externo (só falhou depois de eu acrescentar o caso "mesmo esquema/porta, outro host" ao teste: antes a checagem de porta mascarava); guarda de login em `despachar` (3); equipe vira organizador (1); painel liberado (1); `bloquear` sem checar a cap do ator (1). A condição `REGRA_COMUNIDADE === $regra` em `sanear_requisicao` é redundante com o regex sobre `$wp->request` (mutação sobrevive; mantida como defesa em profundidade, a proteção real é o regex + o teste `test_query_string_nao_sequestra`).

## Files
Novos: `includes/Comunidade/{Links,Paginas,Organizador}.php`, `templates/comunidade.php`, `tests/TestPaginasComunidade.php`, `tests/TestOrganizador.php`. Modificados: `includes/Publico.php`, `includes/Plugin.php`, `agenda-maisblog.php`, `tests/Fabrica.php`, `tests/TestPublico.php`.

## Self-review / desvios do brief
- `Organizador::bloquear` também exige `agenda_curar` no ator (`agenda_sem_permissao`), e devolve `agenda_nao_encontrado` para equipe/assinante/inexistente. Brief não pedia a checagem do ator; é defesa em profundidade, barata.
- `bloquear` só loga quando o estado muda. Não derruba sessões do bloqueado (cabe a `Envio`/Task 11 recusar; sugestão: destruir tokens ao bloquear).
- `salvar_perfil` não dá o papel (Task 8 chama `tornar_organizador`); recebe dados já `wp_unslash`; devolve `agenda_perfil_invalido` com `data['campos']`.
- `DONOTCACHEPAGE` não é definido (só a ação `agenda_maisblog_sem_cache` + `nocache_headers()`, como no brief); o plugin de cache de produção deve ouvir a ação (Plano 3).
- Carry-forward de `ocultar_titulo`: esta task não lê títulos; fica para Tasks 14/17 (`get_post_field`).
- Arquivos novos entram com aviso LF->CRLF do git (config local), sem efeito.

## Click-through humano
- `/agenda/entrar|enviar|meus-eventos` em wp-env real (permalinks bonitos, flush): sem login `enviar` e `meus-eventos` levam a `entrar?volta=...`; a tela de entrada fica vazia até a Task 8 (miolo por filtro).
- Organizador logado abrindo `/wp-admin/`: volta a Meus eventos e sem barra de admin; curador e admin inalterados.
- Cabeçalhos `Cache-Control`/`<meta robots noindex>` no HTML real (no CLI só a ação e o filtro são observáveis).

## Fix round 1 (Important 1-3 + 2 minors)
- I1 `e_conta_da_equipe(string)`: normaliza dentro (trim incl. tab/CRLF, minúsculas, depois `sanitize_email` como segunda tentativa) e consulta `get_user_by` mesmo se a string não for e-mail válido (falha fechado). Casos novos em `test_conta_da_equipe` (espaços, tab/newline, CRLF, caixa, string não resolvível = false, organizador comum com espaços = false).
- I2 conta própria: `Organizador::travar_propria_conta` (`map_meta_cap`, prio 99: `edit_user/delete_user/promote_user/remove_user` sobre si mesmo => `do_not_allow` só para `e_so_organizador`) e `sem_senhas_de_aplicativo`. Testes: `POST /wp/v2/users/me` com e-mail+senha => 403, e-mail e hash intactos; caps negadas; app passwords indisponíveis; admin ainda edita o organizador; `salvar_perfil` segue funcionando; assinante e curador mantêm edição (REST 200) e app passwords; assinante que vira organizador perde.
- I3 `Paginas::definir_nao_cachear()` chamado por `sem_cache()`: `define('DONOTCACHEPAGE')` atrás de `! defined` e do filtro `agenda_maisblog_definir_donotcache` (true). O teste devolve false e conta chamadas: 3 páginas = 3, lista e cidade = 0. Limite: a constante em si não é asserida (vazaria no processo PHPUnit).
- Minors: chaves também com `rawurlencode` (`Links::codificar`); `Publico::pagina_comunidade(?WP_Query)` única lista branca (usada em `e_pagina_agenda`, `titulo`, `Paginas::atual`).
- RED: 4 falhas (equipe com espaços; REST 200 em vez de 403; trava; contador 0 em vez de 1). GREEN focado: 74 testes OK; suíte completa: `OK (331 tests, 1664 assertions)`.
- Mutações (cada uma falha e foi restaurada): sem normalização (1), sem filtro map_meta_cap (2), sem filtro de senhas de app (1), sem chamada de DONOTCACHEPAGE (1).
