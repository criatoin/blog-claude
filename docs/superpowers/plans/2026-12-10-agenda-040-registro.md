# Registro de execução: Agenda 0.3.10 (sitemap das páginas virtuais + textos), 10/12/2026

Plano: `2026-12-10-agenda-040-sitemap-e-textos.md`. Base: `9f2641b`.

## T1. Sitemap (achado nos fontes do AIOSEO 5.0.5.1, só leitura)
- `aioseo_sitemap_additional_pages` **só roda se "Páginas adicionais" estiver ligada** (`Root.php:191`, `Content.php addl()`); hoje `additionalPages.enable=false`, então não serve.
- `aioseo_sitemap_indexes` (`Root.php:160`) roda **sempre**. Usado para acrescentar ao índice o sub-sitemap `https://maisblog.com.br/agenda-sitemap.xml`.
- O AIOSEO trata qualquer `*-sitemap.xml` em `parse_request` (prioridade 10) e daria 404 a um tipo desconhecido; por isso `Sitemap::servir` responde em `parse_request` com prioridade 1 e encerra. Sem regra de rewrite, sem flush.
- Conteúdo: `/agenda/`, `/agenda/americana/`, `/agenda/santa-barbara-doeste/`, `/agenda/nova-odessa/`, `/agenda/como-divulgar/`. `lastmod` = última modificação de evento publicado (geral/cidade; vazio se a cidade não tem evento); como-divulgar = constante `Sitemap::DIVULGAR_LASTMOD` (2026-12-10; atualizar quando o texto da página mudar).
- Sem AIOSEO: `SitemapProvider` registrado em `wp_sitemaps_init` (testado).
- Se o AIOSEO desligar "índices" do sitemap, o filtro não é usado (não é o caso hoje).

## T2/T3
- `Seo::descricao()` com primeira letra maiúscula (multibyte).
- `Formato::preposicao_local()` ("na"/"no"/"em", só a 1ª palavra, sem acento e sem caixa); usada no resumo do evento. Sem local (cidade) continua "em".

## T4. Testes e produção
- Suíte: 1001 testes, 5576 asserções, verde (59 em TestSeoAgenda).
- Backup: `/home/u670065603/backups-agenda/plugin-0.3.9-pre040-20261210-144802/`; `litespeed_purge_all` feito.
- SHA-1 em produção (conferidos): agenda-maisblog.php `ab0ccb18227047b318a04dc68e0bf24dfeeafb5e`; includes/Plugin.php `3d7dac64516bca685cd528a2bff4c0fb641761b8`; includes/Seo.php `6d2e81910efee5c4c6f68d8f7b04e48a42a70cab`; includes/Sitemap.php `30c533193655012c3433407ad6575c5a12ec3405`; includes/SitemapProvider.php `0c200119af40f09be6757c20e6f6d79edff6108c`; includes/Vista/EventoVista.php `d95c62e084c0fb7615dc2393d2edb408841a01ab`; includes/Vista/Formato.php `02c098cff00f12bf96ce6ba5479da376d572b1e2`.
- curl: `sitemap.xml` lista `agenda-sitemap.xml` (índice com 10 sitemaps, XML válido); `agenda-sitemap.xml` 200, `application/xml`, 5 URLs, XML válido; description do Pocket Show "Quinta, 10 de dezembro às 18h · Grátis · …"; resumo "…às 18h, na Rodoviária Nova Odessa (…)"; `agenda_evento-sitemap.xml` intacto (1 URL).

## Pendências
- Enviar `https://maisblog.com.br/sitemap.xml` ao Search Console (já inclui a agenda).
- O sub-sitemap responde com `X-Robots-Tag: noindex, follow` (padrão para sitemaps; não afeta o rastreio das URLs listadas).
