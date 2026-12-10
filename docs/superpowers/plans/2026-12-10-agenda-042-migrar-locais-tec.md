# 042: migrar os 28 locais do The Events Calendar para a agenda + redirecionar /local/ (10/12/2026)

Plano: Opus. Execução: Sonnet. Autorizado pelo Danillo ("pode migrar tudo").
O TEC já foi removido (041). Os 28 `tribe_venue` continuam no banco (status publish), todos de Americana ou Santa Bárbara d'Oeste. Metas: `_VenueAddress`, `_VenueCity`, `_VenueZip` (e possivelmente `_VenuePhone`, `_VenueURL`, `_VenueLat/_VenueLng` — conferir).
Hoje existe 1 `agenda_local` publicado (6613, Rodoviária Nova Odessa).

## T1. Entender o modelo do `agenda_local`
Ler `includes/Locais.php`, `includes/Admin/LocalMetabox.php`, `LocalMetaboxVista.php`, `Tipos.php` (taxonomia de cidade aplicada ao local? metas `_agenda_rua`, `_agenda_numero`, `_agenda_bairro`?, `_agenda_cep`, coordenadas, site, telefone) e como um local é criado pelo fluxo normal (para reproduzir exatamente as mesmas metas/termos). Usar a função de criação do próprio plugin se existir.

## T2. Script de migração (idempotente)
- Um `execute-php` que, para cada `tribe_venue`:
  - pula se já existe `agenda_local` com meta `_agenda_origem_tec = {ID}` ou com o mesmo slug;
  - cria `agenda_local` publicado com título (decodificar entidades/aspas tipográficas), **mesmo slug** do TEC quando livre, conteúdo do venue (se houver);
  - separa rua / número / bairro do `_VenueAddress` ("R. Gonçalves Dias, 696 - Jardim Girassol" → rua "R. Gonçalves Dias", número "696", bairro "Jardim Girassol"); quando não der para separar com segurança, põe tudo em rua;
  - normaliza a cidade para os termos da agenda (`americana`, `santa-barbara-doeste`; variações "Santa Bárbara d’Oeste", "Santa Barbara D'Oeste" e o caso 753 cuja cidade veio "R. das Figueiras - Jardim Sao Paulo" → Americana pelo CEP 13468-160, e a rua vai para o endereço);
  - CEP, telefone, site e coordenadas se existirem e o modelo tiver campo;
  - grava `_agenda_origem_tec = {ID}`;
  - capa (`_thumbnail_id`) se o venue tiver.
- **Ensaio primeiro**: rodar em modo "simular" que só devolve a tabela do que seria criado (título, slug, rua, número, bairro, cidade, CEP). Conferir a tabela, corrigir o parser, e só então rodar de verdade.
- Não apagar nem alterar os `tribe_venue`.
- Depois: `litespeed_purge_all`; conferir 3 páginas `/agenda/local/{slug}/` (200, título, endereço, JSON-LD Place) e o `agenda_local-sitemap.xml` com 29 URLs.

## T3. Redirecionamentos /local/
No Redirection (como em 041): `/local/{slug}/` → `/agenda/local/{slug-novo}/` 301 para cada local migrado (regras por slug, ou uma regex `^/local/(.*)$` → `/agenda/local/$1` se todos os slugs foram mantidos); fallback `/local/` → `/agenda/`. Conferir por curl 5 URLs antigas + `/local/`.
Cuidado: não capturar `/agenda/local/...` (a regex deve começar em `^/local/`).

## T4. Registro
`docs/superpowers/plans/2026-12-10-agenda-042-registro.md` com a tabela final (ID TEC → ID agenda, slug, cidade), as provas de curl e como desfazer (apagar os `agenda_local` com `_agenda_origem_tec` e as regras do Redirection). Commit só do registro e deste plano na `feature/agenda-maisblog` + push (sem mudança de código, a menos que a T1 mostre que é preciso; se for preciso código, seguir testes + versão 0.3.12 como nas anteriores).

## Regras
Não tocar em eventos, usuários, n8n, outros plugins além do Redirection. Sem backup repetido: um dump rápido só da tabela de posts/postmeta antes da T2 basta (ou confiar no dump `20261210-160807-041-db.sql.gz`, que é de hoje — preferível, não fazer outro).
