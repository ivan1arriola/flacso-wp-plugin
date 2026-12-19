<?php
// Al guardar un evento, _charla_inicio y _charla_fin salen de las fechas recién enviadas.
define('ABSPATH', __DIR__ . '/');
$hooks = [];
$meta = [];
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
echo "OK fechas del evento al guardar\n";
