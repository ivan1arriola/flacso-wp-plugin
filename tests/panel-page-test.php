<?php
require __DIR__ . '/support/panel-wordpress.php';

add_test_post(1, 'oferta-academica', 'Oferta <script>alert(1)</script>');
add_test_post(4, 'seminario', 'Seminario de prueba');
add_test_post(10, 'cohorte', 'X', ['oferta_academica_id' => 1, 'numero' => 9, 'fecha_inicio' => '2027-03-15', 'estado' => 'planificada', 'preinscripcion_habilitada' => true]);
add_test_post(11, 'cohorte', 'X', ['numero' => 3]);
add_test_post(20, 'edicion', 'X', ['seminario_id' => 4, 'fecha_inicio' => '2026-02-10', 'estado' => 'finalizada']);
add_test_post(30, 'post', 'Entrada');

panel_assert(in_array(['template_redirect', ['FLACSO_Panel_Page', 'maybe_render'], 0], $GLOBALS['hooks'], true), 'corre antes de la redirección canónica');

$cases = [
    ['/wp-flacso-admin/', 0, 'inicio'], ['/wp-flacso-admin/ofertas/', 0, 'listado'], ['/wp-flacso-admin/seminarios/', 0, 'listado'],
    ['/wp-flacso-admin/ofertas/1/', 0, 'ficha'], ['/wp-flacso-admin/seminarios/4/', 0, 'ficha'], ['/wp-flacso-admin/ofertas/4/', 0, 'no-encontrado'],
    ['/wp-flacso-admin/cohortes/10/', 0, 'formulario'], ['/wp-flacso-admin/cohortes/11/', 0, 'formulario'], ['/wp-flacso-admin/ediciones/20/', 0, 'formulario'],
    ['/wp-flacso-admin/cohortes/20/', 0, 'no-encontrado'], ['/wp-flacso-admin/cohortes/30/', 0, 'no-encontrado'],
    ['/wp-flacso-admin/cohortes/nueva/', 1, 'formulario'], ['/wp-flacso-admin/ediciones/nueva/', 4, 'formulario'],
    ['/wp-flacso-admin/cohortes/nueva/', 0, 'no-encontrado'], ['/wp-flacso-admin/cohortes/nueva/', 4, 'no-encontrado'], ['/wp-flacso-admin/otra/', 0, 'no-encontrado'],
];
$html = [];
foreach ($cases as [$path, $parent, $template]) {
    $page = FLACSO_Panel_Page::page(FLACSO_Panel_Router::match($path), $parent);
    panel_assert($page['template'] === $template, "{$path} ({$parent}) muestra {$template}, no {$page['template']}");
    ob_start();
    FLACSO_Panel_Page::render($page);
    $html[$path . $parent] = $document = (string) ob_get_clean();
    panel_assert(substr_count($document, '<h1>') === 1 && str_contains($document, '<html lang="es">') && substr_count($document, '<main') === 1, "{$path}: un título, idioma y contenido principal");
    panel_assert(!str_contains($document, '<script>alert'), "{$path}: escapa los nombres");
}
$form = $html['/wp-flacso-admin/cohortes/10/0'];
panel_assert(preg_match('#id="panel-config">(.+?)</script>#', $form, $match) === 1, 'publica la configuración');
$config = json_decode($match[1], true);
panel_assert($config['id'] === 10 && $config['rest'] === '/wp-json/flacso/v1/cohortes' && $config['modificado'] !== '' && $config['restNonce'] === 'nonce-wp_rest' && $config['preinscripcionNonce'] === 'nonce-flacso_preinscripcion_nonce', 'configuración completa');
panel_assert(str_contains($form, 'Cerrar preinscripción') && str_contains($form, 'es-abierta'), 'abierta: ofrece cerrar');
panel_assert(!str_contains($html['/wp-flacso-admin/ediciones/20/0'], 'id="alternar"'), 'edición vencida: no ofrece abrir');
panel_assert(!str_contains($html['/wp-flacso-admin/cohortes/11/0'], 'id="alternar"'), 'sin oferta: no ofrece abrir');
panel_assert(!str_contains($html['/wp-flacso-admin/cohortes/nueva/1'], 'id="alternar"'), 'alta: la preinscripción se abre después');

$GLOBALS['denied'] = [1, 4];
ob_start();
FLACSO_Panel_Page::render(FLACSO_Panel_Page::page(['view' => 'ofertas', 'id' => 0]));
panel_assert(str_contains((string) ob_get_clean(), 'No tenés ofertas asignadas'), 'sin asignaciones dice qué hacer, no que la búsqueda falló');
panel_assert(FLACSO_Panel_Page::page(['view' => 'cohorte', 'id' => 0], 1)['template'] === 'no-encontrado', 'no crea en una oferta ajena');

echo "OK panel page: rutas, documentos y configuración\n";
