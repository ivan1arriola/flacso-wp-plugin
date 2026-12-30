<?php
/** Lo que se edita en el panel deja de estar en wp-admin. */
define('PANEL_TEST_FILTERS', true);
require __DIR__ . '/support/panel-wordpress.php';

add_test_post(1, 'oferta-academica', 'Oferta');
add_test_post(4, 'seminario', 'Seminario');
add_test_post(10, 'cohorte', 'X', ['oferta_academica_id' => 1, 'numero' => 9]);
add_test_post(20, 'edicion', 'X', ['seminario_id' => 4, 'fecha_inicio' => '2027-02-10']);
add_test_post(30, 'post', 'Entrada');

// [pantalla, parámetros, dirección del panel o null si wp-admin sigue igual].
$cases = [
    ['edit.php', ['post_type' => 'seminario'], 'seminarios/'],
    ['edit.php', ['post_type' => 'edicion'], 'seminarios/'],
    ['edit.php', ['post_type' => 'cohorte'], 'ofertas/'],
    ['edit.php', ['post_type' => 'seminario', 'untrashed' => '1'], 'seminarios/'],
    ['edit.php', ['post_type' => 'seminario', 'post_status' => 'trash'], null],
    ['edit.php', ['post_type' => 'oferta-academica'], null],
    ['edit.php', [], null],
    ['post-new.php', ['post_type' => 'seminario'], 'seminarios/nuevo/'],
    ['post-new.php', ['post_type' => 'cohorte', 'oferta_academica_id' => '1'], 'cohortes/nueva/?oferta=1'],
    ['post-new.php', ['post_type' => 'cohorte'], 'ofertas/'],
    ['post-new.php', ['post_type' => 'edicion', 'seminario_id' => '4'], 'ediciones/nueva/?seminario=4'],
    ['post-new.php', ['post_type' => 'edicion'], 'seminarios/'],
    ['post-new.php', ['post_type' => 'oferta-academica'], null],
    ['post.php', ['post' => '4', 'action' => 'edit'], 'seminarios/4/'],
    ['post.php', ['post' => '4'], 'seminarios/4/'],
    ['post.php', ['post' => '10', 'action' => 'edit'], 'cohortes/10/'],
    ['post.php', ['post' => '20', 'action' => 'edit', 'message' => '1'], 'ediciones/20/'],
    ['post.php', ['post' => '1', 'action' => 'edit'], null],
    ['post.php', ['post' => '30', 'action' => 'edit'], null],
    ['post.php', ['post' => '999', 'action' => 'edit'], null],
    ['post.php', ['post' => ['4'], 'action' => 'edit'], null],
    ['post.php', ['post' => '4', 'action' => 'untrash'], null],
    ['post.php', ['post' => '4', 'action' => 'trash'], null],
    ['post.php', ['post' => '4', 'action' => 'delete'], null],
    ['post.php', [], null],
];
foreach ($cases as [$screen, $query, $expected]) {
    panel_assert(FLACSO_Panel_WP_Admin::target($screen, $query) === $expected, $screen . '?' . http_build_query($query) . ' → ' . ($expected ?? 'sin cambios'));
}

// Los enlaces «Editar» de todo el sitio llevan al panel.
$edit = '/wp-admin/post.php?post=4&action=edit';
panel_assert(FLACSO_Panel_WP_Admin::edit_link($edit, 4) === '/wp-flacso-admin/seminarios/4/', 'editar un seminario abre el panel');
panel_assert(FLACSO_Panel_WP_Admin::edit_link($edit, 1) === $edit, 'la oferta se sigue editando en WordPress');

// Menú: el listado pasa a ser el enlace al panel, en el mismo lugar, y se va «Añadir seminario».
$menu = [['Resumen', 'read', 'flacso-panel'], ['Ofertas', 'a', 'edit.php?post_type=oferta-academica'], ['Seminarios', 'b', 'edit.php?post_type=seminario'], ['Añadir seminario', 'c', 'post-new.php?post_type=seminario'], ['Tablas', 'd', 'edit.php?post_type=tabla-precio']];
$GLOBALS['submenu'] = [FLACSO_Panel_WP_Admin::MENU => $menu];
FLACSO_Panel_WP_Admin::change_menu();
panel_assert(array_column($GLOBALS['submenu'][FLACSO_Panel_WP_Admin::MENU], 2) === ['flacso-panel', 'edit.php?post_type=oferta-academica', '/wp-flacso-admin/', 'edit.php?post_type=tabla-precio'], 'el menú ofrece el panel y no las pantallas viejas');

// Quien no entra al panel conserva wp-admin: si no, quedaría sin dónde editar.
$GLOBALS['roles'] = ['administracion_contenido'];
$GLOBALS['submenu'] = [FLACSO_Panel_WP_Admin::MENU => $menu];
FLACSO_Panel_WP_Admin::change_menu();
panel_assert($GLOBALS['submenu'][FLACSO_Panel_WP_Admin::MENU] === $menu, 'sin acceso al panel: menú igual');
panel_assert(FLACSO_Panel_WP_Admin::edit_link($edit, 4) === $edit, 'sin acceso al panel: enlace igual');
panel_assert(FLACSO_Panel_WP_Admin::target('post.php', ['post' => '4', 'action' => 'edit']) === null, 'sin acceso al panel: pantalla igual');

echo "OK panel wp-admin: redirecciones, enlaces y menú\n";
