<?php
/** WordPress mínimo en memoria para probar el panel con las clases reales del modelo académico. */

if (!defined('ABSPATH')) {
    define('ABSPATH', __DIR__ . '/');
}
define('FLACSO_URUGUAY_URL', '/');

$GLOBALS['posts'] = [];
$GLOBALS['meta'] = [];
$GLOBALS['registered'] = [];
$GLOBALS['hooks'] = [];
$GLOBALS['today'] = '2026-12-30';

class WP_Error {
    public function __construct(public $code = '', public $message = '', public $data = null) {}
}
class WP_User {
    public string $display_name = 'Persona de prueba';
    public function __construct(public int $ID = 0, public array $roles = []) {}
}
class FLACSO_Academic_Assistant {
    public static function post_type_capabilities(string $entity): array { return []; }
    public static function is_assistant(): bool { return in_array('gestion_web', $GLOBALS['roles'] ?? [], true); }
}
class FLACSO_Preinscription_Ajax_Handlers {
    public static function offer_url(int $id): string { return "https://preinscripciones.flacso.edu.uy/oferta/{$id}/"; }
    public static function close_sibling_cohorts(int $id): void {}
}
class FLACSO_Price_Table_Repository {
    public static function grouped_options(string $scope): array {
        $tables = get_posts(['post_type' => 'tabla-precio', 'post_status' => ['publish', 'draft']]);
        return $tables ? [['label' => $scope, 'tables' => $tables]] : [];
    }
}
/** Como WP_Query: filtra por tipo, estado y meta numérica, y pagina. */
class WP_Query {
    public array $posts;
    public int $found_posts;
    public int $max_num_pages;
    public function __construct(array $args) {
        $all = get_posts(['posts_per_page' => -1] + $args);
        usort($all, static fn($a, $b): int => $b->ID <=> $a->ID);
        $size = $args['posts_per_page'];
        $this->found_posts = count($all);
        $this->max_num_pages = (int) ceil(count($all) / $size);
        $this->posts = array_slice($all, ($args['paged'] - 1) * $size, $size);
    }
}

function get_posts($args) {
    $found = array_filter($GLOBALS['posts'], static function ($post) use ($args): bool {
        if ($post->post_type !== $args['post_type'] || !in_array($post->post_status, (array) ($args['post_status'] ?? 'publish'), true) || in_array($post->ID, $args['post__not_in'] ?? [], true)) {
            return false;
        }
        foreach ($args['meta_query'] ?? [] as $clause) {
            if (is_array($clause) && (string) get_post_meta($post->ID, $clause['key'], true) !== (string) $clause['value']) {
                return false;
            }
        }
        return true;
    });
    return array_values(($args['fields'] ?? '') === 'ids' ? array_map(static fn($post) => $post->ID, $found) : $found);
}
function add_test_post(int $id, string $type, string $title, array $meta = [], string $status = 'publish'): void {
    $GLOBALS['posts'][$id] = (object) ['ID' => $id, 'post_type' => $type, 'post_title' => $title, 'post_name' => 'p-' . $id, 'post_status' => $status, 'post_excerpt' => '', 'post_modified_gmt' => '2026-12-30 10:00:00'];
    $GLOBALS['meta'][$id] = $meta;
}
function get_post($id) { return $GLOBALS['posts'][$id] ?? null; }
function get_post_type($id) { return $GLOBALS['posts'][$id]->post_type ?? false; }
function get_post_status($id) { return $GLOBALS['posts'][$id]->post_status ?? false; }
function get_the_title($id) { return $GLOBALS['posts'][$id]->post_title ?? ''; }
function get_permalink($id) { return "https://flacso.test/?p={$id}"; }
function get_edit_post_link($id, $context = '') { return "https://flacso.test/wp-admin/post.php?post={$id}&action=edit"; }
function get_post_meta($id, $key, $single = true) { return $GLOBALS['meta'][$id][$key] ?? ''; }
function metadata_exists($type, $id, $key) { return isset($GLOBALS['meta'][$id][$key]); }
function delete_post_meta($id, $key) { unset($GLOBALS['meta'][$id][$key]); }
// Como WordPress: guardar sanea, no hace nada si el valor es el mismo y avisa del cambio.
function update_post_meta($id, $key, $value) {
    $definition = $GLOBALS['registered'][get_post_type($id)][$key] ?? null;
    $value = $definition ? call_user_func($definition['sanitize_callback'], $value) : $value;
    if (metadata_exists('post', $id, $key) && get_post_meta($id, $key) === $value) {
        return;
    }
    $GLOBALS['meta'][$id][$key] = $value;
    if (get_post_type($id) === 'cohorte') {
        FLACSO_Cohorte::on_meta_change(0, $id, $key, $value);
    } elseif (get_post_type($id) === 'edicion') {
        FLACSO_Edicion::on_meta_change(0, $id, $key, $value);
    }
    FLACSO_Oferta_Academica::sync_seminar_program(0, $id, $key);
}
function wp_update_post($data, $wp_error = false) {
    $GLOBALS['posts'][$data['ID']] = (object) array_merge((array) $GLOBALS['posts'][$data['ID']], $data, ['post_modified_gmt' => gmdate('Y-m-d H:i:s')]);
    return $data['ID'];
}
function wp_insert_post($data, $wp_error = false) {
    $id = max(array_keys($GLOBALS['posts'])) + 1;
    add_test_post($id, $data['post_type'], $data['post_title'], [], $data['post_status']);
    return $id;
}
function register_post_type(...$args): void {}
function register_post_meta($type, $key, $args): void { $GLOBALS['registered'][$type][$key] = $args; }
function get_registered_meta_keys($object, $type): array { return $GLOBALS['registered'][$type] ?? []; }
function sanitize_meta($key, $value, $object, $type) { return call_user_func($GLOBALS['registered'][$type][$key]['sanitize_callback'], $value); }
function add_action(...$args): void { $GLOBALS['hooks'][] = $args; }
function add_filter(...$args): void {}
function is_admin(): bool { return false; }
function is_wp_error($value): bool { return $value instanceof WP_Error; }
/** `$GLOBALS['denied']`: registros que la persona no puede editar. */
function current_user_can($cap, $id = 0): bool { return !in_array($id, $GLOBALS['denied'] ?? [], true) && !(str_starts_with($cap, 'delete_') && ($GLOBALS['roles'] ?? []) === ['gestion_web']); }
function wp_get_current_user(): WP_User { return new WP_User(1, $GLOBALS['roles'] ?? ['editor']); }
function get_post_type_object($type) { return (object) ['cap' => (object) ['delete_posts' => 'delete_posts']]; }
function absint($value): int { return abs((int) $value); }
function wp_slash($value) { return $value; }
function rest_sanitize_boolean($value): bool { return is_string($value) ? !in_array(strtolower($value), ['', 'false', '0'], true) : (bool) $value; }
function rest_is_boolean($value): bool { return is_bool($value) || in_array($value, ['0', '1', 'true', 'false', 0, 1], true); }
function sanitize_key($value): string { return preg_replace('/[^a-z0-9_-]/', '', strtolower((string) $value)); }
function sanitize_text_field($value): string { return trim(strip_tags((string) $value)); }
function is_email($value) { return filter_var($value, FILTER_VALIDATE_EMAIL); }
function sanitize_email($value): string { return trim((string) $value); }
function sanitize_title($value): string { return trim(preg_replace('/[^a-z0-9]+/', '-', strtolower((string) $value)), '-'); }
function wp_kses_post($value): string { return strip_tags((string) $value, '<p><strong><em><a><ul><ol><li><img>'); }
function remove_accents($value): string { return strtr((string) $value, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'Á' => 'A', 'É' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ú' => 'U', 'ñ' => 'n']); }
function get_option($key, $default = false) { return $default; }
function wp_timezone(): DateTimeZone { return new DateTimeZone('America/Montevideo'); }
function current_time($type, $gmt = 0) { return $type === 'timestamp' ? strtotime($GLOBALS['today'] . ' 12:00:00') : $GLOBALS['today']; }
function wp_date($format, $timestamp = null) {
    $months = [1 => 'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
    return $format === 'F' ? $months[(int) date('n', $timestamp)] : date($format, $timestamp);
}
function mysql_to_rfc3339($date): string { return str_replace(' ', 'T', $date); }
function get_the_post_thumbnail_url(...$args) { return false; }
function get_post_thumbnail_id($post): int { return (int) get_post_meta($post->ID, '_thumbnail_id'); }
function set_post_thumbnail($id, $image): void { update_post_meta($id, '_thumbnail_id', $image); }
function delete_post_thumbnail($id): void { delete_post_meta($id, '_thumbnail_id'); }
function wp_attachment_is_image($id): bool { return get_post_type($id) === 'attachment'; }
function wp_get_attachment_image($id, $size = '', $icon = false, $attr = []): string { return $id ? '<img src="/imagen-' . (int) $id . '.jpg" alt="">' : ''; }
function wp_enqueue_media($args = []): void {}
function wp_print_media_templates(): void { echo '<!-- plantillas de medios -->'; }
function wp_strip_all_tags($value): string { return trim(strip_tags((string) $value)); }
function get_the_terms(...$args) { return false; }
function wp_get_object_terms(...$args): array { return []; }
function wp_get_post_terms(...$args): array { return []; }
function __($text, $domain = ''): string { return $text; }
function _n($one, $many, $count, $domain = ''): string { return $count === 1 ? $one : $many; }
function esc_html($value): string { return htmlspecialchars((string) $value, ENT_QUOTES); }
function esc_attr($value): string { return htmlspecialchars((string) $value, ENT_QUOTES); }
function esc_textarea($value): string { return htmlspecialchars((string) $value, ENT_QUOTES); }
function esc_url($value): string { return htmlspecialchars((string) $value, ENT_QUOTES); }
function esc_html__($text, $domain = ''): string { return esc_html($text); }
function esc_attr__($text, $domain = ''): string { return esc_attr($text); }
function esc_html_e($text, $domain = ''): void { echo esc_html($text); }
function esc_attr_e($text, $domain = ''): void { echo esc_attr($text); }
function checked($value, $current = true, $echo = true): string { return $value === $current ? " checked='checked'" : ''; }
function selected($value, $current = true, $echo = true): string { return (string) $value === (string) $current ? " selected='selected'" : ''; }
function wp_json_encode($value, $flags = 0) { return json_encode($value, $flags); }
function wp_create_nonce($action): string { return 'nonce-' . $action; }
function home_url($path = ''): string { return $path; }
function admin_url($path = ''): string { return '/wp-admin/' . $path; }
function rest_url($path = ''): string { return '/wp-json/' . $path; }
function wp_logout_url($redirect = ''): string { return '/wp-login.php?action=logout'; }
function wp_print_footer_scripts(): void { echo '<!-- scripts del editor -->'; }
function wp_editor($content, $id, $settings = []): void { echo '<textarea class="wp-editor-area" id="' . esc_attr($id) . '" rows="7">' . esc_textarea($content) . '</textarea>'; }

$root = dirname(__DIR__, 2);
require_once $root . '/modules/oferta-academica/includes/class-notification-emails.php';
require_once $root . '/modules/oferta-academica/includes/class-oferta-academica.php';
require_once $root . '/modules/oferta-academica/includes/class-cohorte.php';
require_once $root . '/modules/oferta-academica/includes/class-academic-team-editor.php';
require_once $root . '/modules/oferta-academica/includes/class-cpt-programa-academico.php';
require_once $root . '/modules/seminarios/includes/class-seminario.php';
require_once $root . '/modules/seminarios/includes/class-seminario-admin-fields.php';
require_once $root . '/modules/seminarios/includes/class-edicion.php';
require_once $root . '/modules/oferta-academica/includes/class-academic-repositories.php';
require_once $root . '/modules/panel/init.php';
FLACSO_Cohorte::register();
FLACSO_Academic_Team_Editor::register_meta();
FLACSO_Edicion::register();
FLACSO_Seminario::register_meta();

function panel_assert(bool $ok, string $message): void {
    if (!$ok) { fwrite(STDERR, "FAIL: {$message}\n"); exit(1); }
}
