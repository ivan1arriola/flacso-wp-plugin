<?php

if (!defined('ABSPATH')) {
    exit;
}

/** API REST del modelo academico final. */
final class FLACSO_Academic_API {
    public static function init(): void {
        add_action('rest_api_init', [self::class, 'register_routes']);
    }

    public static function register_routes(): void {
        foreach (array_keys(FLACSO_Academic_Repository::definitions()) as $entity) {
            // Los precios se publican solo en la carta y las páginas, que los leen sin pasar por REST.
            $can_read = $entity === 'tablas-precio'
                ? static function () use ($entity): bool { return self::can($entity, 'edit_posts'); }
                : '__return_true';
            register_rest_route('flacso/v1', '/' . $entity, [
                [
                    'methods' => WP_REST_Server::READABLE,
                    'args' => [
                        'per_page' => ['type' => 'integer', 'minimum' => 1, 'default' => 100, 'description' => 'Máximo efectivo: 200.'],
                        'page' => ['type' => 'integer', 'minimum' => 1, 'default' => 1],
                        'parent_id' => ['type' => 'integer', 'minimum' => 0],
                        'search' => ['type' => 'string'],
                        'estado_publicacion' => ['type' => 'string', 'enum' => FLACSO_Academic_Repository::POST_STATUSES],
                    ],
                    'callback' => static function (WP_REST_Request $request) use ($entity) {
                        $status = $request->get_param('estado_publicacion');
                        $can_edit = self::can($entity, 'edit_posts');
                        if ($status && $status !== 'publish' && !$can_edit) {
                            return new WP_Error('rest_forbidden', __('No tienes permisos para ver fichas sin publicar.', 'flacso-uruguay'), ['status' => rest_authorization_required_code()]);
                        }
                        $result = FLACSO_Academic_Repository::list_paged($entity, [
                            'per_page' => $request->get_param('per_page'),
                            'page' => $request->get_param('page'),
                            'parent_id' => $request->get_param('parent_id'),
                            'search' => $request->get_param('search'),
                            'post_status' => $status ?: ($can_edit ? FLACSO_Academic_Repository::POST_STATUSES : 'publish'),
                        ]);
                        // Quien edita solo algunas fichas no recibe los borradores de las demás.
                        $items = array_values(array_filter($result['items'], static function (array $item): bool {
                            return $item['estado_publicacion'] === 'publish' || current_user_can('edit_post', $item['id']);
                        }));
                        $response = rest_ensure_response(array_map([self::class, 'without_private_fields'], $items));
                        $response->header('X-WP-Total', (string) $result['total']);
                        $response->header('X-WP-TotalPages', (string) $result['pages']);
                        return $response;
                    },
                    'permission_callback' => $can_read,
                ],
                [
                    'methods' => WP_REST_Server::CREATABLE,
                    'callback' => static function (WP_REST_Request $request) use ($entity) {
                        return self::save_entity($entity, $request->get_json_params());
                    },
                    'permission_callback' => static function (WP_REST_Request $request) use ($entity): bool {
                        return self::can($entity, 'create_posts') && self::can_save_payload($entity, $request);
                    },
                ],
            ]);

            register_rest_route('flacso/v1', '/' . $entity . '/(?P<id>\d+)', [
                [
                    'methods' => WP_REST_Server::READABLE,
                    'callback' => static function (WP_REST_Request $request) use ($entity) {
                        $id = absint($request['id']);
                        // Sin permiso de edición, solo se entrega contenido publicado (no borradores, privados ni auto-drafts).
                        if (get_post_status($id) !== 'publish' && !current_user_can('edit_post', $id)) {
                            return new WP_Error('not_found', __('Registro no encontrado.', 'flacso-uruguay'), ['status' => 404]);
                        }
                        $data = FLACSO_Academic_Repository::to_array($entity, $id);
                        return $data ? self::without_private_fields($data) : new WP_Error('not_found', __('Registro no encontrado.', 'flacso-uruguay'), ['status' => 404]);
                    },
                    'permission_callback' => $can_read,
                ],
                [
                    'methods' => WP_REST_Server::EDITABLE,
                    'callback' => static function (WP_REST_Request $request) use ($entity) {
                        return self::save_entity($entity, $request->get_json_params(), absint($request['id']));
                    },
                    'permission_callback' => static function (WP_REST_Request $request) use ($entity): bool {
                        return self::can_edit_item($request) && self::can_save_payload($entity, $request, absint($request['id']));
                    },
                ],
                [
                    'methods' => WP_REST_Server::DELETABLE,
                    'callback' => static function (WP_REST_Request $request) use ($entity) {
                        $id = absint($request['id']);
                        $definition = FLACSO_Academic_Repository::definition($entity);
                        if (!$definition || get_post_type($id) !== $definition['post_type']) {
                            return new WP_Error('not_found', __('Registro no encontrado.', 'flacso-uruguay'), ['status' => 404]);
                        }
                        $deleted = $request->get_param('force') ? wp_delete_post($id, true) : wp_trash_post($id);
                        return $deleted ? ['deleted' => true, 'id' => $id] : new WP_Error('delete_failed', __('No se pudo eliminar.', 'flacso-uruguay'), ['status' => 500]);
                    },
                    'permission_callback' => [self::class, 'can_delete_item'],
                ],
            ]);
        }

        register_rest_route('flacso/v1', '/preinscripciones/catalogo', [
            'methods' => WP_REST_Server::READABLE,
            'callback' => static function () { return rest_ensure_response(FLACSO_Academic_Catalog::registration_catalog()); },
            'permission_callback' => '__return_true',
        ]);
    }

    /**
     * Persiste una entidad académica y aplica los metadatos que forman parte del
     * contrato público de la entidad pero que no deben confundirse con campos
     * editoriales genéricos del repositorio.
     */
    private static function save_entity(string $entity, array $payload, int $id = 0) {
        $result = FLACSO_Academic_Repository::save($entity, $payload, $id);
        if (is_wp_error($result)) {
            return $result;
        }

        $post_id = absint($result['id'] ?? 0);
        if ($post_id < 1) {
            return $result;
        }

        if ($entity === 'ediciones' && array_key_exists('preinscripcion_habilitada', $payload)) {
            update_post_meta(
                $post_id,
                'preinscripcion_habilitada',
                rest_sanitize_boolean($payload['preinscripcion_habilitada'])
            );
            $result = FLACSO_Academic_Repository::to_array($entity, $post_id);
            $result['preinscripcion_habilitada'] = rest_sanitize_boolean(
                get_post_meta($post_id, 'preinscripcion_habilitada', true)
            );
            $result['preinscripcion'] = FLACSO_Preinscripcion::for_edition($post_id);
        }

        $result['campos_ignorados'] = FLACSO_Academic_Repository::ignored_fields($entity, $payload);
        return $result;
    }

    /** `correo_oferta` y `correo_seminario` reciben avisos internos; el contacto público es `correo`. */
    private static function without_private_fields(array $item): array {
        if (isset($item['correo_oferta']) && !current_user_can('edit_post', $item['id'])) {
            unset($item['correo_oferta']);
        }
        if (array_key_exists('correo_seminario', $item) && !current_user_can('edit_post', $item['id'])) {
            unset($item['correo_seminario']);
            $item['correo'] = FLACSO_Seminario::contact_email($item['id']);
        }
        // Equipos de una cohorte: el correo por integrante es de uso interno.
        if (isset($item['oferta_academica_id']) && is_array($item['equipos'] ?? null) && !current_user_can('edit_post', $item['id'])) {
            foreach ($item['equipos'] as &$team) {
                foreach ($team['docentes'] as &$member) {
                    unset($member['correo']);
                }
                unset($member);
            }
            unset($team);
        }
        return $item;
    }

    /** Permiso propio del tipo de contenido, el mismo que usa wp-admin. */
    private static function can(string $entity, string $action): bool {
        $post_type = get_post_type_object(FLACSO_Academic_Repository::definition($entity)['post_type'] ?? '');
        return $post_type && current_user_can($post_type->cap->$action);
    }

    /** Publicar exige `publish_posts`, y la oferta o el seminario padre debe estar en el alcance asignado. */
    private static function can_save_payload(string $entity, WP_REST_Request $request, int $id = 0): bool {
        $payload = $request->get_json_params();
        if (!is_array($payload)) {
            return true;
        }
        $status = $payload['estado_publicacion'] ?? '';
        if (!in_array($status, ['', 'draft', 'pending'], true) && (!$id || get_post_status($id) !== $status) && !self::can($entity, 'publish_posts')) {
            return false;
        }
        $parent_key = ['cohortes' => 'oferta_academica_id', 'ediciones' => 'seminario_id'][$entity] ?? '';
        $parent_id = absint($payload[$parent_key] ?? 0);
        // Cambiar el posgrado de un seminario modifica al que lo pierde y al que lo recibe.
        if ($entity === 'seminarios' && array_key_exists('oferta_academica_id', $payload)) {
            $from = $id ? FLACSO_Oferta_Academica::offer_of_seminar($id) : 0;
            $to = absint($payload['oferta_academica_id']);
            foreach ($from === $to ? [] : array_filter([$from, $to]) as $offer_id) {
                if (!current_user_can('edit_post', $offer_id)) {
                    return false;
                }
            }
        }
        return !$parent_id || FLACSO_Academic_Assistant::can_manage_academic_post($parent_id);
    }

    /** Editar exige permiso sobre ese registro, no solo `edit_posts` (que tiene un Colaborador). */
    public static function can_edit_item(WP_REST_Request $request): bool {
        return current_user_can('edit_post', absint($request['id']));
    }

    /** Borrar (también con force=1) exige `delete_post` sobre ese registro. */
    public static function can_delete_item(WP_REST_Request $request): bool {
        return current_user_can('delete_post', absint($request['id']));
    }
}
