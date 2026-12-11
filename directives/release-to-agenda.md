# Diretiva: Release para Agenda +blog

## Objetivo
Quando um release traz evento gratuito, cadastrá-lo na Agenda da Comunidade (plugin WP
`agenda-maisblog`, versão **0.3.16**) como **rascunho**, e pedir aprovação no Telegram com
[Publicar na agenda] / [Descartar]. Nada vai ao ar sem clique humano.
Roda dentro de `execution/run_releases.py`, logo depois de `extrair_fatos` e antes da relevância
do post. Falha na agenda nunca derruba o post (erro vira log "Agenda falhou (seguindo)").

---

## Regras de entrada (quem decide é o código, não a IA)
A IA só extrai fatos (`extrair_eventos`, 1 chamada). `filtrar()` em `execution/agenda_eventos.py` decide:

1. **Só gratuito.** Preço pago (R$, "inteira", "meia entrada") é recusado. Preço ambíguo ou
   não reconhecido também é recusado. **Preço não informado entra com alerta** "preço não informado" no card.
2. **3 cidades:** Americana, Santa Bárbara d'Oeste, Nova Odessa. Qualquer outra é recusada.
   (Sumaré fica fora da agenda.)
3. **Sem política.** IA marca `politico`/`tema_ok`; além disso há lista de palavras de bloqueio
   (prefeito, vereador, câmara municipal, posse, candidato...). Programas e atividades da
   Prefeitura (oficinas, cursos, shows) são aceitos. Inauguração só se for cultural
   (inauguração de obra é bloqueada).
4. **Obrigatórios:** data, hora de início e local (nome ou rua). Sem um deles, recusa.
   Hora de fim ausente entra com alerta "término não informado".
5. Data passada, série sem início/fim, série acima de 12 meses ou mais de 20 datas avulsas: recusa.
6. Hora de fim menor que a de início só vale se virar a noite (até 06:00); senão é descartada
   como erro da IA (vira "término não informado"). Fim igual ao início também vira "término não informado".
7. Série semanal/mensal precisa ter ao menos uma ocorrência entre max(de, hoje) e ate; senão é
   recusada como "série sem nenhuma data".
8. Evento só com rua (sem nome do local): o payload usa "rua, número" como `local.nome`
   (o site exige nome, senão responde 422 `agenda_sem_local`).

Tipos de repetição: `unico`, `semanal`, `mensal`, `avulsas`. O formato da `regra` espelha
`wordpress/agenda-maisblog/includes/Recorrencia.php`.

---

## Fluxo
1. `run_releases.py` chama `agenda_eventos.processar_release(email, texto, fatos, hoje, capa, dry_run)`.
2. Se o email já está em `.tmp/agenda_processados.json`, pula.
3. `extrair_eventos` devolve lista, `[]` (sem eventos) ou `None` (IA falhou). `None` retorna
   erro e **não marca o email**, então a próxima rodada tenta de novo. `[]` é resultado normal.
4. `filtrar` separa aceitos e recusados (com `motivo_recusa`, listado no log).
5. Para aceitos: gera a capa (a foto do release, via `capa()`, no máximo 1 vez) e sobe na mídia do WP.
6. `wp_publish.agenda_importar` cria o rascunho (idempotente pela `chave` = email + título + primeira data).
7. `telegram_notify.cmd_send_agenda` manda o card com foto, quando, onde, cidade, categoria, alertas
   e links de editar/prévia. O texto do "quando" é montado por código.
8. Clique no Telegram: `agpub:<id>` publica, `agdesc:<id>` descarta (`telegram_bot.py`).
9. **Erros e tentativas.** O site responder 4xx (exceto 401, 403, 408 e 429) em `agenda_importar` não é erro:
   o evento é recusado (`motivo_recusa = "site recusou: <mensagem>"`), o bot manda uma linha
   "Evento do release não entrou na agenda: TÍTULO (motivo)" e o email pode ser marcado.
   Só status 0, 5xx, 401, 403 (credencial errada é problema de configuração), 408 e 429 (e falhas de upload, card ou IA) são `erros` e deixam o email sem
   marca: a próxima rodada reimporta (o WP devolve o mesmo evento) e **reenvia o card** se o
   rascunho ainda não tem entrada em `pending_agenda.json`.
10. **Teto de 3 tentativas.** Cada rodada com erro soma 1 em `.tmp/agenda_tentativas.json`
    (`{email_id: n}`). Na 3a o email é marcado como feito e o bot avisa "Agenda: desisti do release
    ASSUNTO depois de 3 tentativas (motivo)". Sucesso zera o contador. Limitação: cada tentativa
    com aceitos reenvia a capa para a mídia do WP (o upload vem antes do importar), então até 2
    mídias órfãs por release problemático.

**Evento sem foto:** não é importado. O bot manda aviso "Evento para a agenda sem foto: ..." e a
pessoa cadastra pelo painel do WP (Agenda), enviando a imagem.

---

## Arquivos
- `execution/agenda_eventos.py`: extração, filtros, dedup, orquestração.
- `execution/wp_publish.py`: `agenda_importar`, `agenda_publicar`, `agenda_descartar`
  (nunca levantam; erro vira `{ok: False, status, message}`).
- `execution/telegram_notify.py`: `cmd_send_agenda`, `send-agenda`, `texto_card_agenda`.
- `execution/telegram_bot.py`: `_handle_agenda_callback` (só o chat autorizado clica).
- `wordpress/agenda-maisblog/includes/Rest/Importar.php`: rotas e regras no site.
- Spec: `docs/superpowers/specs/2026-12-11-agenda-automatica-releases-design.md`.

## Rotas (`/wp-json/agenda/v1/`, auth WP Application Password)
- `POST importar`: 201 criado; 200 se a `chave` já existe (devolve o mesmo evento);
  422 dados incompletos (sem título/chave, cidade, local) ou regra inválida.
  O local é casado por nome normalizado na cidade; se não existe, cria e avisa "local novo cadastrado".
- `POST importar/{id}/publicar`: 200; 409 se já foi descartado; 404 se não veio de release; 422 se não publicou.
- `POST importar/{id}/descartar`: 200 (idempotente); manda o evento para a lixeira, e também o
  local, se foi criado por esse release e ninguém mais o usa.

CLI: `python execution/wp_publish.py agenda-importar --data '{...}' | agenda-publicar --id N | agenda-descartar --id N`.
Card manual: `python execution/telegram_notify.py send-agenda --data '{...}' --foto caminho.jpg`.

## Arquivos de estado (`.tmp/`)
- `agenda_processados.json`: ids de emails já tratados (últimos 500). Lista simples.
- `agenda_tentativas.json`: `{email_id: tentativas}` das rodadas com erro.
- `pending_agenda.json`: cards aguardando clique, indexados por `message_id`
  (`{evento_id, ...}`). Clique em card que não está aqui responde "já foi processado".
- Todos os caminhos são ancorados na raiz do projeto (`Path(__file__).resolve().parent.parent`),
  nunca relativos ao cwd: o cron roda de outro diretório que o bot (/app). Escrita atômica
  (arquivo temporário + `os.replace`).

---

## Como testar sem gastar crédito
- Testes unitários (IA mockada): `python -m pytest tests/test_agenda_eventos.py tests/test_telegram_agenda.py tests/test_wp_publish_agenda.py`.
- `processar_release(email, texto, fatos, hoje, capa, dry_run=True)` **ainda faz 1 chamada de IA**
  (a extração, que custa crédito). Só não grava no WP, não manda Telegram e não marca o email.
  Pergunte antes de repetir depois de uma falha.
- Plugin: testes PHP em `wordpress/agenda-maisblog/tests/`.

---

## Aprendizados
- "Partido Alto" é samba: a palavra solta `partido` **não** está no bloqueio (só "partido político").
  Bloqueio por palavra inteira, sem acento, para não pegar "reposição", "posseiro" etc.
- "Valor: gratuito" é formato comum; o classificador de preço reconhece gratuito/gratuita/grátis/
  livre/entrada franca em qualquer frase.
- Evento gratuito com condição ("retirada de ingressos", inscrição) é aceito: a palavra
  "ingresso" só torna o preço ambíguo se não houver marca clara de gratuidade.
- Erro da IA não marca o email: senão o evento ficaria perdido para sempre. `[]` marca; `None` não.
- A Guarda (`includes/Guarda.php`) bloqueia exclusão definitiva para quem não é admin. A limpeza
  de rascunho com falha usa o filtro `agenda_maisblog_permitir_exclusao` (liberado só durante a
  limpeza em `Importar.php`). Não tente apagar por outro caminho.
- Caminho `.tmp/...` relativo ao cwd fez o card gravar em /root/.tmp e o bot nunca o achava
  (todo clique virava "já processado"). Use sempre caminho ancorado.
- Erro que nunca passa (4xx do site, série sem datas) não pode ser reexecutado toda hora: cada
  tentativa custa uma extração de IA paga.
- O card precisa sobreviver a falhas: legenda longa, fallback sem foto e reenvio de rascunho sem card.
