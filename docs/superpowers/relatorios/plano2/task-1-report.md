# Task 1 report

Built: EventoDados (normalizar/validar/gravar/estado/diferencas/tocar/versao), Admin\Avisos (transient agenda_avisos_{user}_{post}), EventoMetabox/LocalMetabox delegating, Plugin hooks Avisos::mostrar once, Tipos meta (_agenda_origem, _agenda_revisao, _agenda_edicao_pendente), tests/SaiuException.php shared. Log: cadastrado_por_curador => ['enviado_por' => bool]; editado => diferencas() (personal fields as ['alterado'=>true]).

TDD: RED (`$T --filter 'TestEventoDados|TestAvisos|TestEventoMetabox|TestLocais'`): 20 errors (class Avisos not found) + 1 failure (log still carried name/contact). GREEN: full suite `OK (220 tests, 877 assertions)` (207 old + 13 new).
Mutation checks (temporarily removed, then restored): personal masking in diferencas, array_key_exists guard in gravar, esc_html in Avisos -> 3 tests failed as expected.

Notes: normalizar() unchanged (always includes personal keys as ''), so the curador form flow behaves as before; callers that must preserve enviado_por (organizer edits, Task 12) must unset those keys before gravar(). Avisos::mostrar no longer restricts to agenda_local posts (post id or 0). gravar() now always calls tocar() (also on draft saves).
Click-through: none required (admin notices keep same markup; worth checking one error notice on an event edit screen).
