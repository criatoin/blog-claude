# Agenda 0.3.5: carrossel de destaques por data e janela de 30 dias (09/12/2026)

Plano: Opus. Execução: Sonnet. Plugin: `wordpress/agenda-maisblog/`. Começa **depois** da 0.3.4, sobre o commit dela.

## Decisões do Danillo (09/12/2026). Substituem as anteriores sobre destaque.
1. **Sem rodízio diário.** O topo da agenda vira um **carrossel** (banner grande, um slide por vez) com todos os destaques ativos, **em ordem de data: o evento mais próximo primeiro**.
2. **Desempate:** na mesma data e hora, o destaque regional vem antes do de cidade. Persistindo o empate, vale o ID do evento, em ordem crescente.
3. **Quem aparece:**
   - página de uma cidade: os destaques de cidade daquela cidade e os destaques regionais;
   - página com todas as cidades: só os regionais.
   - Continua valendo a regra de período, categoria, preço e busca da `Destaques::para()`.
4. **Janela:** o destaque aparece a partir de **30 dias antes da próxima data do evento** e vai até a última data (ou até o "Vale até", se preenchido).
   - O Danillo pode definir um início manual ("Começa em") no painel.
   - Para evento recorrente, a janela conta a partir da próxima ocorrência, então segue ativa enquanto houver datas e o nível estiver ligado.
5. **Sem o limite de 3.** Fica só um teto técnico de 10 slides, pelo filtro `agenda_maisblog_destaques_maximo`.
6. O selo "Patrocinado" nos cards e na página do evento **não** depende da janela: continua como hoje, por `nivel_efetivo`. A janela vale só para a vitrine do topo.

## Tarefas

### T1. Regra (`includes/Destaques.php`)
- Tire o rodízio (`md5($dia|$id)` e `usort` por hash).
- Ordene pela ocorrência escolhida: `inicio ASC`, depois o nível (regional antes de cidade), depois o ID do evento.
- `MAXIMO` passa a 10; mantenha o filtro.
- Janela: crie `Destaques::na_janela( int $evento_id, \DateTimeImmutable $agora ): bool`.
  - **Início:** a meta `_agenda_patrocinio_de` (Y-m-d) se for válida; senão, a data da **próxima ocorrência não cancelada a partir de agora** (consulte a tabela de ocorrências, como `Ocorrencias` faz) menos N dias. N vem do filtro `agenda_maisblog_destaque_dias_antes`, com padrão 30.
  - **Fim:** já é coberto por `nivel_efetivo` (`_agenda_patrocinio_ate`) e por evento sem ocorrência futura, que não entra na consulta.
  - Evento sem ocorrência futura: `false`.
  - Use em `para()` antes de aceitar o item.
- Atualize o docblock da classe e a constante `DIAS_ANTES = 30`.

### T2. Painel (`includes/Admin/PatrocinioMetabox.php`)
- Novo campo "Começa em" (`agenda_patrocinio_de`, `type=date`), antes de "Vale até".
  - Descrição: "Vazio = 30 dias antes da próxima data do evento."
- Salvar com a mesma validação de data do "ate". Se `de` vier depois de `ate`, com os dois preenchidos, grave `de` vazio.
- Grave a meta `_agenda_patrocinio_de` e inclua `de` no `Log::registrar`.
- Só o dono, como hoje.
- Inclua a meta nova onde as metas de patrocínio forem copiadas, limpas ou exportadas. Faça `grep -rn "_agenda_patrocinio_ate"` e trate `_de` em todos os lugares em que `_ate` aparece: Privacidade, mesclagem, desinstalação etc.

### T3. Carrossel (`templates/parts/destaque.php`, `assets/agenda.css`, `assets/agenda.js`)
- **Marcação** (sem JavaScript, já é uma faixa com rolagem lateral e scroll-snap):
  - `<section class="agenda__carrossel" aria-roledescription="carrossel" aria-label="Eventos em destaque">`;
  - dentro, `<div class="agenda__carrossel-trilho">` com um `<article class="agenda__destaque" role="group" aria-roledescription="slide" aria-label="N de T">` por item, aproveitando o conteúdo atual do slide (foto, bloco de data, selos, título com link e info);
  - mantenha o selo "Patrocinado" como hoje.
- **Controles:** só com 2 ou mais slides, e inseridos pelo JS. Sem JS não há controles; fica só a rolagem.
  - botões "Anterior" e "Próximo", com `aria-label` e setas;
  - bolinhas, uma por slide: `button` com `aria-label="Ir para o destaque N"` e `aria-current` no slide atual;
  - botão Pausar/Continuar (exigência WCAG 2.2.2 para movimento automático).
- **Comportamento (JS, sem biblioteca):**
  - avança sozinho a cada 6 s;
  - pausa com o mouse em cima, com foco dentro, durante o toque e com o botão de pausa;
  - **com `prefers-reduced-motion: reduce`, não avança sozinho**: começa pausado e a rolagem não tem animação;
  - a navegação usa `scrollTo` no trilho com `behavior: smooth`, a não ser com movimento reduzido;
  - atualize as bolinhas pelo `scroll`, calculando o slide pela posição;
  - não roube o foco ao trocar sozinho.
- **Visual:**
  - um slide ocupa 100% da largura;
  - proporção 16:9 no desktop, com altura máxima de 460 px; 4:5 no celular (abaixo de 640 px). A foto fica em `object-fit: cover`;
  - mantenha o véu em gradiente e o texto embaixo;
  - setas circulares brancas com sombra, nas laterais e centralizadas na altura;
  - bolinhas embaixo do banner; a ativa é alongada, na cor `var(--agenda-rosa)`;
  - o botão de pausa é pequeno e fica no canto.
  - Remova as regras antigas de grid de `.agenda__destaques` que não forem mais usadas. Antes, confira que nada mais usa essas regras.
- Carregamento: o primeiro slide tem `loading="eager"` e `fetchpriority="high"`; os outros, `lazy`.

### T4. Textos que falam de destaque (vindos da 0.3.4)
- `/agenda/como-divulgar/`: nos itens de 2 e 3 ingressos, acrescente "em destaque no topo da agenda nos 30 dias antes do evento, até o dia dele".
- O aviso de patrocínio do formulário recebe o mesmo acréscimo.
- Use os mesmos números; não invente regra.

### T5. Testes (`tests/TestDestaques.php` e outros afetados)
- Troque os testes de rodízio e do máximo 3 por:
  - ordem por data, com o mais próximo primeiro;
  - desempate regional antes de cidade;
  - teto de 10 pelo filtro;
  - janela: evento a 31 dias não aparece e a 30 aparece; a data do evento aparece; com "Começa em" manual mais cedo, aparece antes; recorrente semanal aparece;
  - "Vale até" vencido não aparece (já existe; mantenha);
  - cidade sem filtro: só regionais; com filtro: os dois níveis.
- Metabox: salva `de`; `de > ate` grava `de` vazio; não-dono não salva.
- Template:
  - com 1 item, não há `data-agenda-carrossel-controles` (ou o equivalente que você criar);
  - com 2 ou mais itens, há `aria-roledescription="carrossel"`, os slides têm `aria-label` "1 de 2" etc. e o primeiro slide tem `fetchpriority="high"`.
- Não enfraqueça os testes de visibilidade (evento restrito, cancelado, não publicado nunca entra).

### T6. Conferência visual local
Playwright com `channel:'chrome'`, em 375 px e 1280 px. No wp-env, crie 3 eventos com destaque regional em datas diferentes e capturas reais.
- Confira:
  - a ordem por data;
  - setas e bolinhas funcionando;
  - o avanço automático depois de 6 s;
  - com `reducedMotion: 'reduce'` no contexto, não avança.
- Salve as capturas no scratchpad.

### T7. Versão, suíte, deploy e commit
1. Versão: troque 0.3.4 por 0.3.5.
2. Rode a suíte completa **depois da última mudança**, em segundo plano (cerca de 11 minutos). Tudo precisa passar.
3. Deploy por Novamira, com `deployNNN.cjs` no padrão anterior. Os arquivos são os do `git diff --name-only <commit 0.3.4> -- wordpress/agenda-maisblog`, sem `tests/`. Os SHA-1 precisam bater. Depois, a limpeza do cache LiteSpeed.
4. Em produção não há evento em destaque, então o carrossel não aparece. Confira por curl:
   - `/agenda/`, `/agenda/americana/` e `/agenda/como-divulgar/` respondem 200;
   - não há erro PHP no HTML;
   - o JS novo é servido.
5. Commit local (sem push), só com os arquivos do plugin e este plano. Não inclua `tokens.txt`, `.gitignore`, `assets/instagram/` nem o .jpg da raiz.

## Regras
- Não mexer em outros plugins, opções, `wp-config.php`, n8n, Coolify nem em outros projetos.
- Não imprimir segredos.
- Não enviar e-mail real.
- Se o site puder ficar quebrado, pare e relate. O rollback é regravar os arquivos do commit da 0.3.4.

## Relatório
Traga:
- a suíte completa (número e resultado);
- os caminhos absolutos das capturas;
- os SHA-1;
- o resultado dos curl;
- o hash do commit;
- os desvios, com o motivo.

## T8 (acrescentada durante a execução): ajustes visuais pedidos pelo Danillo depois da 0.3.4

O executor pode carregar a skill `frontend-design:frontend-design` para o acabamento visual. A identidade é a do +blog:
- rosa `--agenda-rosa` #FF66C4;
- amarelo `--agenda-lima` #DCDF00, sempre com texto preto;
- roxo `--agenda-roxo` #5F1EB2;
- fonte do tema (Poppins).

Tudo com as variáveis do `agenda.css`, contraste AA e foco visível. Teste em 375, 768 e 1280 px, com capturas.

### T8.1 Faixa "Vai rolar um evento na região?" (`ListaVista::chamada` + CSS)
**Hoje:** o texto fica à esquerda, o botão amarelo solto no meio e o "Como funciona" sozinho no canto direito.

**Novo arranjo:**
- Desktop:
  - o texto fica à esquerda, em duas linhas: "Vai rolar um evento na região?" em negrito e, embaixo, um subtítulo menor na cor `--agenda-mudo`, "Divulgar evento gratuito é grátis.";
  - **à direita, o botão amarelo e o link "Como funciona →" juntos**, como um grupo, separados por 16 px e alinhados no centro vertical.
- Celular:
  - os blocos ficam empilhados;
  - o botão ocupa a largura toda;
  - o "Como funciona →" fica centralizado embaixo dele.
- Faixa com cantos arredondados, fundo `--agenda-fundo-suave`, mantendo a borda rosa à esquerda e um padding mais generoso.

### T8.2 Página `/agenda/como-divulgar/` (`Vista/DivulgarVista.php`, `templates/divulgar.php`, CSS)
**Hoje:** são cartões soltos, 3 numa linha e 1 sozinho embaixo, e falta o exemplo de valor.

**Novo desenho:**
1. **Topo (hero):**
   - faixa com fundo rosa (ou um gradiente rosa→roxo discreto) e cantos de 20 px;
   - título em branco: "Divulgue seu evento na agenda do +blog";
   - subtítulo: "Eventos em Americana, Santa Bárbara d'Oeste, Nova Odessa e Sumaré. Evento gratuito não paga nada.";
   - botão amarelo "Divulgar meu evento" (`Links::enviar()`).
2. **Os 4 planos numa linha só** no desktop: grid de 4 colunas a partir de 1024 px, 2 colunas a partir de 640 px e 1 coluna no celular. Cartões da mesma altura. Cada cartão tem:
   - o nome: "Evento gratuito", "Evento pago", "Destaque na cidade" ou "Destaque na região";
   - o valor em destaque: "Grátis", "1 ingresso", "2 ingressos" ou "3 ingressos", com "inteira" pequeno embaixo do número;
   - **um exemplo**, em linha própria, com o ingresso de R$ 40:
     - gratuito: "Sem custo";
     - pago: "Ex.: ingresso de R$ 40 → R$ 40";
     - cidade: "Ex.: ingresso de R$ 40 → R$ 80";
     - região: "Ex.: ingresso de R$ 40 → R$ 120";
   - uma lista curta do que inclui, com ✓:
     - gratuito: "Aparece na agenda", "Revisado pela equipe";
     - pago: "Aparece na agenda", "Revisado pela equipe";
     - cidade: "Destaque no topo da agenda da cidade", "Nos 30 dias antes do evento, até o dia";
     - região: "Destaque no topo da agenda em todas as cidades", "Nos 30 dias antes do evento, até o dia".
   - O cartão "Destaque na região" fica em evidência: fundo roxo, texto branco e o selo "Mais visibilidade" em amarelo com texto preto.
   - Não invente outros benefícios nem outros valores.
3. **Caixa "Como calcular":**
   - uma frase: "O valor é sempre o da entrada inteira do seu evento. Se o ingresso custa R$ 40: evento pago R$ 40, destaque na cidade R$ 80, destaque na região R$ 120.";
   - pode ser uma tabelinha simples ou três chips.
4. **"Como funciona" em 4 passos numerados**, em linha no desktop e empilhados no celular, com o número dentro de um círculo rosa:
   1. Envie o evento pelo formulário.
   2. A equipe revisa.
   3. Evento pago ou com destaque: se aprovado, enviamos por e-mail os dados para pagamento.
   4. Seu evento entra na agenda.
5. **No rodapé da página:**
   - a linha de contato;
   - o botão amarelo "Divulgar meu evento" mais uma vez.
6. Mantenha a tag de cache `agenda`, o `<title>` e a meta description. Atualize a description para citar o exemplo, se couber.
7. **Testes:**
   - os 4 valores e os 3 exemplos ("R$ 40", "R$ 80", "R$ 120") aparecem na página;
   - o botão leva para `/agenda/enviar/`.

### T8.3 Frase de contato (`Comunidade/Contato.php`)
- Nova frase: "Precisa mudar, cancelar algo ou tem dúvida? Mande um e-mail para {email}."
  - O Danillo escreveu "tenho dúvida"; use "tem dúvida", na segunda pessoa, para casar com "Precisa".
- Sem e-mail: "Precisa mudar, cancelar algo ou tem dúvida? Responda ao e-mail que você recebeu da gente."
- Atualize os testes que conferem a frase.

### T8.4 Aviso de evento pago e aviso de patrocínio no formulário
- Os dois passam a ter o exemplo de valor:
  - pago: "Ex.: se a entrada custa R$ 40, a divulgação custa R$ 40.";
  - patrocínio: "Ex.: ingresso de R$ 40 → destaque na cidade R$ 80, na região R$ 120."
- Mantenha os links "Veja como funciona".
