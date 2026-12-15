# Diretiva: Lista mensal "O que fazer em <mês> em Americana e região"

## Objetivo
Todo dia 25, às 9h, criar o RASCUNHO do post de lista do mês seguinte (como o do Natal) e avisar
no Telegram. Nada é publicado automaticamente. Sem LLM e sem custo de API paga: o HTML sai de
código, só com dados que já estão no próprio site.

## Script
`execution/run_lista_mensal.py [--mes AAAA-MM] [--dry-run]` (cron em `crontab`, `0 9 25 * *`).
Sem `--mes`: mês seguinte no fuso America/Sao_Paulo. `--dry-run` só faz GET e imprime título,
SEO, HTML, card e contagens; não cria rascunho nem manda mensagem.

## Fontes (regras de certeza)
1. **Agenda**: `GET agenda/v1/semana` em janelas de 7 dias (1-7, 8-14, 15-21, 22-28, 29-fim),
   eventos unidos por `evento_id`, só ocorrências dentro do mês. Entra no HTML.
2. **Matérias do pipeline** (posts `publish` dos últimos 75 dias): só entram se tiverem o bloco
   `<h2>Serviço</h2>` com data no mês (`fact_check.extrair_entidades`; ano = o único ano escrito
   no bloco ou a 1ª ocorrência a partir de data do post menos 30 dias). Matéria sem bloco Serviço
   (roteiros, agendas de vários eventos) é ignorada: não há como ter certeza.
   Em matéria, período "de 1º a 19" só revela as pontas; o HTML diz "entre 1 e 19 de <mês>".
3. **Rascunhos** (`draft`/`future`) com evento no mês NÃO entram no HTML: vão no card, em "Faltam publicar".
4. Campo desconhecido fica de fora da linha (sem local, sem preço, sem horário): nunca é inventado.
   Preço só aparece com um único valor; "grátis" só sem valor em reais no bloco.

## Deduplicação
Mesmo evento na agenda e numa matéria = 1 item, com o link da agenda e "leia a matéria". É o
mesmo evento quando há data em comum E (`triagem.assunto_repetido` OU mesmo local com 2+ palavras
de assunto em comum no título). Na dúvida NÃO funde: item repetido a pessoa apaga; link de
matéria errado engana o leitor.

## Saída
- Rascunho na categoria Eventos (12): título `O que fazer em <mês> em Americana e região: <N> programações`,
  H2 por semana, H3 com link + linha `📅 data e horário · 📍 local, cidade · 💲 grátis/preço`, rodapé
  "Programação conferida em <data>. Sujeita a mudanças...".
- SEO (`wp_publish.set_seo`): título "O que fazer em <mês> em Americana • +blog", descrição por
  template (≤155), keyphrase "o que fazer em Americana em <mês>".
- Card no Telegram: contagens (agenda X, matérias Y), rascunhos que faltam publicar com links de edição,
  link do rascunho. Menos de 5 itens: aviso de "lista fraca" no topo. Zero itens: não cria rascunho.
- Idempotência: se já existe post/rascunho com o título-base do mês (qualquer N), não cria outro; o card
  só avisa e dá o link.
- Falha (agenda fora do ar, WP recusou): alerta curto deduplicado (`telegram_notify.cmd_send_alert`).

## Como completar o rascunho (humano)
1. Abrir o link do card. Conferir o "Faltam publicar": publicar os rascunhos bons e, se quiser, rodar
   `run_lista_mensal.py --mes AAAA-MM --dry-run` de novo para ver os novos itens (o rascunho já criado
   não é refeito: copie os itens novos do dry-run ou apague o rascunho e rode de novo).
2. Se a lista veio fraca (<5), completar com pesquisa (sites oficiais, prefeituras) e linkar a fonte.
3. Revisar a introdução e conferir datas e horários nos links antes de publicar. Atualizar o "N" do título.

## Aprendizados
- O dry-run de 2026-12 mostrou que roteiros do tipo "Agenda cultural de novembro..." traziam datas
  soltas: por isso o bloco Serviço é obrigatório.
- Eventos só aparecem na agenda perto da data; em dezembro o mês de janeiro tinha 1 evento. A lista
  nasce fraca e cresce: rodar de novo perto do fim do mês anterior ajuda.
