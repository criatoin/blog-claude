# Carrossel semanal da agenda no Instagram — desenho

Data: 14/12/2026 · Decisões do Danillo nesta conversa; o que está marcado como *(decisão do construtor)* foi escolha minha, aberta a correção.

## 1. Intenção

Toda quinta, um carrossel no Instagram do +blog com o que acontece na região de quinta até a quarta seguinte, montado a partir dos eventos da Agenda da Comunidade (plugin `agenda-maisblog`). Objetivo: levar gente para `maisblog.com.br/agenda` e mostrar aos produtores que vale divulgar ali.

Hoje cada post do Instagram é uma arte por matéria ([execution/instagram_image.py](../../../execution/instagram_image.py)). Uma arte por evento não faz sentido; um carrossel por semana, sim.

## 2. Objetivos, não-objetivos, antiobjetivos

**Objetivos**
- Gerar sozinho, toda quinta às 9h, os slides 1080×1350 e a legenda, e entregar no Telegram para o Danillo postar.
- Adaptar-se ao volume: semana fraca (1 evento) e semana cheia (dezenas) produzem um carrossel que parece intencional.
- Botão [Gerar de novo] no Telegram, para quando um evento for corrigido na agenda depois da geração.

**Não-objetivos (agora)**
- Publicar direto no Instagram (Graph API da Meta). Fica para uma 2ª etapa, se o post semanal pegar.
- Stories, reels ou vídeo.
- Escolha manual de quais eventos entram.

**Antiobjetivos (seria fracasso mesmo funcionando)**
- Slide vazio ou cidade com "nenhum evento".
- O mesmo evento repetido em vários dias (exposições ocupando o carrossel).
- Texto cortado, estourando a área ou ilegível no celular.
- Foto borrada (miniatura de 768px esticada).
- Expor dados não públicos da agenda (rascunho, rejeitado, cancelado, contato de organizador).

## 3. Formato aprovado

Direção visual **A — lista editorial** (mockup aprovado em `.superpowers/brainstorm/1367-1797261418/content/carrossel-a-v3.html`):
fundo roxo `#2a0a3a → #4b0f52 → #8a1470` (degradê vertical), verde-limão `#C8E600`, rosa de destaque `#FF6FCB`, Poppins (só existe `Poppins-Bold.ttf` em `assets/fonts/`; o construtor pode adicionar outros pesos da Poppins, licença OFL), logo **branco** `assets/logo/Logo +blog branco.png` (gerado do rosa nesta conversa; "+" e ponto em limão, "blog" branco).

**Janela:** quinta D (dia da geração) até quarta D+6, inclusive. Ordem cronológica, então o fim de semana vem primeiro naturalmente.

**Slides:**
1. **Capa** — mosaico 2×2 de fotos de eventos sob um véu do degradê; selo limão "AGENDA DA SEMANA"; título "O que fazer na região"; datas em limão ("17 a 23 de dezembro"; virada de mês: "28 de dezembro a 3 de janeiro"); linha com **só as cidades que têm evento na janela**, na ordem fixa Americana · Santa Bárbara d'Oeste · Nova Odessa. **Sem número de eventos** (pedido do Danillo). Logo branco embaixo.
2. **Lista por dia** — cabeçalho do dia (`QUI 17` em limão + "quinta-feira"), e por evento: foto quadrada arredondada, horário em rosa, título, "Cidade · Local", selo GRÁTIS (limão) ou categoria/"PAGO" (contorno). Até 3 eventos por slide. Um dia que não cabe continua no slide seguinte repetindo o cabeçalho. Um slide pode ter mais de um dia.
3. **Em cartaz** — eventos de longa duração (ver regra 4.2) aparecem uma vez só, num bloco "EM CARTAZ · a semana toda", com "até <dia>" e o horário.
4. **Chamada final** — selo "SALVE ESTE POST", "Endereço, horário e mais eventos no site", `maisblog.com.br/agenda`, "Vai ter evento na região? Divulgue de graça na agenda." Logo branco. Se houve corte por lotação, acrescenta "+N eventos no site".

O título "ESTE FIM DE SEMANA" que aparece no mockup sobre o slide 2 só vale quando o slide tem sexta, sábado ou domingo *(decisão do construtor: sem título de seção nos demais)*.

## 4. Regras de conteúdo

### 4.1 O que entra
Só ocorrências públicas e não canceladas dentro da janela — as mesmas condições da lista pública (`Consulta::condicoes`). Rejeitados, rascunhos e cancelados nunca aparecem.

### 4.2 "Em cartaz"
Um evento vai para "Em cartaz" quando tem ocorrências em **3 ou mais dias distintos** da janela, **ou** em 2 dias distintos da janela, desde que já estivesse acontecendo antes da quinta (primeira ocorrência anterior à janela) e a maior distância entre esses dias seja de até 3 dias (o que exclui eventos semanais) *(decisão do construtor, revista em 14/12 com os dados reais: as exposições só têm quinta e sexta na janela)*. Nesse caso sai dos dias e aparece uma vez, com "até <dia da última ocorrência na janela>" (ou "até <data final real>" se terminar depois da quarta: "até 15/jan"). O horário mostrado é o da primeira ocorrência na janela. Eventos com 1 ou 2 datas na janela aparecem em cada dia.

Os dados reais da semana de 17 a 23/12 confirmam o caso: as duas exposições aparecem em todos os dias na página pública.

### 4.3 Ordem
Dias em ordem cronológica, e "Em cartaz" depois dos dias. Dentro do dia: eventos com destaque ou patrocínio vigente primeiro (`nivel` ≠ `nenhum`), depois por horário de início, depois por título.

### 4.4 Lotação
Máximo de **10 slides** (limite do álbum do Telegram): capa + até 8 slides de conteúdo + chamada. Com 3 eventos por slide, cabem 24 itens. Se passar disso, corta pelo fim (quarta primeiro; "Em cartaz" nunca é cortado antes dos dias, pois é curto) *(decisão do construtor)*. A chamada final mostra "+N eventos no site".

### 4.5 Volume baixo e zero
- 1 ou mais eventos: gera normalmente (capa + o que houver + chamada).
- Zero eventos: não gera nada e manda uma mensagem no Telegram ("Agenda de 17 a 23/12 vazia — nenhum carrossel gerado").

### 4.6 Fotos
- Usar a imagem destacada do evento em tamanho grande (`large` ou original), nunca `medium_large` (768px).
- Corte central quadrado para a miniatura (cover).
- Evento sem foto: quadrado com o degradê da marca e a inicial da categoria ou um ícone simples *(decisão do construtor)*.
- Mosaico da capa: 4 fotos distintas, com prioridade para destaques/patrocinados, depois na ordem dos slides; com menos de 4 fotos, o mosaico vira 1, 2 ou 3 blocos (ou só o degradê, com nenhuma).

### 4.7 Textos que não cabem
Títulos: até 3 linhas, reduzindo a fonte até um mínimo legível (por volta de 36px em 1080), e reticências como último recurso. "Cidade · Local": 1 linha, com reticências no local. Reaproveitar a ideia de pré-checagem real de renderização (`title_fits`) do `instagram_image.py`.

### 4.8 Legenda (modelo fixo, sem IA)
```
Agenda da semana na região: 17 a 23 de dezembro 🗓️

QUI 17
• Especial Jazz de Natal 019 Discos — 18h30, Nova Odessa (grátis)
• Trem Iluminado de Natal — 22h, Americana (grátis)
DOM 20
• Devaneio Fest — 17h, Santa Bárbara d'Oeste
EM CARTAZ
• Exposição Carolina Maria de Jesus — até sex, Americana (grátis)

Endereço, horário e mais eventos: maisblog.com.br/agenda (link na bio)
Vai ter evento? Divulgue de graça na agenda.

#americana #santabarbaradoeste #novaodessa #agendacultural #oquefazer
```
Hashtags só das cidades presentes. Limite de 2.200 caracteres do Instagram: se passar, a lista da legenda é encurtada e termina com "…e mais N no site".

## 5. Abordagens consideradas (como o bot obtém os eventos)

| | Abordagem | Prós | Contras |
|---|---|---|---|
| **1 ✅** | **Rota de dados nova no plugin** (`GET agenda/v1/semana`) | Dados estruturados; foto em alta; a regra do que é público fica no plugin; mesma autenticação que o bot já usa | Exige uma versão nova do plugin |
| 2 | Bot lê o HTML de `/agenda/?periodo=intervalo…` | Não mexe no plugin | Quebra com mudança de layout; fotos de 768px |
| 3 | Bot consulta o banco do WP | — | O bot (Coolify) não tem acesso ao banco; abrir isso é risco |

**Escolhida: 1** (Danillo, 14/12/2026).

Canal de entrega: **Telegram + postagem manual** (Danillo). A publicação automática pela Graph API foi adiada.

## 6. Arquitetura

### 6.1 Plugin — `GET /wp-json/agenda/v1/semana?de=YYYY-MM-DD&ate=YYYY-MM-DD` (versão 0.3.18)
- Classe nova `includes/Rest/Semana.php`, no mesmo namespace `agenda/v1` de `Rest/Importar.php`.
- Permissão: `current_user_can( 'agenda_curar' )`, a mesma do Importar. O bot já autentica com `WP_USER` + `WP_APP_PASSWORD`. Nenhuma superfície pública nova.
- Validação: `de` e `ate` são datas válidas, `de ≤ ate`, intervalo ≤ 14 dias; fora disso, 400.
- Reaproveita `Consulta::no_intervalo` / `Consulta::condicoes` / `Consulta::item` (mesmas regras da lista pública). Agrupa por evento e devolve:
```json
{
  "de": "2026-12-17", "ate": "2026-12-23",
  "eventos": [
    {
      "evento_id": 123, "titulo": "...", "permalink": "...",
      "cidade": "Americana", "cidade_slug": "americana", "local_nome": "...",
      "gratuito": true, "preco": "", "categoria_nome": "Cultura",
      "nivel": "nenhum", "capa_url": "<tamanho large ou original>",
      "primeira_data": "2026-12-01", "ultima_data": "2026-12-31",
      "ocorrencias": [ { "inicio": "2026-12-17 09:00:00", "fim": "2026-12-17 17:00:00" } ]
    }
  ]
}
```
  `ocorrencias` traz só as da janela, não canceladas. `ultima_data` vem de `Ocorrencias::ultima_data` (para o "até 15/jan").
- Testes PHPUnit (padrão de `tests/`): permissão negada sem `agenda_curar`; validação de datas; rascunho, rejeitado e cancelado ficam de fora; ocorrência cancelada fica de fora; agrupamento por evento; `capa_url` não é `medium_large`.

### 6.2 Bot — `execution/carrossel_agenda.py` (montagem e arte)
- `buscar(de, ate)` → chama a rota (helper no estilo de `wp_publish.py`, linha ~262, mas GET).
- `organizar(eventos)` → regras da seção 4: dias, "Em cartaz", ordem, paginação de 3, lotação de 10 → lista de slides em estrutura de dados pura (testável sem Pillow).
- `desenhar(slides)` → Pillow, 1080×1350, JPEG de qualidade alta (≤ 1 MB por slide) em `.tmp/carrossel/<data>/01.jpg…`.
- `legenda(slides)` → texto da seção 4.8.
- Testes `pytest` para `organizar` e `legenda` (semana vazia, 1 evento, exposição de 7 dias, 40 eventos, virada de mês, evento sem foto, título enorme).

### 6.3 Bot — `execution/run_carrossel_semanal.py` (orquestração) + Telegram
- Calcula a janela (quinta de hoje → quarta seguinte; se rodar em outro dia, a partir da próxima quinta, para o [Gerar de novo] e testes manuais) *(decisão do construtor)*.
- Envia via `sendMediaGroup` **como documentos** (arquivos originais, sem a compressão do Telegram, prontos para subir no Instagram) *(decisão do construtor; se no celular for chato baixar documentos, trocar para fotos)*. Depois envia uma mensagem com a legenda (em bloco copiável; se passar de 4.096 caracteres, divide) e o botão **[Gerar de novo]** (`callback_data = "agsem:regen"`).
- `telegram_bot.py`: novo ramo para `agsem:` no despachante de callbacks (linhas ~473–506), que dispara `run_carrossel_semanal.py` via `subprocess.Popen`, como já é feito com `produce:`.
- Diretiva nova `directives/carrossel_agenda.md` (o CLAUDE.md pede permissão para criar diretivas: considerar concedida com a aprovação deste desenho).

### 6.4 Agendamento
`crontab`: `0 9 * * 4 python3 /app/execution/run_carrossel_semanal.py >> /proc/1/fd/1 2>&1` (o container usa `TZ=America/Sao_Paulo`).

## 7. Restrições

- **Plugin:** fica na branch `feature/agenda-maisblog` e é publicado no site pelo Novamira, com SHA-1 conferido (processo em `docs/CHECKPOINT.md`). Suíte PHPUnit inteira verde antes de publicar. Conferir `git status` antes de começar: pode haver mudanças de outras frentes na mesma branch, que não devem ser misturadas com este trabalho.
- **Bot:** o Coolify faz deploy da branch `main` (serviço `blog-telegram-bot`). O redeploy só deste serviço é **pedido ao Danillo antes de executar**. Nada do n8n nem de outros serviços.
- A rota do plugin precisa estar no ar antes do deploy do bot. O bot deve falhar de forma limpa (mensagem no Telegram) se a rota der 404.
- Nenhum crédito pago é consumido: sem LLM, sem geração de imagem.

## 8. Fica a cargo do construtor

- Espaçamentos, tamanhos de fonte e posições exatas no Pillow, desde que fiéis ao mockup aprovado.
- Estrutura interna dos módulos Python e nomes de funções.
- Texto exato da mensagem de "semana vazia" e de erros.
- Uma validação visual com os dados reais da semana (17–23/12), mostrando os slides ao Danillo antes do deploy.
