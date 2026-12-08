# Task 3 report - Motor de recorrência

Implemented `includes/Recorrencia.php` (pure PHP, DateTimeImmutable in given tz) and `tests/TestRecorrencia.php` (12 tests, all brief tests + validar(), "nenhuma data", invalid inputs).

TDD: RED - `phpunit --filter TestRecorrencia`: 12 tests, 10 errors/2 failures ("Class MaisBlog\Agenda\Recorrencia not found"). GREEN - full suite: OK (27 tests, 88 assertions).

Ruling 1 decision: occurrence-based comparison cannot satisfy the brief (first weekly occurrence is Thu 2026-12-03; ate 2027-12-02 would have last occurrence Thu 2027-12-02 <= 2027-12-03, so it would pass, but brief says throw). Chosen: window check `ate <= de + 12 months` for semanal/mensal (2027-12-01 passes, 2027-12-02 throws), plus occurrence check (date-level, last <= first + 12 months) applied to all types (matters for avulsas).

Extras: output sorted + deduped by inicio; cross-midnight fim; ordem -1 via "last <weekday> of this month"; Portuguese messages for invalid input.
Concerns: none.
