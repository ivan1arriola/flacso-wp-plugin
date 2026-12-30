<?php
require __DIR__ . '/support/panel-wordpress.php';

$cohort = static fn(int $offer, int $number, string $start, array $more = []): array => $more + ['oferta_academica_id' => $offer, 'numero' => $number, 'fecha_inicio' => $start, 'estado' => 'planificada', 'tabla_precio_id' => 90];
$edition = static fn(int $seminar, string $start, array $more = []): array => $more + ['seminario_id' => $seminar, 'fecha_inicio' => $start, 'anio' => (int) substr($start, 0, 4), 'estado' => 'planificada', 'tabla_precio_id' => 91, 'docentes' => [80], 'preinscripcion_habilitada' => false];

add_test_post(1, 'oferta-academica', 'Maestría de prueba');
add_test_post(2, 'oferta-academica', 'Ámbito y ciudad');
add_test_post(3, 'oferta-academica', 'Oferta borrada', [], 'trash');
add_test_post(4, 'seminario', 'Seminario de prueba');
add_test_post(10, 'cohorte', 'X', $cohort(1, 8, '2025-03-01', ['estado' => 'en_curso']));
add_test_post(11, 'cohorte', 'X', $cohort(1, 9, '2027-03-15', ['preinscripcion_habilitada' => true]));
add_test_post(12, 'cohorte', 'X', $cohort(2, 1, '', ['anio_inicio' => 2028, 'tabla_precio_id' => '']));
add_test_post(13, 'cohorte', 'X', $cohort(1, 7, '2027-02-01', ['estado' => 'cancelada']));
add_test_post(14, 'cohorte', 'X', $cohort(1, 6, '2026-12-30'));
add_test_post(15, 'cohorte', 'X', $cohort(1, 5, '2026-12-29', ['tabla_precio_id' => '']));
add_test_post(16, 'cohorte', 'X', $cohort(1, 99, '2027-01-01'), 'trash');
add_test_post(20, 'edicion', 'X', $edition(4, '2027-02-10', ['docentes' => [], 'es_gratuito' => true, 'tabla_precio_id' => '']));
add_test_post(21, 'edicion', 'X', $edition(4, '2026-05-10'));
add_test_post(22, 'edicion', 'X', $edition(4, '2026-12-20'));

$ids = static fn(array $items): array => array_column($items, 'id');
$home = FLACSO_Panel_Data::home();
panel_assert($ids($home['proximos']) === [14, 20, 11], 'próximos: desde hoy inclusive, por fecha, sin canceladas, pasadas ni papelera');
panel_assert($home['proximos'][1]['padre'] === 'Seminario de prueba' && $home['proximos'][1]['entidad'] === 'ediciones', 'cada comienzo dice de qué es');
panel_assert($home['abiertas'] === ['ofertas' => 1, 'seminarios' => 0], 'preinscripciones abiertas por tipo');
$missing = array_column($home['incompletos'], 'faltan', 'id');
panel_assert($missing === [12 => ['fecha de inicio', 'tabla de precios'], 20 => ['docentes']], 'incompletos: nombra lo que falta, sin pedir tabla a lo gratuito ni reclamar lo que ya empezó');

$offers = FLACSO_Panel_Data::parents('ofertas');
panel_assert(array_column($offers, 'nombre') === ['Ámbito y ciudad', 'Maestría de prueba'], 'orden alfabético sin distinguir tildes, sin papelera');
panel_assert($offers[1]['ultima']['id'] === 11, 'la más reciente es la de inicio posterior');
add_test_post(17, 'cohorte', 'X', $cohort(1, 10, '2028-03-15'));
$offer = FLACSO_Panel_Data::parents('ofertas')[1];
panel_assert($offer['ultima']['id'] === 17 && $offer['abierta'] === true, 'cuenta como abierta aunque la cohorte abierta no sea la última');
unset($GLOBALS['posts'][17]);
panel_assert(FLACSO_Panel_Data::parents('ofertas')[0]['abierta'] === false, 'sin cohorte abierta');
panel_assert(FLACSO_Panel_Data::parents('seminarios')[0]['ultima']['id'] === 20, 'edición más reciente');
panel_assert($ids(FLACSO_Panel_Data::children('cohortes', 1)) === [11, 13, 14, 15, 10], 'cohortes de una oferta, la más reciente primero');
panel_assert(FLACSO_Panel_Data::children('cohortes', 0) === [], 'sin oferta no lista todas');

panel_assert(FLACSO_Panel_Data::record('cohortes', 11)['numero'] === 9, 'lee un registro');
foreach ([['cohortes', 16, 'en la papelera'], ['cohortes', 20, 'de otro tipo'], ['cohortes', 999, 'inexistente'], ['cohortes', 0, 'sin id']] as [$entity, $id, $case]) {
    panel_assert(FLACSO_Panel_Data::record($entity, $id) === null, "no abre un registro {$case}");
}

panel_assert(FLACSO_Panel_Data::start(['fecha_inicio' => '2027-03-05', 'precision_fecha_inicio' => 'dia']) === '5/3/2027', 'comienzo con día');
panel_assert(FLACSO_Panel_Data::start(['fecha_inicio' => '2027-03-05', 'precision_fecha_inicio' => 'mes']) === '3/2027', 'comienzo por mes');
panel_assert(FLACSO_Panel_Data::start(['fecha_inicio' => '2027-03-05', 'precision_fecha_inicio' => 'anio']) === '2027', 'comienzo por año');
panel_assert(FLACSO_Panel_Data::start(['fecha_inicio' => '', 'anio_inicio' => 2028]) === '2028', 'solo se conoce el año');
panel_assert(FLACSO_Panel_Data::start(['fecha_inicio' => '']) === '', 'sin dato');

$block = static fn(string $entity, int $id): string => FLACSO_Panel_Data::registration_block($entity, FLACSO_Panel_Data::record($entity, $id));
panel_assert($block('cohortes', 11) === '' && $block('ediciones', 20) === '', 'se puede abrir lo que está por comenzar');
panel_assert($block('cohortes', 13) === 'No se puede abrir porque está cancelada.', 'no ofrece abrir una cohorte cancelada');
panel_assert($block('ediciones', 21) === 'El plazo venció el 20/5/2026.', 'no ofrece abrir una edición vencida: cerraría a las demás');
$GLOBALS['meta'][20]['estado'] = 'cancelada';
panel_assert(str_contains($block('ediciones', 20), 'cancelada'), 'ni una edición cancelada');
$GLOBALS['meta'][20]['estado'] = 'planificada';
$GLOBALS['meta'][20]['fecha_inicio'] = '';
panel_assert($block('ediciones', 20) === 'No se puede abrir sin fecha de inicio.', 'ni una edición sin fecha');

$GLOBALS['posts'][11]->post_status = 'draft';
panel_assert($block('cohortes', 11) === 'No aparece en el portal hasta que la publiques y guardes.', 'ni un borrador: cerraría a la que está publicada');
panel_assert(FLACSO_Panel_Data::home()['abiertas']['ofertas'] === 0 && !FLACSO_Panel_Data::parents('ofertas')[1]['abierta'], 'un borrador abierto no cuenta como preinscripción abierta');
$GLOBALS['posts'][11]->post_status = 'publish';
panel_assert($block('cohortes', 14) === 'No aparece en el portal porque ya está publicada Cohorte IX, que es más nueva.', 'ni una cohorte anterior: el portal solo ofrece la última publicada');
$GLOBALS['posts'][11]->post_status = 'draft';
panel_assert($block('cohortes', 14) !== '', 'la cancelada publicada también cuenta como más nueva');

// Gestión web: solo lo que tiene asignado. La API ya rechaza el resto.
$GLOBALS['posts'][11]->post_status = 'publish';
$GLOBALS['meta'][20]['fecha_inicio'] = '2027-02-10';
$GLOBALS['denied'] = [2, 12, 4, 20, 21, 22];
panel_assert($ids(FLACSO_Panel_Data::parents('ofertas')) === [1] && FLACSO_Panel_Data::names('ofertas') === [1 => 'Maestría de prueba'], 'lista y selector: solo la oferta asignada');
panel_assert(FLACSO_Panel_Data::parents('seminarios') === [] && FLACSO_Panel_Data::children('ediciones', 4) === [], 'sin seminarios asignados');
$home = FLACSO_Panel_Data::home();
panel_assert($ids($home['proximos']) === [14, 11] && $home['abiertas'] === ['ofertas' => 1, 'seminarios' => 0] && !array_intersect([12, 20], $ids($home['incompletos'])), 'inicio: solo lo asignado');
panel_assert(FLACSO_Panel_Data::record('cohortes', 12) === null && FLACSO_Panel_Data::record('ofertas', 2) === null && FLACSO_Panel_Data::record('cohortes', 11) !== null, 'no abre por dirección lo que no puede editar');
$GLOBALS['denied'] = [];

// Más de 200 registros: el repositorio pagina.
for ($i = 1000; $i < 1250; $i++) {
    add_test_post($i, 'cohorte', 'X', $cohort(2, $i - 999, '2020-01-01', ['estado' => 'finalizada']));
}
panel_assert(count(FLACSO_Panel_Data::children('cohortes', 2)) === 251, 'reúne todas las páginas');

echo "OK panel data: inicio, listados, fichas y bloqueo de preinscripción\n";
