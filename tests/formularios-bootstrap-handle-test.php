<?php
/**
 * El formulario reutiliza el Bootstrap del tema: una segunda copia, impresa después, repondría la fuente y los colores
 * por defecto. Ejecutable sin WordPress: php tests/formularios-bootstrap-handle-test.php
 */
$root = dirname(__DIR__);
define('ABSPATH', __DIR__);
define('FC_PLUGIN_DIR', $root . '/modules/formularios/');
define('FC_PLUGIN_URL', '');
define('FC_PLUGIN_VERSION', '0');
function fb_check($ok, $d) { if (!$ok) { fwrite(STDERR, 'FAIL: ' . $d . "\n"); exit(1); } }
$GLOBALS['options'] = []; $GLOBALS['registered'] = []; $GLOBALS['enqueued'] = [];
function add_action() {} function add_filter() {}
function get_option($k, $default = false) { return $GLOBALS['options'][$k] ?? $default; }
function wp_register_style($h) { $GLOBALS['registered'][$h] = true; }
function wp_register_script() {} function wp_enqueue_script() {} function wp_localize_script() {} function wp_add_inline_script() {}
function wp_enqueue_style($h) { $GLOBALS['enqueued'][] = $h; }
function wp_style_is($h, $status = 'enqueued') {
    return $status === 'registered' ? isset($GLOBALS['registered'][$h]) : in_array($h, $GLOBALS['enqueued'], true);
}
function admin_url($p = '') { return $p; } function wp_create_nonce() { return ''; }
require $root . '/modules/formularios/includes/assets.php';

$bootstrap = static function (bool $theme, string $option): array {
    $GLOBALS['registered'] = $theme ? ['bootstrap-css' => true] : [];
    $GLOBALS['enqueued'] = [];
    $GLOBALS['options'] = ['fc_cargar_bootstrap' => $option];
    fc_register_assets();
    fc_enqueue_assets();
    fb_check(in_array('fc-styles', $GLOBALS['enqueued'], true), 'los estilos propios del formulario se cargan siempre');
    return array_values(array_intersect($GLOBALS['enqueued'], ['bootstrap-css', 'fc-bootstrap']));
};
fb_check($bootstrap(true, '1') === ['bootstrap-css'], 'con el Bootstrap del tema no se carga otra copia');
fb_check($bootstrap(false, '1') === ['fc-bootstrap'], 'sin el del tema, el formulario usa su copia');
fb_check($bootstrap(true, '0') === [] && $bootstrap(false, '0') === [], 'con la opción apagada no se carga ninguno');

// La confirmación se arma antes de get_header(): el tema registra su Bootstrap en wp_enqueue_scripts, prioridad 5.
$confirmacion = (string) file_get_contents($root . '/modules/formularios/includes/confirmacion-consulta.php');
fb_check(preg_match("/add_action\(\s*'wp_enqueue_scripts',\s*'fc_enqueue_assets',\s*(\d+)\s*\)/", $confirmacion, $m) === 1 && (int) $m[1] > 5, 'la confirmación encola después de que el tema registra Bootstrap');
fb_check(preg_match('/^\s*fc_enqueue_assets\(\);/m', $confirmacion) === 0, 'la confirmación no encola antes de tiempo');
echo "OK Bootstrap único en los formularios\n";
