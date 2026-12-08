# Task 8b, parte 1 — tela `/agenda/entrar/`, primeiro acesso e ligação do código à sessão

## O que foi feito
- `includes/Comunidade/Login.php` (novo): `iniciar()` (3 ganchos), `apos_login()`, `receber_post()` (passos `pedir` / `verificar` / `perfil`), `render()` (filtro `agenda_maisblog_render_entrar`).
- `includes/Vista/EntrarVista.php` (novo): passo 1 (e-mail), passo 2 (código), perfil. BEM `agenda-form*`, tudo escapado.
- `includes/Plugin.php`: `Comunidade\Login::iniciar()`. `assets/agenda.css`: `.agenda-form*` mínimo.
- `tests/TestLogin.php`: 32 testes, 194 asserções, todos pelos ganchos reais (`template_redirect` -> `Paginas::despachar` -> `agenda_maisblog_post_entrar` / `render_entrar`).
- Não tocado: `wp-login.php`, `allow_password_reset`, `wp_authenticate_user`, `auth_cookie_expiration` (Parte 2).

## Decisões
1. `apos_login` ligado só a `agenda_maisblog_acesso_entrou` e, além disso, exige `Acesso::entrando() === $id` (a ação disparada à mão fora do fluxo não promove ninguém; `wp_signon` nunca chega lá). Equipe e bloqueado: nada muda (a checagem de equipe também existe em `tornar_organizador`: defesa em profundidade, por isso removê-la de `apos_login` sozinha não derruba teste).
2. Cookie de 90 dias NÃO é desta parte: reemite-se `wp_set_auth_cookie($id, true, is_ssl())` só quando o papel acabou de ser dado (quem já era organizador sai de `Acesso::entrar` com a sessão longa; reemitir criaria um segundo token de sessão à toa). O token da sessão curta anterior fica órfão no servidor (o navegador o perde; expira em ~2 dias). Minor.
3. Fluxo: pedido bem-sucedido renderiza o passo 2 na mesma requisição (sem redirecionar; o e-mail vai só no corpo do POST, campo oculto escapado). Código certo ⇒ `wp_safe_redirect`: perfil completo ⇒ `Links::volta_segura($volta)`; incompleto ⇒ `Links::entrar($volta)` (o perfil aparece na própria tela). Nenhum e-mail em URL.
4. Isca (honeypot) preenchida: mesma tela de sucesso do passo 2, sem e-mail, sem conta, sem gastar limite.
5. Cookie do fluxo perdido no passo 2: volta ao passo 1 com "A página expirou".
6. Perfil só para conta que `e_so_organizador` e esteja logada, só a própria (ignora `user_id`/`ID` do POST). Um assinante comum logado por senha que abre a tela vê o passo 1 (o código o promove) e o POST de perfil dele é ignorado. Isto fecha a nota 3 da revisão da Task 6 no que cabe a esta tela, mas o portão de `enviar`/`meus-eventos` (hoje "logado + perfil completo") continua sendo decisão da Task 11 (um assinante com perfil completo gravado por outro meio ainda passaria).
7. Limites: só os de `Acesso` (nenhum novo).
8. Perfil pré-preenchido com o já gravado; opt-in desmarcado por padrão (marcado só se já estava gravado ou reenviado).

## TDD
- RED: `npx @wordpress/env run tests-cli --env-cwd=wp-content/plugins/agenda-maisblog vendor/bin/phpunit --filter TestLogin` ⇒ `Tests: 28, Assertions: 0, Errors: 28` (`Class "MaisBlog\Agenda\Comunidade\Login" does not exist`).
- GREEN: mesmo comando ⇒ `OK (28 tests, 176 assertions)`; depois dos testes extras das mutações sobreviventes: `OK (32 tests, 194 assertions)`.
- Obs.: `go_to()` do WP não preenche `$_GET` a partir da query; o helper de teste define `$_GET['volta']`.

## Mutações (proteção removida ⇒ teste falha; arquivos restaurados e conferidos)
| Proteção removida | Testes que falharam |
|---|---|
| guarda `Acesso::entrando()` | `test_apos_login_so_pelo_fluxo_do_codigo` |
| reemissão do cookie longo | `test_apos_login_organizador_e_confirmado_e_cookie_longo_reemitido` |
| bloqueado em `apos_login` | `test_bloqueado_nao_vira` |
| apagar `agenda_pre_criado` | `test_conta_pre_criada_perde_a_marca_ao_entrar` |
| `agenda_confirmado_em` | os dois testes acima de confirmação |
| honeypot | `test_honeypot_preenchido_nao_envia_nada` |
| nonce do perfil | `test_nonce_invalido_no_perfil_nao_salva`, `test_nonce_de_outra_acao_ou_usuario_nao_serve` |
| `e_so_organizador` no perfil | `test_perfil_so_para_logado` |
| `volta_segura` após o perfil | `test_perfil_salvo_pelo_gancho_real_e_completa`, `test_perfil_salvo_vai_para_volta_segura`, `test_fluxo_completo_pelos_ganchos_reais` |
| `volta_segura` após o código (perfil completo) | **sobreviveu** na 1a rodada; novo `test_login_de_perfil_completo_vai_para_volta_segura` agora falha |
| fallback quando o cookie do fluxo some | **sobreviveu**; novo `test_cookie_do_fluxo_perdido_volta_ao_passo_1` agora falha |
| `esc_attr` do e-mail no passo 1 | **sobreviveu**; novo `test_email_invalido_reenviado_sai_escapado_no_passo_1` agora falha |
| `esc_attr` do e-mail oculto (passo 2) | **sobreviveu**; novo `test_vista_escapa_o_email_do_campo_oculto_do_passo_2` (e `test_render_escapa_valores_reenviados`) agora falham (o e-mail passa por `sanitize_email` antes de chegar ao passo 2, por isso o teste da vista é direto) |
| `esc_attr` do nome | `test_render_escapa_valores_reenviados` |
| opt-in marcado por padrão | `test_optin_desmarcado_por_padrao` |
| ponto de extensão `agenda_maisblog_login_opcoes` | `test_render_passo_1_tem_nonce_honeypot_e_extensao` |
| `esc_html` da mensagem de erro | **sobreviveu**; novo `test_vista_escapa_a_mensagem_de_erro` agora falha |
| `required` do aceite | `test_perfil_incompleto_mostra_perfil_sem_redirecionar` |

Obs.: as mutações foram aplicadas uma por vez, com restauração conferida por `diff`. Uma rodada anterior foi interrompida (limite de API) e refeita do zero para as que faltavam.

## Resultado final
- `--filter TestLogin`: `OK (33 tests, 200 assertions)`.
- Suíte completa (uma vez): `OK (459 tests, 2579 assertions)` (antes: 426).

## Para clicar (humano, em navegador)
- `/agenda/entrar/`: pedir código com e-mail novo, de organizador e de editor; conferir os e-mails recebidos e que a tela é a mesma nos três.
- Errar o código 5 vezes; reutilizar; pedir novo e usar o antigo; esperar 15 min.
- Primeiro acesso: tela de perfil (cidade, "você é", aceite com link, opt-in desmarcado), erros por campo, redirecionamento para a volta (`?volta=/agenda/enviar/`).
- Layout em celular, teclado numérico no campo do código (autocomplete `one-time-code`), campo isca invisível mas fora do foco.
- Conferir no navegador que a sessão do novo organizador dura (cookie "lembrar").

## Parte 2 (ainda por fazer, NÃO feita aqui)
- `allow_password_reset` ⇒ false para `e_so_organizador` (e bloqueado), para o "esqueci a senha" não contornar o código/limites/bloqueio.
- `wp_authenticate_user` recusa login por senha de `e_so_organizador` e de bloqueado (mensagem sem diferença visível; `wp_signon`/XML-RPC/REST incluídos).
- `auth_cookie_expiration` ⇒ `90 * DAY_IN_SECONDS` para `e_so_organizador` com lembrar (hoje o cookie "lembrar" do núcleo = 14 dias); curador/admin inalterados.
- Decidir (Task 11) se `enviar`/`meus-eventos` exigem `e_so_organizador || e_conta_da_equipe` em vez de só "logado + perfil completo".
- Opcional: ao bloquear, `WP_Session_Tokens::destroy_all`.

## Minors / ideias não implementadas
- Token de sessão curta órfão após a promoção (decisão 2).
- `Avisos` é do painel (transiente por post); a tela usa avisos em linha (`role="alert"`).
