# Agenda automática a partir dos releases — desenho

Data: 11/12/2026 · Decisões do Danillo nesta conversa, salvo onde está marcado **(decisão do Claude)**.

## Por que
A agenda do +blog foi lançada em 11/12/2026 e precisa de volume. Os releases que já chegam por e-mail (prefeituras, assessorias) trazem eventos gratuitos da região, mas hoje viram só post do blog. No dia do lançamento, 4 eventos foram cadastrados à mão a partir dos releases; a automação faz isso sozinha e deixa para o Danillo só o "sim" ou "não" no Telegram.

## O que entra na agenda (regras)
Um evento só vira card de aprovação quando **todas** valem:
1. **Gratuito.** Pago nunca entra. Se o release não fala de preço, o evento vai para o card com o alerta **"preço não informado"** e o Danillo decide. Entrada mediante doação (alimento, produto de limpeza) conta como gratuita.
2. **Ainda vai acontecer:** pelo menos uma data a partir de hoje.
3. **Cidade da agenda:** Americana, Santa Bárbara d'Oeste ou Nova Odessa (Sumaré está fora).
4. **Tema do +blog:** cultura, arte, diversão. Programas da prefeitura podem entrar (oficina, mostra, festival, exposição, cinema, carnaval).
5. **Sem cunho político:**
   - não entram: agenda de prefeito e vereadores, atos, audiências, sessões da Câmara, posses;
   - inauguração só entra se for cultural, artística ou de diversão (ex.: inauguração de teatro ou exposição sim; de UBS, rua ou obra não).
6. **Tem data, horário de início e local.** Sem um deles não há como pôr na agenda: o evento é pulado e só fica no log **(decisão do Claude; ex.: o Carnaval de SBO, sem horário)**.

Campanha sem evento (ex.: "doe um brinquedo até 10/12") não é evento: não entra **(decisão do Claude)**.

## O que já existe e é reaproveitado
- `execution/run_releases.py` lê o Gmail toda hora (seg–sex, 8h–18h), extrai os fatos com IA (`editorial.extrair_fatos`), gera o post e manda card no Telegram.
- `execution/telegram_bot.py` trata os botões dos cards (`publish:`, `discard:`, `usethis:`, `sendphoto:`).
- Plugin `agenda-maisblog` (0.3.12): `EventoMetabox::salvar()` valida e grava um evento completo (local, regra de datas, capa); `Locais::buscar()` acha local por nome.
- Capa: regra atual do pipeline, **sempre a foto do e-mail** (ver memória "capa sempre foto do email").

## Abordagens consideradas
- **A) Passo novo dentro do pipeline de releases + botões novos no bot (escolhida).** Lê o release original (sem a reescrita do post, que já trocou dados), pega evento até de release que não virou post e reaproveita extração de fatos, foto e bot. Mexe em pipeline, bot e plugin.
- B) Robô separado que lê os posts já criados. Não mexe no pipeline, mas trabalha no texto reescrito e só vê o que virou post.
- C) IA dentro do WordPress. Descartada: a chave da IA ficaria no WordPress; quem chama IA é o pipeline no Coolify.

O Danillo escolheu A, "como um adicional no bot".

## Como funciona (fluxo)
1. **Release chega** → `extrair_fatos` (já existe).
2. **Passo novo "agenda"** roda logo depois da extração e **antes** do corte de relevância do blog: um release que não vira post ainda pode render evento. Falha neste passo nunca derruba o post (try/except, só log).
3. **Extração dos eventos (IA, 1 chamada):** a partir do texto do release, devolve a lista de eventos (um release pode ter vários, como a Mostra de Artes), cada um com: título, descrição curta só com fatos do release, cidade, nome e endereço do local, datas, horário de início, horário de término se houver, preço (gratuito / pago / não informado), categoria da agenda e a classificação política/temática com motivo.
4. **Validação em código (determinística),** que tem a palavra final sobre a IA:
   - aplica as regras 1 a 6;
   - lista de palavras de bloqueio como reforço contra política (prefeito, vereador, Câmara, audiência, sessão solene, posse…), além da classificação da IA;
   - monta a regra de datas do plugin (data única, toda semana, todo mês ou datas avulsas) e respeita o limite de 12 meses;
   - categoria mapeada para as 9 da agenda (cultura, curso-oficina, esporte, feira, festa, gastronomia, infantil, show, teatro).
5. **Envio ao site:** foto do e-mail sobe para a biblioteca de mídia (`wp_publish.py upload-image`, já existe); o evento vai para uma **rota nova do plugin**, que:
   - acha o local pelo nome e cidade; se não existir, **cadastra** (decisão do Danillo);
   - grava o evento como **rascunho** pelo mesmo `EventoMetabox::salvar()` do painel (mesma validação);
   - não duplica: a mesma combinação release + título + primeira data devolve o evento já criado.
6. **Card no Telegram** (novo tipo, mesmo bot): foto, título, quando, onde, cidade, categoria, link de prévia, de qual release veio, e alertas quando houver: *preço não informado*, *término não informado*, *local novo cadastrado*. Botões **[Publicar na agenda]** e **[Descartar]**.
7. **Botões:** Publicar → rota do plugin publica; Descartar → rota do plugin manda o rascunho (e o local novo, se só ele usava) para a lixeira. O bot responde no card o que fez.

## Mudanças no plugin (versão 0.3.13)
1. **Término opcional** (decisão do Danillo: "não precisa ser obrigatório"):
   - o campo "Termina às" fica opcional no painel e no formulário público ("Termina às (opcional)");
   - sem término: por dentro, a ocorrência termina à meia-noite (00h) daquele dia, e o evento fica marcado como "término não informado";
   - no site, evento sem término mostra só o início ("às 18h"); dados estruturados (schema.org) e o .ics seguem a mesma lógica sem inventar fim visível;
   - eventos já cadastrados não mudam.
2. **Rotas REST protegidas** (`agenda/v1/…`): importar (cria/atualiza o rascunho), publicar e descartar. Só usuário com permissão de curador (o usuário de aplicação que o pipeline já usa). Nenhuma escrita sem autenticação.
3. Marca de origem no evento (`release`) e a chave do release, para o log e o anti-duplicação.

## Mudanças no pipeline e no bot
- `execution/agenda_eventos.py` (novo): extração (IA) + validação (código) + envio ao site + card.
- `execution/run_releases.py`: chama o passo novo depois de `extrair_fatos`.
- `execution/wp_publish.py`: comandos para as rotas novas.
- `execution/telegram_notify.py`: card do tipo agenda.
- `execution/telegram_bot.py`: callbacks novos (ex.: `agpub:ID`, `agdesc:ID`) e estado em `.tmp/pending_agenda.json`.
- Diretiva: atualizar `directives/release-to-post.md` com a seção "Eventos para a agenda", ou criar `directives/release-to-agenda.md` (a aprovação deste desenho autoriza criar a diretiva nova).

## Fora do escopo
- Publicar sem aprovação.
- Evento pago, mesmo com o preço no release.
- Ler eventos de outras fontes (sites, Instagram).
- Reprocessar os releases antigos (os de hoje já foram feitos à mão).

## O que seria fracasso mesmo funcionando
- Evento político ou pago aparecendo no card com cara de aprovável (o código precisa barrar antes).
- Dado trocado (data, horário, local) em relação ao release.
- O post do blog parar por causa do passo da agenda.
- Card duplicado do mesmo evento.

## Restrições
- O pipeline roda no Coolify (serviço `blog-telegram-bot`, projeto `blog-claude`); o redeploy é só deste serviço. Nada do n8n nem de outros serviços.
- Chamadas de IA custam crédito: testar com releases salvos (os de hoje) e perguntar antes de repetir teste que falhou.
- Plugin vai por Novamira, com backup e conferência de SHA, como nas versões anteriores; suíte de testes verde antes.
- O pipeline está na `main`; o plugin está na branch `feature/agenda-maisblog`. Cada parte sai pela sua branch.

## Decisões do Claude na revisão
- **Preço não informado e aprovado:** ao publicar, o evento fica marcado como gratuito. É o único tipo que a agenda aceita por esta via.
- **Corrigir antes de publicar:** o card traz o link do rascunho no painel, e o Danillo pode ajustar lá antes de apertar [Publicar na agenda]. O botão publica o que estiver salvo.
- **Card repetido:** um release que não virou post não é marcado como processado e pode passar de novo pelo pipeline. Se a rota de importar devolver um evento que já existia, não sai card novo.

## Deixado para quem constrói
- Prompt exato da extração e a lista final de palavras de bloqueio.
- Como casar nome de local (normalização de acento, "Teatro Municipal Lulu Benencase" × "Teatro Municipal “Lulu Benencase”").
- Texto exato do card e das respostas do bot.
- Release sem foto: reaproveitar o fluxo atual de "vou enviar foto" do bot.
