# Task 8a — `Comunidade/Acesso.php` (login por código de 6 dígitos)

## O que foi feito
- `includes/Comunidade/Acesso.php` (novo, ~400 linhas; uma única responsabilidade) e `tests/TestAcesso.php` (46 testes, 391 asserções).
- Nada em `Plugin.php`: `Acesso` não registra hooks; a Task 8b liga a tela e o gancho.

### API pública
| Método | Contrato |
|---|---|
| `pedir_codigo(string $email, string $ip): true\|WP_Error` | (brief dizia `void`; devolve resultado para a tela). Sucesso é sempre `true`. Erros: `agenda_acesso_email` (formato) e `agenda_acesso_limite` (limite, trava ocupada ou conta impossível: mesma mensagem genérica). |
| `verificar(string $email, string $codigo, string $ip): int\|WP_Error` | Token vem do cookie `agenda_maisblog_acesso`. Uma única resposta de erro `agenda_acesso_codigo` para qualquer causa. |
| `entrar(int $user_id): true\|WP_Error` | Só aceita ID que `verificar` aprovou NESTA requisição (prova de uso único, estática). Não é atalho de login. |
| `entrando(): int` | ID em entrada por este fluxo (0 fora dele). |
| `nonce_pedir()`, `nonce_verificar()`, `CAMPO_NONCE` | Nonce do passo 1 e nonce do passo 2 preso ao token do cookie (`''` sem cookie). |
| `receber_pedido(array $post)`, `receber_verificacao(array $post)` | Recebem o `$_POST` cru (fazem `wp_unslash`), conferem nonce e chamam pedir/verificar+entrar. A 8b só chama estes dois e mostra o erro. |
| `chave_trava_verificacao(string $token)` | Só para o teste de corrida. |
| ação `agenda_maisblog_acesso_cookie` ($valor, $opcoes) | Observação do cookie emitido (cabeçalho não é observável no CLI). |

### HOOK QUE A 8b DEVE USAR
**`add_action('agenda_maisblog_acesso_entrou', [Login::class,'apos_login'])`** — ação disparada por `Acesso::entrar()` (`$user_id`), SOMENTE depois de código verificado, nunca por login com senha. É o ponto único onde `Organizador::tornar_organizador`, `agenda_confirmado_em`, remoção de `agenda_pre_criado` e a ação `agenda_maisblog_organizador_entrou` devem acontecer (prova de posse do e-mail antes de qualquer mudança de papel).
`wp_login` também dispara dentro de `entrar()`; se a 8b preferir ouvir `wp_login`, deve condicionar a `Acesso::entrando() === (int) $user->ID` (no login por senha vale 0 — testado). Recomendo a ação própria.
O `$remember` de `wp_set_auth_cookie` é `true` só para `e_so_organizador` no momento de `entrar`. Assinante comum que ainda não é organizador sai com sessão curta; a 8b, em `apos_login`, deve refazer `wp_set_auth_cookie($id, true, is_ssl())` depois de `tornar_organizador` (como o brief já prevê). Os 90 dias são do `auth_cookie_expiration` da 8b (aqui o cookie "lembrar" do núcleo = 14 dias; testado `> 10 dias` vs `< 3 dias`).

## Decisões e justificativas
1. **Aviso à equipe: enviado** ("Sua conta entra pelo login do painel", botão `wp_login_url()`). Justificativa: equaliza o trabalho/tempo (todo caso faz um `wp_mail`), ajuda a equipe que erra o caminho, e só chega à caixa do dono (não revela nada a quem pediu). Bloqueado recebe aviso genérico ("fale com a equipe"). Risco: encher a caixa de alguém — contido pelos limites 3/15 min por e-mail e 10/h por IP (que valem para qualquer e-mail).
2. **Isca**: equipe/bloqueado também ganham token, cookie, registro em transiente (uid 0) e passam pela mesma verificação; nenhum código enviado vale (`uid > 0` exigido). Conta existente, que não criou conta, gasta um `wp_hash_password` para igualar o custo de `criar_novo`. Tempo continua não sendo perfeitamente igual (SMTP, inserts): reduzido, não eliminado.
3. **Conta nova**: `criar_novo` só para e-mail sem conta, dentro de `Trava('acesso_conta:<hmac email>')`, que também faz a troca do código vigente. Assinante/organizador/equipe existentes nunca são alterados (testado: papéis e metas iguais antes/depois, inclusive após verificar+entrar). A conta nova nasce com o papel (comportamento de `criar_novo`, Task 6) e `agenda_pre_criado`.
4. **Código**: `random_int` 000000–999999 com zero à esquerda; HMAC-SHA256 (`wp_salt('auth')` + finalidade + hash do token, então o mesmo código em outro pedido gera outro digest); registro em transiente `agenda_ac_r_<hash do token>` com `{u, e (hmac do e-mail), c, t, ate}`; ponteiro `agenda_ac_p_<hmac e-mail>` aponta o registro vigente (novo pedido apaga o anterior). Nem código, nem e-mail, nem token em claro no banco (testado).
5. **Verificação** inteira dentro de `Trava('acesso_ver:<hash do token>')`, leitura fresca do transiente (descarta cache de opções), 5 tentativas por código (o 5º erro apaga o registro), uso único, `hash_equals`, sem curto-circuito entre e-mail e código. Entrada malformada segue o mesmo caminho e gasta tentativa.
6. **Orçamentos extras de falha** (além do brief, por força bruta distribuída em vários códigos): 10 erros/hora por e-mail e 20 erros/hora por IP, via `Limite`, consumidos FORA da trava de verificação (evita `GET_LOCK` aninhado, que a docs da `Trava` restringe a MySQL 5.7+). Sem orçamento ⇒ recusa sem comparar. Custo: um atacante pode esgotar o orçamento do e-mail da vítima por 1 h (negação de login, não invasão); a escolha foi pelo lado seguro. Sem esses orçamentos o teto seria 15 palpites/15 min por e-mail.
7. **Cookie** `agenda_maisblog_acesso`: token de 48 hex, HttpOnly, SameSite=Lax, Secure em SSL, `COOKIEPATH`, 15 min. O e-mail nunca está em URL; o passo 2 leva o e-mail no corpo do POST (campo oculto/digitado), não em query string.
8. **CSRF**: passo 1 com nonce público (`agenda_acesso_pedir`; para anônimo o nonce do WP é igual para todos, serve só contra POST cego). A proteção real do login-CSRF é o nonce do passo 2, derivado do token do cookie HttpOnly: um site atacante não consegue forjá-lo. Recusa por nonce não gasta tentativa.
9. **Sessão**: `entrar` destrói no servidor o token de sessão que o navegador apresentava (de qualquer conta), `wp_set_current_user` + `wp_set_auth_cookie` (token novo sempre), dispara `wp_login` com a marca e a ação própria, e apaga o cookie do fluxo.
10. **Log**: nada gravado em `agenda_log` (um registro por pedido permitiria inundar a tabela permanente; e o brief proíbe dados pessoais). Mensagens de erro fixas, sem e-mail.

## TDD
- RED: `npx @wordpress/env run tests-cli --env-cwd=wp-content/plugins/agenda-maisblog vendor/bin/phpunit --filter TestAcesso` → `Tests: 46, Assertions: 0, Errors: 46` (`Class "MaisBlog\Agenda\Comunidade\Acesso" not found`).
- GREEN: mesmo comando → `OK (46 tests, 391 assertions)`.
- Suíte completa: ver resultado no final deste arquivo.

## Mutações (proteção removida ⇒ teste falha; arquivo restaurado e conferido por `cmp`)
| Proteção removida | Teste(s) que falharam |
|---|---|
| máximo de 5 tentativas | `test_forca_bruta_sexta_tentativa…`, `test_entrada_malformada…` |
| uso único | `test_codigo_de_uso_unico` |
| validade no registro | `test_codigo_expirado_e_recusado` |
| novo pedido invalida o anterior | `test_novo_pedido_invalida_o_codigo_anterior` |
| equipe (checagem por e-mail E por ID juntas) | `test_equipe_nao_recebe_codigo_e_nao_entra` |
| bloqueado no pedido | `test_bloqueado_nao_recebe_codigo_nem_entra` |
| `pode_entrar` (equipe/bloqueado na verificação/entrada) | `test_codigo_emitido_antes…`, `…bloqueado…`, `test_entrar_recusa_equipe_e_bloqueado…` |
| `criar_novo` dentro da Trava | `test_criar_novo_roda_dentro_da_trava` |
| limite por e-mail / por IP | `test_limitado_responde_igual…` / `test_limite_por_ip` |
| `hash_equals` → `==` | `test_comparacao_nao_e_frouxa` |
| Trava na verificação | `test_verificacao_exige_a_trava…`, `test_corrida_outra_requisicao…` |
| leitura fresca (cache de opções) | `test_leitura_fresca_dentro_da_trava…` |
| nonce (ambos formulários) | `test_pedido_sem_nonce_valido…`, `test_verificacao_exige_nonce_preso_ao_cookie…` |
| nonce preso ao token | `test_verificacao_exige_nonce_preso…` |
| destruir sessão do navegador | `test_entrar_regenera_a_sessao`, `test_sessao_de_outra_conta…` |
| `$remember` só organizador | `test_lembrar_so_para_conta_de_organizador` |
| prova de verificação em `entrar` | `test_entrar_exige_codigo_verificado…` |
| vínculo com o e-mail | `test_email_diferente_do_pedido_e_recusado` |
| orçamentos de falha por e-mail / IP | `test_orcamento_de_falhas_por_email…` / `…por_ip…` |
| segredo do site no HMAC | `test_segredo_do_site_entra_na_validacao` |
| TTL de 15 min do transiente | `test_registro_expira_em_quinze_minutos` |
| marca `entrando()` | `test_entrar_loga_dispara_acao_propria…` |
| cookie HttpOnly / apagar cookie do fluxo | `test_cookie_do_fluxo…` / `test_entrar_loga…` |
| aviso à equipe | `test_equipe_nao_recebe_codigo_e_nao_entra` |

Observação: remover SÓ a checagem de equipe por e-mail, ou SÓ a por ID, não derruba teste (cada uma cobre a outra: defesa em profundidade intencional); removidas juntas, falha.

## Limitações honestas / para a revisão
- Tempo constante do `hash_equals` e igualdade de tempo de resposta entre casos não são mensuráveis em teste; `test_comparacao_nao_e_frouxa` testa o comparador por reflexão (o `==` falharia), mais a mutação.
- O trabalho "falso" (`wp_hash_password` para contas existentes) não tem teste (não observável); a igualdade de efeitos observáveis (1 cookie, 1 registro, 1 e-mail, mesma resposta) tem.
- Pedido de um atacante para o e-mail da vítima invalida o código pendente dela (limitado a 3/15 min por e-mail).
- Brief dizia `pedir_codigo(): void`; devolve `true|WP_Error` (compatível com quem ignora o retorno).
- A tela precisa chamar `Paginas::sem_cache` (já é feito para `/agenda/entrar/` por `Paginas::despachar`).

## Para clicar (8b)
Nada de UI nesta task. Na 8b: pedir código com e-mail novo/organizador/editor, conferir e-mails recebidos, errar 5 vezes, reutilizar, pedir novo e usar o antigo.

- Suite completa: OK (420 tests, 2247 assertions).

## Rodada de correção 1 (revisão Opus)
**Important 1 (travar a vítima com cookies inventados).** `verificar` agora lê o registro do token antes de qualquer orçamento. Sem registro vivo (inventado, vencido, apagado, substituído), `conferir` devolve a sentinela `SEM_REGISTRO` e NADA do e-mail digitado nem da tentativa por código é gasto; só um orçamento próprio por IP (`acesso_nr`, 30/h). Esgotado, o IP é recusado com a mesma resposta genérica (inclusive com código real). Os orçamentos de falha (10/h e, novo, 30/24 h) passam a ser do e-mail GUARDADO no registro, nunca do digitado; isca de equipe/bloqueado continua contando como registro.
**Important 2 (IPv6).** `Limite::agrupar()` (usado por `Limite::ip()`, portanto por `chave_ip`, e por `Acesso::ip_valido`): IPv6 → prefixo /64, `::ffff:a.b.c.d` → IPv4, inválido → `0.0.0.0` (documentado: atrás de proxy/WAF o IP real precisa entrar pelo filtro `agenda_maisblog_ip`, item do checklist do Plano 3).
**Minors:** (1) `conferir` só aceita/regrava o registro que o ponteiro do e-mail ainda aponta; um registro velho que reapareça é apagado e recusado (certo ou errado). (2) teto diário de 30 falhas por e-mail do registro. (3) estado estático (`provados`, `entrando`) zerado em `set_up/tear_down` por reflexão. (4) textos dos e-mails com `__()`/`sprintf`.

RED (código anterior, `--filter 'TestAcesso|TestTrava'`): 6 falhas, todas pelo motivo declarado — `test_cookies_inventados…` e `test_falhas_reais_contam_no_email_do_registro…` ("false is true": orçamento da vítima gasto), `test_teto_diario…` (código certo aceito), `test_registro_antigo_que_reaparece…` (aceito), `test_limites_de_pedido_valem_por_prefixo_ipv6` e `test_ipv6_vira_o_prefixo_64…` (baldes por endereço completo). Obs.: a primeira execução RED tinha um erro de `use` no teste (corrigido, e o RED foi refeito com o código antigo).
GREEN: `OK (83 tests, 659 assertions)` nas classes TestAcesso/TestTrava/TestEmails (antes da última asserção extra), depois `TestAcesso|TestTrava`: 51 asserções… ver suíte completa abaixo.
Mutações (removida a proteção ⇒ falha): portão do IP sem registro → `test_cookies_inventados…`; orçamento no e-mail digitado → `test_falhas_reais_contam…`; teto diário → `test_teto_diario…`; checagem do ponteiro → `test_registro_antigo…`; `Limite::ip()` sem agrupar → `test_ipv6_vira_o_prefixo_64…` (o teste de pedidos por /64 do Acesso cobre `ip_valido` separadamente).

Registrado, não implementado: filtro `agenda_maisblog_ip` no go-live (Plano 3); limite de 3 pedidos/15 min por e-mail é compartilhado entre atacante e vítima (exigência do plano, nota operacional); o caminho `emitir`→null é distinguível em teoria; a 8b deve chamar `receber_pedido/receber_verificacao` antes de qualquer saída (cabeçalhos do cookie) e desligar reset/login por senha de organizador-só.
Suite completa apos a rodada: OK (426 tests, 2379 assertions).
