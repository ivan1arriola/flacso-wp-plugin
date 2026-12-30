<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Quita de wp-admin lo que se edita en el panel: seminarios, ediciones y cohortes.
 * Solo para quien entra al panel; otro rol quedaría sin dónde editar. La papelera sigue en wp-admin.
 */
final class FLACSO_Panel_WP_Admin {
    public const MENU = 'flacso-panel';
    /** Tipo de contenido => [sección del panel, listado que lo contiene]. */
    private const TYPES = [
        'seminario' => ['seminarios', 'seminarios/'],
        'edicion' => ['ediciones', 'seminarios/'],
        'cohorte' => ['cohortes', 'ofertas/'],
    ];

    public static function init(): void {
        foreach (['edit.php', 'post-new.php', 'post.php'] as $screen) {
            add_action('load-' . $screen, [self::class, 'redirect']);
        }
        add_filter('get_edit_post_link', [self::class, 'edit_link'], 10, 2);
        add_action('admin_menu', [self::class, 'change_menu'], 1001); // Después del menú unificado (998) y del de Gestión web (1000).
        add_action('admin_bar_menu', [self::class, 'change_admin_bar'], 1001);
        add_action('add_meta_boxes', [self::class, 'remove_cohort_box'], 99);
    }

    public static function active(): bool {
        return FLACSO_Panel_Router::can_access(wp_get_current_user());
    }

    /** Dirección del panel que reemplaza a una pantalla de wp-admin; null si esa pantalla sigue igual. */
    public static function target(string $screen, array $query): ?string {
        $id = absint($query['post'] ?? 0);
        $type = $screen === 'post.php' ? (string) get_post_type($id) : sanitize_key($query['post_type'] ?? '');
        if (!isset(self::TYPES[$type]) || !self::active()) {
            return null;
        }
        [$section, $list] = self::TYPES[$type];
        if ($screen === 'post.php') {
            // Restaurar y borrar también pasan por acá.
            return ($query['action'] ?? 'edit') === 'edit' ? "{$section}/{$id}/" : null;
        }
        if ($screen === 'edit.php') {
            return ($query['post_status'] ?? '') === 'trash' ? null : $list;
        }
        if ($type === 'seminario') {
            return 'seminarios/nuevo/';
        }
        $parent_id = absint($query[$type === 'cohorte' ? 'oferta_academica_id' : 'seminario_id'] ?? 0);
        return $parent_id ? "{$section}/nueva/?" . ($type === 'cohorte' ? 'oferta' : 'seminario') . "={$parent_id}" : $list;
    }

    public static function redirect(): void {
        // Un formulario enviado desde una pestaña vieja se guarda igual.
        if (!empty($_POST)) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Lo valida la pantalla que lo recibe.
            return;
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Solo elige a dónde ir.
        $target = self::target((string) $GLOBALS['pagenow'], wp_unslash($_GET));
        if ($target !== null) {
            wp_safe_redirect(FLACSO_Panel_Page::url($target));
            exit;
        }
    }

    /** @param string $link */
    public static function edit_link($link, $post_id): string {
        $target = self::target('post.php', ['post' => $post_id]);
        return $target === null ? (string) $link : FLACSO_Panel_Page::url($target);
    }

    public static function change_menu(): void {
        global $submenu;
        if (!self::active()) {
            return;
        }
        foreach ($submenu[self::MENU] ?? [] as $key => $item) {
            if ($item[2] === 'edit.php?post_type=seminario') {
                $submenu[self::MENU][$key] = [__('Seminarios y cohortes ↗', 'flacso-uruguay'), 'read', FLACSO_Panel_Page::url()];
            } elseif ($item[2] === 'post-new.php?post_type=seminario') {
                unset($submenu[self::MENU][$key]);
            }
        }
    }

    public static function change_admin_bar(WP_Admin_Bar $bar): void {
        if (self::active()) {
            $bar->remove_node('new-seminario');
        }
    }

    public static function remove_cohort_box(): void {
        if (self::active()) {
            remove_meta_box('flacso_oferta_cohortes_box', 'oferta-academica', 'normal');
        }
    }

    /** Enlace a la papelera de WordPress, donde se restaura; vacío si la persona no puede borrar. */
    public static function trash_url(string $type): string {
        return current_user_can(get_post_type_object($type)->cap->delete_posts) ? admin_url('edit.php?post_status=trash&post_type=' . $type) : '';
    }
}
