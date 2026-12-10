# Agenda 0.3.9: SEO, GEO e AEO de todas as páginas da agenda + texto do evento pago (10/12/2026)

Plano: Opus. Execução: Sonnet. Plugin: `wordpress/agenda-maisblog/`. Base: `9b23e9e` (branch `feature/agenda-maisblog`, já no GitHub).

## Decisões do Danillo (10/12)
- **AIOSEO é parceiro.** Onde ele já imprime título, description e OG (páginas `agenda_evento` e `agenda_local`), o plugin **entrega os valores dele pelos filtros do AIOSEO**, sem imprimir tags duplicadas. Onde ele não imprime nada (páginas virtuais `/agenda/`, `/agenda/{cidade}/`, `/agenda/como-divulgar/`), o plugin imprime as tags. Se o AIOSEO atrapalhar, **pare e registre**, não brigue com ele.
- **Não mudar opções do AIOSEO nem do SASWP pelo painel/banco.** Tudo por filtro no código do nosso plugin. (O sitemap do AIOSEO já inclui `agenda_evento` e `agenda_local`: está com "todos os tipos". Não mexer.)
- **Sem IA.** Tudo determinístico a partir dos campos do evento.
- **Evento pago (opção a):** o Danillo só aprova depois de receber. Aprovar continua publicando na hora. Só muda o texto.
- Escopo: só a agenda. Sumaré continua fora de todos os textos.

## Diagnóstico em produção (10/12, por curl)
| Página | Hoje | Problema |
|---|---|---|
| `/agenda/evento/pocket-show-matuto-s-a/` | AIOSEO imprime title "Nome • +blog", description = começo do texto, OG/Twitter com capa. Nosso JSON-LD `Event` sai. SASWP imprime `BreadcrumbList`. | Title e description sem data, cidade e local. Nossa `Seo::descricao()` fica desligada porque o AIOSEO está ativo. |
| `/agenda/local/{slug}/` | AIOSEO imprime title/OG; sem description útil. | Sem description, sem JSON-LD de `Place`. |
| `/agenda/` | Title "Agenda — +blog" e canonical. **Nenhuma description, nenhum OG.** SASWP imprime `ContactPage` + `AboutPage` (errado). | Tudo. |
| `/agenda/{cidade}/` (americana, santa-barbara-doeste, nova-odessa…) | Title "Agenda de Americana — +blog", canonical. Sem description nem OG. SASWP imprime schema (conferir qual). | Tudo. |
| `/agenda/como-divulgar/` | Title, canonical e description do plugin. Sem OG. SASWP imprime schema (conferir). | OG; FAQ. |
| `/agenda/entrar|enviar|meus-eventos/` | `noindex` pelo plugin. | Ok, não mexer. |
| `/agenda/?periodo=…` (filtros) | canonical aponta para `/agenda/`. | Ok. |

## Tarefas

### T0. Confirmar as APIs dos outros plugins em produção (só leitura)
Por `novamira --site maisblog.com.br run novamira/execute-php`, com `grep`/`file_get_contents` nos fontes:
- AIOSEO 5.0.5.1 (free): confirmar o nome e a assinatura dos filtros `aioseo_title`, `aioseo_description`, `aioseo_facebook_tags`, `aioseo_twitter_tags` (e se `aioseo_disable_*` existe). Confirmar se o AIOSEO roda nas páginas virtuais (`agenda_pagina`): hoje não imprime nada nelas.
- SASWP: achar por que `/agenda/` vira `ContactPage`/`AboutPage` (provavelmente a página virtual cai no ID de uma página configurada como Contato/Sobre, ou o `queried_object` fica vazio) e qual filtro permite tirar o schema dele **só nas páginas da agenda** (ex.: `saswp_modify_schema_output` ou equivalente). Se não houver filtro limpo, apenas registre e não remova.
- Registrar os achados no topo do registro de execução (`docs/superpowers/plans/2026-12-10-agenda-039-registro.md`).

### T1. Evento: título, description e OG feitos do evento
Em `includes/Seo.php` (crie métodos novos; mantenha `descricao()` e o JSON-LD):
- **Título SEO:** `"{Nome} em {Cidade} — {dia curto}"`, ex.: `Pocket Show Matuto S.A. em Nova Odessa — 10/12`. Sem cidade, sem o trecho. Até ~60 caracteres antes do sufixo do site; se passar, mantenha só o nome. O sufixo `• +blog` fica com o AIOSEO.
- **Description:** a `Seo::descricao()` já existe (dia por extenso · local · cidade — começo do texto, ≤155). Inclua "Grátis" quando `_agenda_gratuito = 1` e o horário de início ("às 18h") logo depois do dia.
- **Com AIOSEO ativo:** entregar título e description pelos filtros `aioseo_title` / `aioseo_description` **só quando `is_singular('agenda_evento')`**, e ajustar `og:title`/`og:description`/`twitter:*` pelos filtros sociais (og:type pode ficar `article`; se o filtro permitir, use `website`). Respeitar um título/description preenchido manualmente no AIOSEO pelo editor (se o post tiver valor próprio no AIOSEO, não sobrescreva).
- **Sem AIOSEO:** o comportamento atual (`meta_descricao`) continua, mais `og:*` básicos e `pre_get_document_title`.
- Evento encerrado ou cancelado: description diz "Evento encerrado" / "Evento cancelado" no começo. Não mude robots.

### T2. Evento: bloco "Resumo" em texto (AEO/GEO)
No topo do conteúdo da página do evento (template `templates/evento.php` / `Vista/EventoVista.php`), uma frase-resposta gerada dos campos, visível para pessoas e para IAs, ex.:
> **Pocket Show Matuto S.A.** acontece na quarta-feira, 10 de dezembro de 2026, às 18h, na Rodoviária de Nova Odessa (Rua X, 123, Nova Odessa – SP). Entrada gratuita.

- Pago: "Ingresso: R$ 40." (texto do campo preço) e link de ingresso se houver. Recorrente: "Próxima data: …" + "Outras datas: …" (até 3).
- Use `<p class="agenda-evento__resumo">`, estilo discreto (corpo de texto, sem caixa). Não repita informação que já está logo abaixo de forma visualmente pesada: se a página já mostra a mesma ficha, o resumo substitui a linha de subtítulo, não soma mais um bloco. Critério: o primeiro card de informação continua na primeira tela em 390×844.
- Nada de dados pessoais (enviado_por_*, organizador).

### T3. Local: description e JSON-LD `Place`
- Description: `"{Local}, {rua, número} em {Cidade}. {N} eventos próximos na agenda do +blog."` (sem eventos: "Veja os eventos na agenda do +blog.").
- JSON-LD `Place` com `address` (reaproveite `Seo::lugar()` refatorado) e `url`. Entregar via filtros do AIOSEO como no T1. Local mesclado/sem publicação: nada.

### T4. `/agenda/` e `/agenda/{cidade}/`: meta completa e `ItemList`
O plugin imprime (o AIOSEO não imprime nada aqui; confirme na T0 e, se ele passar a imprimir, use os filtros dele):
- **Title:** `/agenda/` → `Agenda cultural de Americana, Santa Bárbara d'Oeste e Nova Odessa`; cidade → `Agenda de {Cidade}: shows, teatro e eventos`. Manter o sufixo atual do tema.
- **Description** (≤155): `/agenda/` → "Shows, teatro, feiras e eventos culturais em Americana, Santa Bárbara d'Oeste e Nova Odessa. Datas, locais e preços atualizados pela equipe do +blog." Cidade → mesma ideia com a cidade e, se houver, "N eventos nos próximos 30 dias".
- **OG/Twitter:** `og:type=website`, `og:url` = canonical, `og:title`, `og:description`, `og:image`: nova configuração "Imagem de compartilhamento da agenda" em `Admin/Configuracoes.php` (ID de anexo, campo de mídia); sem ela, capa do primeiro destaque ativo; sem destaque, capa do próximo evento; sem nada, o logo da organização do AIOSEO (`organizationLogo`) ou nenhum. `twitter:card=summary_large_image`.
- **JSON-LD `ItemList`** com os próximos eventos visíveis da página sem filtro (máx. 20): `ListItem` com `position` e `url` (só URL, o `Event` completo fica na página do evento). Com filtro na URL (`?periodo=`, `?categoria=` etc.), não imprimir `ItemList`.
- Página com filtro: `canonical` já aponta para a base; acrescente `robots noindex,follow` quando houver query de filtro (não nas URLs limpas de cidade). Use `wp_robots`.
- **SASWP:** se a T0 achar filtro limpo, remover o `ContactPage`/`AboutPage` dele nas páginas virtuais da agenda (manter o `BreadcrumbList` nas de evento/local). Se não, registrar para o Danillo decidir.

### T5. `/agenda/como-divulgar/`: OG + FAQ
- OG/Twitter como na T4 (mesma imagem).
- A página já tem perguntas e respostas visíveis? Se sim, gerar `FAQPage` JSON-LD **exatamente com o texto visível** (preço gratuito, pago = 1 ingresso inteira, destaque cidade = 2, região = 3, cobrança por e-mail, prazo da curadoria). Se não houver Q&A visível, não invente schema: crie a seção "Perguntas frequentes" visível curta (4–5 perguntas) com o mesmo texto e então o JSON-LD.
- Atualizar o texto da cobrança conforme a T6.

### T6. Texto do evento pago (decisão "a")
O evento pago só entra na agenda depois que o Danillo aprova, e ele aprova depois do pagamento. Trocar:
- `includes/Emails.php:133` → "Como o evento é pago, vamos te enviar por e-mail os dados para pagamento (o valor de um ingresso inteira). Ele entra na agenda assim que o pagamento for confirmado."
- `includes/Vista/EnvioVista.php:230` → mesma ideia: "Como o evento é pago, enviaremos por e-mail os dados para pagamento (o valor de um ingresso inteira). O evento entra na agenda depois da confirmação do pagamento."
- `includes/Admin/RevisarVista.php:188` (nota para o dono) → "Evento pago: envie os dados para pagamento por e-mail e só aprove depois de recebido."
- `/agenda/como-divulgar/` e qualquer outro texto com "se aprovado, enviamos" (grep por `aprovado` + `pagamento`).
- Ajustar os testes que comparam esses textos.

### T7. Testes, versão e publicação
- Testes unitários novos em `tests/` para: título do evento (com/sem cidade, corte), description com "Grátis" e hora, resumo (gratuito, pago, recorrente, sem local), description do local, `ItemList` (máx. 20, sem filtro só), robots com filtro, OG da lista com a cadeia de imagem, filtros do AIOSEO (simule definindo `AIOSEO_VERSION` via o filtro `agenda_maisblog_aioseo_ativo` e chamando os callbacks diretamente), FAQ igual ao texto visível.
- Versão **0.3.9** no cabeçalho e na constante.
- Suíte completa verde (`npx @wordpress/env run tests-cli --env-cwd=wp-content/plugins/agenda-maisblog vendor/bin/phpunit`).
- Publicar por Novamira como nas versões anteriores (execute-php + base64 + `sha1_file` por arquivo, depois `do_action('litespeed_purge_all')`). Os scripts de deploy da sessão anterior podem ter sumido do scratchpad: recrie pelo padrão do `docs/CHECKPOINT.md`.

### T8. Conferência em produção (obrigatória, com evidência no registro)
Com `curl -sL -A "Mozilla/5.0"` em cada URL, salvar o `<head>` relevante e conferir:
1. Evento Pocket Show: title novo, description com dia/hora/local/cidade, **uma** só `meta description`, **um** só `og:title`, JSON-LD `Event` válido (parse JSON ok).
2. Local Rodoviária: description + `Place`.
3. `/agenda/`, `/agenda/americana/`, `/agenda/nova-odessa/`, `/agenda/santa-barbara-doeste/` (use os slugs reais de `Tipos::CIDADES`): title, description, OG completo, `ItemList`; sem `ContactPage`/`AboutPage` se a T4 removeu.
4. `/agenda/?periodo=hoje`: `noindex,follow` + canonical na base.
5. `/agenda/como-divulgar/`: OG + `FAQPage` coerente com o texto visível e o texto novo do pagamento.
6. `/agenda/entrar/`: continua `noindex`.
7. `sitemap.xml` continua listando `agenda_evento-sitemap.xml` e `agenda_local-sitemap.xml`.
8. Captura Playwright (`channel:'chrome'`) da página do evento em 390×844 e 1280×800 mostrando o resumo; o primeiro bloco de informação na primeira tela do celular.
9. Validar o JSON-LD do evento e da lista com um parse local e listar os campos; anotar no registro que o Danillo pode conferir no Rich Results Test do Google.

### T9. Commit e push
- Commit local na `feature/agenda-maisblog` com a mensagem `feat(agenda): SEO/GEO/AEO de todas as páginas da agenda e texto do evento pago (0.3.9)` e o trailer de coautoria.
- Push: `git push` (o upstream já é `origin/feature/agenda-maisblog`; o Credential Manager usa a conta `criatoin`). **Não** mesclar na `main` (o Coolify do bot usa a `main`).
- Nunca commitar `tokens.txt`, `.env`, imagens soltas da raiz nem `assets/instagram/`.

## Regras
- Não aprovar, recusar nem editar eventos em produção.
- Não alterar opções de AIOSEO, SASWP, LiteSpeed ou tema. Só filtros no nosso plugin.
- Se algo exigir mudar configuração de outro plugin, pare e registre a pergunta para o Danillo.
- Respeitar o CLAUDE.md global (n8n, Coolify de outros projetos).
