# Home: trocar o carrossel por um destaque único (2026-12-18)

Pedido do Danillo: a área grande do topo da home deve mostrar a matéria mais importante do momento,
não um carrossel. Os 2 cards da direita devem mostrar as matérias mais novas, para ficarem atualizados.

## Regra nova
- **Destaque (1 post):** o post fixado (sticky) mais recente, se houver; senão, o post publicado mais recente.
- **Direita (2 posts):** os 2 posts publicados mais recentes que não são o destaque.
- **"Recentes" (seção abaixo):** continua excluindo os 3 acima (já funciona via `recentes_ids($destaque)`).

## Arquivos
- `wordpress/maisblog-home/includes/Home.php`
- `wordpress/maisblog-home/assets/home.css`
- `wordpress/maisblog-home/tests/TestHome.php`
- `wordpress/maisblog-home/maisblog-home.php` (versão → 1.1.0, no cabeçalho e em `MAISBLOG_HOME_VERSAO`)
- `wordpress/maisblog-home/assets/carrossel.js`: deixar de carregar (não apagar o arquivo; só não registrar/enfileirar)

## Passos
1. `destaque_ids()`: passar a devolver 3 IDs = [1 sticky mais recente OU o mais novo] + [2 mais novos fora o 1º].
   Pegue no máximo 1 sticky (`posts_per_page => 1`). Sem repetição.
2. Em `home()`: trocar `self::carrossel( array_slice( $destaque, 0, 4 ) )` por um novo `self::destaque_unico( $destaque[0] )`
   e `$lado = array_slice( $destaque, 1, 2 )`. Manter a estrutura `.mbh-dest` > [destaque] + `.mbh-dp` (cards).
3. `destaque_unico( int $id )`: um `<section class="mbh-car mbh-car--unico" aria-labelledby="mbh-t-dest">` com o H2 sr-only "Destaques"
   e o mesmo miolo visual do slide atual (foto com `self::imagem( $id, 'large', ..., true )` com prioridade de carga, selo, meta, H3 com link `mbh-cobre`,
   resumo, "Ler notícia →"). Reaproveitar as classes `.mbh-slide*` para o visual ficar idêntico ao slide 1 de hoje, mas **sem**
   `aria-roledescription`, sem "1 de 1", sem setas/pontos/pausa e **sem** enfileirar `maisblog-home-car`.
   Use `<article>` em vez de `<li>` (sem `<ul>` trilho), e ajuste o CSS para que `.mbh-car--unico` não dependa do trilho com scroll horizontal
   (sem overflow-x, foto 16:9 e corpo embaixo, como hoje; altura igual à coluna dos 2 cards no desktop ≥1024px).
   Remover a função `carrossel()` e `slide_destaque()` se ficarem sem uso (mova o miolo para `destaque_unico`).
4. Testes PHPUnit: substituir os testes do carrossel por:
   - destaque único renderiza 1 post e nenhum `mbh-car__ponto`/`aria-roledescription="carrossel"`;
   - post sticky vira o destaque mesmo sendo mais antigo; com 2 stickies, vence o mais recente;
   - sem sticky, o destaque é o mais novo; a direita tem os 2 seguintes; nenhum repete na seção de recentes;
   - `maisblog-home-car` NÃO é enfileirado.
   Rodar `vendor/bin/phpunit` dentro de `wordpress/maisblog-home` — tudo verde antes de publicar.
5. Publicar no site pelo mesmo caminho do deploy anterior (Novamira, ver `docs/superpowers/plans/2026-12-15-home-nova.md`
   passo "Subir o plugin por Novamira (base64 + SHA-1 sem CRLF)"). Conferir o SHA-1 de cada arquivo no servidor.
   Limpar o cache da página (se houver plugin de cache/CDN, purgar a home).
6. Fixar o post **6760** ("Natal em Americana e região 2026") via REST: `POST /wp-json/wp/v2/posts/6760` com `{"sticky": true}`
   (credenciais WP_USER / WP_APP_PASSWORD do `.env`; nunca imprimir).
7. Verificar ao vivo: buscar o HTML de https://maisblog.com.br/ e confirmar: destaque = 6760; direita = 6784 e 6778;
   nenhum `mbh-car__ponto`; nenhum `carrossel.js` no HTML. Se possível, captura em 1366px e 390px para revisar o layout.
8. Commit local na branch atual (`feature/agenda-maisblog`) só com os arquivos do plugin e este plano. Não dar push.

## Restrições
- Mexer só no plugin `maisblog-home` e no post 6760 (sticky). Nada de Coolify/n8n/outros plugins.
- Não imprimir chaves do `.env`.
