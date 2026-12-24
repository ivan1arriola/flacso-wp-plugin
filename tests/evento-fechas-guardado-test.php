<?php
// Al guardar un evento, _charla_inicio y _charla_fin salen de las fechas recién enviadas.
define('ABSPATH', __DIR__ . '/');
$hooks = [];
$meta = [];
function add_filter(...$args) { add_action(...$args); }
function is_wp_error($value) { return $value instanceof WP_Error; }
class WP_Error { public function __construct(public $code = '', $message = '', $data = []) {} }
function add_action($hook, $callback, $priority = 10, $args = 1) { $GLOBALS['hooks'][$hook][$priority][] = $callback; }
function get_post_meta($id, $key, $single = false) { return $GLOBALS['meta'][$key] ?? ''; }
function update_post_meta($id, $key, $value) { $GLOBALS['meta'][$key] = $value; }
function delete_post_meta($id, $key) { unset($GLOBALS['meta'][$key]); }
function get_post_type($id) { return 'evento'; }
function current_user_can(...$args) { return true; }
function wp_verify_nonce(...$args) { return 1; }
function wp_timezone() { return new DateTimeZone('America/Montevideo'); }
function wp_unslash($value) { return $value; }
function sanitize_text_field($value) { return trim((string) $value); }
function sanitize_key($value) { return strtolower((string) $value); }
function esc_url_raw($value) { return $value; }
function absint($value) { return abs((int) $value); }
function __($text) { return $text; }
function check($expected, $actual, $message) {
    if ($expected !== $actual) { fwrite(STDERR, "FAIL: $message: " . var_export($actual, true) . "\n"); exit(1); }
}
// WordPress dispara primero save_post_{tipo} y después save_post.
function guardar(array $post) {
    $_POST = $post + ['cpt_evento_nonce' => 'n', 'flacso_evento_registration_nonce' => 'n', 'flacso_evento_details_nonce' => 'n'];
    foreach (['save_post_evento', 'save_post'] as $hook) {
        $callbacks = $GLOBALS['hooks'][$hook] ?? [];
        ksort($callbacks);
        foreach (array_merge(...$callbacks) as $callback) { $callback(7, (object) ['ID' => 7, 'post_type' => 'evento']); }
    }
}

$dir = dirname(__DIR__) . '/modules/eventos/includes/';
foreach (['class-cpt-eventos-manager', 'event-fields', 'event-details'] as $file) { require $dir . $file . '.php'; }
new CPT_Eventos_Manager();

check(null, flacso_eventos_get_range(7), 'un evento sin fecha no toma la hora actual');

guardar(['evento_inicio_fecha' => '2026-12-12', 'evento_inicio_hora' => '09:00', 'evento_fin_fecha' => '2026-12-12', 'evento_fin_hora' => '11:00']);
check('2026-12-12T09:00:00-03:00', get_post_meta(7, '_charla_inicio', true), 'inicio en el primer guardado');
check('2026-12-12T11:00:00-03:00', get_post_meta(7, '_charla_fin', true), 'fin en el primer guardado');

guardar(['evento_inicio_fecha' => '2026-12-13', 'evento_inicio_hora' => '10:00', 'evento_fin_fecha' => '2026-12-13', 'evento_fin_hora' => '11:30']);
check('2026-12-13T10:00:00-03:00', get_post_meta(7, '_charla_inicio', true), 'inicio al cambiar la fecha');
check('2026-12-13T11:30:00-03:00', get_post_meta(7, '_charla_fin', true), 'fin al cambiar la fecha');
check(90, get_post_meta(7, '_charla_duracion_minutos', true), 'duración al cambiar la fecha');
// La misma edición por wp/v2/evento.
function rest(array $meta) {
    $request = ['meta' => $meta];
    $prepared = $GLOBALS['hooks']['rest_pre_insert_evento'][10][0]((object) ['ID' => 7], $request);
    if (is_wp_error($prepared)) { return $prepared->code; }
    foreach ($meta as $key => $value) { update_post_meta(7, $key, $value); }
    $GLOBALS['hooks']['rest_after_insert_evento'][10][0]((object) ['ID' => 7], $request);
    return 'ok';
}
$_POST = [];
check('ok', rest(['evento_inicio_fecha' => '2026-12-20', 'evento_fin_fecha' => '2026-12-20']), 'cambio de fecha por REST');
check('2026-12-20T10:00:00-03:00', get_post_meta(7, '_charla_inicio', true), 'inicio al cambiar por REST');
check('2026-12-20T11:30:00-03:00', get_post_meta(7, '_charla_fin', true), 'fin al cambiar por REST');
check('invalid_field', rest(['evento_inicio_fecha' => '20/12/2026']), 'fecha mal escrita');
check('invalid_date_range', rest(['evento_inicio_fecha' => '2026-12-25']), 'inicio posterior al fin guardado');
check('2026-12-20T11:30:00-03:00', get_post_meta(7, '_charla_fin', true), 'un rechazo no borra el fin');
check('ok', rest(['evento_display_title' => 'x']), 'otro meta no toca las fechas');
echo "OK fechas del evento al guardar\n";
