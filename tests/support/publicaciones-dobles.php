<?php
/**
 * Dobles de WordPress para las pruebas de Publicaciones.
 * Imitan lo que importa: wp_update_post vuelve a disparar save_post, los metadatos se guardan sin barras
 * y pasan por el sanitize_callback registrado, y leer uno sin valor devuelve su valor por defecto.
 */
define('ABSPATH', __DIR__ . '/');
define('MINUTE_IN_SECONDS', 60);
define('DAY_IN_SECONDS', 86400);
define('OBJECT', 'OBJECT');

#[AllowDynamicProperties]
class WP_Post { public $ID = 0; public $post_type = ''; public $post_status = 'publish'; public $post_title = ''; public $post_content = ''; public $post_excerpt = ''; public $post_date = '2020-01-02 03:04:05'; public $post_date_gmt = '2020-01-02 06:04:05'; public function __construct(array $d = []) { foreach ($d as $k => $v) { $this->$k = $v; } } }
class WP_Error { public function __construct(public $code = '', public $message = '', public $data = []) {} public function get_error_message() { return $this->message; } }
class Salida extends Exception {}

$hooks = $posts = $meta = $registradas = $transients = $options = $types = $taxonomias = $terminos = $relaciones = [];
$can = $nonce = $admin = true;
$pantalla = null;
$categoria = true;
$vista = [];
$flushes = $falla = 0;

function add_action($h, $c, $p = 10, $n = 1) { $GLOBALS['hooks'][$h][$p][] = $c; }
function add_filter(...$a) { add_action(...$a); }
function __($t) { return $t; }
function esc_html__($t) { return esc_html($t); }
function esc_html($t) { return htmlspecialchars((string) $t, ENT_QUOTES, 'UTF-8', false); }
function esc_attr($t) { return esc_html($t); }
function esc_url($u) { $u = esc_url_raw($u); return htmlspecialchars($u, ENT_QUOTES, 'UTF-8', false); }
function esc_url_raw($u, $p = null) { $u = trim((string) $u); return preg_match('#^((' . implode('|', $p ?? ['http', 'https', 'ftp']) . ')://|/)#', $u) ? str_replace(['"', '<', '>', ' '], ['', '', '', '%20'], $u) : ''; }
function absint($v) { return abs((int) $v); }
function wp_unslash($v) { return is_array($v) ? array_map('wp_unslash', $v) : (is_string($v) ? stripslashes($v) : $v); }
function wp_slash($v) { return is_array($v) ? array_map('wp_slash', $v) : (is_string($v) ? addslashes($v) : $v); }
function sanitize_text_field($v) { return is_scalar($v) ? trim(preg_replace('/\s+/', ' ', strip_tags((string) $v))) : ''; }
function sanitize_title($t) { return trim(preg_replace('/[^a-z0-9]+/', '-', strtolower(remove_accents($t))), '-'); }
function wp_kses_post($v) { return preg_replace('#<script.*?</script>#is', '', (string) $v); }
function wp_strip_all_tags($v) { return trim(strip_tags((string) $v)); }
function remove_accents($v) { return strtr($v, ['Á' => 'A', 'É' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ú' => 'U', 'Ñ' => 'N', 'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ñ' => 'n', 'ü' => 'u']); }
function wp_json_encode($v, $f = 0) { return json_encode($v, $f); }
function wp_list_pluck($l, $c) { return array_column($l, $c); }
function wp_basename($v) { return basename($v); }
function size_format($b, $d = 0) { return number_format($b / 1048576, $d, ',', '') . ' MB'; }
function current_time($f) { return date($f); }
function add_query_arg($k, $v, $u) { return $u . (str_contains($u, '?') ? '&' : '?') . $k . '=' . $v; }

function register_post_type($t, $a) { $GLOBALS['types'][$t] = $a; }
function register_taxonomy($t, $p, $a) { $GLOBALS['taxonomias'][$t] = $a; }
function register_post_meta($t, $k, $a) { $GLOBALS['registradas'][$k] = $a; }
function term_exists($s, $t) { return isset($GLOBALS['terminos'][$t][$s]); }
function wp_insert_term($n, $t, $a) { $GLOBALS['terminos'][$t][$a['slug']] = (object) ['term_id' => count($GLOBALS['terminos'], COUNT_RECURSIVE) + 1, 'name' => $n, 'slug' => $a['slug']]; }
function get_term_by($c, $s, $t) { return $GLOBALS['terminos'][$t][$s] ?? false; }
function get_terms($a) { return array_values(array_filter($GLOBALS['terminos'][$a['taxonomy']] ?? [], fn($t) => (bool) array_filter($GLOBALS['relaciones'], fn($r) => in_array($t->slug, $r[$a['taxonomy']] ?? [], true)))); }
function get_the_terms($id, $t) { $s = $GLOBALS['relaciones'][$id][$t] ?? []; return $s ? array_map(fn($x) => $GLOBALS['terminos'][$t][$x], $s) : false; }
function wp_set_object_terms($id, $lista, $t) {
    $GLOBALS['relaciones'][$id][$t] = array_map(function ($v) use ($t) {
        foreach ($GLOBALS['terminos'][$t] ?? [] as $s => $x) { if ($x->term_id === $v || $x->name === $v || $s === $v) { return $s; } }
        wp_insert_term($v, $t, ['slug' => sanitize_title($v)]);
        return sanitize_title($v);
    }, (array) $lista);
}

function get_post($id) { return $GLOBALS['posts'][$id] ?? null; }
function get_post_type($id) { return $GLOBALS['posts'][$id]->post_type ?? false; }
function get_post_status($id) { return $GLOBALS['posts'][$id]->post_status ?? false; }
function get_the_title($id) { return esc_html($GLOBALS['posts'][$id]->post_title ?? ''); }
function get_the_excerpt($id) { return $GLOBALS['posts'][$id]->post_excerpt ?? ''; }
function get_post_field($f, $id) { return $GLOBALS['posts'][$id]->$f ?? ''; }
function get_permalink($id) { return "https://x.test/?p=$id"; }
function get_post_type_archive_link($t) { return 'https://x.test/publicaciones/'; }
function get_page_by_path($s, $o, $t) { foreach ($GLOBALS['posts'] as $p) { if ($p->post_type === $t && ($p->post_name ?? '') === $s) { return $p; } } return null; }
function get_post_meta($id, $k, $s = false) {
    $filas = $GLOBALS['meta'][$id][$k] ?? [];
    return $s ? ($filas[0] ?? ($GLOBALS['registradas'][$k]['default'] ?? '')) : $filas;
}
function meta_saneada($k, $v) { $f = $GLOBALS['registradas'][$k]['sanitize_callback'] ?? null; $v = wp_unslash($v); return $f ? $f($v) : $v; }
function update_post_meta($id, $k, $v) { $GLOBALS['meta'][$id][$k] = [meta_saneada($k, $v)]; }
function add_post_meta($id, $k, $v) { $GLOBALS['meta'][$id][$k][] = meta_saneada($k, $v); }
function delete_post_meta($id, $k) { unset($GLOBALS['meta'][$id][$k]); }
function get_post_mime_type($id) { return $GLOBALS['posts'][$id]->mime ?? false; }
function wp_attachment_is_image($id) { return str_starts_with((string) get_post_mime_type($id), 'image/'); }
function attachment_url_to_postid($u) { foreach ($GLOBALS['posts'] as $p) { if (($p->url ?? '') === $u) { return $p->ID; } } return 0; }
function wp_get_attachment_url($id) { return isset($GLOBALS['posts'][$id]) ? "https://x.test/$id.pdf" : false; }
function wp_get_attachment_metadata($id) { return $GLOBALS['posts'][$id]->data ?? false; }
function get_attached_file($id) { return '/no/existe'; }
function wp_get_attachment_image_src($id, $s) { return !empty($GLOBALS['posts'][$id]->vista_previa) ? ["https://x.test/$id.jpg", 1, 1, true] : false; }
function wp_get_attachment_image_url($id, $s) { return wp_get_attachment_image_src($id, $s)[0] ?? false; }
function wp_get_attachment_image($id, ...$a) { return "<img $id>"; }
function get_post_thumbnail_id($id) { return get_post_meta($id, '_thumbnail_id', true) ?: 0; }
function has_blocks($c) { return str_contains($c, '<!-- wp:'); }
function wpautop($c) { return $c === '' ? '' : '<p>' . preg_replace('/\n\n+/', "</p>\n<p>", $c) . '</p>'; }

/** Filtra por tipo, estado, ids, términos y metadatos; ordena por título o por año. */
function get_posts($a) {
    $estados = (array) ($a['post_status'] ?? 'publish');
    $r = array_filter($GLOBALS['posts'], function ($p) use ($a, $estados) {
        if ($p->post_type !== $a['post_type'] || !in_array($p->post_status, $estados, true) || (isset($a['post__in']) && !in_array($p->ID, $a['post__in'], true))) { return false; }
        foreach ($a['tax_query'] ?? [] as $q) { if (!array_intersect((array) $q['terms'], $GLOBALS['relaciones'][$p->ID][$q['taxonomy']] ?? [])) { return false; } }
        foreach ($a['meta_query'] ?? [] as $q) { if (!array_intersect(array_map('strval', (array) $q['value']), array_map('strval', get_post_meta($p->ID, $q['key'])))) { return false; } }
        return true;
    });
    if (($a['orderby'] ?? '') === 'title') { uasort($r, fn($x, $y) => strcmp($x->post_title, $y->post_title)); }
    if (isset($a['meta_key'])) { uasort($r, fn($x, $y) => [get_post_meta($y->ID, $a['meta_key'], true), $x->post_title] <=> [get_post_meta($x->ID, $a['meta_key'], true), $y->post_title]); }
    $n = $a['posts_per_page'] ?? 5;
    $r = array_values($n === -1 ? $r : array_slice($r, 0, $n));
    return ($a['fields'] ?? '') === 'ids' ? array_column($r, 'ID') : $r;
}
function disparar($post) {
    $por = $GLOBALS['hooks']['save_post_' . $post->post_type] ?? [];
    ksort($por);
    foreach ($por ? array_merge(...$por) : [] as $c) { $c($post->ID, $post); }
}
function wp_update_post($a) { $p = $GLOBALS['posts'][$a['ID']]; $p->post_status = $a['post_status']; disparar($p); }
function wp_insert_post($a, $e = false) {
    if ($GLOBALS['falla']-- === 1) { return new WP_Error('db', 'fallo simulado'); }
    $id = max(array_keys($GLOBALS['posts'])) + 1;
    $GLOBALS['posts'][$id] = new WP_Post(['ID' => $id] + wp_unslash(array_diff_key($a, ['meta_input' => 1])));
    foreach ($a['meta_input'] as $k => $v) { update_post_meta($id, $k, $v); }
    disparar($GLOBALS['posts'][$id]);
    return $id;
}

function is_wp_error($v) { return $v instanceof WP_Error; }
function wp_verify_nonce(...$a) { return $GLOBALS['nonce']; }
function wp_nonce_field(...$a) { echo '<nonce>'; }
function check_ajax_referer($a) { if (!$GLOBALS['nonce']) { throw new Salida('nonce'); } }
function current_user_can(...$a) { return $GLOBALS['can']; }
function get_current_user_id() { return 9; }
function wp_is_post_revision($id) { return false; }
function wp_is_post_autosave($id) { return false; }
function set_transient($k, $v, $t) { $GLOBALS['transients'][$k] = $v; }
function get_transient($k) { return $GLOBALS['transients'][$k] ?? false; }
function delete_transient($k) { unset($GLOBALS['transients'][$k]); }
function get_option($k, $d = false) { return $GLOBALS['options'][$k] ?? $d; }
function update_option($k, $v, $a = null) { $GLOBALS['options'][$k] = $v; }
function flush_rewrite_rules($h = true) { $GLOBALS['flushes']++; }
function flacso_is_maintenance_request() { return $GLOBALS['admin']; }
function get_current_screen() { return $GLOBALS['pantalla']; }
function wp_editor($v, $id, $a) { echo '<textarea id="' . $id . '" name="' . $a['textarea_name'] . '">' . esc_html($v) . '</textarea>'; }
function wp_send_json_error($d = null, $c = 200) { throw new Salida("error $c"); }
function wp_send_json_success($d) { throw new Salida(json_encode($d, JSON_UNESCAPED_UNICODE)); }

function is_admin() { return !empty($GLOBALS['vista']['admin']); }
function is_feed() { return !empty($GLOBALS['vista']['feed']); }
function is_preview() { return !empty($GLOBALS['vista']['preview']); }
function is_singular($t) { return ($GLOBALS['vista']['tipo'] ?? '') === "ficha-$t"; }
function is_category($c) { return ($GLOBALS['vista']['tipo'] ?? '') === "categoria-$c"; }
function is_page($c) { return ($GLOBALS['vista']['tipo'] ?? '') === "pagina-$c"; }
function is_post_type_archive($t) { return ($GLOBALS['vista']['tipo'] ?? '') === "archivo-$t"; }
function get_term_link($s, $t) { return $GLOBALS['categoria'] ? "https://x.test/categoria/$s/" : new WP_Error(); }
function get_queried_object_id() { return $GLOBALS['vista']['id'] ?? 0; }
function wp_safe_redirect($u, $c = 302) { throw new Salida("$c $u"); }

function check($esperado, $real, string $caso): void {
    if ($esperado !== $real) {
        fwrite(STDERR, "FAIL: $caso\n  esperado: " . var_export($esperado, true) . "\n  real:     " . var_export($real, true) . "\n");
        exit(1);
    }
}
function nuevo(int $id, string $tipo, string $titulo, array $extra = []): void {
    $GLOBALS['posts'][$id] = new WP_Post(['ID' => $id, 'post_type' => $tipo, 'post_title' => $titulo] + $extra);
}

foreach (['-campos', '', '-catalogo', '-admin'] as $parte) {
    require dirname(__DIR__, 2) . "/modules/publicaciones/includes/class-flacso-publicaciones{$parte}.php";
}
FLACSO_Publicaciones::init();
FLACSO_Publicaciones_Catalogo::init();
FLACSO_Publicaciones_Admin::init();
