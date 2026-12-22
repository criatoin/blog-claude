# Task 8b, parte 2 — política de autenticação do organizador

## O que foi feito (`includes/Comunidade/Login.php`, ganchos em `Login::iniciar()`)
| Gancho | Método | Efeito |
|---|---|---|
| `auth_cookie_expiration` (3 args) | `validade_do_cookie` | `90 * DAY_IN_SECONDS` só para `e_so_organizador` com `$lembrar`; resto inalterado |
| `authenticate` prio 30 (3 args) | `recusar_senha` | senha certa de conta sem senha vira o erro `incorrect_password` do núcleo |
| `allow_password_reset` (2 args) | `permitir_reset` | `WP_Error('invalidcombo', frase de "conta inexistente")` |
| `validate_password_reset` | `recusar_chave_de_reset` | chave emitida antes não conclui a troca (erro `invalid_key`) |
| `password_reset` | `interromper_reset` | último recurso dentro de `reset_password()`: `wp_die` antes de gravar a senha |
| `set_logged_in_cookie` (6 args) | `guardar_token` | guarda em memória o último token por usuário |
| (em `apos_login`) | | destrói o token da sessão curta ao reemitir a sessão de 90 dias |

"Conta sem senha" (`sem_senha`) = `e_so_organizador` OU (`bloqueado` E NÃO equipe). Equipe (inclusive equipe + papel de organizador, mesmo com `agenda_bloqueado` residual) nunca é afetada. Assinante comum sem o papel: inalterado.

## Decisões (com evidência do núcleo, WP 7.1.5 do wp-env)
1. **Login por senha: `authenticate` e não `wp_authenticate_user`.** `wp-includes/user.php:203` (`wp_authenticate_username_password`) e `:285` (`..._email_password`) rodam `wp_authenticate_user` ANTES de `wp_check_password`. Um erro próprio ali apareceria para qualquer um que adivinhasse um login/e-mail, mesmo sem saber a senha ⇒ enumeração de organizadores. Em `authenticate` prio 30 (depois de senha, e-mail e senha de aplicativo, todos prio 20) só se chega com a senha CERTA; devolvemos o mesmo erro `incorrect_password` com a mesma mensagem do núcleo (pedida ao próprio `wp_authenticate_username_password`/`..._email_password` com senha aleatória, escolhendo por login ou e-mail digitado). Senha certa e senha errada ficam idênticas (testado: código e mensagem iguais; e igual à de assinante comum com senha errada, a menos do nome). Cobre `wp-login.php`, `wp_signon`, XML-RPC (`wp_xmlrpc_server::login` chama `wp_authenticate`) e senha de aplicativo (que também passa por `authenticate`; testado criando uma senha de aplicativo à força e forçando a disponibilidade: recusada). Senha vazia é exceção (é a sessão por cookie: `wp_authenticate_cookie`), com teste.
2. **"Esqueci a senha": `allow_password_reset` devolvendo `WP_Error`, não `false`.** `retrieve_password()` (user.php:3262) não consulta `allow_password_reset`; quem consulta é `get_password_reset_key()` via `wp_is_password_reset_allowed_for_user()`, e com `false` devolve `no_password_reset` = "Password reset is not allowed for this user", que denunciaria a conta. Com `WP_Error` o núcleo repassa o erro como está (`retrieve_password` faz `if ( is_wp_error( $key ) ) return $key`). A frase é a de "conta inexistente" (`invalidcombo`, igual à de `invalid_email`/`invalidcombo` para e-mail desconhecido). Testado: mensagem do organizador === mensagem de e-mail inexistente === de login inexistente; nenhum e-mail enviado; nenhuma `user_activation_key` gravada. Diferença residual: o código do erro do ramo de e-mail desconhecido é `invalid_email`, o nosso é `invalidcombo`; a tela mostra só a frase (idêntica), então não é visível.
   - Tentei também `lostpassword_user_data`; a mutação que o removia sobreviveu (redundante), então foi removido.
3. **Chave emitida antes:** `check_password_reset_key()` não consulta `allow_password_reset`, então uma chave de quando a conta ainda era assinante continuaria válida. `validate_password_reset` (wp-login.php:993) recusa a conclusão; `password_reset` (dentro de `reset_password()`) é a rede de segurança. Testado com chave real emitida como assinante, depois `tornar_organizador`; e com organizador bloqueado.
4. **Token antigo:** `Acesso::entrar` abre a sessão curta (token T1) antes de `apos_login`. O token vem do `set_logged_in_cookie` (6º argumento), guardado em memória; `apos_login` o destrói depois de reemitir o cookie de 90 dias. Só o T1 (outra sessão do mesmo usuário em outro navegador sobrevive, testado). Quem já era organizador não reemite nada (inalterado).

## TDD / evidência
- RED: `--filter TestLoginSenha` (arquivo novo `tests/TestLoginSenha.php`, 29 testes, sem a implementação) ⇒ `Tests: 29, Assertions: 128, Failures: 14` (cookie 2 dias em vez de 90; reset devolvendo `true`/chave; `wp_authenticate` devolvendo `WP_User`; token curto ainda válido). Falhas pelos motivos esperados; as demais (curador/assinante inalterados, wp-login sem marcação) passaram antes por serem "continua funcionando".
- GREEN: `OK (29 tests, ...)`; depois de adicionar 2 testes (bloqueado sem o papel; sessão por cookie) ⇒ `OK (31 tests, 191 assertions)`.
- Suíte completa (uma vez): `OK (490 tests, 2770 assertions)` (antes: 459).

## Mutações (uma por vez, arquivo restaurado e conferido por `diff`)
| Proteção removida | Falhou |
|---|---|
| cookie sem `e_so_organizador` | `test_cookie_de_curador_e_admin_inalterado`, `..._equipe_e_organizador_ao_mesmo_tempo_inalterado` |
| cookie sem `$lembrar` | `test_cookie_de_90_dias_so_para_organizador_que_lembra` |
| `authenticate` desligado | login recusado (organizador, bloqueado), resposta idêntica, `wp_set_password` por outro fluxo, XML-RPC/REST |
| `allow_password_reset` desligado | `test_get_password_reset_key_recusa_organizador_com_mensagem_generica` |
| `validate_password_reset` desligado | `test_chave_de_reset_emitida_antes_nao_funciona`, `..._bloqueado_...` |
| `password_reset` desligado | `test_chave_de_reset_emitida_antes_nao_funciona` |
| `sem_senha` sem o ramo bloqueado | sobreviveu na 1a rodada; novo `test_conta_bloqueada_sem_o_papel_de_organizador_...` agora falha |
| ramo bloqueado sem excluir equipe | `test_reset_de_quem_e_equipe_e_organizador_continua`, `test_quem_e_equipe_e_organizador_continua_com_senha` |
| `destroy` do token curto | `test_token_antigo_destruido_ao_promover` |
| exceção de senha vazia | sobreviveu na 1a rodada; novo `test_sessao_por_cookie_do_organizador_nao_e_tratada_como_senha` agora falha |
| `lostpassword_user_data` (removido do código) | sobreviveu = redundante |

Observação: `wp_authenticate_cookie` no encadeamento completo `apply_filters('authenticate', null, '', '')` não devolveu usuário no ambiente de teste (ver `empty_username`), por isso o teste da exceção de senha vazia chama `Login::recusar_senha` diretamente com o `WP_User` vindo de `wp_authenticate_cookie`.

## wp-login.php intacto
`test_wp_login_sem_marcacao_da_agenda`: renderiza `login_head`/`login_form`/`login_footer`/`login_message`/`wp_login_form()` e afirma que não há "agenda" na saída (o campo `user_pass` continua), e que nenhum callback `MaisBlog\Agenda\…` está em 13 ganchos do wp-login. `test_login_da_equipe_ponta_a_ponta_pelo_signon`: admin entra com `wp_signon` com cookie de 2 dias. Senhas de aplicativo para organizador: ainda desligadas (Task 6, `wp_is_application_passwords_available_for_user` ⇒ false, testado).

## Caminhos residuais para uma conta de organizador obter sessão por senha
- Código que chame `wp_check_password()` diretamente (plugin de terceiros, "confirmar senha") não passa por `authenticate`. Nada no plugin faz isso.
- Quem tem a chave de reset de antes e usa `wp_set_password` por código/WP-CLI/banco: fora do alcance de filtros (acesso de servidor).
- Admin pode dar senha de aplicativo/trocar senha no painel; mesmo assim a senha não abre sessão (bloqueada em `authenticate`).
- Cookie de sessão já emitido continua válido até expirar (90 dias); ao bloquear, as sessões ativas não são destruídas (opcional já listado na parte 1: `WP_Session_Tokens::destroy_all`). Minor, não feito.
- Uma conta que NÃO é só organizador mas tem senha (assinante antigo que ainda não usou o código) mantém o login por senha até o primeiro acesso pelo código, por desenho.

## Para clicar (humano)
- `/wp-login.php`: entrar como admin/curador (inalterado), tentar o e-mail de um organizador com qualquer senha: mesma mensagem de senha incorreta que para um assinante.
- "Perdeu a senha?" com e-mail de organizador, de conta inexistente e de curador: organizador e inexistente mostram a mesma frase; curador recebe o e-mail.
- Conferir no navegador que o cookie do organizador logado pelo código expira em ~90 dias.

## Minors
- Ao promover assinante, limpar `user_activation_key` (hoje a chave antiga fica gravada, mas é inútil por causa dos ganchos).
- `Login.php` agora tem ~300 linhas; se crescer, extrair a política para `Comunidade/PoliticaDeSenha.php` (o plano não prevê esse arquivo).

---

# Rodada de correção 1 (revisão Opus)

## Importante 1: oráculo de credencial quando `user_login` é um e-mail
- Causa: `recusar_senha` copiava só uma das duas funções de senha do núcleo. Com senha certa dava "for the username X"; com senha errada o núcleo dava "for the email address X" (a segunda função, `wp_authenticate_email_password`, troca o erro).
- Correção: `recusar_senha` roda a mesma cadeia do núcleo, na mesma ordem, com uma senha aleatória errada e com o texto DIGITADO (nunca `user_login`): `wp_authenticate_username_password` -> `wp_authenticate_email_password` -> `wp_authenticate_application_password`. Se a cadeia devolver um `WP_User` (não deveria), erro genérico `incorrect_password`.
- Testes (pela cadeia real `wp_authenticate`): `test_senha_certa_e_errada_dao_a_mesma_resposta_quando_o_login_e_um_email` (a: login === e-mail; b: login é outro e-mail; c: login comum; digitado como login, como e-mail e em maiúsculas) e `test_resposta_do_organizador_tem_a_forma_da_de_um_assinante_comum` (mesmo código e texto, exceto o identificador, para as mesmas três formas).
- RED: `--filter TestLoginSenha` => `Tests: 35, Failures: 4`; o primeiro: esperado "for the email address <strong>orga@example.org</strong>", obtido "for the username ..." (oráculo reproduzido).
- Mutação: retirar `wp_authenticate_email_password` da cadeia => `test_resposta_para_organizador_e_identica_a_senha_errada`, `test_senha_certa_e_errada_...`, `test_resposta_do_organizador_tem_a_forma_...` falham. Retirar só o passo de senha de aplicativo não é distinguível fora de requisição de API (o núcleo devolve a entrada): sem mutação possível, mantido por fidelidade à ordem do núcleo.

## Minor 4: bloquear encerra sessões
`Organizador::bloquear` chama `WP_Session_Tokens::get_instance($alvo)->destroy_all()` só ao bloquear. `test_bloquear_organizador_encerra_as_sessoes_dele` (token real deixa de validar; token de outro organizador intacto; desbloquear não mexe). RED: falhou antes; mutação (linha removida) => falha. (Aviso: uma primeira tentativa de inserir a linha não se aplicou por indentação e as "mutações" dela da rodada eram vazias; refeitas depois de aplicada de verdade.)

## Minor 1: sessão por cookie pela cadeia real
`test_sessao_por_cookie_do_organizador_sobrevive_pela_cadeia_real`: `wp_signon([])` com `$_COOKIE[AUTH_COOKIE]` válido de organizador devolve `WP_User`. Passa já antes e depois. A mutação que removia a exceção de senha vazia NÃO derrubou esse teste: o ramo era inalcançável (o `wp_authenticate_cookie` do núcleo roda antes e a nossa regra só vê usuário com senha). Ramo removido de `recusar_senha`; o teste fica como guarda de regressão. O teste direto anterior (chamando o método) foi apagado.

## Minor 2: senha de aplicativo alinhada
Regra única `Organizador::sem_senha(int)` (organizador-só OU bloqueado sem ser equipe); `Login` (login, reset, chave) e `Organizador::sem_senhas_de_aplicativo` usam-na. `test_senha_de_aplicativo_indisponivel_para_organizador_e_bloqueado_mas_nao_para_equipe` (organizador, bloqueado sem o papel, assinante, curador e equipe com marca residual). Mutações: filtro só com `e_so_organizador` => falha (bloqueado); sem excluir equipe => falham os testes de equipe e o de senha de aplicativo. A metade enganosa REST do teste `test_xmlrpc_e_rest_...` foi removida (ficou só o XML-RPC).

## Resultado
- `--filter TestLoginSenha`: `OK (35 tests, 251 assertions)`.
- Suíte completa (uma vez): `OK (494 tests, 2830 assertions)` (antes: 490).
- Não feito (registrado): higiene de testes, extração de `PoliticaDeSenha.php`.
