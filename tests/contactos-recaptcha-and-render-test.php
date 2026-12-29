<?php
define('ABSPATH', __DIR__ . '/');
define('FC_PLUGIN_URL', 'https://flacso.test/wp-content/plugins/flacso-uruguay-plugin/modules/formularios/');
define('FC_PLUGIN_VERSION', '1.0.0');
define('FC_PLUGIN_DIR', dirname(__DIR__) . '/modules/formularios/');

function rc_check(bool $ok, string $msg): void {
    if (!$ok) {
        fwrite(STDERR, "FAIL: {$msg}\n");
        exit(1);
    }
}

$GLOBALS['opts'] = [];
$GLOBALS['transients'] = [];
$GLOBALS['enqueued_scripts'] = [];
$GLOBALS['inline_scripts'] = [];

function get_option($k, $d = false) { return $GLOBALS['opts'][$k] ?? $d; }
function wp_unslash($v) { return $v; }
function sanitize_text_field($v) { return trim(strip_tags((string) $v)); }
function sanitize_textarea_field($v) { return trim(strip_tags((string) $v)); }
function sanitize_email($v) { return trim((string) $v); }
function sanitize_key($v) { return strtolower((string) preg_replace('/[^a-zA-Z0-9_\-]/', '', (string) $v)); }
function esc_html($v) { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); }
function esc_attr($v) { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); }
function esc_textarea($v) { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); }
function esc_url($v) { return (string) $v; }
function esc_js($v) { return addslashes((string) $v); }
function __($t, $d = null) { return (string) $t; }
function esc_html__($t, $d = null) { return (string) $t; }
function esc_html_e($t, $d = null) { echo esc_html($t); }
function admin_url($p = '') { return 'https://flacso.test/wp-admin/' . ltrim((string) $p, '/'); }
function wp_nonce_field($a, $n) { echo '<input type="hidden" name="' . esc_attr($n) . '" value="test-nonce" />'; }
function wp_get_referer() { return 'https://flacso.test/contactos/'; }
function shortcode_atts($d, $a) { return array_merge($d, array_intersect_key((array) $a, $d)); }
function wp_validate_boolean($v) { return is_string($v) && 'false' === strtolower($v) ? false : (bool) $v; }
function add_action(...$a) {}
function add_filter(...$a) {}
function get_transient($k) { return $GLOBALS['transients'][$k] ?? false; }
function fc_confirmation_key(string $t): string { return 'fc_conf_' . md5($t); }
$GLOBALS['registered_scripts'] = [];
function wp_register_style(...$a) {}
function wp_register_script($handle, $src = '', $deps = [], $ver = false, $in_footer = false) { $GLOBALS['registered_scripts'][$handle] = $ver; }
function wp_enqueue_style(...$a) {}
function wp_style_is(...$a) { return false; }
function wp_enqueue_script($handle, $src = '') { $GLOBALS['enqueued_scripts'][$handle] = $src; }
function wp_add_inline_script($handle, $code) { $GLOBALS['inline_scripts'][$handle] = $code; }
class WP_Error { public function get_error_message() { return 'Connection timed out'; } }
function is_wp_error($v) { return $v instanceof WP_Error; }
function wp_remote_retrieve_response_code($r) { return $r['response']['code'] ?? 0; }
function wp_remote_retrieve_body($r) { return $r['body'] ?? ''; }
function wp_remote_post($url, $args) { return ($GLOBALS['http_stub'])($url, $args); }

$root = dirname(__DIR__);
require $root . '/modules/formularios/includes/validation.php';
require $root . '/modules/formularios/includes/error-policy.php';
require $root . '/modules/formularios/includes/assets.php';
require $root . '/modules/formularios/includes/form-render.php';

// 1. Pruebas detalladas de fc_verify_recaptcha_detailed.
$GLOBALS['opts'] = ['fc_use_recaptcha' => '1', 'fc_recaptcha_site_key' => 'site-1', 'fc_recaptcha_secret_key' => 'sec-1'];
rc_check(fc_verify_recaptcha_detailed('')['reason'] === 'token_missing', 'Empty token -> token_missing');

$GLOBALS['http_stub'] = fn() => new WP_Error();
rc_check(fc_verify_recaptcha_detailed('abc')['reason'] === 'google_unreachable', 'WP_Error -> google_unreachable');

$GLOBALS['http_stub'] = fn() => ['response' => ['code' => 503], 'body' => 'Service Unavailable'];
rc_check(fc_verify_recaptcha_detailed('abc')['reason'] === 'google_unreachable', 'HTTP 503 -> google_unreachable');

$GLOBALS['http_stub'] = fn() => ['response' => ['code' => 200], 'body' => json_encode(['success' => false, 'error-codes' => ['timeout-or-duplicate']])];
rc_check(fc_verify_recaptcha_detailed('abc')['reason'] === 'token_expired', 'timeout-or-duplicate -> token_expired');

$GLOBALS['http_stub'] = fn() => ['response' => ['code' => 200], 'body' => json_encode(['success' => false, 'error-codes' => ['invalid-input-secret']])];
rc_check(fc_verify_recaptcha_detailed('abc')['reason'] === 'invalid_secret', 'invalid-input-secret -> invalid_secret');

$GLOBALS['http_stub'] = fn() => ['response' => ['code' => 200], 'body' => json_encode(['success' => true, 'score' => 0.2, 'action' => 'fc_submit'])];
rc_check(fc_verify_recaptcha_detailed('abc')['reason'] === 'low_score', 'Low score -> low_score');

$GLOBALS['http_stub'] = fn() => ['response' => ['code' => 200], 'body' => json_encode(['success' => true, 'score' => 0.9, 'action' => 'other'])];
rc_check(fc_verify_recaptcha_detailed('abc')['reason'] === 'bad_action', 'Wrong action -> bad_action');

$GLOBALS['http_stub'] = fn() => ['response' => ['code' => 200], 'body' => json_encode(['success' => true, 'score' => 0.9, 'action' => 'fc_submit'])];
$ok = fc_verify_recaptcha_detailed('abc');
rc_check($ok['ok'] === true && $ok['score'] === 0.9, 'Valid score & action -> ok');

// 2. Disponibilidad y render cuando faltan claves.
$GLOBALS['opts'] = ['fc_use_recaptcha' => '1', 'fc_recaptcha_site_key' => '', 'fc_recaptcha_secret_key' => ''];
$_GET = ['fc_exito' => '1']; // Visita directa sin transient válido jamás confirma.
$GLOBALS['enqueued_scripts'] = [];
$html_unavail = fc_render_form([]);
rc_check(!fc_is_general_form_available(), 'Form unavailable when reCAPTCHA active without keys');
rc_check(strpos($html_unavail, 'fc-unavailable-notice') !== false && strpos($html_unavail, 'mailto:inscripciones@flacso.edu.uy') !== false, 'Shows unavailability notice with institutional email');
rc_check(strpos($html_unavail, '<fieldset disabled aria-disabled="true"') !== false, 'Disables form controls when unavailable');
rc_check(strpos($html_unavail, '¡Consulta enviada!') === false, 'Direct ?fc_exito=1 without valid transient never shows success');
rc_check(!isset($GLOBALS['enqueued_scripts']['fc-recaptcha']), 'Does not enqueue reCAPTCHA script without both keys');

// 3. Con solo site_key sin secret_key, tampoco encola script ni habilita el formulario.
$GLOBALS['opts'] = ['fc_use_recaptcha' => '1', 'fc_recaptcha_site_key' => 'site-only', 'fc_recaptcha_secret_key' => ''];
$GLOBALS['enqueued_scripts'] = [];
$html_half = fc_render_form([]);
rc_check(!isset($GLOBALS['enqueued_scripts']['fc-recaptcha']) && strpos($html_half, 'fc-unavailable-notice') !== false, 'Public key alone keeps form unavailable and skips script');

// 4. Con ambas claves válidas: habilitado, encola script y expone fcAcquireRecaptchaToken.
$GLOBALS['opts'] = ['fc_use_recaptcha' => '1', 'fc_recaptcha_site_key' => '6LtestSiteKey', 'fc_recaptcha_secret_key' => '6LtestSecretKey'];
$_GET = [];
$GLOBALS['enqueued_scripts'] = [];
$GLOBALS['inline_scripts'] = [];
$html_ok = fc_render_form([]);
rc_check(strpos($html_ok, 'fc-unavailable-notice') === false && strpos($html_ok, 'data-fc-recaptcha="1"') !== false && strpos($html_ok, 'data-fc-available="1"') !== false, 'Available form renders enabled with reCAPTCHA attributes');
rc_check(isset($GLOBALS['enqueued_scripts']['fc-recaptcha']) && strpos($GLOBALS['enqueued_scripts']['fc-recaptcha'], 'render=6LtestSiteKey') !== false, 'Enqueues Google reCAPTCHA script');
rc_check(strpos($GLOBALS['inline_scripts']['fc-recaptcha'] ?? '', 'fcAcquireRecaptchaToken') !== false && strpos($GLOBALS['inline_scripts']['fc-recaptcha'] ?? '', 'grecaptcha.execute') !== false, 'Inline script defines fcAcquireRecaptchaToken and grecaptcha.execute');

// 5. Cache-busting por filemtime y respaldo inline ante JS cacheado.
fc_register_assets();
rc_check(
    isset($GLOBALS['registered_scripts']['fc-scripts'])
        && (string) $GLOBALS['registered_scripts']['fc-scripts'] !== FC_PLUGIN_VERSION
        && ctype_digit((string) $GLOBALS['registered_scripts']['fc-scripts']),
    'fc-scripts uses filemtime version instead of static FC_PLUGIN_VERSION'
);
rc_check(strpos($GLOBALS['inline_scripts']['fc-recaptcha'] ?? '', 'data-fc-js-v2') !== false, 'Inline reCAPTCHA script includes fallback for cached JS');

// 6. Contrato JS frente a página cacheada sin script fcAcquireRecaptchaToken.
$js = (string) file_get_contents($root . '/modules/formularios/assets/js/formulario-consultas.js');
rc_check(strpos($js, "typeof window.fcAcquireRecaptchaToken !== 'function'") !== false && strpos($js, 'fc-client-error') !== false, 'Client JS handles missing reCAPTCHA script on cached HTML without submitting');
rc_check(strpos($js, 'data-fc-js-v2') !== false, 'Client JS marks data-fc-js-v2');

echo "OK contactos reCAPTCHA, render and cached-script resilience\n";
