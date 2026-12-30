<?php
/** Los equipos de la cohorte se leen y guardan por la API académica con el mismo saneamiento que wp-admin. */
define('ABSPATH', __DIR__ . '/../');

$GLOBALS['posts'] = [];
$GLOBALS['meta'] = [];
$GLOBALS['registered'] = [];

class WP_Error {
    public function __construct(public $code = '', public $message = '', public $data = null) {}
}
class FLACSO_Academic_Assistant { public static function post_type_capabilities(string $entity): array { return []; } }
class FLACSO_Preinscription_Ajax_Handlers { public static function offer_url(int $id): string { return ''; } }
function is_wp_error($value) { return $value instanceof WP_Error; }
function __($text, $domain = null) { return $text; }
function absint($value) { return abs((int) $value); }
function add_action(...$args) {}
function add_filter(...$args) {}
function is_admin() { return false; }
function register_post_type(...$args) {}
function register_post_meta($type, $key, $args) { $GLOBALS['registered'][$type][$key] = $args; }
function get_registered_meta_keys($object, $type) { return $GLOBALS['registered'][$type] ?? []; }
function sanitize_meta($key, $value, $object, $type) { return call_user_func($GLOBALS['registered'][$type][$key]['sanitize_callback'], $value); }
function sanitize_key($value) { return preg_replace('/[^a-z0-9_-]/', '', strtolower((string) $value)); }
function sanitize_text_field($value) { return trim(strip_tags((string) $value)); }
function sanitize_email($value) { return trim((string) $value); }
function wp_kses_post($value) { return strip_tags((string) $value, '<p><strong><a>'); }
function rest_sanitize_boolean($value) { return filter_var($value, FILTER_VALIDATE_BOOLEAN); }
function rest_is_boolean($value) { return is_bool($value); }
function wp_slash($value) { return $value; }
function metadata_exists($type, $id, $key) { return isset($GLOBALS['meta'][$id][$key]); }
function get_post_meta($id, $key, $single = true) { return $GLOBALS['meta'][$id][$key] ?? ''; }
function delete_post_meta($id, $key) { unset($GLOBALS['meta'][$id][$key]); }
// Como WordPress: guardar pasa siempre por el saneamiento registrado.
function update_post_meta($id, $key, $value) {
    $GLOBALS['meta'][$id][$key] = isset($GLOBALS['registered']['cohorte'][$key]) ? sanitize_meta($key, $value, 'post', 'cohorte') : $value;
}
function get_post($id) { return $GLOBALS['posts'][$id] ?? null; }
function get_post_type($id) { return $GLOBALS['posts'][$id]->post_type ?? false; }
function get_the_title($id) { return $GLOBALS['posts'][$id]->post_title ?? ''; }
function get_the_post_thumbnail_url(...$args) { return false; }
function get_post_thumbnail_id($post) { return 0; }
function mysql_to_rfc3339($date) { return str_replace(' ', 'T', $date); }
function get_posts($args) { return []; }
function wp_update_post($data, $wp_error = false) {
    $GLOBALS['posts'][$data['ID']] = (object) array_merge((array) $GLOBALS['posts'][$data['ID']], $data);
    return $data['ID'];
}

$root = dirname(__DIR__);
require_once $root . '/modules/oferta-academica/includes/class-oferta-academica.php';
require_once $root . '/modules/oferta-academica/includes/class-cohorte.php';
require_once $root . '/modules/oferta-academica/includes/class-academic-team-editor.php';
require_once $root . '/modules/oferta-academica/includes/class-cpt-programa-academico.php';
require_once $root . '/modules/seminarios/includes/class-seminario.php';
require_once $root . '/modules/seminarios/includes/class-edicion.php';
require_once $root . '/modules/oferta-academica/includes/class-academic-repositories.php';

function equipos_assert(bool $ok, string $message): void {
    if (!$ok) { fwrite(STDERR, "FAIL: {$message}\n"); exit(1); }
}

foreach ([1 => 'oferta-academica', 5 => 'cohorte'] as $id => $type) {
    $GLOBALS['posts'][$id] = (object) ['ID' => $id, 'post_type' => $type, 'post_title' => 'x', 'post_name' => 'x', 'post_status' => 'publish', 'post_excerpt' => '', 'post_modified_gmt' => '2026-12-30 10:00:00'];
}
$GLOBALS['meta'][5] = ['oferta_academica_id' => 1, 'numero' => 7, 'estado' => 'planificada'];
FLACSO_Cohorte::register();
FLACSO_Academic_Team_Editor::register_meta();

$team = ['nombre' => '<b>Docentes</b>', 'descripcion' => '<p>Equipo</p>', 'importancia' => '1', 'docentes' => [
    ['id' => '3', 'rol' => 'Docencia', 'correo' => 'a@b.uy'],
    ['id' => 4],
]];
$clean = [['nombre' => 'Docentes', 'descripcion' => '<p>Equipo</p>', 'importancia' => '1', 'docentes' => [
    ['id' => 3, 'rol' => 'Docencia', 'correo' => 'a@b.uy'],
    ['id' => 4, 'rol' => ''],
]]];

$saved = FLACSO_Academic_Repository::save('cohortes', ['equipos' => [$team]], 5);
equipos_assert(!is_wp_error($saved) && ($saved['equipos'] ?? null) === $clean, 'guarda los equipos saneados y en orden');
equipos_assert(FLACSO_Academic_Repository::ignored_fields('cohortes', ['equipos' => []]) === [], 'la API no ignora el campo');

$other = FLACSO_Academic_Repository::save('cohortes', ['estado' => 'en_curso'], 5);
equipos_assert($other['equipos'] === $clean && $other['estado'] === 'en_curso', 'cambiar otro campo conserva los equipos');

$bad = FLACSO_Academic_Repository::save('cohortes', ['equipos' => [$team, ['nombre' => 'Sin integrantes', 'docentes' => []]]], 5);
equipos_assert(is_wp_error($bad) && $bad->code === 'invalid_field' && $bad->data['field'] === 'equipos', 'un grupo sin integrantes se rechaza en vez de perderse');
equipos_assert(get_post_meta(5, 'equipos') === $clean, 'el rechazo no toca lo guardado');

$emptied = FLACSO_Academic_Repository::save('cohortes', ['equipos' => []], 5);
equipos_assert($emptied['equipos'] === '' && !metadata_exists('post', 5, 'equipos'), 'enviar una lista vacía quita los equipos');

echo "OK cohort equipos API\n";
