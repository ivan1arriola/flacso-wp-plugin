<?php
/** Guardar la portada por AJAX no debe dejar barras en comillas ni alterar las URL. */

define('ABSPATH', __DIR__ . '/');

final class Home_Ajax_Done extends Exception {}

function check_ajax_referer(...$args): void {}
function current_user_can(string $capability): bool { return true; }
function wp_unslash($value) { return is_array($value) ? array_map('wp_unslash', $value) : stripslashes((string) $value); }
function sanitize_text_field($value): string { return trim(strip_tags((string) $value)); }
function __($text, $domain = 'default'): string { return $text; }
function current_time(string $type): string { return '2027-01-01 00:00:00'; }
function wp_cache_delete(...$args): void {}
function update_option(string $name, $value): bool { $GLOBALS['saved'] = $value; return true; }
function get_option(string $name, $default = false) { return $GLOBALS['saved'] ?? $default; }
function wp_send_json_error($data): void { throw new RuntimeException('El guardado falló'); }
function wp_send_json_success($data): void { throw new Home_Ajax_Done(); }

final class FLACSO_Academic_Assistant { public const EDIT_HOMEPAGE = 'flacso_edit_homepage'; }

final class Flacso_Main_Page_Settings {
    public const OPTION_KEY = 'flacso_main_page_settings';
    public static function get_settings(): array { return ['congreso' => ['cta_label' => 'Ver']]; }
    public static function invalidate_cache(): void {}
}

require dirname(__DIR__) . '/modules/main-page/includes/class-flacso-ajax-settings.php';

$congreso = [
    'title' => 'O\'Higgins y "Trabajo"',
    'content' => '<p class="lead">Texto</p>',
    'cta_url' => '/congreso/?a=1&b=%20x',
];
// WordPress agrega barras a todo $_POST.
$_POST = ['section' => 'congreso', 'data' => array_map('addslashes', $congreso)];

try {
    Flacso_AJAX_Settings::save_settings_section();
} catch (Home_Ajax_Done $done) {
}

$expected = ['cta_label' => 'Ver'] + $congreso;
if (($GLOBALS['saved']['congreso'] ?? null) != $expected) {
    fwrite(STDERR, 'FAIL: la sección se guardó alterada: ' . var_export($GLOBALS['saved'] ?? null, true) . "\n");
    exit(1);
}

echo "OK: home settings ajax unslash\n";
