# 0.3.11 + troca na home/cabeçalho + saída do TEC, HFE e toin-seo-agent (10/12/2026)

Plano: Opus. Execução: Sonnet. Autorizado pelo Danillo ("manda bala").
Leia antes: `docs/CHECKPOINT.md`, `docs/auditoria-plugins-2026-12-10.md`, `docs/superpowers/plans/2026-12-10-limpeza-plugins-registro.md` (o que a limpeza encontrou: seção "Outros Eventos" na home, widget `hfe-search-button` no modelo Header 146, regras).
Acesso a produção: Novamira (`execute-php`). Scratchpad: `C:\Users\Lenovo\AppData\Local\Temp\claude\s\968822262546\scratchpad\041\`.

## Ordem e regra geral
Backup antes de cada mudança. Uma mudança por vez, conferir, seguir. Se algo quebrar, **reverter na hora** pelo backup e reportar. Capturas Playwright (`channel:'chrome'`) antes e depois de cada troca visual, 390×844 e 1440×900, da home e de um post.

## T1. toin-seo-agent: desativar
- `deactivate_plugins('toin-seo-agent/...')` (slug exato pela auditoria). **Não apagar** o plugin nem as metas `_toin_seo_schema` (dá para voltar).
- Revogar a senha de aplicativo **"SEO"** do usuário n8n (a auditoria mostrou que só ela era desse conector; a "API" é a do fluxo n8n e **não pode ser tocada**). Conferir pelo nome exato e pelo `last_used` antes; se houver dúvida, **não revogue**, registre.
- Conferir: post 4071 sem o JSON-LD Event do toin-seo, com o NewsArticle do SASWP; `/wp-json/` 200; `/wp-json/wp/v2/posts?per_page=1` 200.

## T2. Plugin da agenda 0.3.11: shortcode `[agenda_proximos]`
Para pôr a agenda nova na home no lugar do TEC.
- Atributos: `quantidade` (padrão 3, máx. 8), `cidade` (slug opcional), `titulo` (padrão "Próximos eventos na agenda"), `botao` (padrão "Ver agenda completa").
- Conteúdo: destaques ativos primeiro (mesma regra do carrossel), depois próximos eventos visíveis por data; reutilizar o **card da lista** (mesma vista/partial de `ListaVista`) para não duplicar HTML/CSS; botão amarelo com texto preto para `/agenda/`, e link secundário "Divulgue seu evento" para `/agenda/como-divulgar/`.
- Sem eventos: mensagem curta "Nenhum evento nos próximos dias. Divulgue o seu!" com o link.
- Carregar o `agenda.css` só quando o shortcode estiver na página (enqueue dentro do callback). Grade responsiva: 1 coluna no celular, 3 no computador.
- Cache: a página que tem o shortcode precisa ser purgada quando um evento é aprovado/alterado. Ver `Integracoes/Cache.php`: acrescentar purge da home (`litespeed_purge_url` da home ou `litespeed_purge_all` já usado) quando evento muda de status.
- Testes unitários (quantidade, ordem destaques→data, cidade, vazio, escape dos atributos). Suíte completa verde. Versão 0.3.11, deploy por Novamira com sha1 e backup, commit + `git push` na `feature/agenda-maisblog` (não mesclar). Não commitar tokens.txt, .gitignore, imagens soltas, assets/instagram/, `docs/auditoria-*`, registros da limpeza.

## T3. Home: trocar "Outros Eventos" pela agenda
- Achar a página da home (`page_on_front`) e a seção "Outros Eventos" no `_elementor_data` (widget do Events Addon/TEC + botão "Confira todos os eventos" → `/eventos/`).
- **Backup**: copiar `_elementor_data` (e `_elementor_page_settings`, `_elementor_css`) para metas de backup `_bkp041_*` no próprio post e para um arquivo no servidor em `/home/u670065603/backups-limpeza/`.
- Substituir **só** o(s) widget(s) dessa seção por um widget **Shortcode** do Elementor com `[agenda_proximos quantidade="3"]`, mantendo o título da seção ajustado para "Agenda" (ou o título do próprio shortcode — sem título duplicado). Botão antigo: remover (o shortcode já tem o botão para `/agenda/`).
- Regenerar o CSS do Elementor do post (`\Elementor\Plugin::$instance->files_manager->clear_cache()` ou `Post_CSS` do post) e `litespeed_purge_all`.
- Capturas antes/depois. Conferir que o resto da home é idêntico (comparar a lista de widgets antes/depois: só a seção mudou).

## T4. Cabeçalho: trocar a busca do HFE
- No modelo Header (ID 146 segundo a auditoria), backup do `_elementor_data` como na T3.
- Trocar o widget `hfe-search-button` pelo widget de busca do PRO Elements (`search-form`, skin "full_screen" ou "minimal" com ícone de lupa), mantendo cor/ícone/posição o mais próximo possível (copiar as cores das configurações do widget antigo).
- Regenerar CSS, purgar, capturas antes/depois (celular e computador), testar que a busca funciona: abrir, digitar "show", enviar → `/?s=show` 200 com resultados.
- Só depois: desativar **Header Footer Elementor** (UAE), purgar, conferir de novo cabeçalho/rodapé/home/post e `/?s=show`. Se algo do cabeçalho/rodapé quebrar, reativar na hora e reportar. Se ok, `delete_plugins()`.

## T5. Saída do The Events Calendar e do Events Addon
- Depois da T3 confirmada.
- Redirecionamentos 301 no plugin **Redirection** (já instalado; criar regras pela API/classe dele): `/eventos/` e `/eventos/*` → `/agenda/`; `/evento/*` → `/agenda/`; `/events/*` → `/agenda/` (se existir). Usar regex do Redirection. Conferir com curl que dão 301 → `/agenda/`.
- Desativar **Events Addon for Elementor**, purgar, conferir home/post/agenda (200, sem erro, capturas da home). Depois desativar **The Events Calendar**, purgar, conferir de novo + sitemap.xml sem `tribe_events-sitemap.xml` e sem erro.
- Se tudo ok: `delete_plugins()` dos dois. Os posts `tribe_events` ficam no banco (não apagar dados; o evento de 2023 não precisa migrar — decisão do Danillo: "não precisamos desses eventos antigos").
- Registrar a contagem de arquivos CSS/JS e KB carregados na home e num post antes/depois (T3 a T5).

## Entrega
- Registro `docs/superpowers/plans/2026-12-10-agenda-041-registro.md` (este entra no commit da T2 se ficar pronto antes; senão, commit separado `docs(agenda): registro 041`).
- Relatório final em português simples: o que mudou, capturas (caminhos), ganhos (arquivos/KB), backups e como desfazer cada passo.

## Regras
Não tocar n8n, senha "API" do n8n, WP Webhooks, AIOSEO/SASWP (opções), LiteSpeed (só purge), tema, outros modelos do Elementor além da home e do Header 146. CLAUDE.md global.
