# Registro de execução: Agenda 042, migração dos 28 locais do TEC (10/12/2026)

Plano: `2026-12-10-agenda-042-migrar-locais-tec.md`. Sem mudança de código do plugin (continua 0.3.11). Backup: o dump de hoje `/home/u670065603/backups-limpeza/20261210-160807-041-db.sql.gz` (nenhum backup novo, como combinado).

## T1. Modelo do `agenda_local`
- `supports` só `title` (sem editor, sem capa): conteúdo e `_thumbnail_id` dos venues não têm onde entrar (os 28 estavam vazios de qualquer jeito).
- Metas: `_agenda_rua`, `_agenda_numero`, `_agenda_complemento`, `_agenda_bairro`, `_agenda_cep` (só dígitos, como o metabox grava) e a taxonomia `agenda_cidade` (slugs `americana`, `santa-barbara-doeste`, `nova-odessa`).
- Não há campo de telefone, site nem coordenadas. O plugin não tem função própria de criação; reproduzi o fluxo do `Envio::criar_local`: inserir como rascunho, gravar metas e termo, e só então publicar (a guarda `guardar_transicao` exige uma cidade antes de publicar).

## T2. Migração (28 locais, todos `publish`)
Ensaio primeiro (28 "criaria", 0 pulados, 0 erros), tabela conferida, depois execução real (28 criados, 0 erros). Script idempotente: pula se já existe `agenda_local` com `_agenda_origem_tec = {ID TEC}` ou com o mesmo slug. Todos os slugs do TEC foram mantidos. Cada novo local guarda `_agenda_origem_tec`. Os `tribe_venue` não foram tocados.

Ajuste manual no parser: só o TEC 753 (Praça José Rampazzo). O endereço veio no campo cidade (`R. das Figueiras - Jardim Sao Paulo`) e o campo endereço tinha só o nome da praça; cidade forçada para Americana (CEP 13468-160) e rua/bairro lidos do campo cidade. O resto passou pelo parser sem ajuste (`rua, número - bairro`, `rua, nº número, bairro`, `rua, bairro` sem número, "nº 1.293", variações de "Santa Bárbara d’Oeste").

### Tabela de migração (TEC => agenda)
| TEC | agenda | slug | cidade | rua | nº | bairro | CEP |
|---|---|---|---|---|---|---|---|
| 461 | 6620 | vibes-coffee-shop | Americana | R. Dom Barreto | 811 | - | 13465700 |
| 737 | 6621 | espaco-gnu | Americana | Rua Padre Avelino Canaza | 258 | - | 13466340 |
| 742 | 6622 | bike-hotel | Americana | Av. Giaconda Cibin | 1475 | - | 13468590 |
| 748 | 6623 | hasta-la-vegan-burguer | Americana | Av. Campos Sales | 307 | Jardim Girassol | 13465590 |
| 753 | 6624 | praca-jose-rampazzo | Americana | R. das Figueiras | - | Jardim Sao Paulo | 13468160 |
| 760 | 6625 | teatro-municipal-lulu-benencase | Americana | R. Gonçalves Dias | 696 | Jardim Girassol | 13465670 |
| 765 | 6626 | centro-de-memorias-historiador-antonio-carlos-angolini | Santa Bárbara d'Oeste | R. João Lino | 362 | Vila Olinda | 13450033 |
| 770 | 6627 | royal-garden | Americana | R. do Soldador | 80 | - | 13478723 |
| 813 | 6628 | biblioteca-municipal-de-americana | Americana | Praça Comendador Müller | 172 | - | 13465289 |
| 988 | 6629 | centro-de-cultura-e-lazer-ccl | Americana | Avenida Brasil | 1.293 | - | 13465770 |
| 1014 | 6630 | teatro-paulo-autran | Americana | R. Belém | 233 | Jd. Nossa Senhora de Fátima | 13478620 |
| 1028 | 6631 | estacao-cultural-da-fundacao-romi | Santa Bárbara d'Oeste | Av. Tiradentes | 02 | - | - |
| 1063 | 6632 | hup | Americana | Av. Ângelo Pascote | 99 | - | 13478800 |
| 1087 | 6633 | kalango | Americana | Av. de Cillo | 895 | - | 13466550 |
| 1092 | 6634 | dolores-house | Americana | R. Igaratá | 731 | Jardim Ipiranga | 13468450 |
| 1100 | 6635 | tivoli-shopping | Santa Bárbara d'Oeste | R. do Ósmio | 699 | Vila Mollon IV | 13456625 |
| 1109 | 6636 | bar-do-90 | Americana | Av. Campos Sales | 1680 | - | 13465590 |
| 1128 | 6637 | sancta-cervejaria | Santa Bárbara d'Oeste | R. da Agricultura | 4290 | Jardim Souza Queiroz | 13454005 |
| 1138 | 6638 | casa-de-show-apple-clube | Santa Bárbara d'Oeste | Rua da Agricultura | 1500 | Jardim Pérola | 13454000 |
| 1158 | 6639 | multiplex-sbo | Santa Bárbara d'Oeste | R. do Ósmio | 975 | - | - |
| 1207 | 6640 | velha-guarda-rock-bar | Americana | Rua Vécio José Alves | 88 | - | - |
| 1224 | 6641 | estudio-mutante | Americana | Rua 30 de Julho | 270 | - | 13465500 |
| 1228 | 6642 | fidam | Americana | Av. Nossa Sra. de Fátima | 200 | Vila Israel | 13478540 |
| 1242 | 6643 | john-gow-pub | Americana | R. Hermam Müler Carioba | 275 | Jardim Girassol | 13465630 |
| 1360 | 6644 | luna-music-bar | Americana | R. Vital Brasil | 416 | Jardim Girassol | 13465600 |
| 1421 | 6645 | moon-club | Americana | R. Carlos Gomes | 301 | Jardim Santana | 13478700 |
| 1459 | 6646 | parque-dos-jacarandas | Santa Bárbara d'Oeste | Rua do Estanho | - | Mollon IV | - |
| 1491 | 6647 | bar-do-pico | Americana | Fortunato Faraone | 48 | - | - |

## Verificação (curl, depois de `litespeed_purge_all`)
- `/agenda/local/moon-club/`, `/agenda/local/teatro-paulo-autran/`, `/agenda/local/praca-jose-rampazzo/`: 200, `<title>` com o nome do local, JSON-LD `Place` com `streetAddress`, `postalCode`, `addressLocality` corretos (ex.: Moon Club: "R. Carlos Gomes, 301", 13478700, Americana).
- `agenda_local-sitemap.xml`: 200, 29 `<loc>` (28 migrados + a Rodoviária Nova Odessa). Aparece no índice `sitemap.xml`.

## T3. Redirection (grupo 1, ids 5, 6 e 7, nesta ordem)
| id | regex | destino | código |
|---|---|---|---|
| 5 | `^/local/?$` | `/agenda/` | 301 |
| 6 | `^/local/([^/]+)/?$` | `/agenda/local/$1/` | 301 |
| 7 | `^/local/.*$` | `/agenda/` | 301 |
Como todos os slugs foram mantidos, uma regra só cobre os 28. Não pega `/agenda/local/...` (começa em `^/local/`).

curl:
- `/local/moon-club/`, `/local/teatro-paulo-autran` (sem barra), `/local/bar-do-pico/`, `/local/kalango/`, `/local/centro-de-memorias-historiador-antonio-carlos-angolini/` => 301 para `https://maisblog.com.br/agenda/local/{slug}/` (seguindo, 200).
- `/local/` e `/local` => 301 `https://maisblog.com.br/agenda/`; `/local/page/2/` => 301 `/agenda/`.
- `/local/inexistente/` => 301 `/agenda/local/inexistente/` => 404 (esperado).
- Sem regressão: `/agenda/local/moon-club/` 200, `/agenda/` 200, `/eventos/` 301 `/agenda/`.

## Desfazer
1. Apagar as regras 5, 6 e 7 do Redirection.
2. Apagar os `agenda_local` com `_agenda_origem_tec` (IDs 6620 a 6647; o 6613 Rodoviária NÃO tem essa meta e fica) com `wp_delete_post($id, true)` e `litespeed_purge_all`.
Os `tribe_venue` seguem intactos no banco.

## Pendências
- Dados que ficam só no `tribe_venue` (o `agenda_local` não tem campo): telefone (Espaço Gnu, Bike Hotel, Hasta la Vegan, Royal Garden, Biblioteca, Estação Cultural, HUP, Velha Guarda), site/Instagram de vários. Atenção: os venues 753, 760 e 765 têm o mesmo Instagram `jucajazz` (parece cópia errada).
- Sem CEP: Estação Cultural (1028), Multiplex SBO (1158), Velha Guarda (1207), Parque dos Jacarandás (1459), Bar do Pico (1491).
- Texto a revisar à mão: "Hasta la Vegan, burguer" (nome); "R. Hermam Müler Carioba" (John Gow Pub, provável "Herman Müller"); "Fortunato Faraone, 48" (Bar do Pico, sem "Rua"); "Jardim Sao Paulo" sem acento; "Av. Tiradentes, 02"; Parque dos Jacarandás sem número (é um parque); Praça José Rampazzo sem número.
- Locais possivelmente fechados: nenhum sinal óbvio no banco (todos `publish`, sem marcação). Só observação: 27 dos 28 não têm nenhum evento TEC ligado (só o Moon Club tem 1), então o banco não ajuda a saber quais ainda funcionam. Não verifiquei na web, como pedido.
- Reenviar `sitemap.xml` no Search Console (já pendente da 041).
