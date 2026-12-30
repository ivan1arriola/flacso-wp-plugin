<?php
/** Rutas y acceso del panel propio /wp-flacso-admin. */

define('ABSPATH', __DIR__ . '/');

class WP_User {
    public function __construct(public int $ID = 0, public array $roles = []) {}
}
class Panel_Exit extends Exception {}

$GLOBALS['user'] = new WP_User();
$GLOBALS['log'] = [];
function add_action(...$args): void { $GLOBALS['hooks'][] = $args; }
function wp_unslash($value) { return $value; }
function esc_url(string $url): string { return $url; }
function esc_url_raw(string $url): string { return $url; }
function esc_html__(string $text, string $domain = ''): string { return $text; }
function home_url(string $path = ''): string { return 'https://flacso.test' . $path; }
function wp_login_url(string $redirect = ''): string { return 'https://flacso.test/wp-login.php?redirect_to=' . rawurlencode($redirect); }
function wp_get_current_user(): WP_User { return $GLOBALS['user']; }
function is_user_logged_in(): bool { return $GLOBALS['user']->ID > 0; }
function nocache_headers(): void { $GLOBALS['log'][] = 'nocache'; }
function status_header(int $code): void { $GLOBALS['log'][] = $code; }
function wp_safe_redirect(string $url): bool { $GLOBALS['log'][] = $url; throw new Panel_Exit(); }
function wp_die(string $message, string $title = '', array $args = []): void { $GLOBALS['log'][] = 'die:' . ($args['response'] ?? 0); throw new Panel_Exit(); }

require dirname(__DIR__) . '/modules/panel/includes/class-panel-router.php';

function router_assert(bool $ok, string $message): void {
    if (!$ok) { fwrite(STDERR, "FAIL: {$message}\n"); exit(1); }
}

// Rutas: null = no es del panel; vista '' = es del panel pero no existe.
$routes = [
    '/' => null,
    '/ofertas/' => null,
    '/wp-flacso-administrar/' => null,
    '/otra/wp-flacso-admin/' => null,
    '/wp-admin/admin.php' => null,
    '/wp-flacso-admin' => ['view' => 'inicio', 'id' => 0],
    '/wp-flacso-admin/' => ['view' => 'inicio', 'id' => 0],
    '/wp-flacso-admin/ofertas' => ['view' => 'ofertas', 'id' => 0],
    '/wp-flacso-admin/ofertas/12/' => ['view' => 'oferta', 'id' => 12],
    '/wp-flacso-admin/seminarios/' => ['view' => 'seminarios', 'id' => 0],
    '/wp-flacso-admin/seminarios/7' => ['view' => 'seminario', 'id' => 7],
    '/wp-flacso-admin/cohortes/34/' => ['view' => 'cohorte', 'id' => 34],
    '/wp-flacso-admin/cohortes/nueva/' => ['view' => 'cohorte', 'id' => 0],
    '/wp-flacso-admin/ediciones/34/' => ['view' => 'edicion', 'id' => 34],
    '/wp-flacso-admin/ediciones/nueva' => ['view' => 'edicion', 'id' => 0],
    '/wp-flacso-admin/seminarios/nuevo/' => ['view' => 'seminario', 'id' => 0],
    '/wp-flacso-admin/seminarios/nueva/' => ['view' => '', 'id' => 0],
    '/wp-flacso-admin/cohortes/nuevo/' => ['view' => '', 'id' => 0],
    '/wp-flacso-admin/cohortes/' => ['view' => '', 'id' => 0],
    '/wp-flacso-admin/ofertas/nueva/' => ['view' => '', 'id' => 0],
    '/wp-flacso-admin/ofertas/0/' => ['view' => '', 'id' => 0],
    '/wp-flacso-admin/ofertas/12abc/' => ['view' => '', 'id' => 0],
    '/wp-flacso-admin/ofertas/12/otra/' => ['view' => '', 'id' => 0],
    '/wp-flacso-admin/../wp-config.php' => ['view' => '', 'id' => 0],
];
foreach ($routes as $path => $expected) {
    router_assert(FLACSO_Panel_Router::match((string) $path) === $expected, "ruta {$path}");
}

// Acceso: Administrador, Editor y Gestión web.
$roles = [
    [['administrator'], true], [['editor'], true], [['subscriber', 'editor'], true],
    [['gestion_web'], true], [['administracion_contenido'], false],
    [['author'], false], [['subscriber'], false], [[], false],
];
foreach ($roles as [$list, $expected]) {
    router_assert(FLACSO_Panel_Router::can_access(new WP_User(1, $list)) === $expected, 'rol ' . implode('+', $list));
}

$request = static function (string $uri, WP_User $user): array {
    $_SERVER['REQUEST_URI'] = $uri;
    $GLOBALS['user'] = $user;
    $GLOBALS['log'] = [];
    try {
        $route = FLACSO_Panel_Router::authorize();
    } catch (Panel_Exit $e) {
        $route = 'exit';
    }
    return [$route, $GLOBALS['log']];
};

router_assert($request('/ofertas/', new WP_User()) === [null, []], 'una página del sitio no se toca');

[$route, $log] = $request('/wp-flacso-admin/cohortes/nueva/?oferta=12', new WP_User());
router_assert($route === 'exit' && $log[0] === 'nocache', 'sin sesión tampoco se guarda en caché');
router_assert($log[1] === wp_login_url('https://flacso.test/wp-flacso-admin/cohortes/nueva/?oferta=12'), 'sin sesión va al login y vuelve a la misma página');
[, $log] = $request('//evil.test/wp-flacso-admin/', new WP_User());
router_assert($log === [], 'una dirección con otro host no es del panel');

[$route, $log] = $request('/wp-flacso-admin/', new WP_User(3, ['administracion_contenido']));
router_assert($route === 'exit' && $log === ['nocache', 'die:403'], 'otro rol recibe 403');

[$route, $log] = $request('/wp-flacso-admin/ofertas/12/', new WP_User(2, ['editor']));
router_assert($route === ['view' => 'oferta', 'id' => 12] && $log === ['nocache', 200], 'Editor entra con 200 y sin caché');
[$route, $log] = $request('/wp-flacso-admin/nada/', new WP_User(2, ['editor']));
router_assert($route['view'] === '' && $log === ['nocache', 404], 'una ruta inexistente del panel responde 404');
router_assert(defined('DONOTCACHEPAGE') && DONOTCACHEPAGE === true, 'WP Super Cache no guarda el panel');

echo "OK panel: rutas y acceso\n";
