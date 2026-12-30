<?php

if (!defined('ABSPATH')) {
    exit;
}

/** Persistencia y DTOs del modelo academico final. */
final class FLACSO_Academic_Repository {
    public const POST_STATUSES = ['publish', 'draft', 'pending', 'private'];

    /** @return array<string,array<string,mixed>> */
    public static function definitions(): array {
        return [
            'programas-academicos' => [
                'post_type' => FLACSO_Programa_Academico::POST_TYPE,
                'fields' => ['correo', 'coordinacion', 'orden'],
            ],
            'ofertas' => [
                'post_type' => FLACSO_Oferta_Academica::POST_TYPE,
                'fields' => [
                    'programa_academico_id', 'abreviacion', 'correo', 'correo_oferta', 'presentacion',
                    'composicion_academica',
                    'duracion_meses', 'carga_horaria', 'creditos',
                    'perfil_ingreso_html', 'requisitos_ingreso_html', 'perfil_egreso_html', 'requisitos_egreso_html',
                    'titulos_certificaciones_html', 'titulo_otorgado', 'titulacion_manual', 'menciones', 'orientaciones', 'titulos_intermedios',
                    'malla_curricular', 'documentos', 'equipos', 'reconocido_mec',
                    'reconocimiento_internacional', 'reconocimiento_red_flacso', 'convenio_iin_oea', 'mostrar_costos_envio',
                    'mostrar_expedicion_titulo', 'seminarios', 'equipo_academico', 'colores_presentacion', 'color_principal', 'resumen', 'carta_instancias_presenciales',
                ],
            ],
            'cohortes' => [
                'post_type' => FLACSO_Cohorte::POST_TYPE,
                'fields' => [
                    'oferta_academica_id', 'numero', 'fecha_inicio', 'fecha_fin', 'anio_inicio', 'anio_fin',
                    'precision_fecha_inicio', 'estado', 'calendario_academico',
                    'modalidad', 'modalidad_descripcion', 'tabla_precio_id',
                    'preinscripcion_habilitada',
                    'instancias_presenciales', 'carta_info_extra_html', 'carta_info_extra_hasta', 'equipos',
                ],
            ],
            'seminarios' => [
                'post_type' => FLACSO_Seminario::POST_TYPE,
                'fields' => [
                    'programa_academico_id', 'oferta_academica_id', 'correo', 'correo_seminario', 'presentacion', 'objetivo_general',
                    'objetivos_especificos', 'composicion_academica', 'forma_aprobacion',
                    'carga_horaria', 'carga_horaria_descripcion', 'creditos',
                    'acredita_maestria', 'acredita_doctorado', 'etiqueta_encabezado',
                ],
            ],
            'ediciones' => [
                'post_type' => FLACSO_Edicion::POST_TYPE,
                'fields' => [
                    'seminario_id', 'anio', 'fecha_inicio', 'fecha_fin', 'estado', 'modalidad',
                    'encuentros_sincronicos', 'docentes', 'tabla_precio_id', 'es_gratuito',
                    'link_preinscripcion', 'preinscripcion_habilitada',
                    'mostrar_en_formulario', 'coordinacion_academica',
                    'fecha_cierre_inscripcion', 'fecha_descuento_anticipado', 'requisitos_ingreso',
                ],
            ],
            'tablas-precio' => [
                'post_type' => 'tabla-precio',
                'fields' => [
                    'tabla_precios_tipo', 'tabla_precios_ambito', 'precios_columnas', 'precios_filas',
                    'precios_nota', 'precios_nota_texto', 'precios_nota_letra_chica', 'mostrar_precios_dolares',
                ],
            ],
        ];
    }

    public static function definition(string $entity): array {
        return self::definitions()[$entity] ?? [];
    }

    public static function list(string $entity, array $filters = []): array {
        // Solo se usan los ítems: evita el SELECT FOUND_ROWS() de cada consulta.
        return self::list_paged($entity, $filters + ['no_found_rows' => true])['items'];
    }

    /** @return array{items: array, total: int, pages: int} */
    public static function list_paged(string $entity, array $filters = []): array {
        $definition = self::definition($entity);
        if (!$definition) {
            return ['items' => [], 'total' => 0, 'pages' => 0];
        }
        $args = [
            'post_type' => $definition['post_type'],
            'post_status' => $filters['post_status'] ?? (current_user_can('edit_posts') ? self::POST_STATUSES : 'publish'),
            'posts_per_page' => min(200, max(1, absint($filters['per_page'] ?? 100))),
            'paged' => max(1, absint($filters['page'] ?? 1)),
            'no_found_rows' => !empty($filters['no_found_rows']),
            'orderby' => ['date' => 'DESC', 'ID' => 'DESC'], // ID desempata: sin él las páginas pueden repetir ítems
        ];
        if (!empty($filters['search'])) {
            $args['s'] = $filters['search'];
        }
        if (!empty($filters['parent_id'])) {
            $parent_key = self::parent_key($entity);
            if ($parent_key) {
                $args['meta_query'] = [[
                    'key' => $parent_key,
                    'value' => absint($filters['parent_id']),
                    'compare' => '=',
                    'type' => 'NUMERIC',
                ]];
            }
        }
        $query = new WP_Query($args);
        return [
            'items' => array_map(static function ($post) use ($entity): array {
                return self::to_array($entity, $post);
            }, $query->posts),
            'total' => (int) $query->found_posts,
            'pages' => (int) $query->max_num_pages,
        ];
    }

    public static function to_array(string $entity, $post): array {
        if (is_numeric($post)) {
            $post = get_post(absint($post));
        }
        $definition = self::definition($entity);
        if (!$post || !$definition || $post->post_type !== $definition['post_type']) {
            return [];
        }
        $data = [
            'id' => (int) $post->ID,
            'nombre' => (string) $post->post_title,
            'slug' => (string) $post->post_name,
            'estado_publicacion' => (string) $post->post_status,
            'resumen' => (string) (get_post_meta($post->ID, 'resumen', true) ?: $post->post_excerpt),
            'imagen' => get_the_post_thumbnail_url($post, 'full') ?: null,
            'imagen_id' => (int) get_post_thumbnail_id($post),
            'modificado' => mysql_to_rfc3339($post->post_modified_gmt),
        ];
        foreach ($definition['fields'] as $field) {
            $data[$field] = get_post_meta($post->ID, $field, true);
        }
        if ($entity === 'ofertas') {
            $data['tipo'] = FLACSO_Oferta_Academica::get_tipo((int) $post->ID);
            $data['correo_oferta'] = FLACSO_Oferta_Academica::get_offer_emails((int) $post->ID);
            $colores = $data['colores_presentacion'] ?? get_post_meta($post->ID, 'colores_presentacion', true);
            if (is_array($colores) && !empty($colores['principal'])) {
                $data['color_principal'] = (string) $colores['principal'];
            } elseif (empty($data['color_principal'])) {
                $data['color_principal'] = (string) (get_post_meta($post->ID, 'color_principal', true) ?: '');
            }
        }
        if ($entity === 'seminarios') {
            $data['correo_seminario'] = FLACSO_Seminario::get_notification_emails((int) $post->ID);
            $data['oferta_academica_id'] = FLACSO_Oferta_Academica::offer_of_seminar((int) $post->ID);
        }
        if ($entity === 'cohortes') {
            $data['nombre'] = FLACSO_Cohorte::display_name(absint($data['numero']));
            if (is_array($data['equipos'])) {
                $data['equipos'] = FLACSO_Oferta_Academica::sanitize_teams($data['equipos']); // Hay formatos anteriores.
            }
            $data['numero_romano'] = FLACSO_Cohorte::to_roman(absint($data['numero']));
            $data['preinscripcion'] = FLACSO_Preinscripcion::for_cohort((int) $post->ID);
            $data['link_preinscripcion'] = (string) ($data['preinscripcion']['url'] ?? '');
        }
        if ($entity === 'ediciones' || $entity === 'ediciones-seminario') {
            $data['anio'] = absint($data['anio']);
            $data['nombre'] = FLACSO_Edicion::display_name($data['anio']);
            $data['es_asincronica'] = empty($data['encuentros_sincronicos']);
            $data['preinscripcion'] = FLACSO_Preinscripcion::for_edition((int) $post->ID);
        }
        return $data;
    }

    public static function save(string $entity, array $payload, int $id = 0) {
        $definition = self::definition($entity);
        if (!$definition) {
            return new WP_Error('invalid_entity', __('Entidad académica inválida.', 'flacso-uruguay'), ['status' => 400]);
        }
        if ($id && get_post_type($id) !== $definition['post_type']) {
            return new WP_Error('not_found', __('Registro no encontrado.', 'flacso-uruguay'), ['status' => 404]);
        }
        if ($entity === 'seminarios' && !$id && !array_key_exists('programa_academico_id', $payload) && !empty($payload['oferta_academica_id'])) {
            $payload['programa_academico_id'] = absint(get_post_meta(absint($payload['oferta_academica_id']), FLACSO_Oferta_Academica::META_PROGRAM_ID, true));
        }
        $validation = self::validate_payload($entity, $payload, $id);
        if (is_wp_error($validation)) {
            return $validation;
        }
        if ($entity === 'ediciones') {
            unset($payload['anio']); // Se calcula desde fecha_inicio.
        }
        $invalid = self::validate_values($entity, $definition, $payload);
        if (is_wp_error($invalid)) {
            return $invalid;
        }
        $post_data = ['post_type' => $definition['post_type']];
        if ($entity === 'cohortes') {
            $number = array_key_exists('numero', $payload)
                ? absint($payload['numero'])
                : absint(get_post_meta($id, 'numero', true));
            $post_data['post_title'] = FLACSO_Cohorte::display_name($number);
        } elseif ($entity === 'ediciones' && !$id) {
            $post_data['post_title'] = FLACSO_Edicion::display_name(0); // Se completa abajo con sync_title().
        } elseif (array_key_exists('nombre', $payload)) {
            $post_data['post_title'] = sanitize_text_field((string) $payload['nombre']);
        }
        if (array_key_exists('slug', $payload)) {
            $post_data['post_name'] = sanitize_title((string) $payload['slug']);
        }
        if (array_key_exists('contenido', $payload)) {
            $post_data['post_content'] = wp_kses_post((string) $payload['contenido']);
        }
        if (array_key_exists('resumen', $payload)) {
            $post_data['post_excerpt'] = sanitize_textarea_field((string) $payload['resumen']);
        }
        if (array_key_exists('estado_publicacion', $payload) || !$id) {
            $post_data['post_status'] = self::sanitize_post_status($payload['estado_publicacion'] ?? 'draft');
        }
        if ($id) {
            $post_data['ID'] = $id;
        }
        if ((!$id || array_key_exists('post_title', $post_data)) && empty($post_data['post_title'])) {
            return new WP_Error('required_name', __('El nombre es obligatorio.', 'flacso-uruguay'), ['status' => 400]);
        }
        // wp_insert_post() con ID repone título vacío y estado borrador en lo que no se envía.
        $post_id = $id ? wp_update_post(wp_slash($post_data), true) : wp_insert_post(wp_slash($post_data), true);
        if (is_wp_error($post_id)) {
            return $post_id;
        }
        if (array_key_exists('imagen_id', $payload)) {
            if (absint($payload['imagen_id'])) {
                set_post_thumbnail($post_id, absint($payload['imagen_id']));
            } else {
                delete_post_thumbnail($post_id);
            }
        }
        if ($entity === 'ofertas' && array_key_exists('correo_oferta', $payload)) {
            $payload['correo_oferta'] = FLACSO_Oferta_Academica::sanitize_offer_emails($payload['correo_oferta']);
        }
        if ($entity === 'seminarios' && array_key_exists('correo_seminario', $payload)) {
            $payload['correo_seminario'] = FLACSO_Notification_Emails::sanitize($payload['correo_seminario']);
        }
        if ($entity === 'seminarios' && array_key_exists('oferta_academica_id', $payload)) {
            FLACSO_Oferta_Academica::assign_seminar((int) $post_id, absint($payload['oferta_academica_id']));
            unset($payload['oferta_academica_id']); // La lista de seminarios de cada oferta es la única fuente.
        }
        foreach ($definition['fields'] as $field) {
            if (array_key_exists($field, $payload)) {
                $value = $payload[$field];
                if ($value === '' || $value === null || $value === []) {
                    delete_post_meta($post_id, $field);
                } else {
                    update_post_meta($post_id, $field, wp_slash($value));
                }
            }
        }
        if ($entity === 'ediciones') {
            FLACSO_Edicion::sync_title((int) $post_id);
        }
        if ($entity === 'cohortes') {
            FLACSO_Cohorte::sync_title((int) $post_id); // El título puesto arriba no lleva la oferta.
        }
        if ($entity === 'cohortes' && array_key_exists('preinscripcion_habilitada', $payload)) {
            FLACSO_Preinscription_Ajax_Handlers::close_sibling_cohorts((int) $post_id);
        }
        if ($entity === 'ofertas' && array_key_exists('tipo', $payload)) {
            $type = sanitize_key((string) $payload['tipo']);
            wp_set_object_terms($post_id, [$type], FLACSO_Oferta_Academica::TYPE_TAXONOMY, false);
        }
        return self::to_array($entity, $post_id);
    }

    /** @return string[] Claves enviadas que save() no guarda: desconocidas, de solo lectura o calculadas. */
    public static function ignored_fields(string $entity, array $payload): array {
        $accepted = array_merge(self::definition($entity)['fields'] ?? [], ['nombre', 'slug', 'contenido', 'resumen', 'estado_publicacion', 'imagen_id']);
        if ($entity === 'ofertas') {
            $accepted[] = 'tipo';
        }
        $calculated = ['cohortes' => ['nombre'], 'ediciones' => ['nombre', 'anio']][$entity] ?? [];
        return array_values(array_diff(array_map('strval', array_keys($payload)), array_diff($accepted, $calculated)));
    }

    public static function parent_key(string $entity): string {
        return [
            'ofertas' => 'programa_academico_id',
            'seminarios' => 'programa_academico_id',
            'cohortes' => 'oferta_academica_id',
            'ediciones' => 'seminario_id',
            'ediciones-seminario' => 'seminario_id',
        ][$entity] ?? '';
    }

    private static function sanitize_post_status($value): string {
        $status = sanitize_key((string) $value);
        return in_array($status, self::POST_STATUSES, true) ? $status : 'draft';
    }

    /**
     * Rechaza los valores que el saneamiento de cada meta convertiría en otro o en vacío:
     * guardarlos borraría el dato anterior sin avisar. Enviar '', null o [] sigue vaciando el campo.
     *
     * @return true|WP_Error
     */
    private static function validate_values(string $entity, array $definition, array $payload) {
        if (array_key_exists('estado_publicacion', $payload) && !in_array($payload['estado_publicacion'], self::POST_STATUSES, true)) {
            return self::invalid_field('estado_publicacion', self::POST_STATUSES);
        }
        if (array_key_exists('slug', $payload) && (!is_string($payload['slug']) || sanitize_title($payload['slug']) === '')) {
            return self::invalid_field('slug');
        }
        // 0, null o '' quitan la imagen.
        if (!empty($payload['imagen_id']) && (!is_numeric($payload['imagen_id']) || !wp_attachment_is_image((int) $payload['imagen_id']))) {
            return self::invalid_field('imagen_id');
        }
        if ($entity === 'ofertas' && array_key_exists('tipo', $payload) && !isset(FLACSO_Oferta_Academica::tipos()[(string) $payload['tipo']])) {
            return self::invalid_field('tipo', array_keys(FLACSO_Oferta_Academica::tipos()));
        }

        if ($entity === 'seminarios' && !empty($payload['oferta_academica_id']) && (!is_numeric($payload['oferta_academica_id']) || get_post_type((int) $payload['oferta_academica_id']) !== FLACSO_Oferta_Academica::POST_TYPE)) {
            return self::invalid_field('oferta_academica_id');
        }

        $enums = [
            'estado' => FLACSO_Cohorte::ESTADOS,
            'modalidad' => array_keys(FLACSO_Cohorte::modality_options()),
            'precision_fecha_inicio' => ['dia', 'mes', 'anio'],
        ];
        $registered = get_registered_meta_keys('post', $definition['post_type']);
        foreach ($definition['fields'] as $field) {
            $value = $payload[$field] ?? null;
            if ($value === null || $value === '' || $value === []) {
                continue;
            }
            if (isset($enums[$field])) {
                if (!in_array($value, $enums[$field], true)) {
                    return self::invalid_field($field, $enums[$field]);
                }
                continue;
            }
            $type = $registered[$field]['type'] ?? '';
            if ($type === '') {
                continue;
            }
            if ($type === 'boolean') {
                if (!rest_is_boolean($value)) {
                    return self::invalid_field($field, ['true', 'false']);
                }
                continue;
            }
            if ($type === 'integer' || $type === 'number') {
                $number = is_scalar($value) ? str_replace(',', '.', (string) $value) : '';
                if (!is_numeric($number) || (float) $number < 0) {
                    return self::invalid_field($field);
                }
                if ((float) $number === 0.0) {
                    continue;
                }
            }
            if ($type === 'string' && !is_scalar($value)) {
                return self::invalid_field($field);
            }
            $clean = sanitize_meta($field, $value, 'post', $definition['post_type']);
            $dropped = is_array($value) && array_is_list($value) && is_array($clean)
                && count($clean) < count(array_unique(array_filter($value), SORT_REGULAR));
            if (empty($clean) || $dropped) {
                return self::invalid_field($field);
            }
        }
        return true;
    }

    /** @param string[] $allowed */
    private static function invalid_field(string $field, array $allowed = []): WP_Error {
        $message = sprintf(__('Valor inválido en %s; no se guardó ningún cambio.', 'flacso-uruguay'), $field);
        if ($allowed) {
            $message .= ' ' . sprintf(__('Valores admitidos: %s.', 'flacso-uruguay'), implode(', ', $allowed));
        }
        return new WP_Error('invalid_field', $message, ['status' => 400, 'field' => $field, 'allowed' => $allowed]);
    }

    private static function validate_payload(string $entity, array $payload, int $id) {
        $parent_rules = [
            'ofertas' => ['programa_academico_id', FLACSO_Programa_Academico::POST_TYPE],
            'seminarios' => ['programa_academico_id', FLACSO_Programa_Academico::POST_TYPE],
            'cohortes' => ['oferta_academica_id', FLACSO_Oferta_Academica::POST_TYPE],
            'ediciones' => ['seminario_id', FLACSO_Seminario::POST_TYPE],
            'ediciones-seminario' => ['seminario_id', FLACSO_Seminario::POST_TYPE],
        ];
        if (isset($parent_rules[$entity])) {
            [$key, $type] = $parent_rules[$entity];
            $parent_id = array_key_exists($key, $payload) ? absint($payload[$key]) : absint($id ? get_post_meta($id, $key, true) : 0);
            if ($parent_id < 1 || get_post_type($parent_id) !== $type) {
                return new WP_Error('invalid_parent', sprintf(__('El campo %s debe referir a un registro válido.', 'flacso-uruguay'), $key), ['status' => 400]);
            }
        }
        if ($entity === 'seminarios' && array_key_exists('programa_academico_id', $payload)) {
            $offer_id = array_key_exists('oferta_academica_id', $payload) ? absint($payload['oferta_academica_id']) : ($id ? FLACSO_Oferta_Academica::offer_of_seminar($id) : 0);
            $program_id = $offer_id ? absint(get_post_meta($offer_id, FLACSO_Oferta_Academica::META_PROGRAM_ID, true)) : 0;
            if ($program_id && $program_id !== absint($payload['programa_academico_id'])) {
                /* translators: 1: programa académico, 2: posgrado. */
                $message = sprintf(__('El programa académico debe ser «%1$s», el mismo de «%2$s».', 'flacso-uruguay'), get_the_title($program_id), get_the_title($offer_id));
                return new WP_Error('program_mismatch', $message, ['status' => 400, 'field' => 'programa_academico_id']);
            }
        }
        if ($entity === 'ofertas' && is_array($payload['seminarios'] ?? null)) {
            foreach (array_column(FLACSO_Oferta_Academica::sanitize_seminars($payload['seminarios']), 'seminario_id') as $seminar_id) {
                $offer_id = FLACSO_Oferta_Academica::offer_of_seminar($seminar_id);
                if ($offer_id && $offer_id !== $id) {
                    /* translators: 1: seminario, 2: posgrado. */
                    $message = sprintf(__('«%1$s» ya pertenece a «%2$s». Un seminario integra un solo posgrado.', 'flacso-uruguay'), get_the_title($seminar_id), get_the_title($offer_id));
                    return new WP_Error('seminar_has_offer', $message, ['status' => 409, 'field' => 'seminarios']);
                }
            }
        }
        // Correos propios (lista), opcionales e independientes del correo de contacto.
        if ($entity === 'seminarios' && array_key_exists('correo_seminario', $payload)) {
            $raw_emails = $payload['correo_seminario'];
            if (!(is_string($raw_emails) || is_array($raw_emails)) || FLACSO_Notification_Emails::invalid($raw_emails)) {
                return new WP_Error(
                    'invalid_seminar_email',
                    __('El Correo del Seminario debe ser una lista de direcciones válidas o quedar vacío.', 'flacso-uruguay'),
                    ['status' => 400]
                );
            }
        }
        if ($entity === 'ofertas' && array_key_exists('correo_oferta', $payload)) {
            $raw_emails = $payload['correo_oferta'];
            if (!(is_string($raw_emails) || is_array($raw_emails)) || FLACSO_Oferta_Academica::invalid_offer_emails($raw_emails)) {
                return new WP_Error(
                    'invalid_offer_email',
                    __('El Correo de la Oferta Académica debe ser una lista de direcciones válidas o quedar vacío.', 'flacso-uruguay'),
                    ['status' => 400]
                );
            }
        }

        if ($entity === 'cohortes') {
            $number = array_key_exists('numero', $payload) ? absint($payload['numero']) : absint($id ? get_post_meta($id, 'numero', true) : 0);
            if ($number < 1) {
                return new WP_Error('invalid_cohort_number', __('El número de cohorte debe ser mayor que cero.', 'flacso-uruguay'), ['status' => 400]);
            }
            $offer_id = array_key_exists('oferta_academica_id', $payload)
                ? absint($payload['oferta_academica_id'])
                : absint($id ? get_post_meta($id, 'oferta_academica_id', true) : 0);
            $duplicates = get_posts([
                'post_type' => FLACSO_Cohorte::POST_TYPE,
                'post_status' => ['publish', 'draft', 'pending', 'private'],
                'posts_per_page' => 1,
                'fields' => 'ids',
                'post__not_in' => $id ? [$id] : [],
                'meta_query' => [
                    'relation' => 'AND',
                    ['key' => 'oferta_academica_id', 'value' => $offer_id, 'compare' => '=', 'type' => 'NUMERIC'],
                    ['key' => 'numero', 'value' => $number, 'compare' => '=', 'type' => 'NUMERIC'],
                ],
            ]);
            if ($duplicates) {
                return new WP_Error('duplicate_cohort_number', __('La oferta ya tiene una cohorte con ese número.', 'flacso-uruguay'), ['status' => 409]);
            }
        }
        if ($entity === 'ediciones' || $entity === 'ediciones-seminario') {
            $seminar_id = array_key_exists('seminario_id', $payload)
                ? absint($payload['seminario_id'])
                : absint($id ? get_post_meta($id, 'seminario_id', true) : 0);
            $start = FLACSO_Edicion::sanitize_date(
                array_key_exists('fecha_inicio', $payload) ? $payload['fecha_inicio'] : ($id ? get_post_meta($id, 'fecha_inicio', true) : '')
            );
            if ($start === '') {
                return new WP_Error('required_start_date', __('La fecha de inicio es obligatoria y debe tener el formato AAAA-MM-DD.', 'flacso-uruguay'), ['status' => 400]);
            }
            if (FLACSO_Edicion::exists_for_seminar($seminar_id, $start, $id)) {
                return new WP_Error('duplicate_edition', __('El seminario ya tiene una edición con esa fecha de inicio.', 'flacso-uruguay'), ['status' => 409]);
            }
        }
        $date_pairs = [['fecha_inicio', 'fecha_fin']];
        foreach ($date_pairs as $pair) {
            $from = array_key_exists($pair[0], $payload) ? $payload[$pair[0]] : ($id ? get_post_meta($id, $pair[0], true) : '');
            $until = array_key_exists($pair[1], $payload) ? $payload[$pair[1]] : ($id ? get_post_meta($id, $pair[1], true) : '');
            if ($from && $until && strtotime((string) $until) < strtotime((string) $from)) {
                return new WP_Error('invalid_date_range', sprintf(__('%2$s no puede ser anterior a %1$s.', 'flacso-uruguay'), $pair[0], $pair[1]), ['status' => 400]);
            }
        }
        if (array_key_exists('tabla_precio_id', $payload)) {
            $table_id = absint($payload['tabla_precio_id']);
            if ($table_id && get_post_type($table_id) !== 'tabla-precio') {
                return new WP_Error('invalid_price_table', __('tabla_precio_id no corresponde a una TablaPrecio.', 'flacso-uruguay'), ['status' => 400]);
            }
        }
        if (array_key_exists('link_preinscripcion', $payload) && $payload['link_preinscripcion'] !== '') {
            $url = esc_url_raw((string) $payload['link_preinscripcion'], ['https']);
            if (wp_parse_url($url, PHP_URL_HOST) !== 'preinscripciones.flacso.edu.uy') {
                return new WP_Error('invalid_registration_url', __('La preinscripción debe apuntar a preinscripciones.flacso.edu.uy.', 'flacso-uruguay'), ['status' => 400]);
            }
        }
        $relation_rules = [
            'seminarios' => ['seminario_id', FLACSO_Seminario::POST_TYPE],
        ];
        foreach ($relation_rules as $field => $rule) {
            if (!array_key_exists($field, $payload) || !is_array($payload[$field])) {
                continue;
            }
            foreach ($payload[$field] as $relation) {
                $target_id = is_array($relation) ? absint($relation[$rule[0]] ?? 0) : 0;
                if ($target_id < 1 || get_post_type($target_id) !== $rule[1] || ($id && $target_id === $id)) {
                    return new WP_Error('invalid_relation', sprintf(__('Relación inválida en %s.', 'flacso-uruguay'), $field), ['status' => 400]);
                }
            }
        }
        return true;
    }
}

/** Unico contrato de preinscripcion: el Gestor externo. */
final class FLACSO_Preinscripcion {
    public static function for_cohort(int $cohort_id): array {
        return [
            'abierta' => FLACSO_Cohorte::accepts_registration($cohort_id),
            'url' => FLACSO_Cohorte::registration_url($cohort_id) ?: null,
        ];
    }

    public static function for_edition(int $edition_id): array {
        return [
            'abierta' => class_exists('FLACSO_Edicion') ? FLACSO_Edicion::accepts_registration($edition_id) : true,
            'url' => get_post_meta($edition_id, 'link_preinscripcion', true) ?: null,
        ];
    }
}
