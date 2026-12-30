<?php

if (!defined('ABSPATH')) {
    exit;
}

/** Arma cada página del panel como documento propio, sin tema ni marco de wp-admin. */
final class FLACSO_Panel_Page {
    public static function init(): void {
        // Antes de redirect_canonical (10).
        add_action('template_redirect', [self::class, 'maybe_render'], 0);
    }

    public static function maybe_render(): void {
        $route = FLACSO_Panel_Router::authorize();
        if ($route === null) {
            return;
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Solo elige qué mostrar.
        $page = self::page($route, absint($_GET['oferta'] ?? $_GET['seminario'] ?? 0), sanitize_key(wp_unslash($_GET['edicion'] ?? '')));
        if (isset($page['redirect'])) {
            wp_safe_redirect(self::url($page['redirect']));
            exit;
        }
        if ($page['template'] === 'no-encontrado') {
            status_header(404);
        }
        send_frame_options_header();
        self::render($page);
        exit;
    }

    public static function url(string $path = ''): string {
        return home_url(FLACSO_Panel_Router::BASE . '/' . $path);
    }

    /**
     * @param array{view:string,id:int} $route
     * @param string $edition Edición elegida en la página del seminario: id, `nueva` o vacío para la más reciente.
     * @return array<string,mixed> `template`, `title`, `section` y los datos de la plantilla; o `redirect`.
     */
    public static function page(array $route, int $parent_id = 0, string $edition = ''): array {
        $missing = ['template' => 'no-encontrado', 'title' => __('No encontramos esta página', 'flacso-uruguay'), 'section' => ''];
        switch ($route['view']) {
            case 'inicio':
                return ['template' => 'inicio', 'title' => __('Próximos comienzos', 'flacso-uruguay'), 'section' => 'inicio', 'data' => FLACSO_Panel_Data::home()];
            case 'ofertas':
            case 'seminarios':
                return [
                    'template' => 'listado', 'section' => $route['view'], 'items' => FLACSO_Panel_Data::parents($route['view']),
                    'title' => $route['view'] === 'ofertas' ? __('Ofertas', 'flacso-uruguay') : __('Seminarios', 'flacso-uruguay'),
                ];
            case 'oferta':
                $record = FLACSO_Panel_Data::record('ofertas', $route['id']);
                return $record ? ['template' => 'ficha', 'title' => $record['nombre'], 'section' => 'ofertas', 'record' => $record, 'children' => FLACSO_Panel_Data::children('cohortes', $route['id'])] : $missing;
            case 'seminario':
                if (!$route['id']) {
                    return self::can_create_seminar() ? ['template' => 'formulario', 'title' => __('Nuevo seminario', 'flacso-uruguay'), 'section' => 'seminarios', 'entity' => 'seminarios', 'record' => ['estado_publicacion' => 'draft'], 'parent' => null] : $missing;
                }
                $record = FLACSO_Panel_Data::seminar($route['id']);
                $editions = $record ? FLACSO_Panel_Data::children('ediciones', $route['id']) : [];
                $selected = $edition === 'nueva' ? FLACSO_Panel_Forms::blank('ediciones', $route['id']) : ($edition === '' ? $editions[0] ?? null : array_column($editions, null, 'id')[$edition] ?? null);
                if (!$record || ($edition !== '' && !$selected)) {
                    return $missing;
                }
                return ['template' => 'seminario', 'title' => $record['nombre'], 'section' => 'seminarios', 'record' => $record, 'editions' => $editions, 'edition' => $selected];
            case 'cohorte':
            case 'edicion':
                $entity = $route['view'] === 'cohorte' ? 'cohortes' : 'ediciones';
                $section = FLACSO_Panel_Data::PARENTS[$entity];
                $record = $route['id'] ? FLACSO_Panel_Data::record($entity, $route['id']) : FLACSO_Panel_Forms::blank($entity, $parent_id);
                $parent = $record ? FLACSO_Panel_Data::record($section, (int) $record[FLACSO_Academic_Repository::parent_key($entity)]) : null;
                // Un alta necesita oferta o seminario; un registro que lo perdió se abre igual para corregirlo.
                if (!$record || (!$route['id'] && !$parent)) {
                    return $missing;
                }
                if ($entity === 'ediciones' && $parent) {
                    return ['template' => 'seminario', 'redirect' => self::edition_path($parent['id'], $route['id'])];
                }
                $new = $entity === 'cohortes' ? __('Nueva cohorte', 'flacso-uruguay') : __('Nueva edición', 'flacso-uruguay');
                return ['template' => 'formulario', 'title' => $record['nombre'] ?? $new, 'section' => $section, 'entity' => $entity, 'record' => $record, 'parent' => $parent];
        }
        return $missing;
    }

    /** @param array<string,mixed> $page */
    public static function render(array $page): void {
        $dir = dirname(__DIR__);
        $asset = static fn(string $file): string => FLACSO_URUGUAY_URL . 'modules/panel/assets/' . $file . '?ver=' . filemtime($dir . '/assets/' . $file);
        include $dir . '/templates/layout.php';
    }

    /** Gestión web solo edita lo que tiene asignado: un seminario nuevo le quedaría fuera de alcance. */
    public static function can_create_seminar(): bool {
        return !FLACSO_Academic_Assistant::is_assistant();
    }

    /** La edición se edita en la página de su seminario; 0 es una nueva. */
    public static function edition_path(int $seminar_id, int $edition_id): string {
        return "seminarios/{$seminar_id}/?edicion=" . ($edition_id ?: 'nueva');
    }

    /**
     * Datos que usa panel.js; también se vuelven a leer antes de guardar.
     *
     * @param array<string,array<string,mixed>> $records Registro de cada bloque por entidad, en el orden en que se guardan.
     * @param string $path Dirección que siempre muestra estos mismos registros.
     */
    public static function config(array $records, string $path = ''): string {
        $titles = ['seminarios' => __('Seminario', 'flacso-uruguay'), 'ediciones' => __('Nueva edición', 'flacso-uruguay'), 'cohortes' => __('Nueva cohorte', 'flacso-uruguay')];
        $blocks = [];
        foreach ($records as $entity => $record) {
            $blocks[] = [
                'entidad' => $entity,
                'titulo' => $entity === 'seminarios' ? $titles[$entity] : (string) ($record['nombre'] ?? $titles[$entity]),
                'id' => (int) ($record['id'] ?? 0),
                'modificado' => (string) ($record['modificado'] ?? ''),
                'heredados' => $record['heredados'] ?? [],
                'rest' => rest_url('flacso/v1/' . $entity),
            ];
        }
        return (string) wp_json_encode([
            'bloques' => $blocks,
            'ajax' => admin_url('admin-ajax.php'),
            'panel' => self::url(),
            'direccion' => $path === '' ? '' : self::url($path),
            'restNonce' => wp_create_nonce('wp_rest'),
            'preinscripcionNonce' => wp_create_nonce('flacso_preinscripcion_nonce'),
        ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES);
    }

    public static function registration_mark(bool $open): void {
        echo $open
            ? '<span class="abierta">' . esc_html__('Abierta', 'flacso-uruguay') . '</span>'
            : '<span class="cerrada">' . esc_html__('Cerrada', 'flacso-uruguay') . '</span>';
    }

    /** @param array<int,array{0:string,1?:string}> $steps */
    public static function breadcrumb(array $steps): void {
        echo '<nav class="migas" aria-label="' . esc_attr__('Ruta', 'flacso-uruguay') . '"><ol>';
        foreach ($steps as $step) {
            echo isset($step[1])
                ? '<li><a href="' . esc_url(self::url($step[1])) . '">' . esc_html($step[0]) . '</a></li>'
                : '<li><span aria-current="page">' . esc_html($step[0]) . '</span></li>';
        }
        echo '</ol></nav>';
    }
}
