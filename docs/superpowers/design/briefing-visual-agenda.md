# Briefing visual — Agenda da Comunidade +blog

Fonte: pedidos do Danillo em 28–29/11/2026. Entrada para a direção de UX/UI (escrita pelo Opus 5.5).

## O que ele pediu
- Fácil de visualizar e de usar. Bonito e **atrativo**. **Clean**, mas atrativo.
- **Seguir as cores do +blog** (o +blog tem várias cores; ver "Paleta levantada" abaixo — o dono ainda vai confirmar qual é a oficial).

## DECISÃO DO DONO (29/11/2026): usar a paleta encontrada no site
"Então se já achou, beleza": a paleta de trabalho é a do CSS do site (roxo `#5F1EB2`, rosa `#FF66C4`, lima `#DCDF00`, preto, branco, grafite `#232323`). As artes de Instagram (`#FF3EB5`/`#C8E600`/Poppins) ficam como referência secundária. O dono não escolheu a fonte: a direção de UX/UI propõe uma (com motivo) e ele valida no protótipo. Qualquer ajuste fino de cor sai no protótipo.

## Paleta levantada (29/11/2026) — origem dos dados
Fonte 1 — CSS público do site (Elementor, cores globais): **roxo `#5F1EB2`** (a mais usada nos estilos, 11×), **rosa `#FF66C4`**, **lima/amarelo-esverdeado `#DCDF00`**, preto `#000000`, branco `#FFFFFF`. Também aparecem `#232323` (grafite), `#00CCFF` (ciano), `#FF4444`/`#CC0000` (vermelhos). As cores `#61CE70`, `#6EC1E4`, `#54595F`, `#7A7A7A` são os padrões do Elementor, provavelmente não são da marca. Fonte do site: Roboto (Roboto Slab nos títulos secundários) — padrão do Elementor.
Fonte 2 — código das artes de Instagram (`execution/`): rosa `#FF3EB5`, lima `#C8E600`, fonte Poppins Bold.
As duas fontes divergem levemente (rosa `#FF66C4` vs `#FF3EB5`; lima `#DCDF00` vs `#C8E600`). O Canva do dono não tem um kit chamado "+blog" (kits: Resimport, Potênc.IA Lab, Toin, Catarina De Marchi, Novelo Cultural, n8n, Palco 019, Jasmed e um sem nome) e a ferramenta não devolve os códigos de cor. Decidir com o dono: qual é a paleta oficial (site ou artes), se o roxo faz parte da identidade, e qual fonte usar na agenda.
- Mais pensado que o The Events Calendar.
- O visual será validado por ele (protótipo → refinamento no Claude Design ou ajustes aqui → implementação).

## Referências (em `referencias/`)
1. `ref1-buenosairesmusic-semana-e-lista.png` — faixa da semana com dias grandes, lista do dia com horário à esquerda, destaque no topo, espaço de anúncio.
2. `ref2-agenda-cultural-cartoes-por-categoria.png` — cartões com quadrado grande do dia, cor por categoria, legenda, "Gratuito".
3. `ref3-earthwe-destaque-e-grade.png` — destaque gigante com bloco de data + grade de cartões com data sobre a foto.
4. `ref4-programa-mensal-pastel.png` — programação do mês em colunas.
Não copiar o visual (a ref 1 é laranja escura); extrair os padrões e aplicar na paleta do +blog.

## Padrões a avaliar
- Faixa de dias da semana (toque para escolher o dia; rola na horizontal no celular).
- Botões de cidade no topo (Todas · Americana · SBO · Nova Odessa · Sumaré).
- Duas visões com alternador: lista por horário e grade de cartões.
- Data grande (dia/mês) sobre a foto; selo "Gratuito"; cor por categoria (com contraste acessível).
- Destaque regional/cidade no topo = hero; "Patrocinado" = selo discreto nos cartões.
- Página do evento com hero e bloco de data.
- Ideia futura (fora de escopo): imagem "Programação do mês" para Instagram.

## Restrições técnicas
- Variáveis CSS centralizadas (tokens) para trocar o visual sem mexer nas telas.
- Mobile primeiro (público vem de Instagram/WhatsApp); acessibilidade (contraste, foco, tamanho de toque).
- Marcação atual do plugin usa classes BEM (`agenda__card`, `agenda__filtros`…) e `templates/` + `includes/Vista/`.
