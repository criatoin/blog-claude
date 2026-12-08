# CHECKPOINT — Agenda da Comunidade +blog (plugin `agenda-maisblog`) — 08/12/2026
**Objetivo atual:** agenda regional aberta à comunidade com curadoria (MVP). Plano 1 e Plano 2 prontos; falta o Plano 3 (visual e lançamento).
**Concluído:** Plano 1 (agenda pública, painel do curador). Plano 2 MVP: Tasks 6–13 e 16 (login por código, upload seguro, `Envio`, formulário público, aprovar/rejeitar, lembrete, LGPD). Tasks 14, 15 removidas do MVP; Task 5 cancelada.
**Estado do código:** branch local `feature/agenda-maisblog` (HEAD 678cb34 + docs), NÃO enviada ao GitHub, NÃO mesclada, NADA instalado no site. 770 testes verdes no wp-env.
**Pendente imediato:** Task 16 — a re-revisão do Opus da rodada de correção (678cb34) não rodou (limite de cota); decidir se roda ou se segue sem ela.
**Próxima tarefa:** escrever e executar o Plano 3, começando pelo protótipo visual (direção de UX/UI + protótipo clicável para o dono aprovar): faixa da semana, cartões, cores do +blog.
**Plano 3 (exigido pelo dono):** calendário mensal e semanal, arquivo .ics, 3 níveis de destaque (patrocinado / cidade / regional), JSON-LD, 2FA da equipe (Wordfence Login Security), checklist e instalação (só com autorização).
**Decisões importantes:** plugin próprio; login do organizador por código de 6 dígitos (sem plugin de terceiros); só o dono (cap `agenda_patrocinio` no usuário) vê/aprova patrocinados e todo evento pago do organizador (B3); organizador não edita evento aprovado (contato por WhatsApp/e-mail); retenção LGPD aprovada (24 m inativo, 12 m terceiros — rotinas adiadas, obrigatórias antes de 12 meses do lançamento).
**Método (08/12):** o dono pediu execução direta, sem subagentes e sem revisão a cada etapa; rodar sempre a suíte de testes.
**Arquivos principais:** `wordpress/agenda-maisblog/includes/` (Guarda, Patrocinio, Curadoria, Comunidade/Envio|Acesso|Upload|Login), `templates/`, `assets/agenda.css`, `tests/`.
**Como rodar testes:** abrir o Docker Desktop; em `wordpress/agenda-maisblog/`: `npx @wordpress/env start` e `npx @wordpress/env run tests-cli --env-cwd=wp-content/plugins/agenda-maisblog vendor/bin/phpunit`.
**Documentos:** `docs/superpowers/plans/2026-11-28-agenda-CHECKPOINT.md` (checkpoint longo, checklist de lançamento), planos 1 e 2 e seus registros de execução, `docs/superpowers/specs/2026-11-28-agenda-comunidade-design.md`, `docs/superpowers/design/briefing-visual-agenda.md` (+ referências).
**Antes de lançar:** contato público dedicado (hoje é o e-mail do admin), IP real atrás do firewall da Hostinger, PHP com GD+WebP, uploads sem listagem, WP Rocket sem cache nas 3 páginas da comunidade, autorização do dono para instalar.
**Regras do ambiente:** não tocar n8n, Postgres do n8n nem serviços do Coolify de outros projetos; nada vai ao site sem autorização; tokens nunca em commit.
**Retomar:** nova conversa, ler este arquivo, `/model sonnet`, e seguir a "Próxima tarefa".
