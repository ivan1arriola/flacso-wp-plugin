<?php

if (!defined('ABSPATH')) {
    exit;
}

/** Direcciones y acceso del panel propio, fuera de wp-admin. */
final class FLACSO_Panel_Router {
    public const BASE = '/wp-flacso-admin';
    private const ROLES = ['administrator' => 'Administrador', 'editor' => 'Editor', 'gestion_web' => 'Gestión web'];
    /** Sección => [vista del listado, vista del registro, palabra del alta]. */
    private const SECTIONS = [
        'ofertas' => ['ofertas', 'oferta', ''],
        'seminarios' => ['seminarios', 'seminario', 'nuevo'],
        'cohortes' => ['', 'cohorte', 'nueva'],
        'ediciones' => ['', 'edicion', 'nueva'],
    ];

    /** @return array{view:string,id:int}|null null si no es del panel; vista vacía si no existe. */
    public static function match(string $path): ?array {
        if ($path !== self::BASE && strpos($path, self::BASE . '/') !== 0) {
            return null;
        }
        $rest = trim(substr($path, strlen(self::BASE)), '/');
        if ($rest === '') {
            return ['view' => 'inicio', 'id' => 0];
        }
        $missing = ['view' => '', 'id' => 0];
        if (!preg_match('#^([a-z]+)(?:/(nuev[ao]|[1-9]\d*))?$#D', $rest, $parts) || !isset(self::SECTIONS[$parts[1]])) {
            return $missing;
        }
        [$list, $item, $new] = self::SECTIONS[$parts[1]];
        $target = $parts[2] ?? '';
        if ($target === '') {
            return ['view' => $list, 'id' => 0];
        }
        if ($target === $new) {
            return ['view' => $item, 'id' => 0];
        }
        if (!ctype_digit($target)) {
            return $missing;
        }
        return ['view' => $item, 'id' => (int) $target];
    }

    public static function can_access(WP_User $user): bool {
        return self::role_label($user) !== '';
    }

    /** Rol con el que la persona entra al panel; vacío si no tiene acceso. */
    public static function role_label(WP_User $user): string {
        return (string) current(array_intersect_key(self::ROLES, array_flip($user->roles)));
    }

    /**
     * Corta el pedido si falta sesión o rol. No usa reglas de reescritura: compara la dirección.
     *
     * @return array{view:string,id:int}|null
     */
    public static function authorize(): ?array {
        $uri = esc_url_raw(wp_unslash($_SERVER['REQUEST_URI'] ?? ''));
        $route = self::match((string) parse_url($uri, PHP_URL_PATH));
        // `//host/ruta` se leería como otro sitio.
        if ($route === null || strpos($uri, '//') === 0) {
            return null;
        }
        if (!defined('DONOTCACHEPAGE')) {
            define('DONOTCACHEPAGE', true);
        }
        nocache_headers();
        if (!is_user_logged_in()) {
            wp_safe_redirect(wp_login_url(home_url($uri)));
            exit;
        }
        if (!self::can_access(wp_get_current_user())) {
            wp_die(
                esc_html__('Este panel es para los usuarios con rol Administrador, Editor o Gestión web.', 'flacso-uruguay'),
                esc_html__('Sin acceso al panel', 'flacso-uruguay'),
                ['response' => 403, 'link_url' => esc_url(home_url('/')), 'link_text' => esc_html__('Ir al sitio de FLACSO Uruguay', 'flacso-uruguay')]
            );
        }
        status_header($route['view'] === '' ? 404 : 200);
        return $route;
    }
}
