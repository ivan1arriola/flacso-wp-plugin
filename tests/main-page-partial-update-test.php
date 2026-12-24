<?php
/** Un cambio parcial de la portada por REST conserva el resto de lo guardado. */
define('ABSPATH', __DIR__ . '/');

class WP_REST_Request {
    public function __construct(private $json) {}
    public function get_json_params() { return $this->json; }
}
function add_action(...$args): void {}
function __($text, $domain = ''): string { return $text; }
function home_url($path = ''): string { return 'https://flacso.edu.uy' . $path; }
function rest_ensure_response($data) { return $data; }
function wp_cache_delete(...$args): void {}
function get_option($name, $default = false) { return $GLOBALS['saved'] ?? $default; }
function update_option($name, $value, $autoload = null): bool { $GLOBALS['saved'] = $value; return true; }

final class Flacso_Main_Page_Settings {
    public const OPTION_KEY = 'flacso_main_page_settings';
    private const DEFAULTS = ['hero' => ['title' => 'Fábrica', 'subtitle' => 'Fábrica'], 'quienes' => ['title' => 'Fábrica'], 'sections_order' => ['hero', 'quienes']];
    public static function get_defaults(): array { return self::DEFAULTS; }
    public static function get_settings(): array { return $GLOBALS['saved']; }
    public static function invalidate_cache(): void {}
    public static function get_homepage_section_order(): array { return []; }
    public static function get_section_label($key): string { return $key; }
    // Igual que la real: lo que no llega vuelve al valor de fábrica.
    public static function sanitize(array $input): array {
        foreach (self::DEFAULTS as $key => $default) {
            $output[$key] = array_is_list($default) ? ($input[$key] ?? $default) : array_replace($default, $input[$key] ?? []);
        }
        return $output;
    }
}

require dirname(__DIR__) . '/modules/main-page/includes/class-flacso-main-page-rest-api.php';

$GLOBALS['saved'] = ['hero' => ['title' => 'Título', 'subtitle' => 'Bajada'], 'quienes' => ['title' => 'Quiénes somos'], 'sections_order' => ['quienes', 'hero']];
Flacso_Main_Page_REST_API::update_settings(new WP_REST_Request(['hero' => ['title' => 'Nuevo'], 'sections_order' => ['hero']]));

$expected = ['hero' => ['title' => 'Nuevo', 'subtitle' => 'Bajada'], 'quienes' => ['title' => 'Quiénes somos'], 'sections_order' => ['hero']];
if ($GLOBALS['saved'] !== $expected) {
    fwrite(STDERR, 'FAIL: el cambio parcial alteró otros valores: ' . var_export($GLOBALS['saved'], true) . "\n");
    exit(1);
}
echo "OK: cambio parcial de la portada\n";
