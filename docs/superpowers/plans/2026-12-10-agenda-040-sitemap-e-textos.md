# Agenda 0.3.10: páginas virtuais no sitemap + dois acertos de texto (10/12/2026)

Plano: Opus. Execução: Sonnet. Base: `9f2641b` (0.3.9 em produção). Plugin: `wordpress/agenda-maisblog/`.
Ler antes: `docs/CHECKPOINT.md` (testes, deploy por Novamira) e o registro `docs/superpowers/plans/2026-12-10-agenda-039-registro.md` (achados de AIOSEO/SASWP).

## Decisão do Danillo (10/12)
Pode colocar `/agenda/`, as páginas das cidades e `/agenda/como-divulgar/` no sitemap **pelo nosso plugin**, sem mudar opção do AIOSEO.

## T1. Sitemap das páginas virtuais
- Confirmar em produção (só leitura, nos fontes do AIOSEO 5.0.5.1 free) o filtro para acrescentar URLs ao sitemap. Candidatos: `aioseo_sitemap_additional_pages` (recebe o array de entradas `loc`/`lastmod`/`changefreq`/`priority` da "additional pages") ou `aioseo_sitemap_posts`/`aioseo_sitemap_indexes`. Escolher o que funciona **com "Páginas adicionais" desligada** nas opções (hoje `additionalPages.enable=false`). Se só funcionar ligando a opção, pare e registre a pergunta.
- Entradas: `/agenda/`, uma por cidade de `Tipos::CIDADES` (sem Sumaré), `/agenda/como-divulgar/`. `lastmod` = data da última modificação de evento publicado (geral para `/agenda/`, por cidade para a cidade; `como-divulgar` = data fixa da versão ou do arquivo da vista). Não incluir entrar/enviar/meus-eventos nem URLs com filtro.
- Sem AIOSEO: acrescentar no sitemap do núcleo (`wp_sitemaps_add_provider` com um provider simples) — teste unitário cobre esse caminho.
- Conferir em produção que o sitemap índice continua íntegro e que as URLs aparecem (provavelmente em `additional-sitemap.xml` ou no que o AIOSEO gerar), com XML válido.

## T2. Description do evento com maiúscula
`Seo::descricao()` começa com o dia por extenso em minúscula ("quinta, 10 de dezembro…"). Primeira letra maiúscula (multibyte: `mb_strtoupper(mb_substr(...,0,1))`). Ajustar testes.

## T3. "em Rodoviária" → artigo correto no resumo
No resumo do evento (T2 da 0.3.9) a frase usa "em {Local}". Trocar por uma regra simples e previsível:
- Se o nome do local começa com palavra que pede artigo feminino conhecida (Rodoviária, Praça, Igreja, Casa, Biblioteca, Estação, Fábrica, Arena, Escola, Câmara, Pinacoteca, Usina, Concha, Feira, Associação, Fundação, Sociedade, Paróquia, Capela, Galeria, Livraria, Cervejaria, Choperia, Pizzaria, Lanchonete, Padaria, Academia) → "na".
- Se começa com palavra masculina conhecida (Teatro, Centro, Parque, Museu, Espaço, Clube, Bar, Ginásio, Estádio, Salão, Auditório, Cine, Cinema, Shopping, Restaurante, Pub, Pátio, Instituto, Sesc, Senac, Senai, Mercado, Galpão, Recanto, Sítio, Rancho, Hotel, Café) → "no".
- Qualquer outro caso → "em" (nome próprio, ex.: "em Casa Amarela" já cai em "na"; "em Villa Bar" fica "em").
- Lista em constante, comparação sem acento e sem caixa só na primeira palavra. Testes para os três casos.

## T4. Versão, testes, deploy, conferência, commit e push
- Versão 0.3.10. Suíte completa verde.
- Deploy por Novamira com backup dos arquivos antigos e sha1 conferido; `litespeed_purge_all`.
- Conferir por curl: sitemap índice + o sub-sitemap com as URLs da agenda; description do Pocket Show com maiúscula; resumo com "na Rodoviária".
- Atualizar o registro `docs/superpowers/plans/2026-12-10-agenda-040-registro.md`, commit na `feature/agenda-maisblog` e `git push` (upstream já configurado; não mesclar na `main`). Não commitar `tokens.txt`, `.env`, `.gitignore` alterado, imagens soltas da raiz nem `assets/instagram/`.

## Regras
Não mudar opções do AIOSEO, SASWP, LiteSpeed ou tema. Não aprovar/recusar eventos. CLAUDE.md global (n8n, Coolify).
