# Direção visual — Agenda da Comunidade +blog (Plano 3, Task 1)

**Aprovado pelo dono em 09/12/2026** ("muito bom… pode mandar bala").
Respostas: (1)–(4) aprovadas como propostas: Poppins local; tabela de cores das categorias; até 3 destaques com rodízio diário estável; semana começa na segunda. (5) R4 e (6) R5: o dono não viu essas duas no protótipo (são fluxo, não visual) e liberou seguir; **Ruling: adotadas as propostas, "sim" nas duas** — se errado, custa mudar um redirecionamento e uma linha de texto.
Ajuste pedido: remover do protótipo o botão "Ver estado vazio" (era só demonstração; o estado vazio aparece ao tocar num dia sem eventos). Feito.

Cidades: Americana, Santa Bárbara d'Oeste e Nova Odessa (Sumaré fora por ora, pedido do dono em 09/12/2026; volta acrescentando uma linha em `Tipos::CIDADES`).

Protótipo clicável: `prototipo/index.html` (autocontido, dados fictícios, sem rede).

## Princípio
Clean e atrativo, mobile primeiro (o público chega do Instagram/WhatsApp). Muito branco, **a foto e a data grande são o enfeite**; a cor entra só onde informa (categoria, selo, botão ativo). Uma cor de marca por tela (roxo), rosa e lima como acentos.

## Tokens CSS (`.agenda { … }`) — Tasks 2–5 usam só estes nomes
| Token | Valor | Uso |
|---|---|---|
| `--agenda-roxo` | `#5F1EB2` | cor primária: botão ativo, links, foco |
| `--agenda-rosa` | `#FF66C4` | acento (selo "Hoje", detalhes) |
| `--agenda-lima` | `#DCDF00` | selo "Gratuito" (texto grafite) |
| `--agenda-grafite` | `#232323` | texto de títulos, bloco de data |
| `--agenda-texto` | `#2B2B2B` | texto corrido |
| `--agenda-mudo` | `#6B6B6B` | texto secundário (5,33:1 sobre branco) |
| `--agenda-fundo` | `#FFFFFF` | fundo |
| `--agenda-fundo-suave` | `#F6F2FB` | faixas, grade, cartão vazio |
| `--agenda-linha` | `#E4DDEE` | bordas |
| `--agenda-perigo` | `#B3261E` | cancelado |
| `--agenda-raio` | `14px` | cartões; `--agenda-raio-p` `8px` (selos, botões pequenos); pílulas `999px` |
| `--agenda-sombra` | `0 2px 10px rgba(35,35,35,.08)` | cartões (hover: `0 6px 18px rgba(95,30,178,.16)`) |
| `--agenda-esp-1…5` | `4 / 8 / 16 / 24 / 40px` | escala de espaçamento |
| `--agenda-toque` | `44px` | altura mínima de qualquer alvo de toque |
| `--agenda-fonte` | `"Poppins", system-ui, -apple-system, "Segoe UI", Roboto, Arial, sans-serif` | todo o texto |

## Tipografia (decisão 1)
**Proposta: Poppins**, pesos 400 / 600 / 700, **arquivos locais** em `assets/fonts/` (woff2), `font-display: swap`, com pilha do sistema como fallback. Nada de Google Fonts por CDN (LGPD: o CDN recebe o IP do visitante).
**Motivo:** o +blog já usa Poppins Bold nas artes do Instagram (`assets/fonts/Poppins-Bold.ttf` existe no repositório), então agenda e redes parecem a mesma marca; é redonda e legível em tela pequena; números grandes (a data) ficam bonitos. Custo: ~3 arquivos woff2 (~25 KB cada) a converter/baixar na Task 2.
**Alternativa:** só a pilha do sistema (zero download, mais rápida, visual neutro). O site hoje usa Roboto (padrão do Elementor).
Escala: base 16 px/1,5; título da página 28/32; título do cartão 18/24 (700); data grande 32 (700); legenda 13 (400, nunca menor).

## Cores por categoria (decisão 2) — texto sobre o fundo, razão de contraste calculada (WCAG, mínimo 4,5:1)
| Categoria | Fundo | Texto | Razão |
|---|---|---|---|
| Show | `#5F1EB2` | `#FFFFFF` | 9,07:1 |
| Teatro | `#B3125F` | `#FFFFFF` | 6,63:1 |
| Festa | `#FF66C4` | `#1A1A1A` | 6,59:1 |
| Infantil | `#DCDF00` | `#1A1A1A` | 12,10:1 |
| Gastronomia | `#C2410C` | `#FFFFFF` | 5,18:1 |
| Esporte | `#0B6E4F` | `#FFFFFF` | 6,25:1 |
| Cultura | `#1D4ED8` | `#FFFFFF` | 6,70:1 |
| Curso/Oficina | `#0E7490` | `#FFFFFF` | 5,36:1 |
| Feira | `#7A5B00` | `#FFFFFF` | 6,32:1 |
Tokens: `--agenda-cat-<slug>-bg` e `--agenda-cat-<slug>-fg` (slug = `show`, `teatro`, `festa`, `infantil`, `gastronomia`, `esporte`, `cultura`, `curso-oficina`, `feira`). A cor nunca é a única pista: o nome da categoria sempre aparece escrito no selo.
Outros pares medidos: grafite/branco 15,72:1; roxo/branco 9,07:1; roxo sobre lima 6,31:1; mudo/branco 5,33:1. (Rosa `#FF3EB5` das artes com texto branco só dá 3,18:1 → o rosa não carrega texto branco.)

## Componentes (nomes BEM)
`agenda__cidades` (pílulas de cidade) · `agenda__visoes` (alternador Lista · Mês · Semana) · `agenda__semana` / `agenda__semana-dia` (faixa de 7 dias, rola na horizontal no celular, `scroll-snap`) · `agenda__destaques` / `agenda__destaque` (hero) · `agenda__cards` / `agenda__card` (foto + `agenda__card-data` grande sobre a foto + `agenda__card-corpo`) · `agenda__selo` + `--gratuito`, `--patrocinado`, `--cancelado`, `--encerrado`, `--categoria` · `agenda__grade` (mês) / `agenda__grade-dia` / `agenda__grade-evento` / `agenda__grade-mais` · `agenda__semana-colunas` (visão semana: 7 colunas no desktop, empilhada no celular) · `agenda__bloco-data` (página do evento) · `agenda__acoes` (calendário, compartilhar) · `agenda__vazio`.

## Estados
- **Foco:** anel de 3 px roxo + 2 px de respiro, sempre visível (teclado).
- **Hover:** cartão sobe 2 px e ganha a sombra roxa; só em dispositivos com hover.
- **Vazio:** cartão suave com ilustração simples, texto "Nada por aqui nesse dia" e botão "Ver a semana toda".
- **Cancelado:** foto em tons de cinza, selo vermelho "Cancelado" (texto + cor), título riscado não (legibilidade) — só selo e cinza.
- **Encerrado:** foto esmaecida, selo cinza "Encerrado", sem destaque na lista.
- **Gratuito:** selo lima com texto grafite. **Patrocinado:** selo discreto de contorno "Patrocinado" (sempre visível, transparência).

## Decisões propostas (para o dono responder)
1. **Fonte:** Poppins local (proposta) ou só fonte do sistema.
2. **Cores das categorias:** a tabela acima (derivada do roxo/rosa/lima do site) ou ajustes.
3. **Destaques no topo:** até **3**, com rodízio diário estável (a ordem muda a cada dia, igual para todos os visitantes, cache-friendly).
4. **Início da semana:** proposta **segunda-feira** (padrão brasileiro de agenda de trabalho; domingo é opção).
5. **R4:** após o primeiro acesso do organizador, ir direto para "Enviar evento" (em vez de "Meus eventos (em breve)"). Proposta: **sim**.
6. **R5:** mostrar o motivo da rejeição na tela de edição do evento rejeitado. Proposta: **sim**.
