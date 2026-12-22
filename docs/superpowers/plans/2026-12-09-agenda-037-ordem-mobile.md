# Agenda 0.3.7: evento primeiro no celular (09/12/2026)

Plano: Opus. Execução: Sonnet. Plugin: `wordpress/agenda-maisblog/`. A base é o commit da 0.3.6 (`08d4e21`).
O executor pode carregar a skill `frontend-design:frontend-design`. A identidade é a do +blog: rosa, amarelo com texto preto e roxo, com as variáveis do `agenda.css`.

## Problema
No celular, a página `/agenda/` mostra, nesta ordem:
- o título;
- a faixa "Vai rolar um evento", grande;
- as cidades, que quebram em 2 linhas;
- o formulário de filtros aberto, com 4 campos e o botão;
- as visões e a faixa da semana;
- só então os eventos.

O primeiro evento aparece depois de mais ou menos 2,5 telas de rolagem. O Danillo aprovou a reorganização abaixo.

## Nova ordem (lista; nas visões de mês e semana vale o mesmo topo)
1. **Linha do título:** "Agenda" (ou "Agenda de X") à esquerda e o link pequeno **"+ Divulgar evento"** à direita.
   - Usa `Links::enviar()` e a classe `agenda__titulo-acao`.
   - É um pill com contorno roxo, sem preenchimento, `font-size: .875rem` e altura mínima de toque de 44 px.
   - Fica na mesma linha do h1, com flex e `align-items: center`; se não couber, quebra para baixo.
2. **Cidades numa linha só:**
   - no celular, `flex-wrap: nowrap`, `overflow-x: auto`, `scroll-snap-type: x proximity`, sem barra de rolagem visível e com um respiro à direita para indicar que há mais;
   - a cidade atual fica visível: se ela estiver fora da tela, o JS faz `scrollIntoView({inline:'center', block:'nearest'})` no carregamento, sem animação;
   - no desktop continua como hoje, com quebra de linha.
3. **Linha de ferramentas:** o alternador de visões (Lista, Mês, Semana) e o botão **"Filtrar"**, lado a lado.
   - Os filtros entram num `<details class="agenda__filtros-caixa">`.
     - O `<summary>` é um botão pill "Filtrar", com um ícone de funil em SVG inline e `aria-hidden` no ícone.
     - Com filtros ativos, mostra **"Filtrar (N)"**. N conta período diferente de "proximos" (fora das grades), categoria, preço e busca. A cidade não conta, porque já está nas abas.
   - Dentro do `<details>`, o `<form class="agenda__filtros">` atual, sem mudar campos, nomes nem ação.
   - **Abertura:**
     - com filtro ativo, o `<details>` vem `open` do servidor;
     - no desktop (largura ≥ 760 px), o JS abre o `<details>` no carregamento. Sem JS, o desktop mostra o "Filtrar" fechado; é aceitável;
     - no celular começa fechado.
   - O formulário aberto, no desktop, fica numa grade horizontal com os campos lado a lado; no celular, empilhado.
   - Ao lado do botão "Filtrar" do formulário, um link "Limpar", só quando houver filtro ativo, que leva a `Formato::url_lista( $cidade )`.
4. **Carrossel de destaques**, quando houver.
5. **Faixa da semana**, como hoje.
6. **Contagem e lista de eventos.**
7. **Faixa "Vai rolar um evento na região?"** (`ListaVista::chamada()`), que **sai do topo**:
   - na lista, entra **depois do 3º card de evento**, contando entre os grupos de dia. Se houver 3 eventos ou menos, entra no fim da lista, antes da paginação.
     - Implemente em `ListaVista::grupos()`, ou passando um contador para ela, sem quebrar a estrutura dos grupos. Se o 3º card não for o último do grupo, a faixa fica **entre grupos**, depois do grupo que contém o 3º card. Isso evita quebrar a `<ol>`/`<ul>` do dia.
   - com a lista vazia, entra depois da mensagem "Nenhum evento encontrado…";
   - nas visões de mês e semana, entra depois da grade;
   - a faixa aparece **uma vez** por página. No desktop é o mesmo lugar; o link "+ Divulgar evento" do topo cobre quem veio só para divulgar.

## Ajuste pendente da 0.3.6
Na página `/agenda/como-divulgar/`, no cartão roxo "Destaque na região", o exemplo "Ex.: ingresso de R$ 40 → R$ 120" quebra entre "R$" e "120".
- Envolva cada valor monetário dos exemplos em `<span class="agenda-divulgar__valor">` com `white-space: nowrap`, nos 4 cartões e no bloco "Como calcular".
- Se ainda assim apertar, reduza um pouco a fonte da caixa de exemplo só no cartão em destaque.

## JS (`assets/agenda.js`, que já carrega na lista desde a 0.3.5)
- `details.agenda__filtros-caixa`: abra no desktop via `matchMedia('(min-width: 760px)')`, apenas no carregamento.
- Cidades: centralize a cidade atual na rolagem.
- Nada de bibliotecas.

## Testes
- O HTML da lista tem, nesta ordem (por `strpos`), `agenda__titulo`, `agenda__cidades`, `agenda__filtros-caixa` e o primeiro `agenda__card`. Com 5 eventos, a `agenda__chamada` vem **depois** do 3º card e antes do 4º.
- Com 2 eventos, a `agenda__chamada` vem depois do último card.
- Com lista vazia e na visão de mês, o link de enviar e a chamada continuam presentes. Os testes existentes da 0.3.2 precisam continuar passando; ajuste só a posição esperada, se algum conferir posição.
- O link "+ Divulgar evento" aparece no topo, com `Links::enviar()`.
- "Filtrar (2)" com categoria e preço ativos; "Filtrar" sem número e sem `open` sem filtros; `open` com a busca preenchida.
- O link "Limpar" só aparece com filtro ativo.
- Valores de "Como divulgar" dentro de `agenda-divulgar__valor`.
- Rode a suíte completa **depois da última mudança**.

## Conferência visual local
- Playwright `channel:'chrome'` em 375, 768 e 1280 px, com 6 ou mais eventos publicados no wp-env e 1 destaque.
- Capturas de:
  - `/agenda/` (a página inteira e a primeira tela);
  - `/agenda/americana/`;
  - `/agenda/?visao=mes`;
  - a lista com o filtro aberto no celular;
  - `/agenda/como-divulgar/` em 1280 px, conferindo que o R$ 120 não quebra.
- Critério: **em 375 px, o primeiro card de evento (ou o carrossel) começa dentro da primeira tela** (abaixo de 812 px de altura). Informe a posição y do primeiro card.

## Versão, deploy e commit
1. Versão: troque 0.3.6 por 0.3.7.
2. Deploy por Novamira, com os arquivos de `git diff --name-only 08d4e21 -- wordpress/agenda-maisblog`, sem `tests/`. Os SHA-1 precisam bater. Depois, a limpeza do LiteSpeed.
3. Curl:
   - `/agenda/`, `/agenda/americana/`, `/agenda/?visao=mes` e `/agenda/como-divulgar/` respondem 200, sem erro PHP;
   - o HTML de `/agenda/` contém `agenda__filtros-caixa` e `agenda__titulo-acao`.
4. Commit local sem push, só com os arquivos do plugin e este plano. Não inclua `tokens.txt`, `.gitignore`, `assets/instagram/` nem o .jpg da raiz.

## Regras
- Não mexer em outros plugins, opções, `wp-config.php`, n8n, Coolify nem em outros projetos.
- Não aprovar, editar nem recusar eventos em produção.
- Não enviar e-mail real.
- Não imprimir segredos.
- Se o site puder ficar quebrado, pare e relate. O rollback é regravar os arquivos do commit `08d4e21`.

## Relatório
Traga:
- a suíte completa (número e resultado);
- as capturas, com os caminhos absolutos;
- a posição y do primeiro card em 375 px;
- os SHA-1;
- o resultado dos curl;
- o hash do commit;
- os desvios, com o motivo.
