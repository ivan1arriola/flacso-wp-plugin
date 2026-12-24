<?php
/** Rol «Administración de contenido» y alcance de Gestión web fuera de wp-admin (REST). */
define('ABSPATH', __DIR__ . '/');

final class WP_User { public function __construct(public $ID, public $roles) {} }
final class WP_Role {
    public function __construct(public string $name, public array $capabilities) {}
    public function add_cap($cap, $grant = true): void { $this->capabilities[$cap] = $grant; }
    public function remove_cap($cap): void { unset($this->capabilities[$cap]); }
}
$roles = [
    'administrator' => new WP_Role('administrator', ['manage_options' => true]),
    // `flacso_view_inquiries` ya está en Editor en producción.
    'editor' => new WP_Role('editor', ['edit_pages' => true, 'publish_posts' => true, 'unfiltered_html' => true, 'flacso_view_inquiries' => true, 'retirada' => false]),
    'administracion_contenido' => new WP_Role('administracion_contenido', ['manage_options' => true]),
];
$users = [1 => new WP_User(1, ['gestion_web']), 2 => new WP_User(2, ['administracion_contenido'])];
$filters = [];
$options = ['flacso_academic_assistant_role_version' => '3'];

function add_action(...$args): void {}
function add_filter($hook, $callback, ...$args): void { $GLOBALS['filters'][$hook] = $callback; }
function apply_filters($tag, $value) { return $value; }
function is_admin(): bool { return false; }
function flacso_is_maintenance_request(): bool { return true; }
function __($text, $domain = '') { return $text; }
function absint($value): int { return abs((int) $value); }
function get_option($name, $default = false) { return $GLOBALS['options'][$name] ?? $default; }
function update_option($name, $value, ...$args): void { $GLOBALS['options'][$name] = $value; }
function get_role($name) { return $GLOBALS['roles'][$name] ?? null; }
function add_role($name, $label, $caps) { return isset($GLOBALS['roles'][$name]) ? null : $GLOBALS['roles'][$name] = new WP_Role($name, $caps); }
function remove_role($name): void { unset($GLOBALS['roles'][$name]); }
function get_users(...$args): array { return []; }
function get_user_by($field, $id) { return $GLOBALS['users'][$id] ?? false; }
function get_post_type($id) { return [10 => 'oferta-academica', 11 => 'oferta-academica', 20 => 'cohorte', 21 => 'cohorte'][$id] ?? 'page'; }
function get_post_meta($id, ...$args) { return [20 => 10, 21 => 11][$id] ?? ''; }
function get_user_meta($id, $key, ...$args) { return $key === '_flacso_assigned_offer_ids' ? [10] : []; }
function get_posts(...$args): array { return [10]; }

function role_check(bool $condition, string $message): void {
    if (!$condition) { fwrite(STDERR, "FAIL: {$message}\n"); exit(1); }
}

require dirname(__DIR__) . '/includes/core/class-flacso-academic-assistant.php';

FLACSO_Academic_Assistant::init();
role_check(isset($filters['map_meta_cap']), 'el alcance se registra también fuera de wp-admin');
$can = static fn(int $user, int $post): bool => $filters['map_meta_cap'](['x'], 'edit_post', $user, [$post]) === ['x'];
role_check($can(1, 10) && $can(1, 20), 'Gestión web edita su oferta y sus cohortes');
role_check(!$can(1, 11) && !$can(1, 21), 'Gestión web no edita ofertas ni cohortes ajenas');
role_check($can(2, 11) && $can(2, 21), 'Administración de contenido no tiene alcance limitado');

FLACSO_Academic_Assistant::sync_roles();
$has = static fn(string $role, string $cap): bool => !empty(get_role($role)->capabilities[$cap]);
foreach (['edit_pages', 'publish_posts', 'flacso_edit_offers', 'flacso_create_offers', 'flacso_delete_offers', 'flacso_edit_teachers', 'flacso_edit_homepage'] as $cap) {
    role_check($has('administracion_contenido', $cap), "Administración de contenido tiene {$cap}");
}
foreach (['unfiltered_html', 'manage_options', 'retirada', 'flacso_view_inquiries', 'flacso_manage_inquiries', 'flacso_manage_preinscriptions'] as $cap) {
    role_check(!$has('administracion_contenido', $cap), "Administración de contenido no tiene {$cap}");
}
role_check($has('administrator', 'flacso_edit_homepage'), 'el administrador sigue editando la portada');
role_check(!$has('editor', 'flacso_edit_homepage') && !$has('gestion_web', 'flacso_edit_homepage'), 'Editor y Gestión web no editan la portada');
role_check($has('editor', 'unfiltered_html') && $has('editor', 'flacso_view_inquiries'), 'Editor conserva sus permisos');

echo "OK content role\n";
