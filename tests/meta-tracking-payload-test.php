<?php
/** Conversions API: dominio de producción, URL de origen y datos que el navegador no puede pisar. */
define('ABSPATH', dirname(__DIR__) . '/');
$GLOBALS['home'] = 'https://flacso.edu.uy';
function add_action(...$a) {}
function home_url($p = '') { return $GLOBALS['home'] . $p; }
function wp_parse_url($u, $c = -1) { return parse_url($u, $c); }
function wp_unslash($v) { return $v; }
function sanitize_text_field($v) { return trim((string) $v); }
function sanitize_key($v) { return preg_replace('/[^a-z0-9_\-]/', '', strtolower((string) $v)); }
function esc_url_raw($v) { return (string) $v; }
function is_admin() { return false; }
function flacso_get_user_ip() { return '200.40.1.2'; }
class FLACSO_Integrations_Settings {
    public static function get_meta_settings(): array {
        return ['enabled' => true, 'pixel_id' => '1', 'access_token' => 't', 'test_event_code' => '', 'track_pageview' => true, 'capi_enabled' => true, 'is_ready' => true];
    }
}
require dirname(__DIR__) . '/includes/core/class-flacso-meta-tracking.php';

function meta_assert(bool $ok, string $msg): void {
    if (!$ok) { fwrite(STDERR, "FAIL: {$msg}\n"); exit(1); }
}
function meta_call(string $method, ...$args) {
    $m = new ReflectionMethod('FLACSO_Meta_Tracking', $method);
    if (PHP_VERSION_ID < 80100) { $m->setAccessible(true); }
    return $m->invoke(null, ...$args);
}

meta_assert(meta_call('get_settings')['enabled'] === true, 'producción mide');
foreach (['https://www.flacso.edu.uy', 'https://ivan1arriola.ddns.net', 'http://flacso-uy.local', 'https://flacso.edu.uy.example.org'] as $home) {
    $GLOBALS['home'] = $home;
    $s = meta_call('get_settings');
    meta_assert($s['enabled'] === false && $s['capi_enabled'] === false, "no mide en {$home}");
}
$GLOBALS['home'] = 'https://flacso.edu.uy';

$url = 'sanitize_event_source_url';
meta_assert(meta_call($url, 'https://flacso.edu.uy/gracias/?correo=ana@example.org&utm_source=ig&fbclid=Ab_c-1#x') === 'https://flacso.edu.uy/gracias/?utm_source=ig&fbclid=Ab_c-1', 'solo conserva campaña');
foreach (['https://otro.example/x', 'http://flacso.edu.uy/x', 'https://pruebas.flacso.edu.uy/x', 'no-es-url', ''] as $bad) {
    meta_assert(meta_call($url, $bad) === 'https://flacso.edu.uy/', "URL ajena: {$bad}");
}
meta_assert(meta_call($url, 'https://flacso.edu.uy/x?utm_content=ana%40example.org') === 'https://flacso.edu.uy/x', 'correo dentro de una utm se descarta');
meta_assert(meta_call($url, 'https://flacso.edu.uy/x?utm_source[]=a') === 'https://flacso.edu.uy/x', 'utm en arreglo se descarta');

$_SERVER['HTTP_USER_AGENT'] = 'UA real';
$event = meta_call('build_capi_request_payload', 'Lead', 'e1', [
    'client_ip_address' => '6.6.6.6', 'client_user_agent' => 'falso', 'fbp' => 'falso', 'fbc' => 'falso', 'external_id' => 'falso', 'offer_code' => 'dg',
], ['external_id' => 'Ext-9', 'fbp' => 'fb.1.2.3', 'fbc' => 'fb.1.2.' . str_repeat('a', 212), 'user_data' => ['external_id' => 'falso', 'em' => 'Ana@Example.org']]);
$u = $event['user_data'];
meta_assert($u['client_ip_address'] === '200.40.1.2' && $u['client_user_agent'] === 'UA real', 'IP y agente son los del servidor');
meta_assert($u['fbp'] === 'fb.1.2.3' && strlen($u['fbc']) === 219, 'fbp y fbc son los de las cookies, sin recortar');
// El portal envía el mismo hash: sha256 de la cookie flacso_external_id.
meta_assert($u['external_id'] === hash('sha256', 'ext-9'), 'external_id con hash y sin pisar');
meta_assert($u['em'] === hash('sha256', 'ana@example.org'), 'correo con hash');
meta_assert($event['custom_data'] === ['offer_code' => 'dg'], 'los reservados no caen en custom_data');
echo "OK\n";
