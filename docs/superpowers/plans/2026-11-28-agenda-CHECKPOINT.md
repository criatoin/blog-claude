# Agenda da Comunidade +blog — CHECKPOINT (02/12/2026)

Ponto de retomada. Leia este arquivo primeiro; os detalhes estão nos registros linkados.

## Onde estamos
- **Código:** branch `feature/agenda-maisblog` (local, **não enviada ao GitHub, não mesclada na `main`**), HEAD `b09a857` + commits de docs. Plugin em `wordpress/agenda-maisblog/` (versão 0.2.1). **Nada instalado no site de produção.**
- **Testes:** 668 testes / 3909 asserções, todos verdes no wp-env (WordPress de teste local, Docker).
  Rodar (de `wordpress/agenda-maisblog/`): `npx @wordpress/env run tests-cli --env-cwd=wp-content/plugins/agenda-maisblog vendor/bin/phpunit` (`--filter <Classe>`). Subir o ambiente: `npx @wordpress/env start`.
- **Plano 1 (base + agenda pública + painel do curador):** PRONTO e revisado.
- **Plano 2 (comunidade), escopo MVP:** Tasks 1–4, 6, 7, 8 (8a login por código, 8b-1 tela/perfil, 8b-2 política de senha), 9 (upload seguro), 10 (reduzida), 11 (`Envio`), 12 (formulário público) PRONTAS e revisadas. Task 5, 14 e 15 REMOVIDAS do MVP.
- **Falta no Plano 2:** **Task 13** (aprovar/rejeitar na lista nativa de pendentes do painel — fluxo igual ao da Abeeólica) e **Task 16 reduzida** (lembrete diário, exportar/apagar dados pessoais LGPD, `Cron::lote()`, limpeza de contas pré-criadas 7 dias e de uploads órfãos 7 dias).
- **Plano 3: NÃO escrito.** Escopo exigido pelo dono: visual/UX (protótipo → aprovação), faixa da semana, cartões, **calendário em grade mensal e semanal**, **arquivo .ics**, **níveis de destaque** (patrocinado / destaque da cidade / destaque regional), JSON-LD de evento, 2FA da equipe, checklist de lançamento e instalação no site (só com autorização).

## Como retomar
1. `/model sonnet` (implementadores) — revisões e planos com Opus (decisão do dono).
2. Mandar: "Continua a execução do plano `docs/superpowers/plans/2026-11-28-agenda-plano2-comunidade.md` a partir da Task 13 (subagent-driven, revisões com Opus, máximo 2 rodadas de correção)."
3. O registro de execução está em `docs/superpowers/plans/2026-11-28-agenda-plano2-registro-execucao.md` (cópia do ledger local `.superpowers/sdd/2026-11-28-agenda-plano2-comunidade/`, que é git-ignored, junto com os briefs, relatórios e diffs de cada task).
4. Antes da Task 13, ler no plano a seção **"ESCOPO MVP"** (vinculante) e as notas da revisão da Task 10 (handlers passam sempre ID de curador verificado, nunca 0; tratar `agenda_sem_local` e `agenda_sem_permissao`).

## Documentos
- Design (spec): `docs/superpowers/specs/2026-11-28-agenda-comunidade-design.md`
- Plano 1: `docs/superpowers/plans/2026-11-28-agenda-plano1-base-agenda-publica.md` + registro `…plano1-registro-execucao.md`
- Plano 2 (MVP): `docs/superpowers/plans/2026-11-28-agenda-plano2-comunidade.md` + registro `…plano2-registro-execucao.md`
- Briefing visual e referências: `docs/superpowers/design/briefing-visual-agenda.md` (+ `referencias/`)

## Decisões do dono (vinculantes)
- Plugin próprio (abordagem B), sem depender do The Events Calendar; plugin pronto de terceiros descartado.
- Aprovação por curadores (~10+) com registro de quem decidiu; **só o dono** (usuário com a capability `agenda_patrocinio`, nunca em papel) vê/aprova eventos **patrocinados e todo evento pago enviado por organizador** (regra B3).
- Login de organizador: **código de 6 dígitos por e-mail, implementação própria** (nenhum plugin de login de terceiros); equipe entra com senha + 2FA por app (Wordfence Login Security) no Plano 3.
- Organizador não edita evento aprovado; no MVP cancela/muda pelo contato (WhatsApp/e-mail) mostrado na confirmação.
- Retenção LGPD: conta inativa 24 meses (aviso + 30 dias), dados de terceiros 12 meses após a última data, pré-conta 7 dias, log só com IDs. As duas primeiras rotinas **adiadas, mas obrigatórias antes de 12 meses do lançamento**.
- "Quero receber novidades" mantido (desmarcado por padrão) para uso futuro.
- Paleta: a do CSS do site (roxo `#5F1EB2`, rosa `#FF66C4`, lima `#DCDF00`, preto, branco, grafite `#232323`); fonte proposta pela direção de UX/UI e validada no protótipo.
- No máximo 2 rodadas de correção por task (Critical sempre corrigido); revisores distinguem exploração realista de teórica (admin).

## Checklist de lançamento acumulado (Plano 3)
- Autorização do dono para instalar no site (nada foi instalado) e para o 2FA da equipe.
- Contato público dedicado (`agenda_maisblog_contato_email` / `_whatsapp`); hoje o padrão é o e-mail do admin.
- IP real atrás do firewall da Hostinger (`agenda_maisblog_ip`); sem isso o site inteiro divide o mesmo balde de limites.
- PHP da Hostinger: GD com WebP, fileinfo, `upload_max_filesize` ≥ 5M, `post_max_size` ≥ 26M, memória/tempo para imagens de 24 MP.
- Diretório de uploads sem listagem (`curl -I …/wp-content/uploads/AAAA/MM/` = 403); pasta protegida `agenda-privado` + preview autenticado como melhoria (precisa de aprovação).
- WP Rocket: excluir `/agenda/entrar|enviar|meus-eventos` do cache e limpar a agenda em `agenda_maisblog_conteudo_mudou`; conferir AIOSEO (sitemap/canonical), Elementor Theme Builder (prioridade de `template_include`), página `/agenda/` já existente no site, versão do WordPress (≥ 7.1.1 para o bloqueio XML-RPC), colação do banco (busca sem acento).
- Sempre aumentar `AGENDA_MAISBLOG_VERSAO` em release que muda esquema/papéis/termos/rotas.
- Endurecimentos registrados: `check_password` para organizador (timing), oráculos de menu que exigem `edit_theme_options`, e-mail em texto simples alternativo, IPv6 já tratado por /64.

## Regras do ambiente (CLAUDE.md global)
Não tocar n8n, PostgreSQL do n8n nem serviços do Coolify de outros projetos; ações destrutivas só com autorização explícita. Tokens não vão para commits.

## Atualização 09/12/2026 — Plano 3 executado
Tasks 1–8 do Plano 3 prontas (plugin 0.3.0). O checklist acima virou o roteiro detalhado em `2026-12-09-agenda-lancamento-checklist.md` (passo a passo da instalação, com "feito quando"). Já resolvido no código: IP real e contato (Agenda › Configurações), exclusões do WP Rocket e limpeza pontual de cache. Continuam dependendo de ação no servidor/dono: PHP com GD+WebP e exif, uploads sem listagem, cron do sistema, SMTP, 2FA da equipe, migração do evento existente. Próximo: revisão final no Opus e só então autorização para instalar.
