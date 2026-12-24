<?php
/** Escrituras de docentes por REST: la papelera, el tipo y la URL. */
define('ABSPATH', __DIR__ . '/');

class WP_Error { public function __construct(public $code = '', $message = '', public $data = []) {} }
class WP_REST_Response { public function __construct(public $data = null, public $status = 200) {} }
class WP_REST_Request implements ArrayAccess {
    public function __construct(private array $params, private array $url = [], private string $method = 'POST') {}
    public function get_param($key) { return $this->params[$key] ?? null; }
    public function get_url_params() { return $this->url; }
    public function get_method() { return $this->method; }
    public function get_json_params() { return array_diff_key($this->params, ['id' => 1]); }
    public function offsetExists($key): bool { return isset($this->params[$key]); }
    public function offsetGet($key): mixed { return $this->params[$key] ?? null; }
    public function offsetSet($key, $value): void {}
    public function offsetUnset($key): void {}
}
final class Docente_Meta { public static function get_roles($id): array { return ['docente']; } }

$posts = [
    5 => (object) ['ID' => 5, 'post_type' => 'docente', 'post_title' => 'Ana Pérez', 'post_name' => 'ana-perez', 'post_content' => '', 'post_status' => 'publish', 'post_date_gmt' => '', 'post_modified_gmt' => ''],
    6 => (object) ['ID' => 6, 'post_type' => 'page'],
];
$calls = [];
$caps = [];
function is_user_logged_in(): bool { return true; }
function current_user_can($cap, ...$args): bool { return in_array($args ? "{$cap}:{$args[0]}" : $cap, $GLOBALS['caps'], true); }
function get_post_type_object($type) { return (object) ['cap' => (object) ['create_posts' => 'create_teachers', 'edit_posts' => 'edit_teachers']]; }
function add_action(...$args): void {}
function __($text, $domain = ''): string { return $text; }
function is_wp_error($value): bool { return $value instanceof WP_Error; }
function get_post($id) { return $GLOBALS['posts'][$id] ?? null; }
function get_post_type($id) { return $GLOBALS['posts'][$id]->post_type ?? false; }
function get_post_meta(...$args) { return ''; }
function update_post_meta($id, $key, $value): void { $GLOBALS['metas'][$key] = wp_unslash($value); }
function wp_slash($value) { return is_array($value) ? array_map('wp_slash', $value) : (is_string($value) ? addslashes($value) : $value); }
function wp_unslash($value) { return is_array($value) ? array_map('wp_unslash', $value) : (is_string($value) ? stripslashes($value) : $value); }
function wp_kses_post($value): string { return $value; }
function get_post_thumbnail_id($id): int { return 0; }
function get_permalink($post): string { return ''; }
function sanitize_text_field($value): string { return trim((string) $value); }
function sanitize_title($value): string { return strtolower(str_replace(' ', '-', (string) $value)); }
function rest_sanitize_boolean($value): bool { return filter_var($value, FILTER_VALIDATE_BOOLEAN); }
function wp_update_post($data, $wp_error = false) { $GLOBALS['calls'][] = ['update', wp_unslash($data)]; return $data['ID']; }
function wp_trash_post($id) { $GLOBALS['calls'][] = ['trash', $id]; return true; }
function wp_delete_post($id, $force = false) { $GLOBALS['calls'][] = ['delete', $id, $force]; return true; }

require dirname(__DIR__) . '/modules/docentes/includes/rest-api.php';

function docente_run(callable $callback, array $params) {
    $GLOBALS['calls'] = [];
    return $callback(new WP_REST_Request($params));
}
function docente_assert(bool $condition, string $message): void {
    if (!$condition) { fwrite(STDERR, "FAIL: {$message}: " . json_encode($GLOBALS['calls']) . "\n"); exit(1); }
}

docente_run('dp_rest_delete_docente', ['id' => 5]);
docente_assert($calls === [['trash', 5]], 'borrar envía a la papelera');
docente_run('dp_rest_delete_docente', ['id' => 5, 'force' => 'false']);
docente_assert($calls === [['trash', 5]], 'force=false no borra definitivamente');
docente_run('dp_rest_delete_docente', ['id' => 5, 'force' => '1']);
docente_assert($calls === [['delete', 5, true]], 'force borra definitivamente');
$other = docente_run('dp_rest_delete_docente', ['id' => 6]);
docente_assert(is_wp_error($other) && $other->data['status'] === 404 && $calls === [], 'no borra otro tipo de contenido');

docente_run('dp_rest_update_docente', ['id' => 5, 'nombre' => 'Ana María', 'apellido' => 'Pérez']);
docente_assert($calls === [['update', ['ID' => 5, 'post_title' => 'Ana María Pérez']]], 'cambiar el nombre conserva la URL');
docente_run('dp_rest_update_docente', ['id' => 5, 'nombre' => 'Ana', 'apellido' => 'Gil', 'slug' => 'ana gil']);
docente_assert(($calls[0][1]['post_name'] ?? '') === 'ana-gil', 'la URL cambia si se pide');

$block = '<!-- wp:p {"a":"\u0022b\u0022"} --><p>x</p><!-- /wp:p -->';
docente_run('dp_rest_update_docente', ['id' => 5, 'content' => $block, 'cv' => $block]);
docente_assert($calls[0][1]['post_content'] === $block && $metas['cv'] === $block, 'conserva las barras de los bloques');

// Permisos: los del tipo docente, no `edit_others_posts`.
$can = static fn(array $params, array $url, string $method = 'POST'): bool => dp_rest_can_edit_docentes(new WP_REST_Request($params, $url, $method)) === true;
$caps = ['edit_others_posts'];
docente_assert(!$can([], []) && !$can(['id' => 5], ['id' => '5']), 'edit_others_posts no alcanza');
$caps = ['create_teachers'];
docente_assert($can([], []), 'crear pide create_posts del tipo');
$caps = ['edit_post:5', 'edit_post:6'];
docente_assert($can(['id' => 5], ['id' => '5']), 'editar pide edit_post sobre la ficha');
docente_assert(!$can(['id' => 6], ['id' => '6']), 'no edita otro tipo de contenido');
docente_assert(!$can(['id' => 5], []), 'un id en el cuerpo no evita el permiso de crear');
docente_assert(!$can(['id' => 5], ['id' => '5'], 'DELETE'), 'editar no implica borrar');

echo "OK: escrituras de docentes\n";
