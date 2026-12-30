<?php
require __DIR__ . '/support/panel-wordpress.php';

add_test_post(1, 'oferta-academica', 'Oferta <script>alert(1)</script>');
add_test_post(4, 'seminario', 'Seminario de prueba');
add_test_post(10, 'cohorte', 'X', ['oferta_academica_id' => 1, 'numero' => 9, 'fecha_inicio' => '2027-03-15', 'estado' => 'planificada', 'preinscripcion_habilitada' => true]);
add_test_post(11, 'cohorte', 'X', ['numero' => 3]);
add_test_post(20, 'edicion', 'X', ['seminario_id' => 4, 'fecha_inicio' => '2026-02-10', 'anio' => 2026, 'estado' => 'finalizada']);
add_test_post(21, 'edicion', 'X', ['fecha_inicio' => '2027-02-10', 'anio' => 2027]);
add_test_post(30, 'post', 'Entrada');

panel_assert(in_array(['template_redirect', ['FLACSO_Panel_Page', 'maybe_render'], 0], $GLOBALS['hooks'], true), 'corre antes de la redirección canónica');

$cases = [
    ['/wp-flacso-admin/', 0, 'inicio'], ['/wp-flacso-admin/ofertas/', 0, 'listado'], ['/wp-flacso-admin/seminarios/', 0, 'listado'],
    ['/wp-flacso-admin/ofertas/1/', 0, 'ficha'], ['/wp-flacso-admin/seminarios/4/', 0, 'seminario'], ['/wp-flacso-admin/ofertas/4/', 0, 'no-encontrado'],
    ['/wp-flacso-admin/cohortes/10/', 0, 'formulario'], ['/wp-flacso-admin/cohortes/11/', 0, 'formulario'], ['/wp-flacso-admin/ediciones/21/', 0, 'formulario'],
    ['/wp-flacso-admin/cohortes/20/', 0, 'no-encontrado'], ['/wp-flacso-admin/cohortes/30/', 0, 'no-encontrado'],
    ['/wp-flacso-admin/cohortes/nueva/', 1, 'formulario'], ['/wp-flacso-admin/ediciones/nueva/', 0, 'no-encontrado'],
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
panel_assert(preg_match('#Persona de prueba</b>\s*<span>Editor</span>#', $form) === 1 && str_contains($form, '>Cerrar sesión</a>') && !str_contains($form, '>Salir<'), 'dice quién sos, tu rol y cómo cerrar la sesión');
panel_assert(preg_match('#id="panel-config">(.+?)</script>#', $form, $match) === 1, 'publica la configuración');
$config = json_decode($match[1], true);
[$block] = $config['bloques'];
panel_assert(count($config['bloques']) === 1 && $block['entidad'] === 'cohortes' && $block['id'] === 10 && $block['rest'] === '/wp-json/flacso/v1/cohortes' && $block['modificado'] !== '' && str_contains($form, 'data-entidad="cohortes"') && $config['restNonce'] === 'nonce-wp_rest' && $config['preinscripcionNonce'] === 'nonce-flacso_preinscripcion_nonce', 'configuración completa');
panel_assert(str_contains($form, 'Cerrar preinscripción') && str_contains($form, 'es-abierta'), 'abierta: ofrece cerrar');
panel_assert(!str_contains($html['/wp-flacso-admin/cohortes/11/0'], 'id="alternar"'), 'sin oferta: no ofrece abrir');
panel_assert(!str_contains($html['/wp-flacso-admin/cohortes/nueva/1'], 'id="alternar"'), 'alta: la preinscripción se abre después');

// Seminario y edición en una página, cada uno en su bloque.
$go = static fn(string $path, int $parent = 0, string $edition = ''): array => FLACSO_Panel_Page::page(FLACSO_Panel_Router::match('/wp-flacso-admin/' . $path), $parent, $edition);
$document = static function (array $page): string { ob_start(); FLACSO_Panel_Page::render($page); return (string) ob_get_clean(); };
$blocks = static function (string $document): array { preg_match('#id="panel-config">(.+?)</script>#', $document, $match); return array_column(json_decode($match[1], true)['bloques'], 'id', 'entidad'); };
$seminar = $html['/wp-flacso-admin/seminarios/4/0'];
panel_assert($blocks($seminar) === ['seminarios' => 4, 'ediciones' => 20] && strpos($seminar, 'data-entidad="seminarios"') < strpos($seminar, 'data-entidad="ediciones"'), 'primero el seminario y después su edición');
panel_assert(substr_count($seminar, 'id="guardar"') === 1 && substr_count($seminar, '<form id="formulario"') === 1, 'un solo botón de guardado');
panel_assert(!str_contains($seminar, 'id="alternar"'), 'edición vencida: no ofrece abrir');
panel_assert(str_contains($seminar, 'plantillas de medios') && str_contains($seminar, 'scripts del editor'), 'carga el editor y la biblioteca de medios');
add_test_post(22, 'edicion', 'X', ['seminario_id' => 4, 'fecha_inicio' => '2027-02-10', 'anio' => 2027, 'preinscripcion_habilitada' => true]);
panel_assert($blocks($document($go('seminarios/4/')))['ediciones'] === 22, 'abre la edición más reciente');
$older = $document($go('seminarios/4/', 0, '20'));
panel_assert($blocks($older)['ediciones'] === 20 && preg_match('/aria-current="page"[^>]*>Edición 2026/', $older) === 1 && str_contains($older, '?edicion=22'), 'elige otra edición y la marca');
panel_assert($blocks($document($go('seminarios/4/', 0, 'nueva')))['ediciones'] === 0, 'alta de edición en la misma página');
foreach (['21', '10', '999', 'x'] as $foreign) {
    panel_assert($go('seminarios/4/', 0, $foreign)['template'] === 'no-encontrado', "no muestra {$foreign} como edición de este seminario");
}
panel_assert($go('ediciones/20/')['redirect'] === 'seminarios/4/?edicion=20' && $go('ediciones/nueva/', 4)['redirect'] === 'seminarios/4/?edicion=nueva', 'las direcciones anteriores llevan a la página integrada');
panel_assert(!isset($go('ediciones/21/')['redirect'], $go('cohortes/10/')['redirect']), 'una edición sin seminario y las cohortes conservan su formulario');
add_test_post(5, 'seminario', 'Sin ediciones', ['_seminario_forma_aprobacion' => '<p>Ensayo</p>']);
$empty = $document($go('seminarios/5/'));
panel_assert($blocks($empty) === ['seminarios' => 5] && str_contains($empty, 'Este seminario no tiene ediciones') && str_contains($empty, '?edicion=nueva'), 'sin ediciones: se edita el seminario y ofrece crear la primera');
panel_assert(str_contains($empty, 'id="heredados"') && !str_contains($seminar, 'id="heredados"'), 'avisa de los textos anteriores solo si los hay');

// Crear un seminario.
$new = $document($go('seminarios/nuevo/'));
panel_assert($blocks($new) === ['seminarios' => 0] && str_contains($new, '<h1>Nuevo seminario</h1>') && str_contains($new, 'Crear seminario') && str_contains($new, 'plantillas de medios'), 'alta de seminario con editor e imagen');
panel_assert(!str_contains($new, 'data-papelera') && !str_contains($new, 'No tiene oferta'), 'un alta no se manda a la papelera ni avisa que le falta la oferta');
panel_assert(str_contains($document($go('seminarios/')), 'seminarios/nuevo/'), 'el listado ofrece crear');

// Papelera: un seminario con ediciones no se retira, quedarían sin seminario.
$trash = static function (string $document): array { preg_match_all('/data-papelera="([a-z]+)"/', $document, $match); return $match[1]; };
panel_assert($trash($document($go('seminarios/4/'))) === ['ediciones'], 'con ediciones solo se retira la edición');
panel_assert(str_contains($document($go('seminarios/4/')), 'Tiene 2 ediciones.'), 'y dice por qué');
panel_assert($trash($empty) === ['seminarios'], 'sin ediciones se retira el seminario');
panel_assert($trash($form) === ['cohortes'] && str_contains($form, 'data-elegir-pdf'), 'la cohorte se retira y su calendario se elige de la biblioteca');
$list = $document($go('seminarios/'));
panel_assert(str_contains($list, 'post_status=trash&amp;post_type=seminario') && str_contains($list, 'post_status=trash&amp;post_type=edicion') && str_contains($document($go('ofertas/1/')), 'post_status=trash&amp;post_type=cohorte'), 'lo retirado se recupera desde la papelera');

// Gestión web edita lo asignado: no crea seminarios, que nacerían fuera de su alcance, ni borra.
$GLOBALS['roles'] = ['gestion_web'];
$list = $document($go('seminarios/'));
panel_assert(!str_contains($list, 'seminarios/nuevo/') && !str_contains($list, 'post_status=trash') && $go('seminarios/nuevo/')['template'] === 'no-encontrado', 'Gestión web no crea seminarios');
panel_assert($trash($document($go('seminarios/5/'))) === [] && $trash($document($go('cohortes/10/'))) === [], 'Gestión web no manda a la papelera');
unset($GLOBALS['roles']);

$GLOBALS['denied'] = [1, 4];
panel_assert($go('seminarios/4/')['template'] === 'no-encontrado', 'un seminario ajeno no se abre');
ob_start();
FLACSO_Panel_Page::render(FLACSO_Panel_Page::page(['view' => 'ofertas', 'id' => 0]));
panel_assert(str_contains((string) ob_get_clean(), 'No tenés ofertas asignadas'), 'sin asignaciones dice qué hacer, no que la búsqueda falló');
panel_assert(FLACSO_Panel_Page::page(['view' => 'cohorte', 'id' => 0], 1)['template'] === 'no-encontrado', 'no crea en una oferta ajena');

echo "OK panel page: rutas, documentos y configuración\n";
