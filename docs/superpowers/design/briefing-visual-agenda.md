# Briefing visual — Agenda da Comunidade +blog

Fonte: pedidos do Danillo em 28–29/11/2026. Entrada para a direção de UX/UI (escrita pelo Opus 5.5).

## O que ele pediu
- Fácil de visualizar e de usar. Bonito e **atrativo**. **Clean**, mas atrativo.
- **Seguir as cores do +blog**: rosa `#FF3EB5` e lima `#C8E600` (já em variáveis CSS no plugin: `--agenda-rosa`, `--agenda-lima`), fonte do +blog nas artes: Poppins Bold. Conferir no site o que já existe antes de inventar.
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
