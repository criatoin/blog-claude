# Banners — Fase 2: no ar no site todo (15/12/2026)

**Aprovado pelo Danillo (15/12):** "de resto pode subir no site". Protótipo aprovado: `C:\Users\Lenovo\AppData\Local\Temp\claude\s\416585694691\scratchpad\banners-storyboard\index.html`, gerado por `scratchpad\sb-build.py` + `sb-art.py` + `sb-molinha5.py` (Molinha com braços, aprovada) + `sb-src\{base,toin,blog}.css`; fotos em `banners-storyboard\img2\`, logos em `banners-storyboard\img\`, fontes em `banners-storyboard\fonts\`. Planos anteriores: `2026-12-15-banners-fase1-modelos.md`, `2026-12-15-banners-fase1b-storyboard.md`.
6 campanhas × 3 formatos: TOIN c1 plantão, c2 gambiarras, c3 ideia (selo Publicidade, UTM, `rel="sponsored noopener"`, nova aba); +blog c4 acontecendo (→ home), c5 segredos (→ /categorias/comida/), c6 programa (→ /agenda/).

**O visual e o texto aprovados NÃO mudam.** O trabalho é transformar o protótipo em componente WordPress e trocar os banners atuais.

## 1. Plugin novo `maisblog-banners` (pasta `wordpress/maisblog-banners/` neste repo, branch `feature/agenda-maisblog`)
- Gerar o HTML das 18 peças a partir do gerador do protótipo (adaptar `sb-build.py` para exportar cada peça isolada: `templates/<campanha>-<formato>.html`), copiar o gerador para `wordpress/maisblog-banners/tools/` para rebuild futuro. Paths de imagem/logo/fonte passam a ser relativos ao plugin (`assets/img`, `assets/fonts`) — trocar no PHP por `plugins_url`.
- Fotos: webp já reduzidos; logos PNG/SVG; fontes: só a(s) que o site NÃO carrega (conferir no HTML da home quais pesos da Poppins existem; se faltar 800, servir woff2 do plugin com `font-display:swap`).
- Shortcode `[maisblog_banner slot="..." formato="largo|lateral|rodape"]`. Cada slot imprime **todas as candidatas do seu grupo** (cada uma num `<template>` ou com `hidden`) e um JS mínimo (`assets/banners.js`, defer, <2 KB) escolhe uma por visita: sorteio sem repetir campanha na mesma página (vários slots na mesma página nunca mostram a mesma campanha, e no máximo 1 TOIN visível por tela: slots TOIN não ficam adjacentes no layout). Sem JS: mostra a primeira candidata (fallback no HTML). Motivo: LiteSpeed serve HTML em cache, o sorteio tem que ser no navegador.
- Grupos: `toin` = c1,c2,c3; `blog` = c4,c5,c6, excluindo a campanha cujo destino é a página atual (c4 na home, c6 em /agenda/ e páginas da agenda, c5 em /categorias/comida/).
- CSS do plugin (base+toin+blog) carregado só quando o shortcode roda (`wp_enqueue_style` no shortcode, como o `[agenda_proximos]` faz). Prefixar/escopar tudo sob `.mb-ban` para não vazar no tema/Elementor. `prefers-reduced-motion` mantido. Imagens com `loading="lazy" decoding="async"` e width/height.
- Espaço para a Molinha sair pela borda de cima: o componente já reserva padding-top; conferir que nada do Elementor corta (`overflow` do container).
- Acessibilidade: o `<a>` de cada peça com `aria-label` com a mensagem; selo "Publicidade" nas TOIN.
- Testes PHPUnit (wp-env, como no plugin da agenda): shortcode imprime o grupo certo, exclui a campanha da página atual, formatos inválidos caem em largo, links TOIN com UTM + rel sponsored, CSS só enfileira quando usado.

## 2. Onde entra (Elementor) — com backup antes
Backup do `_elementor_data` de cada post alterado em `docs/backups/backup-elementor-<id>-2026-12-15.json` e no servidor em `/home/u670065603/backups-banners/<timestamp>/`.
- **Home (229)**: slides `3ea0b99` (topo) → `[maisblog_banner slot="home-topo" grupo="blog" formato="largo"]`; slides `5b69ca7` (antes da Agenda) → grupo `toin`, largo; slides `1a16851` e `8735800` (perto do fim) → manter só UM slot (substituir o `1a16851` por grupo `blog` largo e remover o `8735800`); imagem lateral `03f4a86` ("sua empresa aqui", link WhatsApp) → grupo `toin`, lateral.
- **Modelo de post (51)** e **arquivo/categoria (222)**: localizar os widgets com `Banner-TOIN-970-×-250-px-2.gif` e `Copia-de-sua-empresa-aqui-370-×-245-px.gif` → faixa larga = grupo `toin` largo; lateral = grupo `blog` lateral.
- Buscar no banco (read-only, `postmeta` `_elementor_data` e `post_content`) outros usos dessas duas GIFs e da `sua-empresa-aqui-370-×-245-px-970-×-250-px-2.gif`; listar no relatório e trocar só se forem templates globais (header/footer/single/archive). Não apagar as mídias da biblioteca.
- Trocar o widget (slides/imagem) por um widget **shortcode** no mesmo lugar, mantendo as margens do container. Depois: limpar CSS do Elementor (`files_manager->clear_cache()`) e `litespeed_purge_all`.

## 3. Agenda (plugin agenda-maisblog, versão 0.3.22)
- Rodapé TOIN discreto no fim de `/agenda/` (depois dos cards e da paginação, antes do rodapé do site) e no fim das páginas de evento (depois de todas as informações e do botão de ingresso). Implementar com `if ( shortcode_exists( 'maisblog_banner' ) ) echo do_shortcode( '[maisblog_banner slot="agenda" grupo="toin" formato="rodape"]' );` nos templates da agenda — sem dependência dura.
- **Não** colocar em: enviar evento, login/código, "Como divulgar", painel do organizador, revisar.
- Testes da agenda continuam verdes (suíte completa).

## 4. Publicar
- Conferir SHA-1 produção = HEAD do plugin da agenda antes de publicar (sem CRLF). Plugin novo: instalar por Novamira (execute-php + base64 + sha1) em `wp-content/plugins/maisblog-banners/` e ativar.
- Ordem: instalar/ativar `maisblog-banners` → testar o shortcode numa URL de preview sem mexer em páginas (ex.: `do_shortcode` via execute-php retornando HTML) → editar Elementor 229 → 51 → 222 → agenda 0.3.22 → purge.

## 5. Verificar (Playwright `channel:'chrome'`, produção)
Home, um post, uma categoria, /agenda/, uma página de evento e /agenda/enviar (ou a rota de envio; confirmar que lá NÃO aparece) em 1366×900 e 390×844. Critérios: nenhum GIF antigo no HTML (`grep Banner-TOIN|sua-empresa-aqui`); banners visíveis e animando; Molinha inteira (não cortada no topo); no máximo 1 TOIN por tela; sem rolagem horizontal; nenhuma campanha +blog apontando para a página atual; Lighthouse/peso: a home não pode ficar mais pesada que antes (comparar bytes transferidos antes/depois). Capturas com caminhos absolutos no relatório.

## 6. Fechar
Commits na `feature/agenda-maisblog` (plugin novo; agenda 0.3.22; backups; plano) com `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>`; push. Bloco curto no `docs/CHECKPOINT.md`.

## Fora deste plano (próximo)
Página `/anuncie/` (sem números) e banner "Anuncie/Divulgue" no novo estilo — aguardam o desenho.

## Regras
Não tocar em n8n, Coolify, bot, outros plugins nem configurações do Elementor/tema além dos widgets citados. Se um widget não for encontrado, se produção ≠ git ou se testes ficarem vermelhos: PARAR e relatar.
