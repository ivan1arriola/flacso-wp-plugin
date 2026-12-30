<?php
require __DIR__ . '/support/panel-wordpress.php';

// Paridad: si la API suma un campo, el formulario lo muestra o alguien decide que no.
foreach (['cohortes', 'ediciones'] as $entity) {
    $shown = [];
    foreach (FLACSO_Panel_Forms::sections($entity) as $section) {
        $shown = array_merge($shown, array_keys($section['campos']));
    }
    if ($entity === 'ediciones') {
        $shown[] = 'coordinacion_academica'; // Casilla «Coordina» de cada docente.
    }
    $expected = array_merge(array_diff(FLACSO_Academic_Repository::definition($entity)['fields'], FLACSO_Panel_Forms::NOT_SHOWN[$entity]), ['estado_publicacion']);
    sort($shown);
    sort($expected);
    panel_assert($shown === $expected, "{$entity}: faltan o sobran " . implode(', ', array_merge(array_diff($expected, $shown), array_diff($shown, $expected))));
}

add_test_post(1, 'oferta-academica', 'Maestría de prueba');
add_test_post(4, 'seminario', 'Seminario de prueba');
add_test_post(80, 'docente', 'Ana Prueba');
add_test_post(81, 'docente', 'Ana Prueba');
add_test_post(82, 'docente', 'Beto "Ejemplo" <b>', [], 'draft');
add_test_post(90, 'tabla-precio', 'Tabla general');
$team = ['nombre' => 'Coordinación', 'descripcion' => '', 'importancia' => '1', 'docentes' => [['id' => 80, 'rol' => 'Dirección', 'correo' => 'interno@example.org', 'carta' => '1'], ['id' => 777, 'rol' => '']]];
add_test_post(10, 'cohorte', 'Maestría de prueba — Cohorte IX', ['oferta_academica_id' => 1, 'numero' => 9, 'fecha_inicio' => '2027-03-15', 'estado' => 'planificada', 'tabla_precio_id' => 55, 'equipos' => [$team], 'carta_info_extra_html' => '<p>Beca</p>']);
add_test_post(20, 'edicion', 'X', ['seminario_id' => 4, 'fecha_inicio' => '2027-02-10', 'docentes' => [82, 80], 'coordinacion_academica' => [80], 'mostrar_en_formulario' => '']);
add_test_post(21, 'edicion', 'X', ['seminario_id' => 4, 'fecha_inicio' => '2027-05-10']);

$html = static function (string $entity, array $record): string {
    FLACSO_Panel_Forms::load_people($record);
    ob_start();
    FLACSO_Panel_Forms::render($entity, $record);
    FLACSO_Panel_Forms::render_people();
    return (string) ob_get_clean();
};
$cohort = $html('cohortes', FLACSO_Panel_Data::record('cohortes', 10));
panel_assert(str_contains($cohort, '<option value="Ana Prueba (80)" data-id="80">') && str_contains($cohort, '<option value="Ana Prueba (81)" data-id="81">'), 'dos personas con el mismo nombre se distinguen');
panel_assert(str_contains($cohort, 'value="Persona no disponible"') && str_contains($cohort, 'data-id="777"'), 'una persona borrada se conserva en la lista');
panel_assert(str_contains($cohort, 'data-k="carta" value="1"'), 'conserva la marca de carta del integrante');
panel_assert(str_contains($cohort, 'Tabla no disponible (55)'), 'conserva una tabla de precios que ya no está');
panel_assert(str_contains($cohort, 'Beto &quot;Ejemplo&quot; &lt;b&gt; (no publicado)'), 'escapa nombres y avisa lo no publicado');
panel_assert(preg_match('/id="numero"[^>]* required[^>]*value="9"/', $cohort) === 1, 'número obligatorio con su valor');
foreach (['cohortes' => $cohort, 'ediciones' => $html('ediciones', FLACSO_Panel_Data::record('ediciones', 20))] as $entity => $form) {
    preg_match_all('/ id="([^"]+)"/', $form, $ids);
    panel_assert(count($ids[1]) === count(array_unique($ids[1])), "{$entity}: no repite identificadores");
    preg_match_all('/<label for="([^"]+)"/', $form, $labels);
    panel_assert(!array_diff($labels[1], $ids[1]), "{$entity}: cada etiqueta apunta a un control");
    panel_assert(!str_contains($form, '—'), "{$entity}: sin raya en los textos");
}
$edition = $html('ediciones', FLACSO_Panel_Data::record('ediciones', 20));
$checked = static fn(string $form): bool => preg_match('/data-field="mostrar_en_formulario"[^>]*checked/', $form) === 1;
panel_assert(!$checked($edition), 'respeta una edición oculta de los formularios');
panel_assert($checked($html('ediciones', FLACSO_Panel_Data::record('ediciones', 21))), 'sin dato guardado se muestra, como en el sitio');
panel_assert(strpos($edition, 'value="Beto') < strpos($edition, 'value="Ana Prueba (80)"'), 'respeta el orden de docentes');
panel_assert(substr_count($edition, 'data-k="coordina" checked') === 1, 'marca a quien coordina');
$blank = $html('cohortes', FLACSO_Panel_Forms::blank('cohortes', 1));
panel_assert(str_contains($blank, "<option value=\"draft\" selected='selected'>") && str_contains($blank, "<option value=\"1\" selected='selected'>Maestría de prueba"), 'un alta nace en borrador y con su oferta');

$orphan = $html('cohortes', ['oferta_academica_id' => 999] + FLACSO_Panel_Data::record('cohortes', 10));
panel_assert(str_contains($orphan, "<option value=\"999\" selected='selected'>No disponible (999)"), 'una oferta borrada no se muestra como si fuera otra');
panel_assert(!str_contains($cohort, 'id="fecha_fin"') && str_contains($html('cohortes', ['fecha_fin' => '2020-01-01'] + FLACSO_Panel_Data::record('cohortes', 10)), 'id="fecha_fin"'), 'una fecha de fin vieja se muestra: si no, impediría guardar');
panel_assert(str_contains($edition, 'cierra 10 días') && str_contains($html('ediciones', (static function (): array { $GLOBALS['meta'][20]['dias_cierre_post_inicio'] = '3'; return FLACSO_Panel_Data::record('ediciones', 20); })()), 'cierra 3 días'), 'el plazo propio de la edición');
$GLOBALS['meta'][10]['equipos'] = [['rol' => 'Tutoría', 'docentes' => [80]]];
$old = FLACSO_Panel_Data::record('cohortes', 10)['equipos'];
panel_assert($old[0]['nombre'] === 'Tutoría' && $old[0]['docentes'][0]['id'] === 80, 'lee equipos guardados con el formato anterior');

// Guardar desde la API conserva el título interno que ordena el listado de WordPress.
$saved = FLACSO_Academic_Repository::save('cohortes', ['modalidad' => 'virtual'], 10);
panel_assert(!is_wp_error($saved) && get_the_title(10) === 'Maestría de prueba — Cohorte IX', 'el título interno conserva la oferta: ' . get_the_title(10));
$created = FLACSO_Academic_Repository::save('cohortes', ['numero' => '10', 'oferta_academica_id' => '1', 'tabla_precio_id' => '0', 'instancias_presenciales' => false, 'estado_publicacion' => 'draft']);
panel_assert(!is_wp_error($created) && $created['estado_publicacion'] === 'draft', 'crea con los valores que envía el formulario');

$new = FLACSO_Academic_Repository::save('ediciones', ['seminario_id' => '4', 'fecha_inicio' => '2028-02-10', 'preinscripcion_habilitada' => false]);
panel_assert(!is_wp_error($new), 'crea la edición: ' . ($new->message ?? ''));
panel_assert($new['preinscripcion']['abierta'] === false, 'una edición nueva nace cerrada');

echo "OK panel forms: paridad con la API, personas, tablas y altas\n";
