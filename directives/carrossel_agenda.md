# Diretiva: Carrossel semanal da Agenda (Instagram)

## Objetivo
Toda quinta às 9h, montar o carrossel de Instagram com os eventos da Agenda da Comunidade da
semana (quinta a quarta) e entregá-lo no Telegram: álbum de slides + legenda pronta. O Danillo
baixa, confere e publica à mão no Instagram. Nada é postado automaticamente e não há custo de
API paga (só Pillow, sem IA).

---

## Entradas
Rota do plugin WP `agenda-maisblog` (versão **0.3.18 ou superior**):

`GET /wp-json/agenda/v1/semana?de=YYYY-MM-DD&ate=YYYY-MM-DD`

- Autenticação: Basic com a Application Password do WP (`WP_USER` / `WP_APP_PASSWORD`), de um
  usuário com a capacidade `agenda_curar`.
- Janela: `janela(hoje)` em `run_carrossel_semanal.py` = a quinta (hoje, se for quinta; senão a
  próxima) até a quarta seguinte (+6 dias).
- Resposta: `{ok, de, ate, eventos: [...]}` com data(s), horário, local, cidade, foto e nível de destaque.

---

## Scripts (`execution/`)
| Script | Papel |
|---|---|
| `carrossel_agenda.py` | `organizar()` agrupa eventos em slides (capa, listas por dia, "Em cartaz", chamada final) e `legenda()` monta o texto e as hashtags. Lógica pura, sem rede. |
| `carrossel_desenho.py` | `desenhar()` renderiza cada slide em JPEG (até 1 MB) com Pillow (fotos, logo, cores da marca). |
| `run_carrossel_semanal.py` | Orquestra: janela, rota, organizar, desenhar, enviar o álbum e a legenda ao Telegram (`telegram_notify.cmd_send_carrossel`). |
| `telegram_bot.py` | Trata o botão `agsem:regen` (ver abaixo). |

Os JPEGs ficam em `.tmp/carrossel/<data da quinta>/` (regenerável, nunca commitar).

---

## Saída
Álbum de documentos (JPEG até 1 MB, sem recompressão do Telegram) no Telegram, a legenda e uma mensagem com o botão
**[🔄 Gerar de novo]** (callback `agsem:regen:YYYY-MM-DD`, com a quinta da janela enviada; sem data, `agsem:regen`
gera a janela atual). O bot valida a data (YYYY-MM-DD estrito; inválida = sem data) e chama
`run_carrossel_semanal.py --de YYYY-MM-DD`, que usa a janela de/de+6 sem ajuste de quinta, para
refazer a MESMA semana da mensagem. Os logs do filho vão para o log do container.

## Botão [Gerar de novo] e trava
- O clique responde "🔄 Gerando o carrossel de novo…" e dispara `run_carrossel_semanal.py` em
  background. O botão não some: dá para regerar quantas vezes precisar (por exemplo, depois de
  publicar um evento novo na agenda).
- Trava em `.tmp/carrossel.lock`. O `main()` a cria no início e a remove no `finally`. Com trava
  de menos de 10 min, o botão responde "Já estou gerando, aguarde." e o script, se for chamado
  (cron), registra no log e sai com 0 sem gerar. Trava com mais de 10 min é considerada
  esquecida (crash) e ignorada.

---

## Casos de borda
- **Semana vazia:** avisa no Telegram "Agenda de dd/mm a dd/mm vazia" e termina com 0. Não gera imagens.
- **Rota fora do ar / 401 / 404:** aviso no Telegram com o status HTTP e saída 1. Conferir se o
  plugin está em 0.3.18+ e se a Application Password é de usuário com `agenda_curar`.
- **Foto inacessível ou gigante:** o download é limitado em tamanho e tempo; a foto problemática
  é trocada por fundo de cor e o carrossel segue. Uma foto ruim nunca aborta a geração.
- **Lotação:** no máximo 10 slides (limite do álbum do Telegram): capa + até 8 listas + chamada.
  Cada lista leva até 3 itens. Quando não cabe, o corte vem pelo fim da semana (dias mais
  distantes saem primeiro) e a legenda ganha "…e mais N no site".
- **Regra de "Em cartaz":** evento em 3 ou mais dias da janela, ou em 2 dias próximos (até 3 de
  diferença) que já tenha começado antes da janela, vai para a seção "EM CARTAZ" e não é repetido
  nos dias. "Em cartaz" tem prioridade na lotação.
- **Falha ao desenhar ou enviar:** qualquer exceção vira aviso no Telegram (texto escapado) e saída 1.

---

## Rodar à mão
```bash
python execution/run_carrossel_semanal.py
```
Roda sempre para a próxima janela quinta-quarta. Se houver `.tmp/carrossel.lock` com menos de
10 minutos, apague-o ou espere. Testes: `python -m pytest tests/test_carrossel_*.py -v`.

## Onde ajustar o horário
No arquivo `crontab` da raiz, linha do carrossel (`0 9 * * 4`: minuto, hora, dia do mês, mês,
dia da semana; 4 = quinta). O cron roda dentro do container do Coolify, então a mudança só vale
depois de novo deploy (autorizado pelo Danillo).
