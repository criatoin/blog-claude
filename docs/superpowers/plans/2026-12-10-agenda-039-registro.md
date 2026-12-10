# Registro de execução: Agenda 0.3.9 (SEO, GEO e AEO), 10/12/2026

Plano: `2026-12-10-agenda-039-seo-geo-aeo.md`. Base: `9b23e9e`. Executado em 10/12/2026.

## T0. Achados em produção (somente leitura, por `execute-php`)

### AIOSEO 5.0.5.1 (free)
- **Filtros confirmados** no código: `aioseo_title` e `aioseo_description` (em `app/Common/Meta/Helpers.php`, método `prepare()`, linha 96: `apply_filters( $this->supportedFilters[ $this->name ], $value )`), `aioseo_facebook_tags` (`Social/Output.php:103`), `aioseo_twitter_tags` (`Social/Output.php:147`), `aioseo_robots_meta` (`Meta/Robots.php:193`), `aioseo_canonical_url`, `aioseo_disable` e `aioseo_disable_title_rewrites`. Não existem `aioseo_disable_*` específicos para description ou OG.
- **Assinatura:** `aioseo_title( string $valor )` e `aioseo_description( string $valor )` recebem só o texto já com as etiquetas resolvidas (ex.: "Pocket Show • +blog"). Não recebem o post: o plugin usa `is_singular()` e `get_queried_object_id()`.
- **O filtro roda em todos os caminhos:** título (`Title::getPostTitle`), description (`Description::getPostDescription`, linha 199) e também `og:title`/`og:description`/`twitter:*`, porque `Social\Facebook::getTitle/getDescription` chamam `getPostTitle/getPostDescription`. Por isso os filtros `aioseo_facebook_tags`/`aioseo_twitter_tags` **não foram necessários** para o texto: basta `aioseo_title` e `aioseo_description` (a conferência em produção está na T8).
- **Valor manual do editor:** vem de `aioseo()->meta->metaData->getMetaData( $post )` (campos `title`, `description`, `og_title`, `og_description`). O plugin só troca o valor quando esses campos estão vazios ou têm só etiquetas (`#post_title #separator_sa #site_title`).
- **Páginas virtuais (`agenda_pagina`):** o AIOSEO roda (imprime o bloco `<!-- All in One SEO -->` com o `canonical`), mas não imprime description, OG nem robots. `Robots::meta()` só trata post, termo, arquivo, busca, 404, etc.; numa rota sem post ele devolve nada.
- **Descoberta importante (robots):** o AIOSEO executa `remove_all_filters( 'wp_robots' )` no `wp_head` com prioridade -1 (`Robots::disableWpRobotsCore`). Consequência: **o `noindex` que o plugin coloca por `wp_robots` em `/agenda/entrar|enviar|meus-eventos/` não saía em produção** (curl em `/agenda/entrar/` não tinha nenhuma tag `robots`). O plano dizia "ok, não mexer", mas com o AIOSEO ativo isso nunca funcionou. Solução na 0.3.9: com o AIOSEO ativo o plugin imprime a tag `robots` diretamente (`SeoPaginas::imprimir_robots`, prioridade 2); sem o AIOSEO continua valendo o `wp_robots`. Não mexe em nenhuma opção do AIOSEO.
- Logo da organização: `aioseo()->options->searchAppearance->global->schema->organizationLogo` = `https://maisblog.com.br/wp-content/uploads/2023/03/Logo-blog-fundo-rosa.png` (usado como último recurso da imagem de compartilhamento).

### SASWP (Schema & Structured Data for WP)
- **Causa do `ContactPage`/`AboutPage` em `/agenda/`:** `saswp_contact_page_output()` e `saswp_about_page_output()` (`output/output.php:4516` e `:4564`) comparam `in_array( $sd_data['sd_contact_page'], [ get_the_ID() ] )`. Em produção `sd_contact_page` e `sd_about_page` estão **vazios** (`""`), e nas páginas virtuais `get_the_ID()` é `false`; em PHP 8, `"" == false` é verdadeiro, então os dois schemas são impressos com `url`, `headline` e `@id` vazios.
- **Filtros limpos existem:** `saswp_modify_about_page_ids` e `saswp_modify_contact_page_ids` (a lista de IDs usada na comparação). O plugin devolve `[]` nas páginas virtuais da agenda (`SeoPaginas::sem_pagina_virtual`), sem alterar a configuração do SASWP. Eventos e locais (posts reais) não mudam, e o `BreadcrumbList` deles continua.
- Existe também `saswp_disable_schema_markup`, que desligaria todo o SASWP numa página: **não usado** (seria mais do que o necessário).

### Outras observações
- Slugs reais das cidades (`Tipos::CIDADES`): `americana`, `santa-barbara-doeste`, `nova-odessa`.
- Plugin ativo em produção antes do deploy: 0.3.8.
- Existe um plugin `toin-seo-agent` instalado no site; não foi tocado nem analisado.

## O que foi feito (por tarefa)

| Tarefa | Resultado |
|---|---|
| T1 | `Seo::titulo_evento()` ("{Nome} em {Cidade} — dd/mm", só o nome se passar de 60 caracteres). `Seo::descricao()` agora traz "às 18h" e "Grátis" e começa com "Evento cancelado." / "Evento encerrado.". Com AIOSEO: filtros `aioseo_title` e `aioseo_description` só em evento visível, sem sobrescrever valor manual do editor (SEO ou OG). Sem AIOSEO: description, `og:*`, `twitter:*` e `pre_get_document_title` pelo plugin. |
| T2 | `EventoVista::resumo()`: `<p class="agenda-evento__resumo">` logo abaixo do título (gratuito, pago com preço e link, recorrente com "Próxima data"/"Outras datas" até 3, sem local usa a cidade; artigo certo "no domingo"/"na quarta-feira"). Sem dados pessoais. |
| T3 | `Seo::descricao_local()` e `Seo::json_ld_local()` (Place com endereço e url); `lugar()` refatorado em `place()`. Entregue pelo `aioseo_description`; local mesclado ou sem publicação não gera nada. |
| T4 | Nova classe `SeoPaginas`: title, description (com "N eventos nos próximos 30 dias" na cidade), OG/Twitter (`og:type=website`, `twitter:card=summary_large_image`), cadeia de imagem (configuração, destaque, próximo evento, logo AIOSEO), `ItemList` (máx. 20, só sem filtro e na página 1), `noindex, follow` com filtro na URL e filtros do SASWP. Nova opção "Imagem de compartilhamento da agenda" em Agenda › Configurações. |
| T5 | OG/Twitter e canonical em `/agenda/como-divulgar/`; seção visível "Perguntas frequentes" (5 perguntas) e `FAQPage` gerado das mesmas strings (`DivulgarVista::perguntas()`). |
| T6 | Texto do evento pago trocado em `Emails.php`, `EnvioVista.php` (3 avisos), `RevisarVista.php` e `DivulgarVista.php` (passo "Pagamento"). |
| T7 | Versão 0.3.9, 982 testes verdes (40 novos em `tests/TestSeoAgenda.php`; `TestPublico` ajustado ao novo título da lista). |

## T8. Conferência em produção (curl -A "Mozilla/5.0", 10/12/2026, após o deploy da 0.3.9 e `litespeed_purge_all`)

| URL | O que saiu no `<head>` |
|---|---|
| `/agenda/evento/pocket-show-matuto-s-a/` | title `Pocket Show Matuto S.A. em Nova Odessa — 10/12 • +blog`; **1** `meta description` ("quinta, 10 de dezembro às 18h · Grátis · Rodoviária Nova Odessa · Nova Odessa — Chiado Records…"); **1** `og:title` (igual ao title) e `twitter:title`/`description` iguais; `og:type=article`; imagem da capa; JSON-LD `Event` válido (campos: name, eventStatus, eventAttendanceMode, url, description, startDate, endDate, location{Place+PostalAddress}, image, offers{price 0, BRL}) e `BreadcrumbList` do SASWP. Resumo visível: "Pocket Show Matuto S.A. acontece na quinta-feira, 10 de dezembro de 2026, às 18h, em Rodoviária Nova Odessa (Rua Rio Branco, 651, Centro, Nova Odessa – SP). Entrada gratuita." |
| `/agenda/local/rodoviaria-nova-odessa/` | title `Rodoviária Nova Odessa • +blog`; description `Rodoviária Nova Odessa, Rua Rio Branco, 651 em Nova Odessa. 1 evento próximo na agenda do +blog.` (também em `og:`/`twitter:`); JSON-LD `Place` (name, address, url) válido e `BreadcrumbList`. 1 description, 1 `og:title`. |
| `/agenda/` | title `Agenda cultural de Americana, Santa Bárbara d'Oeste e Nova Odessa — +blog`; 1 description; canonical (AIOSEO); OG completo (locale, site_name, type=website, title, description, url, image da capa do evento) e Twitter (summary_large_image); `ItemList` com 1 item; **sem** `ContactPage`/`AboutPage`. |
| `/agenda/americana/` | title `Agenda de Americana: shows, teatro e eventos — +blog`; description de cidade; OG completo com imagem = logo do +blog (sem evento na cidade); sem `ItemList` (cidade sem eventos); sem `ContactPage`/`AboutPage`. |
| `/agenda/nova-odessa/` | title `Agenda de Nova Odessa: shows, teatro e eventos — +blog`; description `1 evento nos próximos 30 dias em Nova Odessa. …`; OG completo com a capa do evento; `ItemList` válido (1 URL). |
| `/agenda/santa-barbara-doeste/` | idem Americana (sem eventos: logo e sem `ItemList`). |
| `/agenda/?periodo=hoje` | `<meta name="robots" content="noindex, follow">` e canonical `https://maisblog.com.br/agenda/`; sem `ItemList`. |
| `/agenda/como-divulgar/` | OG/Twitter completos, canonical, 1 description; `FAQPage` com 5 perguntas **idênticas** ao texto visível (conferido por comparação automática); passo "Pagamento" com o texto novo ("…o evento entra na agenda depois da confirmação do pagamento"). |
| `/agenda/entrar/` | `<meta name="robots" content="noindex, nofollow">` (**agora sai**, antes não saía: ver T0). |
| `sitemap.xml` | AIOSEO continua listando `agenda_evento-sitemap.xml` e `agenda_local-sitemap.xml`. As páginas virtuais (`/agenda/`, cidades, como-divulgar) **não** estão no sitemap (ver pergunta abaixo). |

Contagens por página no `<head>` (description / og:title / canonical / robots): evento 1/1/1/1, local 1/1/1/1, `/agenda/` 1/1/1/0, cidades 1/1/1/0, filtro 1/1/1/1, divulgar 1/1/1/0, entrar 0/0/1/1. Nenhuma duplicada.

### Capturas (Playwright, `channel: 'chrome'`)
Em `C:\Users\Lenovo\AppData\Local\Temp\claude\s\968822262546\scratchpad\t8\` (não vão para o git):
- `evento-mobile-390x844-primeira-tela.png` e `evento-mobile-390x844-pagina-inteira.png`
- `evento-desktop-1280x800-primeira-tela.png` e `evento-desktop-1280x800-pagina-inteira.png`

Medidas no celular (390×844): bloco de data em 169–233 px, título em 265, **resumo em 313–437 px**, capa em 453–661 e botões em 677–825: tudo na primeira tela.

### Validação do JSON-LD
Todo bloco `application/ld+json` do `<head>` passou em `JSON.parse`. O Danillo pode conferir também no Rich Results Test do Google: https://search.google.com/test/rich-results (colar a URL do evento e a de `/agenda/como-divulgar/`).

## Pendências e perguntas para o Danillo
1. **Sitemap das páginas virtuais:** `/agenda/`, `/agenda/americana/` etc. não estão no sitemap do AIOSEO (ele só lista posts). Incluí-las exige configurar o AIOSEO (páginas adicionais do sitemap) ou um filtro dele; não foi feito. Quer que eu proponha o filtro no plugin?
2. **Evento "Pocket Show" já passou hoje (10/12 às 18h):** a partir de amanhã o title e a description dele passam a dizer "Evento encerrado." Não é erro.
3. **`og:type=article` nos eventos e locais** (padrão do AIOSEO): mantido. Trocar para `website` é possível pelo filtro `aioseo_facebook_tags`, mas ele também carrega `article:*`; deixei como está.
4. **Cidades sem evento** (Americana e Santa Bárbara hoje) usam o logo do +blog como imagem de compartilhamento. Se o Danillo escolher uma imagem em Agenda › Configurações › "Imagem de compartilhamento da agenda" (1200×630), ela vale para a lista e para "Como divulgar".
5. **Robots das páginas da comunidade:** corrigido nesta versão sem mexer no AIOSEO (ver T0). Vale avisar quem cuida do SEO que o AIOSEO apaga todos os filtros `wp_robots`.
6. **SASWP:** nenhuma opção dele foi alterada. Os schemas `ContactPage`/`AboutPage` só aparecem porque as páginas "Contato" e "Sobre" não estão configuradas nele (`""`); se um dia configurarem, o filtro do plugin continua protegendo as páginas da agenda.
