# Agenda +blog — checklist de lançamento (roteiro da sessão de instalação)

> **Andamento 09/12/2026:** feitos backup (§0), §1, §2, §3, §4, §5 e §6 (exceto: cron de sistema NÃO se aplica, DISABLE_WP_CRON não foi definido; e a conferência de spam do e-mail, que é do dono). Faltam §7 (curadores, 2FA, privacidade), §8 e §9. Detalhes: "Instalação 09/12" no registro de execução do Plano 3.

> **Esta sessão só acontece com autorização explícita do dono.** Nada aqui foi feito no site: o plugin `agenda-maisblog` 0.3.0 existe só na pasta local e na branch `feature/agenda-maisblog`. Cada item abaixo tem um "feito quando" que dá para conferir.

## 0. Antes de tocar em qualquer coisa

- [ ] **Backup completo** (arquivos + banco) feito e **baixado**; plano de volta escrito (restaurar o banco, apagar a pasta do plugin). Feito quando: o arquivo de backup abre e o dono sabe onde ele está.
- [ ] **Janela combinada** (horário de pouco movimento) e o dono avisado.
- [ ] Revisão final do Plano 3 (`docs/REVISAO-FINAL-PLANO3.md`) concluída e sem pendência crítica.

## 1. Requisitos do servidor (Hostinger)

- [ ] WordPress atual, **PHP ≥ 8.1**.
- [ ] Extensões: **GD com WebP** (`gd_info()['WebP Support']`), **fileinfo**, **exif** (a rotação de fotos de celular depende dela).
- [ ] `upload_max_filesize` ≥ 5M, `post_max_size` ≥ 26M, `memory_limit` ≥ 256M (o processamento de imagem usa o limite de memória de imagem do WordPress).
- [ ] Uploads **sem listagem de pasta**: `curl -I https://SITE/wp-content/uploads/AAAA/MM/` devolve 403 (ou 404), nunca a lista de arquivos.

## 2. Conflitos a conferir ANTES de ativar

- [ ] Página `/agenda/` já existente (WordPress, Elementor ou The Events Calendar): decidir o que acontece com ela. O plugin responde em `/agenda/…` por regras de reescrita.
- [ ] **The Events Calendar** (rotas `/events/`, `/agenda/` se configurado assim): não desativar nem apagar sem autorização; só conferir se as rotas colidem.
- [ ] **Elementor Theme Builder** (`template_include`): abrir `/agenda/` depois de ativar e ver se o cabeçalho/rodapé do tema aparecem e se o CSS do plugin (`agenda.css`) não é engolido.
- [ ] **AIOSEO**: sitemap (o plugin usa o sitemap do núcleo; se o AIOSEO o substitui, os eventos ficam fora até configurar), títulos e descrições (o plugin já sai de cena quando o AIOSEO está ativo: filtro `agenda_maisblog_aioseo_ativo`).
- [ ] **Colação do banco**: buscar "festa junina" e "Sao Joao" e confirmar que a busca ignora acento; se não ignorar, registrar como limitação conhecida.

## 3. Gerar o zip

- [ ] Zip **sem** `tests/`, `vendor/`, `.wp-env.json`, `phpunit.xml.dist`, `composer.json`, `composer.lock`, `node_modules/` e arquivos de editor. Feito quando: a pasta no zip tem só `agenda-maisblog.php`, `includes/`, `templates/` e `assets/`.
- [ ] Conferir a versão no cabeçalho do plugin (`0.3.0`) e em `AGENDA_MAISBLOG_VERSAO`.

## 4. Instalar e ativar

- [ ] Enviar o zip em Plugins › Adicionar novo › Enviar (ou por SFTP) e **ativar**.
- [ ] **Configurações › Links permanentes › Salvar** (recria as regras de reescrita).
- [ ] Abrir `/agenda/`, `/agenda/americana/`, `/agenda/santa-barbara-doeste/`, `/agenda/nova-odessa/`: carregam sem erro 404 nem aviso do PHP.

## 5. Configurações do plugin (Agenda › Configurações — só o dono vê)

- [ ] **E-mail** e **WhatsApp de contato** preenchidos (aparecem para quem precisa cancelar ou mudar um evento).
- [ ] **Cabeçalho do IP real**: descobrir qual a Hostinger envia. Colocar numa página temporária (apagar depois) um `var_dump` de `$_SERVER['REMOTE_ADDR']`, `HTTP_X_FORWARDED_FOR`, `HTTP_CF_CONNECTING_IP`, `HTTP_X_REAL_IP`, abrir do celular fora do Wi-Fi e comparar com o IP de verdade. Escolher o cabeçalho **só se o servidor o sobrescreve** (senão o visitante o forja e burla os limites de uso). Na dúvida, deixar `REMOTE_ADDR`.

## 6. Cache, cron e e-mail

- [ ] **LiteSpeed Cache** (o site saiu do WP Rocket; hoje é LiteSpeed da Hostinger com Cloudflare na frente). O plugin fala com o LiteSpeed sozinho, sem configurar nada: páginas pessoais, `.ics` e 404 da agenda vão como "não guardar"; lista, cidades, evento e local levam a tag `agenda` e valem até a meia-noite; aprovar/cancelar/lixeira e a tarefa diária limpam a tag. **Limpar tudo** (LiteSpeed Cache › Limpar tudo) depois de ativar. Feito quando: `curl -sI https://SITE/agenda/entrar/` **não** traz `x-litespeed-cache: hit`; `curl -sI https://SITE/agenda/` traz `x-litespeed-tag` com `agenda` (se o cabeçalho de depuração estiver ligado) e, na 2ª chamada, `hit`; aprovar um evento e ele aparecer em `/agenda/` na hora.
- [ ] **Otimizações do LiteSpeed** (minificar/combinar CSS/JS, carregar CSS de forma assíncrona, lazy load, "Guest Mode"): abrir `/agenda/` e uma página de evento deslogado e conferir que o visual bate com o logado (o `agenda.css` não pode sumir nem chegar atrasado) e que o "Copiar link" funciona. Se quebrar, excluir `agenda.css`/`agenda.js` da otimização.
- [ ] **Cloudflare**: hoje responde `cf-cache-status: DYNAMIC` no HTML (não guarda páginas). Se alguém ligar "Cache Everything" ou APO, as páginas pessoais precisam de regra de bypass para `/agenda/entrar*`, `/agenda/enviar*`, `/agenda/meus-eventos*` e `*/ics/`; anotar isso aqui se mudar.
- [ ] **Cron**: `define( 'DISABLE_WP_CRON', true );` no `wp-config.php` e **cron do sistema de hora em hora** (`wget -q -O - https://SITE/wp-cron.php?doing_wp_cron >/dev/null 2>&1`). Feito quando: o evento `agenda_maisblog_diario` aparece como executado na última hora (WP Crontrol ou `wp cron event list`).
- [ ] **WP Mail SMTP** entregando: mandar um e-mail de teste do próprio plugin de SMTP para uma caixa externa (Gmail) e conferir que **não** cai em spam. Sem isso, o código de acesso (login sem senha) não chega e ninguém consegue enviar evento.

## 7. Papéis, acessos e segurança

- [ ] **Lista de curadores** definida pelo dono (quem recebe os e-mails de revisão e pode aprovar). Criar os usuários com o papel `agenda_curador`.
- [ ] A capacidade **`agenda_patrocinio` só no usuário do dono** (nunca num papel). Feito quando: só o dono vê a caixa "Patrocínio e destaque" e o menu "Configurações"; um curador e um administrador sem a cap **não** veem.
- [ ] **2FA da equipe** com **Wordfence Login Security**: instalar **só com autorização**, exigir para `administrator`, `editor` e `agenda_curador`. O organizador não usa senha (acesso por código de 6 dígitos por e-mail), então não entra nessa regra.
- [ ] **Texto do aviso de privacidade** revisado pelo dono (o que é guardado, por quanto tempo, como pedir a exclusão).

## 8. Teste de fumaça (o roteiro ao vivo)

Fazer com um e-mail de teste, em celular (375 px) e em computador:

1. [ ] Entrar por **código no e-mail** → completar o perfil.
2. [ ] **Enviar um evento com foto** (JPG de celular, foto em pé) → aparece como pendente para os curadores e chega o e-mail de confirmação.
3. [ ] Curador **aprova** → evento no ar em `/agenda/`, na cidade certa, com a foto; o e-mail de aprovação sai; o cache foi limpo.
4. [ ] Outro envio → curador **rejeita com motivo** → e-mail ao organizador, evento fora do ar.
5. [ ] **Evento pago/patrocinado** fica invisível (nem na lista nem nos e-mails) para um curador comum; só o dono o vê e o aprova.
6. [ ] **.ics**: baixar de um evento e abrir no Google Calendar (data e hora certas, em horário de Brasília).
7. [ ] **Grade mensal e semanal** (`?visao=mes`, `?visao=semana`): eventos nos dias certos, navegação funciona, "+N mais" abre o dia.
8. [ ] **Destaque**: marcar um evento como destaque da cidade e outro como regional; aparecem no topo, com selo "Patrocinado"/"Destaque", no máximo 3.
9. [ ] Compartilhar (copiar link) e o **JSON-LD** do evento (Teste de Resultados Ricos do Google) sem erro.
10. [ ] Rodar o **evento diário** (`agenda_maisblog_diario`, inclui o lembrete de pendentes) à mão e conferir que o restrito só aparece para o dono.

## 9. Depois do lançamento (só com autorização)

- [ ] **Migração do evento existente** (o que está no The Events Calendar) para a nova agenda, e **desativação do The Events Calendar**: só com autorização do dono, e só depois de a nova agenda estar no ar e conferida.
- [ ] Mandar o sitemap ao Google Search Console e conferir indexação das páginas de evento.
- [ ] **Prazos LGPD**: criar lembretes para as rotinas de limpeza — contas nunca usadas em **24 meses** e eventos/envios antigos em **12 meses** — com data contada a partir do dia do lançamento. Registrar as datas no `docs/CHECKPOINT.md`.
- [ ] Combinar com o dono o ritual semanal de curadoria (quem olha a fila "Pendentes" e em quanto tempo).

## Plano de volta

Desativar o plugin (a agenda some, nenhum dado se perde); se algo grave, restaurar o backup do passo 0. Eventos, locais e usuários ficam no banco e voltam quando o plugin é reativado.
