# Agenda 0.3.8: refino de UX/UI da lista e do painel (09/12/2026)

Plano: Opus, como especialista em UX/UI. Execução: Sonnet. Plugin: `wordpress/agenda-maisblog/`. A base é o commit da 0.3.7 (`e6b85dd`).

**Carregue a skill `frontend-design:frontend-design` antes de começar** e siga-a no acabamento.

A identidade é a do +blog:
- rosa #FF66C4;
- amarelo #DCDF00, sempre com texto preto #1A1A1A;
- roxo #5F1EB2;
- grafite #232323;
- fonte Poppins, a do tema.

No site, use as variáveis do `agenda.css`. No painel, crie as variáveis num CSS de admin.

## O que o Danillo viu no site (09/12, com o evento real "Pocket Show Matuto S.A." publicado)
1. **A faixa "Vai rolar um evento" encosta no card**: não há espaço entre a lista e a faixa. O título "Agenda" também está colado no cabeçalho do tema.
2. **O "+ Divulgar evento" no topo parece apagado**: é um pill só com contorno e não parece clicável.
3. **"Filtrar (1)" sem filtro nenhum visível.**
   - Causa: tocar num dia da faixa da semana gera `periodo=intervalo&de=X&ate=X`, e isso conta como filtro.
   - O select "Quando" continua mostrando "Próximos", porque não tem a opção "intervalo".
   - Com filtro ativo, o `<details>` vem `open`, por isso no celular os filtros apareceram abertos e empurraram o evento para baixo.
4. **No celular o evento não aparece na primeira tela.** Os filtros têm que ficar atrás de um toque.
5. **No computador, o bloco de filtros ficou com fundo cheio e o botão preto "Filtrar (1)" duplicado** com o botão roxo "Filtrar" do formulário.
6. **No painel, "Dados do evento" está espremido na coluna lateral estreita.**
   - Os campos ficam em ordem confusa, com rótulos ao lado do campo e quebrando linha.
   - O Danillo quer essa caixa **grande, na coluna da esquerda e organizada**.
   - A caixa já é registrada em `'normal','high'`. Ela foi parar na lateral porque o WordPress guarda a arrumação de cada usuário (`meta-box-order_agenda_evento`).

## Princípios (valem para tudo)
- **Ritmo vertical** de 8 px:
  - celular: 16 px entre blocos e 24 px entre seções;
  - computador: 24 px entre blocos e 40 px entre seções.
  - Nada encosta: todo bloco tem margem inferior própria. Não dependa de margem do vizinho.
- **Hierarquia de ação**, uma ação primária por área:
  - **primária**: amarelo com texto preto;
  - **secundária**: roxo cheio com texto branco;
  - **terciária**: link ou contorno.
- **Conteúdo antes de ferramenta**: no celular, o evento tem que aparecer na primeira tela.
- **Estado sempre visível**: filtro ativo aparece como chip removível, nunca escondido.
- Alvo de toque de pelo menos 44 px, foco visível e contraste AA.

## T1. Topo da lista (`ListaVista`, `templates/parts/filtros.php`, `agenda.css`)
1. **Respiro:** `.agenda__titulo` com `margin-top` de 24 px no celular e 40 px no computador. O título e o botão ficam alinhados pela linha de base.
2. **"+ Divulgar evento"**: passa a **amarelo cheio com texto preto**, a ação primária do topo, com sombra leve e hover com `brightness(.95)`.
   - No celular, só ícone "+" e o texto "Divulgar", com altura de 40 px.
   - A faixa "Vai rolar…" lá embaixo continua amarela. Não é conflito, porque fica a uma tela de distância.
3. **Cidades:** continuam numa linha que rola para o lado no celular, como já está. No computador, sem mudança.
4. **Barra de ferramentas:** uma única linha.
   - À esquerda, o alternador Lista/Mês/Semana.
   - À direita, no **celular**, o botão **"Filtros"**: pill branco com borda de 1,5 px roxa, ícone de funil e, com filtro ativo, um selo numérico rosa.
   - No **computador** o botão **não aparece**: os filtros ficam sempre visíveis, numa linha logo abaixo, **sem fundo cheio**.
     - São selects e busca com borda leve.
     - O botão "Aplicar" é roxo.
     - O "Limpar" é um link.
5. **Troque o `<details>` por um painel controlado por JS**, com fallback sem JS:
   - **Marcação:**
     - `<div class="agenda__filtros-caixa" id="agenda-filtros">` com o `<form>` dentro;
     - botão `<button type="button" class="agenda__filtros-botao" aria-controls="agenda-filtros" aria-expanded="false">`, que só funciona com JS. Sem JS ele fica escondido e o form aparece.
   - **Sem JS:** o form fica sempre visível.
   - **Com JS:** um script inline mínimo no começo do miolo da lista põe a classe `agenda--js` no `<main>`. Assim o CSS esconde o painel no celular sem piscar.
     - Use `document.currentScript.closest('main')` ou o equivalente.
     - O conteúdo é estático, então o cache não é problema.
   - **Celular, com JS:** o painel vira uma **folha que sobe de baixo** (bottom sheet):
     - `position: fixed`, `inset: auto 0 0 0`, cantos superiores de 20 px, `max-height: 85vh` com rolagem;
     - um véu escuro atrás;
     - título "Filtros" e botão "Fechar" (×) no topo;
     - campos empilhados;
     - embaixo, fixos, **"Ver eventos"** (roxo, largura total) e **"Limpar"** (link).
     - Abre com o botão "Filtros".
     - Fecha com ×, toque no véu, Esc ou "Ver eventos", que envia o form.
     - Prenda o foco dentro da folha enquanto estiver aberta e devolva o foco ao botão quando fechar.
     - `body` sem rolagem enquanto aberta.
     - Respeite `prefers-reduced-motion`: sem animação de subida.
   - **Nunca abra sozinho**, nem com filtro ativo. O estado aparece nos chips (item 6).
   - **Computador (≥ 760 px):** o painel fica em linha e sempre visível, e o botão "Filtros" fica escondido.
6. **Chips de filtros ativos**, uma linha logo abaixo da barra de ferramentas, só quando houver filtro:
   - um chip por filtro, cada um com "×" para remover, levando à URL **sem aquele parâmetro**. Monte com `Formato::url_lista`, mantendo os outros parâmetros.
   - Textos:
     - período nomeado: "Hoje", "Fim de semana", "Esta semana", "Este mês";
     - **dia escolhido na faixa da semana** (`periodo=intervalo` com `de` = `ate`): "Qui, 10 de dez";
     - intervalo `de`–`ate` diferentes: "10 a 15 de dez";
     - categoria: o nome dela;
     - preço: "Gratuitos" ou "Pagos";
     - busca: "“texto”".
   - No fim da linha, o link "Limpar tudo", que leva a `Formato::url_lista( $cidade )`.
   - O selo numérico do botão "Filtros" usa a **mesma contagem dos chips**. Hoje ele conta "1" sem nada visível; a contagem nova tem que bater com o que o usuário vê.
7. **Select "Quando"** com `periodo=intervalo`: acrescente a opção selecionada "Dia escolhido" ou "Período escolhido", conforme o caso, para o select não mentir. Os campos `de` e `ate` vão como hidden para manter o intervalo ao aplicar outros filtros.
8. **Faixa da semana:** mais compacta no celular, com altura de 56 px. Sem mudança no computador.
9. **"N eventos encontrados"**: fonte .875rem e cor muda, com 8 px acima e abaixo.
10. **Lista e faixa "Vai rolar…":** a faixa tem `margin: 32px 0` no computador e `24px 0` no celular. O card **nunca encosta**. Confira também quando a faixa vem depois do 3º card, no meio da lista, e quando vem no fim.

### Critério de aceite mensurável (T1)
- No **site em produção** (depois do deploy), com Playwright `channel:'chrome'`:
  - em **390×844** e em **375×667**, na `/agenda/` sem destaque ativo, o **primeiro `.agenda__card` começa acima da dobra**: `top + 80 < altura da tela`, ou seja, pelo menos 80 px do card visíveis;
  - informe os valores medidos.
- O tema real tem cabeçalho rosa alto. Se não passar, reduza espaçamentos e a altura da faixa da semana até passar. **Não** esconda a faixa da semana nem as cidades.

## T2. Painel: "Dados do evento" grande e organizado (`EventoMetabox`, `EventoMetaboxVista`, novo `assets/admin.css`)
1. **Sempre na coluna principal:**
   - filtro `get_user_option_meta-box-order_agenda_evento`: se `agenda_evento_dados` estiver em `side`, tire-o de lá e ponha no começo de `normal`;
   - não mexa na posição das outras caixas;
   - desabilite o arrasto só desta caixa para a lateral? **Não**: basta corrigir a ordem na leitura.
2. **Logo abaixo do título e antes do editor de descrição:** use `edit_form_after_title`, renderizando a caixa ali para quem edita `agenda_evento`.
   - Se fizer isso, remova a metabox para não duplicar. Mantenha o nonce e os nomes dos campos **exatamente** iguais, porque o salvamento depende deles.
   - Se for arriscado, mantenha como metabox em `normal`/`high`, que já fica logo depois do editor. Prefira a opção mais segura e registre a escolha.
3. **Layout novo** em seções-cartão dentro da caixa, com rótulos **acima** dos campos, campos com 100% da coluna, altura de 40 px e grid:
   - **Cabeçalho da caixa:**
     - um selo "Enviado pela comunidade";
     - "por Nome · 09/12/2026 17:40";
     - o status em pill (Pendente em amarelo, Publicado em verde, Recusado em vermelho);
     - à direita, o link "Abrir tela de revisão", quando pendente.
     - Tire a frase em itálico "O título, a descrição… ficam nas caixas padrão". Troque por uma dica curta acima do editor: "A descrição do evento fica no campo de texto abaixo."
   - **"O quê e onde"**, em 3 colunas: Categoria, Cidade, Local.
     - O local mostra o selo "novo — aguardando aprovação" quando for o caso.
     - Embaixo do local, o endereço dele em texto mudo.
   - **"Quando"**: Repetição; Data; Início e Fim, em 4 colunas, com os campos de série e avulsas aparecendo conforme a repetição.
     - A lista "Datas do evento" vira uma tabela com colunas Data, Hora e Ação ("Cancelar esta data", botão pequeno com contorno vermelho).
     - "Cancelar evento inteiro" fica no rodapé da seção como **botão de perigo discreto** (link vermelho). Ele não pode ficar ao lado das ações comuns.
   - **"Entrada"**:
     - alternador segmentado Gratuito | Pago, com o mesmo `name` e os mesmos `value` dos rádios atuais;
     - a observação "(Pago: só quem tem permissão de patrocínio pode publicar)" vira texto de ajuda embaixo, pequeno;
     - Preço e Link do ingresso em 2 colunas, só quando "Pago". JS no `admin.js`; sem JS, aparecem.
   - **"Mais informações"**, em 3 colunas: Classificação, Instagram, Site.
   - **"Quem enviou"**, só para quem já via: Nome e Contato, em 2 colunas.
   - Responsivo: abaixo de 1100 px, 2 colunas; abaixo de 782 px, 1 coluna.
4. **Campos e regras não mudam:** mesmos `name`, nonce, validações e permissões. Isto é só apresentação.
   - Os testes existentes de `EventoMetabox` e `EventoMetaboxVista` precisam passar sem afrouxar asserções de segurança. Ajuste só seletores de layout, se algum teste depender de HTML exato.
5. CSS novo em `assets/admin.css`, carregado só nas telas `post.php` e `post-new.php` de `agenda_evento`. Use variáveis próprias em `.agenda-admin`.

## T3. Pequenos
- Na página `/agenda/como-divulgar/`, o texto de abertura cita "Sumaré", mas Sumaré está fora da agenda por decisão do Danillo. **Não mude o texto**: deixe como está, porque a pergunta ainda está aberta com ele.

## Testes
- **Lista:**
  - o botão "Filtros" tem `aria-controls` e `aria-expanded`;
  - o painel nunca vem com classe ou atributo de aberto do servidor;
  - os chips aparecem só com filtro;
  - **o dia da faixa da semana gera o chip "Qui, 10 de dez"** e o link de remover não tem `periodo`, `de` nem `ate`;
  - categoria, preço e busca geram chips com o texto certo, e a busca sai escapada;
  - a contagem do selo bate com o número de chips;
  - o select "Quando" tem a opção selecionada de intervalo quando `periodo=intervalo`;
  - "Limpar tudo" leva para a URL da cidade.
- **Painel:**
  - o filtro da ordem move `agenda_evento_dados` de `side` para `normal`;
  - o HTML da caixa contém as seções;
  - nomes de campo e nonce inalterados (salvar com o POST de sempre continua funcionando);
  - "Cancelar evento inteiro" continua exigindo nonce e permissão.
- Rode a suíte completa **depois da última mudança**.

## Conferência visual
- **Local (wp-env)**, com 6 ou mais eventos publicados:
  - lista em 375, 390, 768 e 1280 px;
  - folha de filtros aberta no celular;
  - chips com 2 filtros;
  - editor do evento no painel em 1280 px, como dono e como curador.
- **Produção, depois do deploy:**
  - `/agenda/` em 390×844, 375×667 e 1280×800;
  - a posição do primeiro card, que é o critério de aceite;
  - não precisa logar no painel de produção.
- Salve tudo no scratchpad `pw/`, com o prefixo `v38-`.

## Versão, deploy e commit
1. Versão: troque 0.3.7 por 0.3.8.
2. Deploy por Novamira, com os arquivos de `git diff --name-only e6b85dd -- wordpress/agenda-maisblog`, sem `tests/`. Os SHA-1 precisam bater. Depois, a limpeza do LiteSpeed.
3. Curl:
   - `/agenda/`, `/agenda/americana/`, `/agenda/?visao=mes` e `/agenda/como-divulgar/` respondem 200, sem erro PHP;
   - `/agenda/evento/pocket-show-matuto-s-a/` responde 200.
4. Commit local sem push, só com os arquivos do plugin e este plano. Não inclua `tokens.txt`, `.gitignore`, `assets/instagram/` nem o .jpg da raiz.

## Regras
- Não mexer em outros plugins, opções do site, `wp-config.php`, n8n, Coolify nem em outros projetos.
- Não aprovar, recusar nem editar eventos em produção.
- Não enviar e-mail.
- Não imprimir segredos.
- Se o site puder ficar quebrado, pare e relate. O rollback é regravar os arquivos do commit `e6b85dd`.

## Relatório
Traga:
- a suíte completa (número e resultado);
- as capturas, com os caminhos absolutos;
- **a medida do critério de aceite em produção**;
- os SHA-1;
- o resultado dos curl;
- o hash do commit;
- os desvios, com o motivo.

## T3 (atualizada durante a execução): tirar Sumaré de tudo na agenda
O Danillo decidiu: **tirar Sumaré de todos os textos do plugin**. Hoje ele aparece no lead da `DivulgarVista`, "Eventos em Americana, Santa Bárbara d'Oeste, Nova Odessa e Sumaré.".

- O texto novo do lead: "Eventos em Americana, Santa Bárbara d'Oeste e Nova Odessa. Evento gratuito não paga nada."
- Rode `grep -rni "sumar"` no plugin, sem `vendor/`, e corrija qualquer outro texto visível, meta description incluída.
- Testes que citem Sumaré como cidade do texto: ajuste. Testes que usem "sumare" como cidade **inválida** podem ficar.
- Não mexa em `Tipos::CIDADES`: Sumaré já está fora de lá.
