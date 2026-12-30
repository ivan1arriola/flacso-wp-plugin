<?php
/** Editar y borrar por la API académica exige permiso sobre el registro, no solo `edit_posts`. */

define('ABSPATH', __DIR__ . '/');

class WP_REST_Server {
    const READABLE = 'GET';
    const CREATABLE = 'POST';
    const EDITABLE = 'POST, PUT, PATCH';
    const DELETABLE = 'DELETE';
}
class WP_REST_Request implements ArrayAccess {
    private array $params;
    public function __construct(array $params) { $this->params = $params; }
    public function get_json_params() { return $this->params['json'] ?? null; }
    public function get_param($key) { return $this->params[$key] ?? null; }
    public function offsetExists($key): bool { return isset($this->params[$key]); }
    #[\ReturnTypeWillChange]
    public function offsetGet($key) { return $this->params[$key] ?? null; }
    public function offsetSet($key, $value): void { $this->params[$key] = $value; }
    public function offsetUnset($key): void { unset($this->params[$key]); }
}
class FLACSO_Academic_Repository {
    public const POST_STATUSES = ['publish', 'draft', 'pending', 'private'];
    public static function definitions(): array { return ['ofertas' => ['post_type' => 'oferta-academica'], 'cohortes' => ['post_type' => 'cohorte'], 'seminarios' => ['post_type' => 'seminario'], 'tablas-precio' => ['post_type' => 'tabla-precio']]; }
    public static function to_array(string $entity, int $id): array { return ['id' => $id, 'estado_publicacion' => 'publish', 'correo' => 'publico@x', 'correo_oferta' => ['interno@x']]; }
    public static function definition(string $entity): array { return self::definitions()[$entity] ?? []; }
    public static function list_paged(string $entity, array $filters): array {
        $GLOBALS['filters'] = $filters;
        return ['items' => [['id' => 5, 'estado_publicacion' => 'draft'], ['id' => 6, 'estado_publicacion' => 'draft'], ['id' => 7, 'estado_publicacion' => 'publish', 'correo_oferta' => ['interno@x']]], 'total' => 3, 'pages' => 1];
    }
}

class FLACSO_Oferta_Academica {
    public static function offer_of_seminar(int $id): int { return $id === 5 ? 100 : 0; }
}
class FLACSO_Seminario {
    public static function contact_email(int $id): string { return "contacto-{$id}@x"; }
}
class FLACSO_Academic_Assistant {
    public static function can_manage_academic_post(int $id): bool { return $id === 100; }
}
class WP_Error { public function __construct(public $code = '', $message = '', public $data = []) {} }
class Fake_Response {
    public function __construct(public $data) {}
    public function header(...$args): void {}
}
function __($text, $domain = '') { return $text; }
function rest_authorization_required_code(): int { return 401; }
function rest_ensure_response($data) { return new Fake_Response($data); }
function get_post_status(int $id): string { return $id === 9 ? 'publish' : 'draft'; }
function get_post_type_object(string $type) {
    return (object) ['cap' => (object) ['create_posts' => "create_{$type}", 'edit_posts' => "edit_{$type}", 'publish_posts' => "publish_{$type}"]];
}

$GLOBALS['routes'] = [];
$GLOBALS['caps'] = [];
function add_action(...$args): void {}
function absint($value): int { return abs((int) $value); }
function register_rest_route(string $namespace, string $route, array $args): void { $GLOBALS['routes'][$route] = $args; }
function current_user_can(string $cap, ...$args): bool {
    $key = $args ? $cap . ':' . $args[0] : $cap;
    return !empty($GLOBALS['caps'][$key]);
}

require dirname(__DIR__) . '/modules/oferta-academica/includes/class-academic-api.php';

function permissions_assert(bool $ok, string $message): void {
    if (!$ok) { fwrite(STDERR, "FAIL: {$message}\n"); exit(1); }
}

FLACSO_Academic_API::register_routes();
$item = $GLOBALS['routes']['/ofertas/(?P<id>\d+)'] ?? null;
permissions_assert(is_array($item), 'existe la ruta de registro /ofertas/{id}');

$callback_for = static function (string $method) use ($item) {
    foreach ($item as $handler) {
        if (($handler['methods'] ?? '') === $method) {
            return $handler['permission_callback'];
        }
    }
    return null;
};
$request = new WP_REST_Request(['id' => '5']);

// Colaborador: puede crear borradores (edit_posts) pero no tocar el registro 5.
$GLOBALS['caps'] = ['edit_posts' => true];
permissions_assert(call_user_func($callback_for(WP_REST_Server::DELETABLE), $request) === false, 'edit_posts solo no alcanza para borrar');
permissions_assert(call_user_func($callback_for(WP_REST_Server::EDITABLE), $request) === false, 'edit_posts solo no alcanza para editar');

// Editor del registro: puede editarlo, pero borrar sigue pidiendo delete_post.
$GLOBALS['caps'] = ['edit_posts' => true, 'edit_post:5' => true];
permissions_assert(call_user_func($callback_for(WP_REST_Server::EDITABLE), $request) === true, 'edit_post sobre el registro permite editar');
permissions_assert(call_user_func($callback_for(WP_REST_Server::DELETABLE), $request) === false, 'editar no implica borrar');

$GLOBALS['caps'] = ['delete_post:5' => true];
permissions_assert(call_user_func($callback_for(WP_REST_Server::DELETABLE), $request) === true, 'delete_post sobre el registro permite borrar');

$handler = static function (string $route, string $method): array {
    foreach ($GLOBALS['routes'][$route] as $candidate) {
        if (($candidate['methods'] ?? '') === $method) { return $candidate; }
    }
    return [];
};
$can_create = static fn(string $entity, array $json, array $extra = []): bool => $handler("/{$entity}", WP_REST_Server::CREATABLE)['permission_callback'](new WP_REST_Request(['json' => $json] + $extra));
$can_edit = static fn(string $entity, int $id, array $json): bool => $handler("/{$entity}/(?P<id>\d+)", WP_REST_Server::EDITABLE)['permission_callback'](new WP_REST_Request(['id' => $id, 'json' => $json]));

// Crear pide el permiso del tipo.
$GLOBALS['caps'] = ['edit_posts' => true];
permissions_assert(!$can_create('ofertas', []), 'edit_posts no alcanza para crear ofertas');
$GLOBALS['caps'] = ['create_oferta-academica' => true];
permissions_assert($can_create('ofertas', []), 'create_posts del tipo permite crear');
permissions_assert(!$can_create('ofertas', ['estado_publicacion' => 'publish']), 'crear publicada exige publicar');
permissions_assert(!$can_create('ofertas', ['estado_publicacion' => 'publish'], ['id' => 9]), 'un id en el cuerpo no evita el permiso de publicar');

// Publicar pide publish_posts; editar algo ya publicado, no.
$GLOBALS['caps'] = ['edit_post:5' => true, 'edit_post:9' => true];
permissions_assert($can_edit('ofertas', 5, ['estado_publicacion' => 'draft']), 'guardar un borrador no exige publicar');
foreach (['publish', 'private', 'PUBLISH'] as $status) {
    permissions_assert(!$can_edit('ofertas', 5, ['estado_publicacion' => $status]), "pasar a {$status} exige publicar");
}
permissions_assert($can_edit('ofertas', 9, ['estado_publicacion' => 'publish']), 'una ficha ya publicada se puede editar');
$GLOBALS['caps']['publish_oferta-academica'] = true;
permissions_assert($can_edit('ofertas', 5, ['estado_publicacion' => 'publish']), 'con publish_posts se publica');

// La oferta padre debe estar en el alcance.
$GLOBALS['caps'] = ['create_cohorte' => true, 'edit_post:5' => true];
permissions_assert($can_create('cohortes', ['oferta_academica_id' => 100]), 'crea cohortes de su oferta');
permissions_assert(!$can_create('cohortes', ['oferta_academica_id' => 200]), 'no crea cohortes de otra oferta');
permissions_assert(!$can_edit('cohortes', 5, ['oferta_academica_id' => 200]), 'no mueve una cohorte a otra oferta');

// Cambiar el posgrado de un seminario pide permiso sobre el que lo pierde y el que lo recibe.
$GLOBALS['caps'] = ['edit_post:5' => true, 'edit_post:6' => true, 'edit_post:200' => true];
permissions_assert($can_edit('seminarios', 5, ['creditos' => 4]) && $can_edit('seminarios', 5, ['oferta_academica_id' => 100]), 'sin cambio de posgrado alcanza con el seminario');
permissions_assert(!$can_edit('seminarios', 5, ['oferta_academica_id' => 200]) && !$can_edit('seminarios', 5, ['oferta_academica_id' => 0]), 'no lo saca de un posgrado ajeno');
permissions_assert($can_edit('seminarios', 6, ['oferta_academica_id' => 200]) && !$can_edit('seminarios', 6, ['oferta_academica_id' => 300]), 'lo suma solo a un posgrado que puede editar');
$GLOBALS['caps']['edit_post:100'] = true;
permissions_assert($can_edit('seminarios', 5, ['oferta_academica_id' => 200]) && $can_edit('seminarios', 5, ['oferta_academica_id' => 0]), 'con permiso sobre ambos lo cambia');

// Borradores: solo los que la persona puede editar.
$list = $handler('/ofertas', WP_REST_Server::READABLE)['callback'];
$GLOBALS['caps'] = ['edit_posts' => true];
$list(new WP_REST_Request([]));
permissions_assert($GLOBALS['filters']['post_status'] === 'publish', 'edit_posts no consulta borradores de ofertas');
$GLOBALS['caps'] = ['edit_oferta-academica' => true, 'edit_post:5' => true];
$ids = array_column($list(new WP_REST_Request([]))->data, 'id');
permissions_assert($GLOBALS['filters']['post_status'] === FLACSO_Academic_Repository::POST_STATUSES && $ids === [5, 7], 'lista los borradores propios y lo publicado');

// Filtro por estado: pedir borradores sin permiso se rechaza, no se responde con publicados.
$list(new WP_REST_Request(['estado_publicacion' => 'draft', 'search' => 'género']));
permissions_assert($GLOBALS['filters']['post_status'] === 'draft' && $GLOBALS['filters']['search'] === 'género', 'filtra por estado y texto');
$GLOBALS['caps'] = [];
permissions_assert($list(new WP_REST_Request(['estado_publicacion' => 'draft'])) instanceof WP_Error, 'sin permiso no se piden borradores');
permissions_assert($list(new WP_REST_Request(['estado_publicacion' => 'publish'])) instanceof Fake_Response, 'pedir publicados es público');

// Privacidad: precios solo para quien los edita; el correo interno, solo para quien edita la oferta.
$item_route = '/(?P<id>\d+)';
foreach (['/tablas-precio', '/tablas-precio' . $item_route] as $route) {
    $read = $handler($route, WP_REST_Server::READABLE)['permission_callback'];
    $GLOBALS['caps'] = [];
    permissions_assert(!$read(), "{$route} no se lee sin sesión");
    $GLOBALS['caps'] = ['edit_tabla-precio' => true];
    permissions_assert($read(), "{$route} se lee con permiso de edición");
}
permissions_assert($handler('/ofertas', WP_REST_Server::READABLE)['permission_callback'] === '__return_true', 'las ofertas siguen siendo públicas');
$get = $handler('/ofertas' . $item_route, WP_REST_Server::READABLE)['callback'];
$GLOBALS['caps'] = [];
$public = $get(new WP_REST_Request(['id' => 9]));
permissions_assert(!isset($public['correo_oferta']) && $public['correo'] === 'publico@x', 'la ficha pública conserva solo el correo público');
permissions_assert(!array_filter($list(new WP_REST_Request([]))->data, static fn($item) => isset($item['correo_oferta'])), 'el listado público no trae correo_oferta');
$GLOBALS['caps'] = ['edit_post:9' => true];
permissions_assert($get(new WP_REST_Request(['id' => 9]))['correo_oferta'] === ['interno@x'], 'quien edita la oferta ve el correo interno');

// Seminario: el público recibe el contacto (propio o del posgrado) y nunca el correo interno.
$private = new ReflectionMethod('FLACSO_Academic_API', 'without_private_fields');
foreach ([[], ['interno@x']] as $internal) {
    $GLOBALS['caps'] = [];
    $shown = $private->invoke(null, ['id' => 5, 'oferta_academica_id' => 100, 'correo' => '', 'correo_seminario' => $internal]);
    permissions_assert($shown === ['id' => 5, 'oferta_academica_id' => 100, 'correo' => 'contacto-5@x'], 'el seminario público trae el contacto y no el correo interno');
    $GLOBALS['caps'] = ['edit_post:5' => true];
    $shown = $private->invoke(null, ['id' => 5, 'correo' => '', 'correo_seminario' => $internal]);
    permissions_assert($shown === ['id' => 5, 'correo' => '', 'correo_seminario' => $internal], 'quien lo edita ve lo guardado, sin heredar');
}

// Equipos de la cohorte: el correo de cada integrante solo lo ve quien edita la cohorte.
$team = ['nombre' => 'Docentes', 'docentes' => [['id' => 3, 'rol' => 'Docencia', 'correo' => 'interno@x'], ['id' => 4, 'rol' => '']]];
$private = new ReflectionMethod('FLACSO_Academic_API', 'without_private_fields');
$GLOBALS['caps'] = [];
$shown = $private->invoke(null, ['id' => 5, 'oferta_academica_id' => 100, 'equipos' => [$team]]);
permissions_assert($shown === ['id' => 5, 'oferta_academica_id' => 100, 'equipos' => [['nombre' => 'Docentes', 'docentes' => [['id' => 3, 'rol' => 'Docencia'], ['id' => 4, 'rol' => '']]]]], 'el público ve integrantes y roles, sin correos');
permissions_assert($private->invoke(null, ['id' => 5, 'oferta_academica_id' => 100, 'equipos' => '']) === ['id' => 5, 'oferta_academica_id' => 100, 'equipos' => ''], 'una cohorte sin equipos no falla');
$GLOBALS['caps'] = ['edit_post:5' => true];
permissions_assert($private->invoke(null, ['id' => 5, 'oferta_academica_id' => 100, 'equipos' => [$team]])['equipos'] === [$team], 'quien edita la cohorte ve los correos');
$GLOBALS['caps'] = [];
permissions_assert($private->invoke(null, ['id' => 6, 'equipos' => [$team]])['equipos'] === [$team], 'la respuesta de las ofertas no cambia');

echo "OK academic API permissions: editar y borrar por registro\n";
