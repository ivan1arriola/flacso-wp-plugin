<?php
require __DIR__ . '/support/panel-wordpress.php';

// Paridad: si la API suma un campo, el formulario lo muestra o alguien decide que no.
foreach (['cohortes', 'ediciones', 'seminarios'] as $entity) {
    $shown = [];
    foreach (FLACSO_Panel_Forms::sections($entity) as $section) {
        $shown = array_merge($shown, array_keys($section['campos']));
    }
    if ($entity === 'ediciones') {
        $shown[] = 'coordinacion_academica'; // Casilla «Coordina» de cada docente.
    }
    $expected = array_merge(array_diff(FLACSO_Academic_Repository::definition($entity)['fields'], FLACSO_Panel_Forms::NOT_SHOWN[$entity]), ['estado_publicacion'], $entity === 'seminarios' ? ['nombre', 'imagen_id'] : []);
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
panel_assert(preg_match('/id="cohortes_numero"[^>]* required[^>]*value="9"/', $cohort) === 1, 'número obligatorio con su valor');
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
panel_assert(!str_contains($cohort, 'id="cohortes_fecha_fin"') && str_contains($html('cohortes', ['fecha_fin' => '2020-01-01'] + FLACSO_Panel_Data::record('cohortes', 10)), 'id="cohortes_fecha_fin"'), 'una fecha de fin vieja se muestra: si no, impediría guardar');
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

// Seminario: lo que vale para todas las ediciones.
add_test_post(70, 'programa-academico', 'Programa de prueba');
add_test_post(71, 'attachment', 'Foto');
add_test_post(5, 'seminario', 'Seminario "A" & <b>', [
    'programa_academico_id' => 70, 'correo_seminario' => ['a@example.org', 'b@example.org'], 'creditos' => 4.5, '_thumbnail_id' => 71,
    'presentacion' => '<p>Hola</p>', 'objetivos_especificos' => ['Uno', 'Dos <em>x</em>'], 'composicion_academica' => [['titulo' => 'Unidad 1', 'contenido' => 'Texto']],
    '_seminario_forma_aprobacion' => '<p>Trabajo final</p>', '_seminario_acredita_maestria' => '1', '_seminario_presentacion_seminario' => 'Vieja', '_seminario_objetivo_general' => '',
]);
$record = FLACSO_Panel_Data::seminar(5);
panel_assert($record['heredados'] === ['forma_aprobacion', 'acredita_maestria'], 'marca solo lo que falta en el formato vigente y tiene texto en el anterior: ' . implode(',', $record['heredados']));
panel_assert($record['forma_aprobacion'] === '<p>Trabajo final</p>' && $record['presentacion'] === '<p>Hola</p>', 'muestra lo anterior sin pisar lo vigente');
panel_assert(get_post_meta(5, 'forma_aprobacion') === '', 'leer no guarda');
$GLOBALS['denied'] = [70, 6];
$form = $html('seminarios', $record);
panel_assert(str_contains($form, "<option value=\"70\" selected='selected'>Programa de prueba"), 'ofrece los programas aunque la persona no pueda editarlos');
panel_assert(FLACSO_Panel_Data::seminar(6) === null, 'un seminario ajeno no se abre');
$GLOBALS['denied'] = [];
panel_assert(str_contains($form, 'value="Seminario &quot;A&quot; &amp; &lt;b&gt;"'), 'escapa el nombre');
panel_assert(str_contains($form, "a@example.org\nb@example.org</textarea>"), 'un correo por línea');
panel_assert(preg_match('/data-field="acredita_maestria"[^>]*checked/', $form) === 1 && preg_match('/data-field="acredita_doctorado"[^>]*checked/', $form) === 0, 'casillas');
panel_assert(str_contains($form, 'data-field="imagen_id" value="71"') && str_contains($form, 'imagen-71.jpg'), 'imagen guardada');
panel_assert(substr_count($form, 'data-k="texto"') === 3 && strpos($form, '>Uno<') < strpos($form, '>Dos &lt;em&gt;'), 'objetivos en su orden, más la fila vacía de plantilla');
panel_assert(str_contains($form, 'data-k="titulo" value="Unidad 1"'), 'secciones académicas');
preg_match_all('/ id="([^"]+)"/', $form . $html('ediciones', FLACSO_Panel_Data::record('ediciones', 20)), $ids);
$repeated = array_diff(array_keys(array_filter(array_count_values($ids[1]), static fn(int $times): bool => $times > 1)), ['personas']);
panel_assert(!$repeated, 'seminario y edición juntos no repiten identificadores: ' . implode(', ', $repeated));
panel_assert(!str_contains($form, '—'), 'seminarios: sin raya en los textos');

$saved = FLACSO_Academic_Repository::save('seminarios', ['creditos' => '5'], 5);
panel_assert(!is_wp_error($saved) && (float) $saved['creditos'] === 5.0 && $saved['presentacion'] === '<p>Hola</p>' && $saved['objetivos_especificos'] === ['Uno', 'Dos <em>x</em>'] && $saved['imagen_id'] === 71 && $saved['nombre'] === 'Seminario "A" & <b>', 'guardar un dato no toca los demás');
$seminar_sections = FLACSO_Panel_Forms::sections('seminarios');
panel_assert(array_keys(end($seminar_sections)['campos']) === ['imagen_id', 'etiqueta_encabezado'] && key($seminar_sections) === 'Encabezado de la página', 'la etiqueta va al final, con la imagen, y no junto al nombre');
panel_assert(end($seminar_sections)['campos']['etiqueta_encabezado']['label'] === 'Etiqueta sobre el nombre', 'la etiqueta no se presenta como otro nombre');

$saved = FLACSO_Academic_Repository::save('seminarios', ['forma_aprobacion' => $record['forma_aprobacion'], 'acredita_maestria' => true, 'acredita_doctorado' => false, 'correo_seminario' => [], 'composicion_academica' => [['titulo' => 'U', 'contenido' => '']], 'imagen_id' => '0'], 5);
panel_assert(!is_wp_error($saved) && $saved['correo_seminario'] === [] && $saved['imagen_id'] === 0, 'acepta los formatos que envía el formulario: ' . ($saved->message ?? ''));
panel_assert(FLACSO_Panel_Data::seminar(5)['heredados'] === [], 'una vez guardado deja de ser un texto anterior');
$tagged = FLACSO_Academic_Repository::save('seminarios', ['etiqueta_encabezado' => 'Seminario de posgrado'], (int) $saved['id']);
panel_assert(!is_wp_error($tagged) && $tagged['etiqueta_encabezado'] === 'Seminario de posgrado' && !array_key_exists('denominacion', $tagged), 'la etiqueta se guarda y se lee con su nombre nuevo');
panel_assert(FLACSO_Academic_Repository::ignored_fields('seminarios', ['denominacion' => 'x']) === ['denominacion'], 'la API avisa que ignora el nombre viejo');
foreach (['nombre' => ['', 'required_name'], 'programa_academico_id' => ['0', 'invalid_parent'], 'correo_seminario' => [['malo'], 'invalid_seminar_email']] as $field => [$value, $code]) {
    panel_assert((FLACSO_Academic_Repository::save('seminarios', [$field => $value], 5)->code ?? '') === $code, "{$field}: la API responde {$code}");
}

// Posgrado del seminario: la lista de cada oferta es la única fuente.
add_test_post(2, 'oferta-academica', 'Diploma de prueba', ['colores_presentacion' => ['principal' => '#6B1FAD'], 'seminarios' => [['seminario_id' => 4, 'orden' => 0, 'caracter' => 'obligatorio', 'creditos_reconocidos' => 4], ['seminario_id' => 5, 'orden' => 1, 'caracter' => 'obligatorio', 'creditos_reconocidos' => 3]]]);
$GLOBALS['meta'][1]['colores_presentacion'] = ['principal' => 'red;}'];
$offer = static fn(int $id): int => FLACSO_Panel_Data::record('seminarios', $id)['oferta_academica_id'];
panel_assert($offer(5) === 2, 'lee el posgrado desde la lista de la oferta');
$form = $html('seminarios', FLACSO_Panel_Data::seminar(5));
panel_assert(preg_match('/<option value="2" data-color="#6b1fad" data-programa="0" selected/', $form) === 1 && str_contains($form, 'Hereda el color de <b>Diploma de prueba</b>'), 'muestra el posgrado elegido y su color');
panel_assert(!str_contains($form, 'red;}') && !str_contains($form, 'Seminario de prueba</option>'), 'un color inválido no llega a la página y otro seminario no es opción');
$saved = FLACSO_Academic_Repository::save('seminarios', ['oferta_academica_id' => '1'], 5);
panel_assert(!is_wp_error($saved) && $saved['oferta_academica_id'] === 1 && array_column(get_post_meta(2, 'seminarios'), 'seminario_id') === [4], 'pasar a otro posgrado lo saca del anterior y no toca a los demás');
panel_assert(get_post_meta(1, 'seminarios')[0] == ['seminario_id' => 5, 'orden' => 0, 'caracter' => 'obligatorio', 'creditos_reconocidos' => 3], 'conserva carácter y créditos');
panel_assert(!isset($GLOBALS['meta'][5]['oferta_academica_id']), 'no guarda una segunda copia');
FLACSO_Academic_Repository::save('seminarios', ['creditos' => '2'], 5);
panel_assert($offer(5) === 1, 'guardar otro dato no cambia el posgrado');
foreach (['4', '999', '70'] as $wrong) {
    $result = FLACSO_Academic_Repository::save('seminarios', ['oferta_academica_id' => $wrong], 5);
    panel_assert(is_wp_error($result) && $result->data['field'] === 'oferta_academica_id' && $offer(5) === 1, "no acepta {$wrong}: no es un posgrado");
}
FLACSO_Academic_Repository::save('seminarios', ['oferta_academica_id' => '0'], 5);
$form = $html('seminarios', FLACSO_Panel_Data::seminar(5));
panel_assert($offer(5) === 0 && !isset($GLOBALS['meta'][1]['seminarios']) && preg_match('/<option value="0" selected=\'selected\'>Seminario libre/', $form) === 1 && str_contains($form, 'azul institucional'), 'seminario libre: sin posgrado y con el azul institucional');
FLACSO_Academic_Repository::save('seminarios', ['oferta_academica_id' => 2], 5);
panel_assert($offer(5) === 2 && get_post_meta(2, 'seminarios')[1]['orden'] === 1, 'se agrega al final de la lista');
$GLOBALS['denied'] = [2];
$form = $html('seminarios', FLACSO_Panel_Data::seminar(5));
panel_assert(preg_match('/data-field="oferta_academica_id"[^>]* disabled/', $form) === 1 && str_contains($form, 'Diploma de prueba'), 'quien no edita el posgrado lo ve pero no lo cambia');
$GLOBALS['denied'] = [];

// Programa académico: el seminario lleva siempre el de su posgrado, se guarde por donde se guarde.
add_test_post(72, 'programa-academico', 'Otro programa');
$program = static fn(int $id): int => (int) get_post_meta($id, 'programa_academico_id');
$GLOBALS['meta'][1]['programa_academico_id'] = 72;
panel_assert($program(5) === 70 && $offer(5) === 2, 'un posgrado sin programa no cambia el del seminario');
$saved = FLACSO_Academic_Repository::save('seminarios', ['oferta_academica_id' => '1'], 5);
panel_assert(!is_wp_error($saved) && $saved['programa_academico_id'] === 72, 'al elegir posgrado toma su programa');
$result = FLACSO_Academic_Repository::save('seminarios', ['programa_academico_id' => '70', 'creditos' => '9'], 5);
panel_assert(is_wp_error($result) && $result->code === 'program_mismatch' && $result->data['field'] === 'programa_academico_id' && $program(5) === 72 && (float) get_post_meta(5, 'creditos') === 2.0, 'la API rechaza un programa cruzado y no guarda nada');
$result = FLACSO_Academic_Repository::save('seminarios', ['programa_academico_id' => '70', 'oferta_academica_id' => '1'], 5);
panel_assert(is_wp_error($result) && $offer(5) === 1, 'tampoco lo acepta junto con el posgrado');
panel_assert(!is_wp_error(FLACSO_Academic_Repository::save('seminarios', ['programa_academico_id' => '72', 'oferta_academica_id' => '1'], 5)), 'acepta el mismo programa del posgrado');
update_post_meta(5, 'programa_academico_id', 70);
panel_assert($program(5) === 72, 'un guardado que no pasa por la API tampoco lo cruza');
update_post_meta(1, 'programa_academico_id', 70);
panel_assert($program(5) === 70, 'si el posgrado cambia de programa, lo siguen sus seminarios');
$form = $html('seminarios', FLACSO_Panel_Data::seminar(5));
panel_assert(preg_match('/data-field="programa_academico_id"[^>]* disabled/', $form) === 1 && preg_match('/data-programa-heredado>/', $form) === 1 && str_contains($form, 'value="1" data-color="" data-programa="70"'), 'el editor lo muestra fijo y explica por qué');
$created = FLACSO_Academic_Repository::save('seminarios', ['nombre' => 'Nuevo', 'oferta_academica_id' => '1']);
panel_assert(!is_wp_error($created) && $created['programa_academico_id'] === 70 && $created['oferta_academica_id'] === 1, 'un alta con posgrado no necesita repetir el programa');
$GLOBALS['meta'][2]['programa_academico_id'] = 72;
$result = FLACSO_Academic_Repository::save('ofertas', ['seminarios' => [['seminario_id' => 5]]], 2);
panel_assert(is_wp_error($result) && $result->code === 'seminar_has_offer' && $offer(5) === 1, 'una oferta no puede sumar un seminario de otro posgrado');
panel_assert(!is_wp_error(FLACSO_Academic_Repository::save('ofertas', ['seminarios' => get_post_meta(1, 'seminarios')], 1)), 'una oferta puede volver a guardar los suyos');
FLACSO_Academic_Repository::save('seminarios', ['oferta_academica_id' => '0'], 5);
$saved = FLACSO_Academic_Repository::save('seminarios', ['programa_academico_id' => '72'], 5);
panel_assert(!is_wp_error($saved) && $program(5) === 72, 'un seminario libre elige su programa');
$form = $html('seminarios', FLACSO_Panel_Data::seminar(5));
panel_assert(preg_match('/data-field="programa_academico_id"[^>]* disabled/', $form) === 0 && str_contains($form, 'data-programa-heredado hidden'), 'y el editor lo deja elegir');
FLACSO_Academic_Repository::save('ofertas', ['seminarios' => array_merge(get_post_meta(1, 'seminarios'), [['seminario_id' => 5]])], 1);
panel_assert($program(5) === 70 && $offer(5) === 1, 'al sumarlo desde la oferta también toma su programa');

// Contacto público: el propio o, si falta, el del posgrado publicado. Nunca el correo interno.
$GLOBALS['meta'][1]['correo'] = 'posgrado@example.org';
$GLOBALS['meta'][5]['correo_seminario'] = ['interno@example.org'];
panel_assert(FLACSO_Seminario::contact_email(5) === 'posgrado@example.org', 'sin contacto propio usa el del posgrado');
panel_assert(FLACSO_Panel_Data::seminar(5)['correo'] === '' && get_post_meta(5, 'correo') === '', 'el editor no muestra ni guarda como propio el heredado');
$GLOBALS['posts'][1]->post_status = 'draft';
panel_assert(FLACSO_Seminario::contact_email(5) === '', 'un posgrado en borrador no publica su contacto');
$GLOBALS['posts'][1]->post_status = 'publish';
$GLOBALS['meta'][5]['correo'] = 'propio@example.org';
panel_assert(FLACSO_Seminario::contact_email(5) === 'propio@example.org', 'el contacto propio tiene prioridad');
unset($GLOBALS['meta'][5]['correo']);
FLACSO_Academic_Repository::save('seminarios', ['oferta_academica_id' => '0'], 5);
panel_assert(FLACSO_Seminario::contact_email(5) === '', 'un seminario libre sin contacto no publica el interno');

echo "OK panel forms: paridad con la API, personas, tablas y altas\n";
