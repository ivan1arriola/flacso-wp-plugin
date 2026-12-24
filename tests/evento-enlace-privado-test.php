<?php
/** El enlace de reunión de un evento solo llega a quien puede editarlo. */
define('ABSPATH', __DIR__ . '/');
$meta = [];
$can_edit = false;
function add_action(...$args): void {}
function add_filter(...$args): void {}
function apply_filters($tag, $value) { return $value; }
function get_post($post) { return $post; }
function get_post_meta($id, $key, ...$args) { return $GLOBALS['meta'][$key] ?? ''; }
function current_user_can($cap, ...$args): bool { return $GLOBALS['can_edit'] && $cap === 'edit_post' && $args === [7]; }
function get_the_title($post): string { return $post->post_title; }
function get_the_post_thumbnail_url(...$args) { return false; }
function get_post_status($id): string { return 'publish'; }
function get_permalink($id): string { return 'https://sitio.test/evento'; }
function mysql_to_rfc3339($date): string { return $date; }
function rest_url($path): string { return $path; }
function esc_url_raw($url, ...$args): string { return $url; }
function flacso_eventos_normalize_reunion_platform($value): string { return (string) $value; }
function flacso_eventos_get_description_html($post): string { return ''; }
function flacso_eventos_get_estado($id): string { return 'programado'; }

require dirname(__DIR__) . '/modules/eventos/includes/rest.php';

function link_check(bool $condition, string $message): void {
    if (!$condition) { fwrite(STDERR, "FAIL: {$message}\n"); exit(1); }
}

$post = (object) ['ID' => 7, 'post_type' => 'evento', 'post_name' => 'charla', 'post_title' => 'Charla', 'post_date_gmt' => '', 'post_modified_gmt' => ''];
foreach (['_charla_reunion_join_url', '_charla_zoom_join_url'] as $key) {
    $meta = [$key => 'https://zoom.us/j/123', '_charla_youtube_transmision_url' => 'https://youtu.be/x', '_evento_formulario_url' => 'https://form.test'];
    $can_edit = false;
    $public = flacso_eventos_build_event_data($post);
    link_check(strpos(json_encode($public, JSON_UNESCAPED_SLASHES), 'zoom.us') === false, "{$key} no se publica");
    link_check(array_key_exists('reunion_join_url', $public) && array_key_exists('zoom_join_url', $public), 'los campos siguen presentes, vacíos');
    link_check($public['youtube_transmision_url'] === 'https://youtu.be/x' && $public['inscripcion']['url'] === 'https://form.test', 'transmisión e inscripción siguen públicas');
    $can_edit = true;
    $editor = flacso_eventos_build_event_data($post);
    link_check($editor['reunion_join_url'] === 'https://zoom.us/j/123' && $editor['meta']['_charla_zoom_join_url'] === 'https://zoom.us/j/123', 'quien edita recibe el enlace');
}
echo "OK evento enlace privado\n";
