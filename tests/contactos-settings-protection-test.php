<?php
define('ABSPATH', __DIR__ . '/');
define('DAY_IN_SECONDS', 86400);

function sp_check(bool $ok, string $msg): void {
    if (!$ok) {
        fwrite(STDERR, "FAIL: {$msg}\n");
        exit(1);
    }
}

$GLOBALS['opts'] = [
    'fc_use_recaptcha'        => '1',
    'fc_recaptcha_site_key'   => '6LsiteKeyReal123',
    'fc_recaptcha_secret_key' => '6LsecretKeyReal123',
    'fc_telegram_bot_token'   => '123:TG',
];
$GLOBALS['settings_errors'] = [];

function is_admin() { return false; }
function add_action(...$a) {}
function add_filter(...$a) {}
function get_option($k, $d = false) { return $GLOBALS['opts'][$k] ?? $d; }
function update_option($k, $v, $autoload = null) { $GLOBALS['opts'][$k] = $v; return true; }
function sanitize_text_field($v) { return trim(strip_tags((string) $v)); }
function sanitize_textarea_field($v) { return trim(strip_tags((string) $v)); }
function sanitize_email($v) { return trim((string) $v); }
function esc_url_raw($v) { return trim((string) $v); }
function wp_unslash($v) { return is_array($v) ? array_map("wp_unslash", $v) : stripslashes((string) $v); }
function wp_kses_post($v) { return (string) $v; }
function wp_specialchars_decode($v, $q = 0) { return (string) $v; }
function get_bloginfo($k = '') { return 'FLACSO Uruguay'; }
function __($t, $d = null) { return (string) $t; }
function esc_html__($t, $d = null) { return (string) $t; }
function esc_html_e($t, $d = null) { echo (string) $t; }
function esc_attr($t) { return htmlspecialchars((string) $t, ENT_QUOTES, 'UTF-8'); }
function esc_html($t) { return htmlspecialchars((string) $t, ENT_QUOTES, 'UTF-8'); }
function add_settings_error($s, $c, $m, $t = 'error') { $GLOBALS['settings_errors'][] = [$s, $c, $t]; }
function rest_ensure_response($d) { return $d; }
function rest_sanitize_boolean($v) { return (bool) $v; }
function current_user_can($c) { return true; }
class FLACSO_Telegram { const OPTION_BOT_TOKEN = 'fc_telegram_bot_token'; const OPTION_CHAT_ID = 'fc_telegram_chat_id'; }
class FLACSO_Error_Notifier { const OPTION_EMAIL = 'flacso_error_email'; }
class FLACSO_Admin_Menu { const OPTION = 'flacso_unified_menu'; }
class FLACSO_Carta_Settings { public static function all() { return []; } public static function update_from_payload($p) {} }
class WP_REST_Request {
    private $json;
    public function __construct(array $json = []) { $this->json = $json; }
    public function get_json_params() { return $this->json; }
    public function get_param($k) { return null; }
}

$root = dirname(__DIR__);
require_once $root . '/includes/core/class-flacso-integrations-settings.php';
require_once $root . '/includes/core/class-flacso-system-settings.php';
require_once $root . '/includes/core/class-flacso-page-cache.php';
require_once $root . '/modules/oferta-academica/includes/class-academic-settings-api.php';
require_once $root . '/modules/formularios/includes/general-inquiry-trace.php';

// 1. FLACSO_System_Settings preserva site_key si se envía vacía con reCAPTCHA activo.
$_POST = ['fc_use_recaptcha' => '1', 'fc_recaptcha_site_key' => ''];
sp_check(FLACSO_System_Settings::sanitize_recaptcha_site_key('') === '6LsiteKeyReal123', 'System settings preserves existing site_key when reCAPTCHA is active');
sp_check(FLACSO_Integrations_Settings::sanitize_secret_keep('fc_recaptcha_secret_key', '') === '6LsecretKeyReal123', 'System settings preserves existing secret_key on empty submit');

// 2. No permite activar reCAPTCHA desde 0 si faltan claves.
$GLOBALS['opts']['fc_use_recaptcha'] = '0';
$GLOBALS['opts']['fc_recaptcha_site_key'] = '';
$GLOBALS['opts']['fc_recaptcha_secret_key'] = '';
$_POST = ['fc_use_recaptcha' => '1', 'fc_recaptcha_site_key' => '', 'fc_recaptcha_secret_key' => ''];
sp_check(FLACSO_System_Settings::sanitize_use_recaptcha('1') === '0', 'Cannot enable reCAPTCHA without both keys');

// 3. FLACSO_Academic_Settings_API ignora vacíos y ******** en secretos y site_key activa.
$GLOBALS['opts'] = [
    'fc_use_recaptcha'        => '1',
    'fc_recaptcha_site_key'   => '6LsiteKeyReal123',
    'fc_recaptcha_secret_key' => '6LsecretKeyReal123',
    'fc_telegram_bot_token'   => '123:TG',
    'flacso_mailjet_api_key'  => 'mj1',
    'flacso_mailjet_secret_key' => 'mj2',
    'flacso_meta_access_token' => 'EAAG123',
];
FLACSO_Academic_Settings_API::update_settings(new WP_REST_Request([
    'fc_recaptcha_site_key'   => '',
    'fc_recaptcha_secret_key' => '',
    'fc_telegram_bot_token'   => '********',
    'flacso_mailjet_api_key'  => '',
    'flacso_meta_access_token' => '',
]));
sp_check($GLOBALS['opts']['fc_recaptcha_site_key'] === '6LsiteKeyReal123', 'REST API preserves site_key when empty while reCAPTCHA active');
sp_check($GLOBALS['opts']['fc_recaptcha_secret_key'] === '6LsecretKeyReal123', 'REST API ignores empty secret_key');
sp_check($GLOBALS['opts']['fc_telegram_bot_token'] === '123:TG', 'REST API ignores masked telegram token');
sp_check($GLOBALS['opts']['flacso_mailjet_api_key'] === 'mj1', 'REST API ignores empty mailjet key');
sp_check($GLOBALS['opts']['flacso_meta_access_token'] === 'EAAG123', 'REST API ignores empty meta token');

// 4. FLACSO_Page_Cache incluye todas las opciones relevantes de Contactos.
foreach (['fc_use_recaptcha', 'fc_recaptcha_site_key', 'fc_recaptcha_secret_key', 'fc_destinatario_email'] as $opt) {
    sp_check(FLACSO_Page_Cache::affects_public_pages($opt), "Page cache invalidates on {$opt}");
}

// 5. FLACSO_General_Inquiry_Trace purga >30 días y sanitiza sin aceptar PII.
$GLOBALS['wpdb'] = new class {
    public $prefix = 'wp_';
    public $queries = [];
    public $inserts = [];
    public function prepare($sql, ...$args) { return vsprintf(str_replace('%s', "'%s'", $sql), $args); }
    public function get_var($sql) { return 0; }
    public function query($sql) { $this->queries[] = $sql; return 4; }
    public function insert($table, $row, $fmt) { $this->inserts[] = [$table, $row]; return 1; }
};
$GLOBALS['opts'][FLACSO_General_Inquiry_Trace::OPTION_SCHEMA] = FLACSO_General_Inquiry_Trace::SCHEMA_VERSION;
$GLOBALS['fc_trace_sink'] = [];
FLACSO_General_Inquiry_Trace::record([
    'event_id'           => 'evt-123',
    'validation_result'  => 'ok',
    'reception_status'   => 'sent',
    'ack_status'         => 'sent',
    'telegram_status'    => 'sent',
    'reception_email_id' => 55,
    'ack_email_id'       => 56,
    'error_category'     => '',
    'email'              => 'secret@example.org',
    'nombre'             => 'Privado',
]);
sp_check(count($GLOBALS['wpdb']->inserts) === 1, 'Trace writes row via wpdb');
$saved_row = $GLOBALS['wpdb']->inserts[0][1];
sp_check(!array_key_exists('email', $saved_row) && !array_key_exists('nombre', $saved_row) && $saved_row['reception_email_id'] === 55, 'Trace strips unknown PII fields');
$deleted = FLACSO_General_Inquiry_Trace::purge_expired();
sp_check($deleted === 4 && strpos($GLOBALS['wpdb']->queries[0], 'WHERE created_at <') !== false, 'Purge deletes rows older than 30 days');

echo "OK contactos settings protection, page cache and trace purge\n";
