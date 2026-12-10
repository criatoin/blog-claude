# Registro de execução: Agenda 0.3.11 + home/cabeçalho + saída do TEC, HFE e toin-seo-agent (10/12/2026)

Plano: `2026-12-10-agenda-041-home-e-saida-tec.md`. Base: `12a0ac1`. Commit da 0.3.11: `a1c21ce`.
Mudanças pedidas durante a execução: (1) a seção da agenda na home fica OCULTA até o Danillo validar; (2) um backup por parte, não por passo; (3) curadores sem 2FA por aplicativo.

## T1. toin-seo-agent
- Backup: `/home/u670065603/backups-limpeza/041-t1-20261210-154840.json` (plugins ativos + metadados das senhas do usuário n8n).
- Desativado (pasta e as 274 metas `_toin_seo_schema` mantidas). Post 4071: antes tinha 2 blocos JSON-LD (Event do toin-seo + NewsArticle do SASWP); depois só o NewsArticle/BreadcrumbList. `/wp-json/` e `/wp-json/wp/v2/posts?per_page=1` 200.
- Senha de aplicativo "SEO" do usuário n8n (uuid `e27b4c82...`, última vez usada 03/04/2026) revogada. A "API" (usada em 09/12/2026) ficou intacta.
- Desfazer: reativar o plugin; a senha revogada não volta (era de 1 minuto de uso em abril; criar outra se precisar).

## T2. Agenda 0.3.11
- Shortcode `[agenda_proximos quantidade cidade titulo botao]` (`includes/Proximos.php`): destaques primeiro, depois por data, sem repetir evento, reaproveita o card da lista; botão amarelo `Ver agenda completa` + link `Divulgue seu evento`; vazio mostra mensagem curta; CSS só carrega quando o shortcode roda; a página entra na tag `agenda` do LiteSpeed e `Cache::limpar_tudo()` também limpa a home (`litespeed_purge_url`).
- Curador sem 2FA: `Integracoes\DoisFatores` removida (classe e registro em `Plugin.php`); `TestDoisFatores` agora garante que `agenda_curador` NÃO entra. Em produção: `apply_filters('sg_security_2fa_roles',['administrator','editor'])` volta `['administrator','editor']`. O usuário 13 (Edu Meneghel, `agenda_curador`) não tem nenhuma meta `sg_security_2fa_*`, então nada foi apagado e ele entra só com a senha (no código do SG o desafio só vale para quem tem a meta `configured`).
- Suíte: 1010 testes, 5596 asserções, verde. (Uma 1ª rodada paralela por engano deu deadlock no banco de teste; refeita sozinha.)
- Produção: backup `/home/u670065603/backups-agenda/plugin-0.3.10-pre041-20261210-160333/`. SHA-1 conferidos: agenda-maisblog.php `0acd75bd1c8a2859e03d3884239ba03f26f8e0d1`; assets/agenda.css `1d388dd930042b5239cf09615bc5c74c707035f4`; includes/Plugin.php `4392fab7cf58ecd07c936fa190a88d6e5c1b1f35`; includes/Proximos.php `f1c036c6556ed63183006ce7b1ac066cb266deaa`; includes/Integracoes/Cache.php `8c4d0be3dd6b146aca85e99ad9ece68c644e92a9`; DoisFatores.php apagado (cópia no backup).
- Desfazer: copiar de volta os arquivos do backup e apagar `includes/Proximos.php`.

## T3. Home (post 229)
- Backup: metas `_bkp041_elementor_data`, `_bkp041_elementor_page_settings`, `_bkp041_elementor_css` no post 229 e `/home/u670065603/backups-limpeza/041-home229-20261210-160447.json`.
- A seção "Outros Eventos" (`03734a2`) já estava oculta nos 3 dispositivos. Na coluna `2c85991` saíram o título, o widget do Events Addon (`naevents_tec_event`) e o botão "Confira todos os eventos"; entrou um widget Shortcode `[agenda_proximos quantidade="3"]`. A seção continua OCULTA (hide_desktop, hide_tablet, hide_mobile). Resto da home idêntico (só essa coluna mudou; árvore de widgets conferida).
- Para mostrar: no Elementor, seção "Outros Eventos" > Avançado > Responsivo > desligar os 3 "Ocultar".
- Desfazer: copiar `_bkp041_elementor_data` de volta para `_elementor_data` do post 229 e limpar o cache do Elementor.

## T4. Cabeçalho (modelo 146) e Header Footer Elementor
- Backup: metas `_bkp041_*` no post 146 e `/home/u670065603/backups-limpeza/041-header146-20261210-160641.json`.
- Widget `hfe-search-button` (b709dca) trocado por `search-form` do PRO Elements (skin tela cheia, ícone branco, hover amarelo, mesma largura e posição; fundo do botão transparente). Teste: abrir, digitar "show", Enter vai a `/?s=show` com 9 artigos, no celular e no computador.
- Dump único do banco antes de desativar plugins: `/home/u670065603/backups-limpeza/20261210-160807-041-db.sql.gz` (6,4 MB, "Dump completed").
- Header Footer Elementor desativado, 7 URLs conferidas (home, post, /agenda/, /?s=show, wp-json, wp-login, sitemap), cabeçalho e rodapé intactos, depois apagado.
- Desfazer: restaurar `_bkp041_elementor_data` no 146 e reinstalar o plugin do wordpress.org.

## T5. TEC e Events Addon
- Redirection (grupo 1), regex 301 para `/agenda/`: id 2 `^/eventos(/.*)?$`, id 3 `^/evento(/.*)?$`, id 4 `^/events(/.*)?$`. Não pegam posts como `/eventos-do-final-...` (200 mantido).
- curl: `/eventos/`, `/eventos/lista/`, `/eventos/categoria/show/`, `/evento/vibes-moon-club/`, `/evento/qualquer/`, `/events/`, `/events/x/` => `301 -> https://maisblog.com.br/agenda/`.
- Events Addon desativado e conferido; TEC desativado e conferido; `sitemap.xml` sem nenhum `tribe_*`, `tribe_events-sitemap.xml` 404, `agenda-sitemap.xml` 200. Depois os dois foram apagados. Posts `tribe_events`, locais e organizador ficam no banco.
- Desfazer: reinstalar pelo wordpress.org (dados no banco intactos); apagar as regras 2, 3 e 4 do Redirection.

## Medidas (Chrome, computador; CSS/JS carregados, KB sem compactar, todos os domínios)
| Página | Antes | Depois |
|---|---|---|
| Home | 59 CSS 987 KB + 51 JS 2940 KB | 39 CSS 486 KB + 37 JS 2539 KB |
| Post | 55 CSS 1108 KB + 50 JS 2760 KB | 35 CSS 562 KB + 35 JS 2358 KB |
No celular os números são os mesmos. O CSS da agenda (49 KB) entra na home por causa do shortcode oculto.
Capturas: `scratchpad/041/cap/` (`antes-*`, `depois_t3-*`, `depois_t4-*`, `depois_hfe-*`, `depois_tec-*`, `final-*`, `previa-agenda-proximos-*`) e `*-medidas.json`.

## Pendências
- Danillo validar a prévia e mostrar a seção na home.
- 28 locais do TEC em `/local/<nome>/` (tipo `tribe_venue`) deixam de existir (404). Decidir se redireciona `^/local/` para `/agenda/`.
- A página de `/agenda/` e o Search Console: reenviar `sitemap.xml`.
- Sobras do TEC no banco (tabelas `wp_tec_*`, opções, crons) para a faxina de banco.
- Menu "Eventos" do cabeçalho aponta para a categoria `/categorias/eventos/` (não mudou).
