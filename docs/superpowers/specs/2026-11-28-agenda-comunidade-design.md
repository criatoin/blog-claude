# Agenda da Comunidade +blog — Especificação de Design

**Data:** 28/11/2026
**Projeto:** plugin WordPress `agenda-maisblog` para https://maisblog.com.br
**Status:** aprovado pelo Danillo para planejamento (28/11/2026)

---

## 1. O que é e por quê

Uma agenda cultural da região (Americana, Santa Bárbara d'Oeste, Nova Odessa, Sumaré) onde
**a própria comunidade cadastra eventos** por um formulário — produtores, casas e espaços,
artistas, escolas, poder público, qualquer pessoa. Nenhum evento vai ao ar sem a aprovação
de um **curador** do +blog, para não entrar spam, golpe ou arquivo malicioso.

A referência de experiência é o plugin *The Events Calendar* (calendário, página por evento,
filtros) somado às funções pagas dele que o +blog não tem (eventos recorrentes, barra de
filtros, envio pela comunidade). A referência de fluxo é o Hub de Negócios ABEEólica
(envio → pendente → aprovado/rejeitado com motivo → registro de quem decidiu).

Por que o cadastro do organizador: na prática, quem publica são quase sempre as mesmas
pessoas. O +blog quer saber quem está publicando, ter controle e, depois, usar essa base
como estratégia (relacionamento com produtores, parcerias, patrocínio).

Por que curadoria com registro: o +blog terá ~10 ou mais curadores e quer saber, por
evento, quem aprovou, quando, e controlar o que é patrocinado.

---

## 2. Objetivos, não-objetivos e anti-objetivos

### Objetivos
- Agenda pública com filtros por cidade, período (hoje, fim de semana, semana, mês,
  intervalo), categoria, gratuito/pago e busca; visualização em lista e em calendário.
- Página própria para cada evento, indexável pelo Google com dados estruturados de evento.
- Formulário público de envio, com login sem senha e cadastro mínimo do organizador.
- Eventos recorrentes (semanal, mensal, datas avulsas).
- Fila de curadoria no painel do WordPress, aviso por e-mail aos curadores, registro
  completo de decisões.
- Três níveis de patrocínio aplicados **somente pelo Danillo**.

### Não-objetivos (fora desta versão)
- Pagamento dentro do sistema. A negociação e a cobrança acontecem por fora.
- Destaque além do topo da agenda (home, redes sociais, carrossel).
- Geração automática de post no blog ou arte de Instagram a partir do evento.
- Venda de ingresso, lista de presença, comentários.
- Aprovação pelo Telegram (descartada — ver decisões).
- Cidades fora das quatro da região.

### Anti-objetivos (falha mesmo que "funcione")
- Um evento não aprovado aparecer em qualquer lugar público (listagem, página, busca,
  sitemap, API, feed, cache).
- Um curador que não é o Danillo conseguir aplicar patrocínio ou aprovar evento que pediu
  patrocínio.
- Cadastro tão moroso que o produtor desista e mande o evento por WhatsApp.
- Um arquivo enviado pelo público ser servido sem ter sido validado e regravado.
- Quebrar qualquer coisa que já existe no +blog (posts, Elementor, AIOSEO, WP Rocket,
  pipeline de releases).

---

## 3. Restrições

- **Site existente em produção:** WordPress 7.1.5, PHP 8.2, tema Hello Elementor, Elementor
  + PRO Elements, hospedado na Hostinger atrás do firewall automático da Hostinger.
- **Plugins ativos que tocam esta feature:** The Events Calendar (gratuito, 1 evento de
  2023), WP Rocket (cache de página), WP Mail SMTP (envio de e-mail), AIOSEO (SEO/sitemap),
  Schema & Structured Data for WP, Login Lockdown e Login Security Captcha (protegem o
  `wp-login.php`), Redirection.
- **Sem ambiente de homologação.** Só existe produção. Desenvolvimento e testes acontecem
  em WordPress local; nada é ativado em produção sem autorização explícita do Danillo.
- **Desativar o The Events Calendar** só com autorização explícita do Danillo, depois de
  migrar o evento existente.
- O plugin Novamira (conexão de manutenção) nunca é alterado nem desativado.
- **LGPD:** coletamos nome, e-mail, WhatsApp e cidade. Uso para operar a agenda é
  legítimo; uso para comunicação/estratégia do +blog exige consentimento separado
  (opt-in) e aviso de privacidade.
- Publicidade precisa ser identificada como tal (CONAR) — daí o selo "Patrocinado".

---

## 4. Abordagens consideradas

| | Abordagem | Prós | Contras |
|---|---|---|---|
| A | Plugin nosso **por cima** do The Events Calendar gratuito | Calendário e página de evento prontos | O TEC gratuito guarda uma data por evento; recorrência viraria 52 cópias de "eventos-filho". Filtros por cidade/destaque brigam com as telas dele. Atualizações do TEC podem quebrar o que prendemos nele. |
| **B** | **Plugin próprio do zero, dentro do WordPress** | Recorrência e filtros simples e rápidos (tabela de ocorrências); sem dependência de terceiros; usuários e papéis do próprio WP dão o registro de graça | Calendário, página de evento e dados estruturados também são nossos |
| C | Sistema separado (como o Hub ABEEólica), em `agenda.maisblog.com.br` | Liberdade total de stack | Segundo login, banco e servidor; SEO fora do domínio principal; o WordPress já existe |

**Escolhida: B**, pelo Danillo. O que o TEC gratuito entrega é a parte fácil; a parte difícil
(recorrência, filtros, envio pela comunidade, curadoria) teria de ser construída de qualquer
jeito, mas dentro das limitações dele.

---

## 5. Decisões tomadas

| # | Decisão | Motivo |
|---|---|---|
| 1 | Plugin WordPress próprio (abordagem B) | Ver seção 4 |
| 2 | Organizador precisa de cadastro | Controle de quem publica e base para estratégia; quase sempre são as mesmas pessoas |
| 3 | Login **sem senha**: código de 6 dígitos por e-mail; opcional "Entrar com Google" | Sem atrito de senha; e-mail confirmado garante rastreabilidade |
| 4 | Aparelho fica conectado por ~90 dias | Quem publica toda semana não pede código de novo |
| 5 | Cadastro mínimo no 1º acesso: nome, WhatsApp, cidade, "você é" | Rápido; "você é" alimenta a estratégia |
| 6 | Curadoria no painel do WP + **aviso por e-mail** a todos os curadores | Telegram descartado: vincular contas dá trabalho demais |
| 7 | Botão do e-mail **abre** o evento no painel; **não aprova** | E-mail encaminhado ou antivírus que "clica" em links aprovariam sem ninguém ver |
| 8 | Rejeição exige motivo, enviado ao organizador | Rejeição muda gera retrabalho e mensagem no WhatsApp |
| 9 | Conflito: quem aprova primeiro vale; o segundo vê "já aprovado por Fulano" | ~10 curadores trabalhando ao mesmo tempo |
| 10 | Edição após aprovação volta à fila; a versão aprovada continua no ar até a nova ser aprovada | Impede trocar evento inocente por spam depois de aprovado |
| 11 | Cancelamento pelo organizador é **imediato** (selo "Cancelado"), sempre depois de uma confirmação "Tem certeza que quer cancelar…?" que nomeia o evento/data | Cancelar não tem risco de spam; não pode esperar curador; a confirmação evita cancelamento por toque errado |
| 12 | Patrocínio em 3 níveis, aplicado **só pelo Danillo** | Passa por negociação e pagamento por fora |
| 13 | Organizador pode pedir patrocínio no formulário (ou ao editar evento já publicado); o evento vai para a fila exclusiva do Danillo. **Os outros curadores não veem esses eventos** — nem na fila, nem nos e-mails. Sem prazo de fallback: o evento espera o Danillo | Decisão do Danillo: patrocínio é assunto só dele |
| 14 | Danillo pode tornar patrocinado qualquer evento já aprovado | Negociações feitas diretamente com ele |
| 14a | Edição de evento com patrocínio ativo (ou pedido de patrocínio) vai **só para o Danillo** | *Decisão do construtor/Claude:* nenhum curador troca o conteúdo de um destaque pago sem ele ver |
| 14b | **Curador pode cadastrar evento em nome de terceiros, somente se o evento for gratuito.** Informa nome e contato de quem enviou; o evento nasce aprovado, registrado como "cadastrado por <curador>". Evento pago enviado por terceiros só entra pelo formulário do organizador (ou pelo Danillo, que pode cadastrar qualquer evento). Se a pessoa depois entrar com o mesmo e-mail, o evento passa a aparecer em "meus eventos" dela | Decisão do Danillo: a agenda não pode começar vazia, mas evento pago é potencial patrocínio |
| 14c | Login sem senha **recusa** contas com papel de curador, editor ou administrador e as encaminha ao `wp-login.php`. Conta de assinante existente com o mesmo e-mail recebe o papel de organizador | *Decisão do Claude:* o código por e-mail não pode virar porta para contas privilegiadas por fora do Login Lockdown/captcha |
| 15 | Campo interno "valor / observação do acordo", visível só para quem tem permissão de patrocínio | Histórico do que foi combinado, sem cobrança no sistema |
| 16 | Destaque aparece **só no topo da agenda** | Home do +blog fica intacta |
| 17 | Cidade é lista fixa das 4 cidades | Campo livre gera "Sbo", "S. Bárbara", "santa barbara" |
| 18 | Locais: busca na lista + "Cadastrar novo local" com CEP; local novo entra pendente com o evento; curador pode mesclar duplicatas | Haverá muitos locais; a lista cresce com o uso |

### Níveis de patrocínio

| Nível | Onde aparece | Referência de preço (decisão comercial, fora do sistema) |
|---|---|---|
| Patrocinado | Selo "Patrocinado" no card e na página; posição normal | 1 ingresso |
| Destaque na cidade | Selo + fixo no topo da agenda quando o filtro inclui aquela cidade | 2 ingressos |
| Destaque regional | Selo + fixo no topo da agenda em qualquer filtro, inclusive "todas as cidades" | 3 ingressos |

Evento gratuito só recebe patrocínio/destaque se o Danillo decidir (ex.: tem verba de
divulgação). O sistema não calcula valor.

**Destaque obedece aos filtros de período, categoria, gratuito/pago e busca.** Só a regra de
cidade muda: o regional aparece em qualquer cidade; o de cidade, só quando aquela cidade está
no filtro. Ex.: filtro "hoje" não mostra no topo um destaque do mês que vem. Vale em todas as
visualizações (lista, mês, semana). A validade do patrocínio nunca passa da última ocorrência
do evento.

---

## 6. Arquitetura

Um plugin único, `agenda-maisblog`, código-fonte versionado neste repositório em
`wordpress/agenda-maisblog/` (local exato: decisão do construtor).

```
maisblog.com.br
├── /agenda/                         público     lista/calendário + filtros + destaques no topo
├── /agenda/<cidade>/                público     mesma agenda com a cidade pré-filtrada (URL indexável)
├── /agenda/evento/<slug>/           público     página do evento
├── /agenda/local/<slug>/            público     página do local com próximos eventos
├── /agenda/entrar/                  público     login sem senha (e-mail → código)
├── /agenda/enviar/                  organizador formulário de envio
├── /agenda/meus-eventos/            organizador status, editar, cancelar
└── wp-admin → Agenda                curador     fila, eventos, locais, organizadores, registro
```

Os slugs `/evento/` e `/eventos/` pertencem ao The Events Calendar enquanto ele estiver
ativo — por isso tudo vive sob `/agenda/`. Quando o TEC for desativado, o evento antigo
recebe redirecionamento 301 (Redirection) para a nova URL.

As telas públicas são entregues pelo plugin (rotas próprias ou shortcodes/blocos que
páginas do Elementor possam incorporar — decisão do construtor), com estilo coerente com
o +blog. **O visual definitivo é decidido numa etapa própria** (skill `novamira-design` do
site), sobre a estrutura pronta.

### Regra central: nada não aprovado sai do banco para o público

Toda consulta pública passa por uma única função de consulta que filtra
`status = publicado`. Nenhuma tela pública monta sua própria consulta. Isso cobre listagem,
calendário, página do evento (evento pendente → 404 para quem não é curador nem o próprio
autor), página do local, busca do WordPress, sitemap do AIOSEO, REST API e feeds.

---

## 7. Modelo de dados

Usar recursos nativos do WordPress sempre que possível; tabelas próprias só onde o modelo
nativo não serve (ocorrências e registro).

### Evento — post type `agenda_evento`
Campos (post + meta): título · descrição (texto puro com quebras de linha, sem HTML) ·
categoria (taxonomia `agenda_categoria`) · cidade (taxonomia `agenda_cidade`, 4 termos
fixos) · local (ID de `agenda_local`) · autor (usuário organizador) · gratuito/pago ·
faixa de preço · link do ingresso · classificação etária (opcional) · Instagram · site ·
imagem de capa (obrigatória) · galeria (até 4) · regra de repetição · pediu patrocínio
(sim/não) · nível de patrocínio (nenhum / patrocinado / destaque cidade / destaque
regional) · validade do patrocínio · valor/observação do acordo (interno) · status ·
motivo da rejeição · aprovado por · aprovado em.

Categorias iniciais: Show, Teatro, Festa, Infantil, Gastronomia, Esporte, Cultura,
Curso/Oficina, Feira. Curadores podem gerenciar.

### Ocorrências — tabela `{prefix}agenda_ocorrencias`
`id` · `evento_id` · `inicio` · `fim` · `cancelada` (bool)

Uma linha por data. Toda consulta por período ("esta semana em Americana") é feita nesta
tabela. Evento único = 1 linha.

### Local — post type `agenda_local`
Nome · slug · CEP · rua · número · complemento · bairro · cidade (uma das 4) · status
(pendente/aprovado) · mesclado_em (ID do local que o substituiu).

### Organizador — usuário WordPress com papel `agenda_organizador`
Nome · e-mail (confirmado) · WhatsApp · cidade · "você é" (Produtor, Casa/Espaço, Artista,
Escola, Poder público, Outro) · consentimento de comunicação (opt-in, com data) ·
bloqueado (sim/não).

### Registro — tabela `{prefix}agenda_log`
`id` · `ator_user_id` · `acao` · `tipo_entidade` · `entidade_id` · `dados` (JSON: antes/
depois, motivo, nível) · `created_at`.

Registra: envio, edição enviada, aprovação, aprovação de edição, rejeição (com motivo),
cancelamento, aplicação/remoção de patrocínio, mesclagem de locais, bloqueio de organizador.

### Ciclo de vida do evento

```
rascunho → pendente ──→ publicado ──→ encerrado (automático, após a última ocorrência)
              │             │  ↘
              ↓             │   cancelado (organizador ou curador, imediato)
          rejeitado         ↓
         (pode reenviar)  publicado + edição pendente
                           (versão aprovada segue no ar; aprovada → substitui; rejeitada → descartada com motivo)
```

`rascunho` é opcional (salvar sem enviar). Exclusão é sempre lógica.

### Regras de repetição
- **Único.**
- **Semanal:** dias da semana escolhidos, horário, data final obrigatória.
- **Mensal:** "n-ésimo dia da semana do mês" (ex.: toda 1ª sexta), data final obrigatória.
- **Datas avulsas:** lista de datas com horário.

Limite de 12 meses entre a primeira e a última ocorrência (evita série infinita e milhares de
linhas). A aprovação vale para a série toda. O organizador pode cancelar uma data específica
ou a série inteira.

Edição de série já aprovada (*decisão do Claude*): as datas aprovadas continuam no ar até a
edição ser aprovada; datas já canceladas continuam canceladas após a edição; cancelar uma
data é sempre imediato, mesmo com edição pendente. Ou seja, as ocorrências da edição pendente
são guardadas à parte e só substituem as publicadas na aprovação.

---

## 8. Papéis e permissões

Permissões por *capability*, não por nome de papel.

| | Visitante | Organizador | Curador | Danillo |
|---|---|---|---|---|
| Ver agenda e eventos publicados | ✓ | ✓ | ✓ | ✓ |
| Enviar evento / ver "meus eventos" | — | ✓ | ✓ | ✓ |
| Editar próprio evento (volta à fila) | — | ✓ | ✓ | ✓ |
| Cancelar próprio evento (imediato) | — | ✓ | ✓ | ✓ |
| Ver fila, aprovar, rejeitar, editar qualquer evento | — | — | ✓ | ✓ |
| Aprovar/mesclar locais, bloquear organizador | — | — | ✓ | ✓ |
| Cadastrar evento **gratuito** em nome de terceiros (já aprovado) | — | — | ✓ | ✓ |
| Cadastrar evento pago em nome de terceiros | — | — | — | ✓ |
| Ver, aprovar, rejeitar ou editar evento que pediu/tem patrocínio | — | — | — | ✓ |
| Aplicar/remover patrocínio, ver valor do acordo | — | — | — | ✓ |

- **Curador:** novo papel `agenda_curador` (acesso só ao menu Agenda no wp-admin) +
  capability concedida também a administradores e editores existentes.
- **Patrocínio:** capability `agenda_patrocinio` atribuída **ao usuário** do Danillo, não a um
  papel, para que nenhum curador a receba por engano ao ser promovido.
- **Organizador:** sem acesso ao wp-admin (redireciona para `/agenda/meus-eventos/`), sem
  barra de administração.
- Todas as regras validadas no servidor; a interface apenas esconde botões.

---

## 9. Fluxos

### Entrar (sem senha)
1. Organizador informa o e-mail em `/agenda/entrar/` (ou clica "Entrar com Google").
2. Recebe um código de 6 dígitos, válido por 15 minutos.
3. Digita o código → sessão criada, aparelho lembrado por ~90 dias.
4. Primeiro acesso: tela curta com nome, WhatsApp, cidade, "você é", aceite do aviso de
   privacidade (obrigatório) e opt-in de novidades do +blog (opcional, desmarcado).

Proteções: até 5 tentativas de código por envio; limite de envio de códigos por e-mail e por
IP; código guardado como hash; uso único. Esse login é separado do `wp-login.php` (que segue
protegido pelos plugins atuais); curadores continuam entrando pelo login normal.

"Entrar com Google" exige um cliente OAuth próprio para o site — se atrasar, a v1 sobe só com
o código por e-mail.

### Enviar evento
1. Formulário (campos da seção 7), com local por busca + "Cadastrar novo local" (CEP
   completa rua, bairro e cidade via serviço público de CEP; cidade precisa ser uma das 4).
2. Opção "Quero divulgar com patrocínio".
3. Validação no servidor de todos os campos; o formulário só repete para retorno rápido.
4. Status `pendente`; e-mail de confirmação ao organizador; e-mail a **todos os curadores**
   (ou, se pediu patrocínio, **só ao Danillo**) com foto, título, data, cidade, quem enviou e
   botão "Revisar evento".

### Curadoria
- Fila no wp-admin ordenada por data de envio, com filtros (pendentes, edições pendentes,
  pedem patrocínio, locais novos).
- Tela de revisão: dados do evento, local (novo ou existente, com sugestão de duplicatas),
  histórico do organizador (eventos aprovados/rejeitados), ações **Aprovar** / **Rejeitar
  (motivo obrigatório)** / editar antes de aprovar.
- Aprovar evento com local novo aprova o local junto.
- Se outro curador já decidiu, a tela mostra quem e quando e não permite nova decisão.
- Eventos que pediram ou têm patrocínio: só o Danillo os vê (fila, lista, e-mails); os demais
  curadores não sabem que existem até serem publicados. Ao aprovar, ele escolhe o nível (ou
  nenhum) e preenche validade e valor/observação.
- Cadastro em nome de terceiros: o curador preenche o mesmo formulário no painel, mais nome
  e contato de quem enviou; só permitido para evento gratuito (Danillo: qualquer evento).
  Nasce publicado, com o registro "cadastrado por <curador>".
- Todo cancelamento (organizador ou curador, de uma data ou da série) passa por uma
  confirmação "Tem certeza…?" que nomeia o que será cancelado.

### E-mails do sistema

| Gatilho | Destinatário | Conteúdo |
|---|---|---|
| Pedido de acesso | Organizador | Código de 6 dígitos |
| Evento enviado | Organizador | "Recebemos, está em análise" |
| Evento enviado | Curadores (ou só Danillo se pediu patrocínio) | Resumo + "Revisar evento" |
| Edição enviada | Curadores | Resumo das mudanças + "Revisar" |
| Aprovado / edição aprovada | Organizador | Confirmação + link do evento |
| Rejeitado / edição rejeitada | Organizador | Motivo escrito pelo curador |
| Pendentes há mais de 2 dias | Curadores | Lembrete diário consolidado (só se houver) |

Envio pelo WP Mail SMTP já configurado. Português, identidade do +blog, um botão de ação.

### Tarefa diária (WP-Cron)
Marca como `encerrado` os eventos cuja última ocorrência passou; expira patrocínios vencidos;
envia o lembrete de pendentes. Idempotente. A consulta pública também filtra por data, então
nada vencido aparece mesmo que a tarefa não rode.

---

## 10. Agenda pública

- **Topo:** destaques que valem para o filtro atual (destaque regional sempre; destaque da
  cidade quando a cidade está no filtro). Se houver mais destaques que espaço, rodízio.
- **Filtros:** cidade (todas / cada uma), período (hoje, fim de semana, esta semana, este mês,
  intervalo), categoria, gratuito/pago, busca por texto. Combináveis, refletidos na URL
  (link compartilhável).
- **Visualizações:** lista (padrão, prioridade no celular), mês (grade), semana.
- **Card:** capa, título, data/hora, local, cidade, gratuito/preço, selos (Patrocinado,
  Cancelado).
- **Página do evento:** galeria, descrição, todas as próximas datas, local com endereço e link
  para mapa, ingresso, links, "adicionar ao calendário" (arquivo .ics), compartilhar. Evento
  encerrado continua acessível, marcado como encerrado.
- **SEO:** JSON-LD `schema.org/Event` (com `eventStatus` cancelado quando for o caso),
  título/descrição via AIOSEO, eventos e locais publicados no sitemap; links enviados pelo
  público com `rel="nofollow ugc"`.

---

## 11. Segurança e antispam

- Envio só com e-mail confirmado (login), honeypot no formulário, limite de envios por
  organizador por dia.
- **Imagens:** só JPG/PNG/WebP, verificadas pelo conteúdo (não pela extensão), até 5 MB cada,
  **regravadas pelo editor de imagens do WordPress** (descarta qualquer conteúdo embutido),
  dimensões mínimas para a capa. Nada além de imagem é aceito.
- Descrição em texto puro; links apenas nos campos próprios, validados como URL http(s).
- Nonces e verificação de capability em todas as ações.
- **WP Rocket:** páginas `/agenda/entrar/`, `/agenda/enviar/`, `/agenda/meus-eventos/` fora
  do cache; cache da agenda limpo ao aprovar, editar, cancelar ou mudar patrocínio.
- Organizador bloqueado não envia nem edita; seus eventos publicados continuam até um curador
  decidir.

---

## 12. Testes

Cobertura automatizada nas regras cujo erro é silencioso e caro:

1. Evento pendente, rejeitado ou com edição pendente nunca aparece em listagem, página,
   busca, sitemap ou REST para visitante — e a versão aprovada continua aparecendo durante
   uma edição pendente.
2. Curador sem `agenda_patrocinio` não vê, não aplica patrocínio, não aprova nem edita
   evento que pediu/tem patrocínio, mesmo chamando a ação diretamente; e não cadastra evento
   pago em nome de terceiros.
2a. Destaque some do topo quando o filtro de período/categoria não o inclui.
2b. Login sem senha recusa e-mail de curador/editor/administrador.
3. Organizador não aprova, não edita evento alheio, não acessa o wp-admin.
4. Geração de ocorrências: semanal, mensal (n-ésimo dia), avulsas, limite de 12 meses,
   cancelamento de uma data.
5. Código de acesso: expira em 15 min, uso único, bloqueia após 5 tentativas.
6. Upload rejeita arquivo não-imagem com extensão de imagem.
7. Decisão concorrente: segundo curador não sobrescreve a primeira.

Visual e textos ficam fora da cobertura automatizada.

---

## 13. Ordem de construção

1. Esqueleto do plugin, post types, taxonomias, tabelas, papéis e capabilities.
2. Ocorrências e regras de repetição.
3. Consulta pública única + página do evento + agenda (lista) com filtros.
4. Login sem senha e cadastro do organizador.
5. Formulário de envio com locais e upload seguro.
6. Fila de curadoria, registro e e-mails.
7. Patrocínio e destaques.
8. Calendário mês/semana, .ics, JSON-LD, sitemap, cache.
9. Visual definitivo (etapa de design).
10. Migração do evento existente; instalação em produção **com autorização do Danillo**;
    desativação do TEC **com autorização do Danillo**.

---

## 14. Deixado para o construtor

- Rotas próprias vs. shortcodes/blocos incorporados em páginas do Elementor.
- Mecanismo de armazenar a "edição pendente" (meta, post filho, revisão).
- Ambiente local de desenvolvimento e ferramenta de testes.
- Quantidade de destaques no topo e regra do rodízio.
- Textos dos e-mails e das telas.

## 15. Pendências externas

| Pendência | Responsável | Bloqueia |
|---|---|---|
| Lista de curadores (nomes e e-mails) | Danillo | Lançamento |
| Valor mínimo de patrocínio para evento gratuito | Danillo | Nada (fora do sistema) |
| Texto do aviso de privacidade da agenda | Danillo / jurídico | Lançamento |
| Cliente OAuth Google do site | Danillo | Só o botão "Entrar com Google" |
| Visual definitivo | Etapa de design | Aparência final, não a função |
