# Rodada 2 — correções da revisão geral (22/12/2026)

Valem todas as "Regras para quem executa" de `2026-12-22-refatoracao.md`. Teste que falha primeiro, depois a correção.
Um commit por grupo (A, B, C). Sem push, sem deploy, sem serviços externos.

## A. Nada pode ficar pendurado
1. `requirements.txt`: `google-genai>=1.0.0,<4` (a atual é 3.12; `<3` rebaixaria a produção).
2. `wp_publish.py`: `timeout` em todas as chamadas `requests` (30 s; 60 s em upload e criação de post). Exceção de rede
   sai com código 1 e mensagem curta no stderr, sem traceback e sem credenciais.
3. `gmail_fetch.py`: `IMAP4_SSL(..., timeout=60)`.
4. `processos.rodar`: tempo limite padrão de 600 s, configurável. Estourou: devolver `CompletedProcess` com
   `returncode=124` e stderr explicativo, sem levantar exceção. Idem no `subprocess.run` de `run_resumo_diario.py`.
5. `llm_call.py`: `if e.response` é sempre falso em erro HTTP (`bool(Response)` é falso para 4xx/5xx). Usar
   `is not None`, para a espera do 429 funcionar. Não repetir em 400, 401, 402, 403 e 404: falhar na hora.
   Na última tentativa, não esperar à toa. Testar com `requests.Response` real, não com mock.

## B. E-mails perdidos
Hoje a busca usa `SINCE <hoje>`: o que chega depois do ciclo das 17h, à noite e no fim de semana nunca é lido. Além
disso, pega só os 10 mais recentes, contando os já processados.
1. Janela de 96 h (cobre sexta à noite até segunda; constante no topo do arquivo).
2. Ler primeiro só os cabeçalhos (`BODY.PEEK[HEADER.FIELDS (MESSAGE-ID)]`), excluir os já processados
   (`.tmp/processed_emails.json`, mesmo identificador de hoje, inclusive o fallback pelo número da mensagem) e só
   então baixar os `--max` mais ANTIGOS com `BODY.PEEK[]`. `RFC822` marca como lido, ao contrário do que diz o
   comentário. Caixa vazia e falha em uma mensagem não derrubam as demais.
3. Limite de tentativas: `.tmp/releases_tentativas.json` via `estado.atualizar_json`, com máximo de 5 por e-mail
   que termine em erro (conteúdo, WordPress, exceção ou avaliação com `_erro`). No quinto erro: marcar como
   processado e alertar no Telegram com o assunto. Sucesso ou descarte limpa o contador. Não contar em
   `--dry-run`, nem quando o problema é geral (modelo fora do catálogo ou falha ao buscar e-mails). Sem isso, um
   e-mail com defeito gastaria IA a cada hora por 4 dias e travaria a fila.
4. Anexos: nome sanitizado (só o nome-base, sem `/`, `\`, `..` nem caracteres de controle; limite de 120
   caracteres, preservando a extensão). Charset desconhecido em cabeçalho ou corpo cai para UTF-8 com `replace`.
5. Falha ao buscar e-mails gera `_alertar("gmail_falhou", ...)`: hoje só aparece no log e no resumo.

## C. Cards que somem
1. Legendas MarkdownV2 são cortadas DEPOIS de escapadas (`caption[:1021]`), o que pode partir um escape, o negrito ou
   o link: o Telegram recusa e o card se perde. Encurtar o texto puro antes de escapar, preservando título e link
   de edição. Vale para o card de release, a arte do Instagram, a imagem pendente e a agenda.
2. Se o Telegram recusar a formatação (400), reenviar em texto simples, com os mesmos botões.
3. Se o card não sair de jeito nenhum, `run_releases` alerta com título e link do rascunho. Os comandos
   `send-release` e `send-image-pending` devem sair com código diferente de 0 quando `ok` for falso.
4. `trash_post`: post já na lixeira ou inexistente (404/410) conta como sucesso; o card não pode ficar preso.

## Entrega
Relatório curto: commits, contagem de testes por grupo, mudanças de comportamento e o que ficou em dúvida. Atualizar
`directives/release-to-post.md` com a janela, o limite de tentativas e os alertas.
