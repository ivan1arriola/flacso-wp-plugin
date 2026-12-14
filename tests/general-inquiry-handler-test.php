<?php
define('ABSPATH', __DIR__ . '/');
define('MINUTE_IN_SECONDS', 60);
define('DAY_IN_SECONDS', 86400);
class Redirect extends Exception {}
$GLOBALS['options'] = [];
$GLOBALS['transients'] = [];
$GLOBALS['deliveries'] = 0;
$GLOBALS['fc_trace_sink'] = [];
$GLOBALS['recaptcha_result'] = ['ok' => true, 'reason' => 'ok', 'score' => 0.9, 'error_codes' => []];
$GLOBALS['incidents'] = [];

function check($ok, $message) { if (!$ok) { fwrite(STDERR, "FAIL: $message\n"); exit(1); } }
function add_action(...$args) {}
function wp_verify_nonce(...$args) { return true; }
function wp_unslash($value) { return $value; }
function sanitize_text_field($value) { return trim((string) $value); }
function sanitize_email($value) { return trim((string) $value); }
function sanitize_textarea_field($value) { return trim((string) $value); }
function wp_kses_post($value) { return strip_tags((string) $value); }
function wp_strip_all_tags($value) { return strip_tags((string) $value); }
function is_email($value) { return filter_var($value, FILTER_VALIDATE_EMAIL); }
function fc_is_spam_content(...$args) { return !empty($GLOBALS['spam']); }
function fc_verify_recaptcha_detailed($token) {
    if (!empty($GLOBALS['use_token_rule'])) {
        return $token === 'valid-token'
            ? ['ok' => true, 'reason' => 'ok', 'score' => 0.9, 'error_codes' => []]
            : ['ok' => false, 'reason' => ($token === '' ? 'token_missing' : 'invalid_token'), 'score' => null, 'error_codes' => []];
    }
    return $GLOBALS['recaptcha_result'];
}
function fc_verify_recaptcha($token) { return !empty(fc_verify_recaptcha_detailed($token)['ok']); }
function get_option($key, $default = false) { return $GLOBALS['options'][$key] ?? $default; }
function add_option($key, $value, ...$args) { if (isset($GLOBALS['options'][$key])) return false; $GLOBALS['options'][$key] = $value; if (!empty($GLOBALS['simulate_finished_concurrent_request'])) $GLOBALS['transients'][substr($key, 0, -5)] = 1; return true; }
function delete_option($key) { unset($GLOBALS['options'][$key]); }
function get_transient($key) { return $GLOBALS['transients'][$key] ?? false; }
function set_transient($key, $value, $ttl) { $GLOBALS['transients'][$key] = $value; }
function delete_transient($key) { unset($GLOBALS['transients'][$key]); }
function wp_get_referer() { return 'https://flacso.test/contactos/'; }
function home_url($path = '') { return 'https://flacso.test/' . ltrim((string) $path, '/'); }
function fc_get_gracias_url_from_referer() { return 'https://flacso.test/confirmacion-consulta/'; }
function add_query_arg($key, $value, $url = null) { if (is_array($key)) return $value . '?' . http_build_query($key); return $url . '?' . http_build_query([$key => $value]); }
function wp_safe_redirect($url) { throw new Redirect($url); }
function wp_generate_uuid4() { return 'test-inquiry-' . (++$GLOBALS['uuid_seq']); }
$GLOBALS['uuid_seq'] = 0;
function current_time($format) { return '2026-12-14T15:00:00Z'; }
function fc_form_error_reference($form) { return 'TEST-REFERENCE'; }
function fc_notify_form_admin_error($data) { $GLOBALS['incident'] = $data; $GLOBALS['incidents'][] = $data; }
function fc_send_general_inquiry($data) { $GLOBALS['deliveries']++; $GLOBALS['payload'] = $data; return $GLOBALS['delivery_result']; }
function fc_dispatch_info_request_webhook(...$args) { throw new Exception('Legacy editor must not be called'); }
function wp_generate_password(...$args) { return 'TOKEN1234567890abcdefghijklmnopq'; }
function fc_confirmation_key(string $reference): string { return 'fc_conf_' . md5($reference); }

require dirname(__DIR__) . '/modules/formularios/includes/general-inquiry-trace.php';
require dirname(__DIR__) . '/modules/formularios/includes/form-handlers.php';

$_POST = [
    'fc_nonce'    => 'valid',
    'fc_nombre'   => 'Ana',
    'fc_apellido' => 'Pérez',
    'fc_email'    => 'ana@example.org',
    'fc_telefono' => '+59899123456',
    'fc_asunto'   => 'Horarios',
    'fc_mensaje'  => 'Quisiera información',
];
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
function submit() { try { fc_handle_form_submit(); } catch (Redirect $redirect) { return $redirect->getMessage(); } throw new Exception('No redirect'); }

// 1. Ambas claves ausentes, solo pública, solo privada.
$GLOBALS['options']['fc_use_recaptcha'] = '1';
check(strpos(submit(), 'fc_error=config_unavailable') !== false, 'Missing both reCAPTCHA keys redirects to config_unavailable');
$GLOBALS['options']['fc_recaptcha_site_key'] = 'test-public';
check(strpos(submit(), 'fc_error=config_unavailable') !== false, 'Public key alone cannot enable delivery');
unset($GLOBALS['options']['fc_recaptcha_site_key']);
$GLOBALS['options']['fc_recaptcha_secret_key'] = 'test-private';
check(strpos(submit(), 'fc_error=config_unavailable') !== false, 'Secret key alone cannot enable delivery');

// 2. Token ausente, vencido, Google unreachable, rechazado por score/token, secreto inválido.
$GLOBALS['options']['fc_recaptcha_site_key'] = 'test-public';
$GLOBALS['use_token_rule'] = true;
check(strpos(submit(), 'fc_error=token_missing') !== false, 'Missing reCAPTCHA token returns token_missing');
$_POST['fc_recaptcha_token'] = 'invalid-token';
check(strpos(submit(), 'fc_error=security_rejected') !== false, 'Rejected reCAPTCHA token returns security_rejected');
$GLOBALS['use_token_rule'] = false;

$GLOBALS['recaptcha_result'] = ['ok' => false, 'reason' => 'token_expired', 'score' => null, 'error_codes' => ['timeout-or-duplicate']];
check(strpos(submit(), 'fc_error=token_expired') !== false, 'Expired token returns token_expired');
$draft = $GLOBALS['transients'][fc_confirmation_key('TOKEN1234567890abcdefghijklmnopq')] ?? null;
check(is_array($draft) && $draft['ok'] === false && $draft['mensaje'] === 'Quisiera información', 'Recoverable reCAPTCHA error keeps user draft without confirming');

$GLOBALS['recaptcha_result'] = ['ok' => false, 'reason' => 'google_unreachable', 'score' => null, 'error_codes' => []];
check(strpos(submit(), 'fc_error=recaptcha_unreachable') !== false, 'Google outage returns recaptcha_unreachable');

$GLOBALS['recaptcha_result'] = ['ok' => false, 'reason' => 'invalid_secret', 'score' => null, 'error_codes' => ['invalid-input-secret']];
check(strpos(submit(), 'fc_error=config_unavailable') !== false, 'Invalid secret in Google returns config_unavailable');

// 3. Honeypots & spam.
$GLOBALS['recaptcha_result'] = ['ok' => true, 'reason' => 'ok', 'score' => 0.9, 'error_codes' => []];
$_POST['website'] = 'filled';
check(strpos(submit(), 'fc_error=validation') !== false, 'Honeypot website cannot confirm delivery');
unset($_POST['website']);
$_POST['fc_company'] = 'bot-co';
check(strpos(submit(), 'fc_error=validation') !== false, 'Honeypot fc_company cannot confirm delivery');
unset($_POST['fc_company']);
$GLOBALS['spam'] = true;
check(strpos(submit(), 'fc_error=validation') !== false, 'Spam discard cannot confirm delivery');
unset($GLOBALS['spam']);
check($GLOBALS['deliveries'] === 0, 'Rejected submissions never reach Mautic');

// 4. Envío válido (recepción + acuse + Telegram) y trazabilidad sin PII.
$GLOBALS['options'] = [];
$GLOBALS['transients'] = [];
$GLOBALS['fc_trace_sink'] = [];
$GLOBALS['delivery_result'] = ['ok' => true, 'reception_email_id' => 101, 'acuse' => 'sent', 'acuse_email_id' => 102, 'telegram' => 'sent'];
$success_url = submit();
check(strpos($success_url, 'confirmacion-consulta') !== false, 'Successful Mautic handoff confirms the consultation');
check(strpos($success_url, 'fc_exito=1') === false, 'Successful redirect uses confirmacion-consulta, not fc_exito');
check(strpos($success_url, 'fc_token=TOKEN1234567890abcdefghijklmnopq') !== false && strpos($success_url, 'TEST-REFERENCE') === false && !preg_match('/fc_email|fc_nombre|fc_apellido|fc_asunto|%40|@/', $success_url), 'Confirmation URL carries no personal data');
$conf = $GLOBALS['transients'][fc_confirmation_key('TOKEN1234567890abcdefghijklmnopq')] ?? null;
check(is_array($conf) && $conf['ok'] === true && $conf['email'] === 'ana@example.org' && $conf['acuse'] === 'sent', 'Confirmation data is stored server-side');
check($GLOBALS['deliveries'] === 1 && $GLOBALS['payload']['email'] === 'ana@example.org', 'Form submits contact data to Mautic processing');
check($GLOBALS['payload']['reference'] === 'TEST-REFERENCE', 'Tracking reference accompanies the consultation');
$last_trace = end($GLOBALS['fc_trace_sink']);
check(is_array($last_trace) && $last_trace['validation_result'] === 'ok' && $last_trace['reception_status'] === 'sent' && $last_trace['ack_status'] === 'sent' && $last_trace['reception_email_id'] === 101 && $last_trace['ack_email_id'] === 102, 'Trace records technical IDs and statuses');
$trace_json = json_encode($GLOBALS['fc_trace_sink']);
check(strpos($trace_json, 'ana@example.org') === false && strpos($trace_json, 'Quisiera') === false && strpos($trace_json, '59899123456') === false, 'Trace never stores PII');

// 5. Duplicado confirmado no reenvía y marca lead_tracked=true.
$dup_url = submit();
check(strpos($dup_url, 'confirmacion-consulta') !== false && $GLOBALS['deliveries'] === 1, 'Repeated successful submission does not send twice');
$dup_conf = $GLOBALS['transients'][fc_confirmation_key('TOKEN1234567890abcdefghijklmnopq')] ?? null;
check(is_array($dup_conf) && !empty($dup_conf['duplicate']) && !empty($dup_conf['lead_tracked']), 'Duplicate redirect skips re-tracking Lead');

// 6. Fallo exclusivo de acuse confirma recepción y avisa admin.
$GLOBALS['transients'] = [];
$GLOBALS['incidents'] = [];
$GLOBALS['delivery_result'] = ['ok' => true, 'reception_email_id' => 201, 'acuse' => 'failed', 'acuse_email_id' => 0, 'acuse_error' => 'SMTP bounce', 'telegram' => 'sent'];
$ack_fail_url = submit();
check(strpos($ack_fail_url, 'confirmacion-consulta') !== false && count($GLOBALS['incidents']) === 1, 'Ack failure confirms reception and notifies admin');
$ack_fail_conf = $GLOBALS['transients'][fc_confirmation_key('TOKEN1234567890abcdefghijklmnopq')] ?? null;
check(($ack_fail_conf['acuse'] ?? '') === 'failed', 'Confirmation transient preserves ack failure state');

// 7. Fallo de Telegram no impide confirmar recepción.
$GLOBALS['transients'] = [];
$GLOBALS['delivery_result'] = ['ok' => true, 'reception_email_id' => 301, 'acuse' => 'sent', 'acuse_email_id' => 302, 'telegram' => 'failed'];
check(strpos(submit(), 'confirmacion-consulta') !== false, 'Telegram failure does not block confirmation');
check(end($GLOBALS['fc_trace_sink'])['telegram_status'] === 'failed', 'Trace captures Telegram failure');

// 8. Fallo de recepción en Mautic y acceptance_unknown.
$GLOBALS['transients'] = [];
$GLOBALS['delivery_result'] = ['ok' => false, 'acceptance_unknown' => false, 'error' => '400 Bad Request', 'telegram' => 'sent'];
$error_url = submit();
check(strpos($error_url, 'fc_error=unavailable') !== false && empty($GLOBALS['options']), 'Definite failure releases the lock and offers a retry');
check(strpos($error_url, 'fc_reference=TEST-REFERENCE') !== false && strpos($error_url, 'fc_token=') !== false && !preg_match('/fc_email|fc_nombre|%40|@/', $error_url), 'Error URL carries reference and token but no personal data');

$GLOBALS['transients'] = [];
$GLOBALS['delivery_result'] = ['ok' => false, 'acceptance_unknown' => true, 'error' => 'Timeout', 'telegram' => 'sent'];
check(strpos(submit(), 'fc_error=unconfirmed') !== false, 'Unknown delivery cannot show success');
$attempts = $GLOBALS['deliveries'];
check(strpos(submit(), 'fc_error=unconfirmed') !== false && $GLOBALS['deliveries'] === $attempts, 'Unknown delivery blocks resending until reconciliation');

// 9. Lock huérfano antiguo (>15 min, unknown=false) se limpia automáticamente.
$fingerprint = hash('sha256', 'ana@example.org|horarios|quisiera información');
$GLOBALS['transients'] = ['fc_form_lock_meta_' . $fingerprint => ['ref' => 'OLD', 'ts' => time() - 1200, 'unknown' => false]];
$GLOBALS['options'] = ['fc_form_duplicate_' . $fingerprint . '_lock' => 'OLD'];
$GLOBALS['delivery_result'] = ['ok' => true, 'reception_email_id' => 401, 'acuse' => 'sent', 'acuse_email_id' => 402, 'telegram' => 'sent'];
check(strpos(submit(), 'confirmacion-consulta') !== false && $GLOBALS['deliveries'] === $attempts + 1, 'Stale non-unknown lock (>15m) is cleared automatically');

// 10. Solicitud concurrente terminada antes de adquirir lock.
$GLOBALS['transients'] = []; $GLOBALS['options'] = []; $GLOBALS['simulate_finished_concurrent_request'] = true;
$attempts = $GLOBALS['deliveries'];
check(strpos(submit(), 'confirmacion-consulta') !== false && $GLOBALS['deliveries'] === $attempts && empty($GLOBALS['options']), 'Completed concurrent request cannot cause a second delivery');
unset($GLOBALS['simulate_finished_concurrent_request']);

// 11. Fallo en BD de trazabilidad no impide entregar la consulta.
$GLOBALS['transients'] = [];
$GLOBALS['options'] = [];
$GLOBALS['wpdb'] = new class {
    public $prefix = 'wp_';
    public function get_var($q) { throw new RuntimeException('DB unavailable'); }
    public function insert(...$args) { throw new RuntimeException('DB insert failed'); }
};
$GLOBALS['options'][FLACSO_General_Inquiry_Trace::OPTION_SCHEMA] = FLACSO_General_Inquiry_Trace::SCHEMA_VERSION;
check(strpos(submit(), 'confirmacion-consulta') !== false, 'Trace DB outage never blocks legitimate inquiry delivery');
unset($GLOBALS['wpdb']);

echo "OK general inquiry form handoff, reCAPTCHA, trace and duplicate protection\n";
