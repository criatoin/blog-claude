# Plano 0.3.20 — Agenda em carrossel na home (antes de "Mais Recentes")

**Pedido do Danillo (15/12/2026):** "coloca a agenda agora na home em uma área de destaque, antes dos mais recentes, no formato de carrossel como os outros e um botão para ver mais eventos". O layout atual (grade grande lá embaixo) sai.
A mensagem dele já autoriza publicar no site (plugin + edição da home 229). Nada além disso.

## Estado encontrado (Opus, 15/12)
- Home = página Elementor **229**. Ordem: slides (3ea0b99) → loop-carousel 8f6112f → banner slides **5b69ca7** → divider **e9c98a4** "Mais Recentes" → loop-carousel **8d76860** (template de card **2581**) → tabs → "Listas" → ... → seção **03734a2** (hoje com classes `elementor-hidden-desktop/tablet/mobile`) com o shortcode widget **a041s01** `[agenda_proximos]` em grade.
- Card do carrossel do site (template 2581): fundo `#F9F9F9` (hover `#F1F1F1`), `border-radius: 30px`, imagem no topo com raio `30px 30px 0 0` e `filter: brightness(78%)` no hover, título Poppins 600 18px/21px, padding `15px 30px 30px`, cor `var(--e-global-color-559955c)` (hover `--e-global-color-3974159`). Loop-carousel: 3 por vez no computador, 2 no tablet, 1 no celular, espaço 20px, setas fora.
- Shortcode atual: `wordpress/agenda-maisblog/includes/Proximos.php` (grade, `quantidade` 1–8). CSS em `assets/agenda.css` (bloco `.agenda--proximos`, ~linha 479).

## O que fazer

### 1. Preparar a base
- `git status` / `git fetch`; se a branch `feature/agenda-maisblog` estiver atrás do GitHub, fast-forward. Não mexer em arquivos não rastreados de outras sessões.
- Comparar os arquivos do plugin em produção com o HEAD (SHA-1 ignorando CRLF, padrão Novamira de sempre). Se divergirem, PARAR e relatar.

### 2. Plugin 0.3.20 — formato carrossel no `[agenda_proximos]`
- Atributo novo `formato` = `grade` (padrão, comportamento atual intacto) | `carrossel`.
- No carrossel: `MAXIMO` passa a valer 12 para esse formato (grade continua 1–8); padrão de quantidade no carrossel = 10. Mesma seleção de itens (`Proximos::itens`).
- Marcação (sem Swiper, sem jQuery):
  ```
  <section class="agenda agenda--proximos agenda--carrossel" aria-label="Agenda: próximos eventos">
    <div class="agenda__carrossel" data-agenda-carrossel>
      <button class="agenda__seta agenda__seta--ant" aria-label="Eventos anteriores" hidden>‹</button>
      <ul class="agenda__trilho" role="list"> <li class="agenda__slide"> CARD </li> ... </ul>
      <button class="agenda__seta agenda__seta--prox" aria-label="Próximos eventos" hidden>›</button>
    </div>
    <p class="agenda__proximos-acoes"> botão amarelo "Ver mais eventos" → Formato::url_lista(...) · link "Divulgue seu evento →" </p>
  </section>
  ```
  O título (`h2`) só é impresso se `titulo` não vier vazio — na home o título será o divider do Elementor, então o shortcode recebe `titulo=""`.
- Card do carrossel: parte nova `templates/parts/card-carrossel.php` no visual do template 2581 (fundo #F9F9F9, raio 30px, imagem 16:9 no topo com raio só em cima, hover escurece a imagem, título Poppins 600 18px/21px limitado a 3 linhas). Mostrar também: selo de data (o mesmo `agenda__card-data` dia/mês da lista, sobre a imagem) e uma linha discreta "Cidade · hora" (e "Grátis" quando for gratuito, se o card da lista já mostra isso). Reusar os dados que `templates/parts/card.php` já usa; não inventar campo. Link cobre o card todo (imagem + título) para o evento.
- CSS (em `assets/agenda.css`, escopo `.agenda--carrossel`): trilho `display:flex; gap:20px; overflow-x:auto; scroll-snap-type:x mandatory; scrollbar-width:none`; slide `flex:0 0 calc((100% - 40px)/3)` no ≥1025px, `calc((100% - 20px)/2)` de 768 a 1024, `85%` no celular (mostra a pontinha do próximo). Setas redondas fora/sobre as bordas no computador, escondidas no celular (lá é arrastar). `prefers-reduced-motion` → scroll sem smooth.
- JS pequeno (arquivo novo `assets/proximos.js`, enfileirado só quando o formato é carrossel, `defer`, versão por filemtime): seta rola uma largura de slide; mostra/esconde setas no começo/fim (tira `hidden` só quando há overflow). Sem autoplay.
- Vazio: mantém a mensagem atual curta ("Nenhum evento nos próximos dias. Divulgue o seu!" + link), sem trilho nem setas.
- Cache: manter as mesmas chamadas `litespeed_tag_add` / `litespeed_control_set_ttl`.
- Testes PHPUnit (seguir o estilo dos testes existentes de Proximos): formato padrão continua grade (HTML igual ao de antes); carrossel imprime trilho/slides/setas e o botão "Ver mais eventos" com a URL da lista; `titulo=""` não imprime `h2`; quantidade limitada a 12 no carrossel e 8 na grade; vazio sem trilho. Rodar a suíte inteira (Docker + wp-env; ver docs/CHECKPOINT.md "Como retomar").
- Versão: `0.3.20` no cabeçalho e na constante.

### 3. Publicar o plugin
- Backup dos arquivos alterados em produção numa pasta `/home/u670065603/backups-agenda/plugin-0.3.19-pre0320-<timestamp>/`.
- Enviar por Novamira (execute-php + base64 + sha1 conferido), como nas versões anteriores. Purgar LiteSpeed.

### 4. Home (Elementor, post 229)
- Backup de `_elementor_data` da 229 (post_meta inteiro em JSON) em `docs/backups/backup-home-229-2026-12-15.json` e no servidor junto ao backup do plugin.
- Em `_elementor_data`, logo ANTES do divider `e9c98a4` ("Mais Recentes"), no mesmo container pai, inserir:
  1. um widget **divider** cópia do `e9c98a4` (mesmas settings, ids novos de 7 caracteres hex) com o texto **"Agenda"**;
  2. um widget **shortcode** com `[agenda_proximos formato="carrossel" quantidade="10" titulo="" botao="Ver mais eventos"]`.
- Remover a seção antiga **03734a2** (a que tem o shortcode a041s01).
- Salvar com `update_post_meta` (wp_slash no JSON), depois `\Elementor\Plugin::$instance->files_manager->clear_cache()` e purge do LiteSpeed. Não alterar nenhum outro widget, template 2581, nem configurações do Elementor.
- Conferir que a home renderiza: `curl` mostra `agenda--carrossel` antes de "Mais Recentes" e não mostra mais `03734a2`.

### 5. Verificação visual
- Playwright `channel:'chrome'` em 1366×900, 820×1180 e 390×844 na home de produção: capturas da região Agenda + Mais Recentes. Critérios: carrossel na posição certa; 3 / 2 / ~1,15 cards visíveis; card com o mesmo "peso" visual dos cards de Mais Recentes (não gigante); setas funcionando no computador (clicar e capturar de novo); botão "Ver mais eventos" leva a `/agenda/`; sem rolagem horizontal da página inteira.
- Salvar as capturas no scratchpad e listar os caminhos no relatório.

### 6. Fechar
- Commit na `feature/agenda-maisblog`: `feat(agenda): carrossel de proximos eventos na home (0.3.20)` + linha `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>`; push dessa branch (credencial do Windows já configurada). Não mexer na `main`.
- Acrescentar ao fim de `docs/CHECKPOINT.md` um bloco curto "15/12/2026 — 0.3.20: carrossel na home".

## Regras
- Não tocar em n8n, Coolify, bot, nem em outros plugins/configurações. Só plugin agenda-maisblog e o `_elementor_data` da página 229.
- Se algo divergir do esperado (produção ≠ git, ids do Elementor não encontrados, testes vermelhos), parar e relatar em vez de improvisar.
