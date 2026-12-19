<?php

if (!defined('ABSPATH')) {
    exit;
}

/** Ocurrencia temporal de un Seminario (Entidad débil subordinada). */
final class FLACSO_Edicion {
    public const POST_TYPE = 'edicion';
    public const META_PARENT_ID = 'seminario_id';
    public const ESTADOS = ['planificada', 'en_curso', 'finalizada', 'cancelada'];
    public const REGISTRATION_AVAILABILITY = ['open', 'closed', 'conflict'];

    public static function register(): void {
        register_post_type(self::POST_TYPE, [
            'labels' => [
                'name'          => __('Ediciones de seminarios', 'flacso-uruguay'),
                'singular_name' => __('Edición de seminario', 'flacso-uruguay'),
                'add_new_item'  => __('Agregar edición', 'flacso-uruguay'),
                'edit_item'     => __('Editar edición', 'flacso-uruguay'),
            ],
            'public'       => false,
            'show_ui'      => true,
            'show_in_menu' => false, // Entidad débil: gestionada dentro de Seminarios
            'show_in_rest' => false,
            'supports'     => ['revisions'],
            'rewrite'      => false,
            'query_var'    => false,
            'map_meta_cap' => true,
            'capabilities' => FLACSO_Academic_Assistant::post_type_capabilities('edition'),
        ]);

        $definitions = [
            self::META_PARENT_ID             => ['type' => 'integer', 'sanitize_callback' => 'absint'],
            'anio'                           => ['type' => 'integer', 'sanitize_callback' => [self::class, 'sanitize_year']],
            'fecha_inicio'                   => ['type' => 'string', 'sanitize_callback' => [self::class, 'sanitize_date']],
            'fecha_fin'                      => ['type' => 'string', 'sanitize_callback' => [self::class, 'sanitize_date']],
            'estado'                         => ['type' => 'string', 'sanitize_callback' => [self::class, 'sanitize_state']],
            'modalidad'                      => ['type' => 'string', 'sanitize_callback' => [FLACSO_Cohorte::class, 'sanitize_modality']],
            'encuentros_sincronicos'         => ['type' => 'array', 'sanitize_callback' => [self::class, 'sanitize_meetings']],
            'docentes'                       => ['type' => 'array', 'sanitize_callback' => [FLACSO_Seminario::class, 'sanitize_ids']],
            'coordinacion_academica'         => ['type' => 'array', 'sanitize_callback' => [FLACSO_Seminario::class, 'sanitize_ids']],
            'fecha_cierre_inscripcion'       => ['type' => 'string', 'sanitize_callback' => [self::class, 'sanitize_date']],
            'fecha_descuento_anticipado'     => ['type' => 'string', 'sanitize_callback' => [self::class, 'sanitize_date']],
            'requisitos_ingreso'             => ['type' => 'string', 'sanitize_callback' => 'wp_kses_post'],
            'tabla_precio_id'                => ['type' => 'integer', 'sanitize_callback' => 'absint'],
            'es_gratuito'                    => ['type' => 'boolean', 'default' => false, 'sanitize_callback' => 'rest_sanitize_boolean'],
            'link_preinscripcion'            => ['type' => 'string', 'sanitize_callback' => [self::class, 'sanitize_registration_url']],
            'preinscripcion_habilitada'      => ['type' => 'boolean', 'sanitize_callback' => [FLACSO_Seminario::class, 'sanitize_boolean']],
            'mostrar_en_formulario'          => ['type' => 'boolean', 'sanitize_callback' => [FLACSO_Seminario::class, 'sanitize_boolean']],
        ];
        foreach ($definitions as $key => $definition) {
            register_post_meta(self::POST_TYPE, $key, array_merge([
                'single'        => true,
                'show_in_rest'  => false,
                'auth_callback' => static function (): bool { return current_user_can('edit_posts'); },
            ], $definition));
        }

        add_action('added_post_meta', [self::class, 'on_meta_change'], 10, 4);
        add_action('updated_post_meta', [self::class, 'on_meta_change'], 10, 4);
        add_action('save_post_' . self::POST_TYPE, [self::class, 'save_post_data'], 10, 2);

        if (is_admin()) {
            add_action('add_meta_boxes', [self::class, 'add_meta_boxes']);
            add_filter('manage_' . self::POST_TYPE . '_posts_columns', [self::class, 'register_columns']);
            add_action('manage_' . self::POST_TYPE . '_posts_custom_column', [self::class, 'render_column'], 10, 2);
            add_action('restrict_manage_posts', [self::class, 'render_admin_filters']);
            add_action('parse_query', [self::class, 'filter_query_by_parent']);
        }
    }

    public static function sanitize_year($value): int {
        $year = absint($value);
        return $year >= 2000 && $year <= 2200 ? $year : (int) date('Y');
    }

    public static function sanitize_state($value): string {
        $state = sanitize_key((string) $value);
        return in_array($state, self::ESTADOS, true) ? $state : 'planificada';
    }

    public static function sanitize_date($value): string {
        $value = sanitize_text_field((string) $value);
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        return $date && $date->format('Y-m-d') === $value ? $value : '';
    }

    public static function sanitize_registration_url($value): string {
        $url = esc_url_raw((string) $value, ['https']);
        return wp_parse_url($url, PHP_URL_HOST) === 'preinscripciones.flacso.edu.uy' ? $url : '';
    }

    public static function sanitize_meetings($value): array {
        if (!is_array($value)) {
            return [];
        }
        $result = [];
        foreach ($value as $item) {
            if (!is_array($item)) {
                continue;
            }
            $meeting = [
                'fecha'        => self::sanitize_date($item['fecha'] ?? ''),
                'hora_inicio' => sanitize_text_field((string) ($item['hora_inicio'] ?? '')),
                'hora_fin'    => sanitize_text_field((string) ($item['hora_fin'] ?? '')),
                'zona_horaria' => sanitize_text_field((string) ($item['zona_horaria'] ?? 'America/Montevideo')),
            ];
            $titulo = sanitize_text_field((string) ($item['titulo'] ?? ''));
            if ($titulo !== '') {
                $meeting['titulo'] = $titulo;
            }
            if ($meeting['fecha'] !== '') {
                $result[] = $meeting;
            }
        }
        return $result;
    }

    /** Un seminario puede dictarse más de una vez por año, pero no dos veces desde el mismo día. */
    public static function exists_for_seminar(int $seminar_id, string $start_date, int $exclude_id = 0): bool {
        if ($seminar_id <= 0 || $start_date === '') {
            return false;
        }
        return (bool) get_posts([
            'post_type'      => self::POST_TYPE,
            'post_status'    => ['publish', 'draft', 'pending', 'private'],
            'posts_per_page' => 1,
            'fields'         => 'ids',
            'post__not_in'   => $exclude_id ? [$exclude_id] : [],
            'meta_query'     => [
                'relation' => 'AND',
                ['key' => self::META_PARENT_ID, 'value' => $seminar_id, 'compare' => '=', 'type' => 'NUMERIC'],
                ['key' => 'fecha_inicio', 'value' => $start_date, 'compare' => '='],
            ],
        ]);
    }

    public static function get_days_after_start_limit(int $edition_id = 0): int {
        if ($edition_id > 0) {
            $custom = get_post_meta($edition_id, 'dias_cierre_post_inicio', true);
            if ($custom !== '' && $custom !== false && is_numeric($custom)) {
                return (int) $custom;
            }
        }
        $global = get_option('flacso_seminarios_dias_cierre_post_inicio', 10);
        return is_numeric($global) ? (int) $global : 10;
    }

    public static function accepts_registration(int $edition_id, ?int $timestamp = null): bool {
        $availability = self::registration_availability($edition_id, $timestamp);
        return $availability['status'] === 'open';
    }

    /** @return array{status:string,from:?string,until:?string} */
    public static function registration_availability(int $edition_id, ?int $timestamp = null): array {
        $timestamp = $timestamp ?? (function_exists('current_time') ? current_time('timestamp', true) : time());
        $fecha_inicio = (string) get_post_meta($edition_id, 'fecha_inicio', true);
        $timezone = function_exists('wp_timezone') ? wp_timezone() : new DateTimeZone('UTC');
        $start = DateTimeImmutable::createFromFormat('!Y-m-d', $fecha_inicio, $timezone);

        if (!$start || $start->format('Y-m-d') !== $fecha_inicio) {
            return [
                'status' => 'closed',
                'from' => null,
                'until' => null,
            ];
        }

        // La fecha propia de la edición reemplaza a la regla general de días desde el inicio.
        $fecha_cierre = (string) get_post_meta($edition_id, 'fecha_cierre_inscripcion', true);
        $closing = DateTimeImmutable::createFromFormat('!Y-m-d', $fecha_cierre, $timezone);
        if (!$closing || $closing->format('Y-m-d') !== $fecha_cierre) {
            $closing = $start->modify('+' . self::get_days_after_start_limit($edition_id) . ' days');
        }
        $closing = $closing->setTime(23, 59, 59);
        $until = $closing->format(DATE_ATOM);

        // La cancelación es definitiva y prevalece sobre cualquier bandera
        // antigua de preinscripción, incluso si quedó habilitada por error.
        $state = self::sanitize_state(get_post_meta($edition_id, 'estado', true));
        if ($state === 'cancelada') {
            return [
                'status' => 'closed',
                'from' => null,
                'until' => $until,
            ];
        }

        if (metadata_exists('post', $edition_id, 'preinscripcion_habilitada')) {
            $enabled = rest_sanitize_boolean(get_post_meta($edition_id, 'preinscripcion_habilitada', true));
            return [
                'status' => $enabled && $timestamp <= $closing->getTimestamp() ? 'open' : 'closed',
                'from' => null,
                'until' => $until,
            ];
        }

        // Compatibilidad legacy: sin bandera explícita, la apertura se rige por fecha.
        return [
            'status' => $timestamp <= $closing->getTimestamp() ? 'open' : 'closed',
            'from' => null,
            'until' => $until,
        ];
    }

    /** Nombre público: «Edición 2027», o «Edición» mientras falte la fecha de inicio. */
    public static function display_name(int $year): string {
        return $year > 0 ? sprintf('Edición %d', $year) : 'Edición';
    }

    /** El título interno suma la fecha de inicio para distinguir dos ediciones del mismo año. */
    public static function sync_title(int $post_id): void {
        if (get_post_type($post_id) !== self::POST_TYPE) {
            return;
        }
        $title = self::display_name(absint(get_post_meta($post_id, 'anio', true)));
        $parent_id = absint(get_post_meta($post_id, self::META_PARENT_ID, true));
        $parent = $parent_id > 0 ? get_post($parent_id) : null;
        if ($parent && $parent->post_title !== '') {
            $title = $parent->post_title . ' — ' . $title;
        }
        $start = self::sanitize_date(get_post_meta($post_id, 'fecha_inicio', true));
        if ($start !== '') {
            $title .= sprintf(' (inicia %s)', implode('/', array_reverse(explode('-', $start))));
        }

        $post = get_post($post_id);
        if ($post && $post->post_title !== $title) {
            wp_update_post(wp_slash(['ID' => $post_id, 'post_title' => $title]));
        }
    }

    /** El año de la edición es siempre el de su fecha de inicio. */
    public static function on_meta_change($meta_id, $post_id, $meta_key, $meta_value): void {
        if (!in_array($meta_key, ['fecha_inicio', self::META_PARENT_ID], true) || get_post_type($post_id) !== self::POST_TYPE) {
            return;
        }
        if ($meta_key === 'fecha_inicio') {
            $start = self::sanitize_date($meta_value);
            if ($start === '') {
                delete_post_meta($post_id, 'anio');
            } else {
                update_post_meta($post_id, 'anio', (int) substr($start, 0, 4));
            }
        }
        self::sync_title((int) $post_id);
    }

    public static function add_meta_boxes(): void {
        add_meta_box(
            'flacso_edicion_meta',
            __('Configuración de la Edición de Seminario', 'flacso-uruguay'),
            [self::class, 'render_meta_box'],
            self::POST_TYPE,
            'normal',
            'high'
        );
    }

    public static function render_meta_box($post): void {
        $parent_id = absint(get_post_meta($post->ID, self::META_PARENT_ID, true));
        if ($parent_id === 0 && isset($_GET['seminario_id'])) {
            $parent_id = absint($_GET['seminario_id']);
        }

        $anio = absint(get_post_meta($post->ID, 'anio', true));
        $estado = self::sanitize_state(get_post_meta($post->ID, 'estado', true));
        $modalidad = FLACSO_Cohorte::sanitize_modality(get_post_meta($post->ID, 'modalidad', true));
        $fecha_inicio = (string) get_post_meta($post->ID, 'fecha_inicio', true);
        $fecha_fin = (string) get_post_meta($post->ID, 'fecha_fin', true);
        $tabla_precio_id = absint(get_post_meta($post->ID, 'tabla_precio_id', true));
        $link_preinscripcion = (string) get_post_meta($post->ID, 'link_preinscripcion', true);
        $pre_habilitada = metadata_exists('post', $post->ID, 'preinscripcion_habilitada')
            ? rest_sanitize_boolean(get_post_meta($post->ID, 'preinscripcion_habilitada', true))
            : false;
        $pre_configurada = metadata_exists('post', $post->ID, 'preinscripcion_habilitada')
            || $link_preinscripcion !== '';

        $seminarios = get_posts(['post_type' => 'seminario', 'posts_per_page' => -1, 'orderby' => 'title', 'order' => 'ASC']);
        if (FLACSO_Academic_Assistant::is_assistant()) {
            $seminarios = array_values(array_filter($seminarios, static function ($seminario): bool {
                return FLACSO_Academic_Assistant::can_manage_academic_post((int) $seminario->ID);
            }));
        }
        $parent_title = $parent_id > 0 ? get_the_title($parent_id) : '';
        $state_labels = [
            'planificada' => __('Planificada', 'flacso-uruguay'),
            'en_curso' => __('En curso', 'flacso-uruguay'),
            'finalizada' => __('Finalizada', 'flacso-uruguay'),
            'cancelada' => __('Cancelada', 'flacso-uruguay'),
        ];
        $es_gratuito = (bool) get_post_meta($post->ID, 'es_gratuito', true);
        $price_summary = $es_gratuito
            ? __('Gratuito', 'flacso-uruguay')
            : ($tabla_precio_id > 0 ? get_the_title($tabla_precio_id) : __('Sin tabla asignada', 'flacso-uruguay'));
        $registration_summary = $pre_habilitada
            ? __('Abierta', 'flacso-uruguay')
            : ($pre_configurada ? __('Cerrada', 'flacso-uruguay') : __('No configurada', 'flacso-uruguay'));

        wp_nonce_field('save_edicion_meta', 'edicion_nonce');
        ?>
        <div class="flacso-academic-editor">
            <?php FLACSO_Academic_Admin_UI::render_header(
                $post,
                __('Edición de seminario', 'flacso-uruguay'),
                self::display_name($anio),
                $parent_title !== '' ? $parent_title : __('Cada dictado de un seminario es una edición con sus propias fechas, docentes y precios.', 'flacso-uruguay'),
                [
                    ['icon' => 'dashicons-flag', 'label' => $state_labels[$estado]],
                    ['icon' => 'dashicons-forms', 'label' => $registration_summary],
                ]
            ); ?>

            <?php if ($post->post_status !== 'auto-draft' && $fecha_inicio === '') : ?>
                <div class="notice notice-error inline"><p><?php esc_html_e('Falta la fecha de inicio. Es obligatoria: define el año de la edición y el cierre de la preinscripción.', 'flacso-uruguay'); ?></p></div>
            <?php elseif (self::exists_for_seminar($parent_id, $fecha_inicio, (int) $post->ID)) : ?>
                <div class="notice notice-warning inline"><p><?php esc_html_e('Este seminario ya tiene otra edición con la misma fecha de inicio. Revisá si está duplicada.', 'flacso-uruguay'); ?></p></div>
            <?php endif; ?>

            <?php FLACSO_Academic_Admin_UI::section_start(
                'flacso-edicion-cursada',
                __('Seminario y cursada', 'flacso-uruguay'),
                __('A qué seminario pertenece, en qué estado está y cuándo se dicta.', 'flacso-uruguay'),
                'dashicons-calendar-alt',
                self::display_name($anio)
            ); ?>
                <div class="flacso-academic-grid">
                    <label class="flacso-academic-field flacso-academic-field--full">
                        <span><?php esc_html_e('Seminario (obligatorio)', 'flacso-uruguay'); ?></span>
                        <select name="seminario_id" required>
                            <option value=""><?php esc_html_e('— Seleccionar Seminario —', 'flacso-uruguay'); ?></option>
                            <?php foreach ($seminarios as $sem) : ?>
                                <option value="<?php echo esc_attr((string) $sem->ID); ?>" <?php selected($parent_id, $sem->ID); ?>><?php echo esc_html($sem->post_title); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <?php if ($parent_id > 0 && get_edit_post_link($parent_id)) : ?>
                            <small><a href="<?php echo esc_url(get_edit_post_link($parent_id)); ?>"><?php esc_html_e('Editar el seminario', 'flacso-uruguay'); ?></a></small>
                        <?php endif; ?>
                    </label>
                    <label class="flacso-academic-field">
                        <span><?php esc_html_e('Estado', 'flacso-uruguay'); ?></span>
                        <select name="estado">
                            <?php foreach ($state_labels as $value => $label) : ?>
                                <option value="<?php echo esc_attr($value); ?>" <?php selected($estado, $value); ?>><?php echo esc_html($label); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label class="flacso-academic-field">
                        <span><?php esc_html_e('Modalidad', 'flacso-uruguay'); ?></span>
                        <select name="modalidad"><?php FLACSO_Cohorte::render_modality_options($modalidad); ?></select>
                    </label>
                    <label class="flacso-academic-field">
                        <span><?php esc_html_e('Fecha de inicio (obligatoria)', 'flacso-uruguay'); ?></span>
                        <input type="date" id="edicion_fecha_inicio" name="fecha_inicio" value="<?php echo esc_attr($fecha_inicio); ?>" min="2000-01-01" max="2200-12-31" required>
                        <small aria-live="polite"><?php esc_html_e('Se publica como:', 'flacso-uruguay'); ?> <strong id="edicion_nombre_calculado"><?php echo esc_html(self::display_name($anio)); ?></strong></small>
                    </label>
                    <label class="flacso-academic-field">
                        <span><?php esc_html_e('Fecha de fin', 'flacso-uruguay'); ?></span>
                        <input type="date" name="fecha_fin" value="<?php echo esc_attr($fecha_fin); ?>">
                    </label>
                </div>
                <script>
                document.getElementById('edicion_fecha_inicio').addEventListener('input', function () {
                    document.getElementById('edicion_nombre_calculado').textContent = 'Edición' + (this.value ? ' ' + this.value.slice(0, 4) : '');
                });
                </script>
            <?php FLACSO_Academic_Admin_UI::section_end(); ?>

            <?php FLACSO_Academic_Admin_UI::section_start(
                'flacso-edicion-precio',
                __('Precio', 'flacso-uruguay'),
                __('Tabla de precios reutilizable asignada a esta edición.', 'flacso-uruguay'),
                'dashicons-money-alt',
                $price_summary
            ); ?>
                <div class="flacso-academic-grid">
                    <label class="flacso-academic-field">
                        <span><?php esc_html_e('Tabla de precios', 'flacso-uruguay'); ?></span>
                        <select name="tabla_precio_id">
                            <option value="0"><?php esc_html_e('— Sin tabla asignada —', 'flacso-uruguay'); ?></option>
                            <?php CPT_Tabla_Precio::render_select_options('seminario', $tabla_precio_id); ?>
                        </select>
                        <small><?php esc_html_e('Sin tabla, la página dice «Precio a confirmar» mientras la inscripción esté abierta.', 'flacso-uruguay'); ?></small>
                    </label>
                    <div>
                        <label>
                            <input type="checkbox" name="es_gratuito" value="1" <?php checked($es_gratuito); ?>>
                            <?php esc_html_e('Seminario gratuito', 'flacso-uruguay'); ?>
                        </label>
                        <p class="flacso-academic-help"><?php esc_html_e('Muestra «Gratuito» en lugar de los montos.', 'flacso-uruguay'); ?></p>
                    </div>
                </div>
            <?php FLACSO_Academic_Admin_UI::section_end(); ?>

            <?php FLACSO_Academic_Admin_UI::section_start(
                'flacso-edicion-preinscripcion',
                __('Preinscripción', 'flacso-uruguay'),
                __('Abre o cierra la preinscripción de esta edición en el portal.', 'flacso-uruguay'),
                'dashicons-forms',
                $registration_summary
            ); ?>
                <?php
                $url_preinscripcion = FLACSO_Preinscription_Ajax_Handlers::seminar_url($parent_id);
                $nonce = wp_create_nonce('flacso_preinscripcion_nonce');
                if ($pre_habilitada):
                ?>
                <div class="flacso-academic-actions">
                    <?php if ($url_preinscripcion): ?>
                    <a href="<?php echo esc_url($url_preinscripcion); ?>" target="_blank" rel="noopener noreferrer" class="button button-secondary">
                        <?php esc_html_e('Ver preinscripción', 'flacso-uruguay'); ?>
                    </a>
                    <?php endif; ?>
                    <button type="button" id="flacso-cerrar-preinscripcion-edicion"
                            class="button button-link-delete"
                            data-edicion-id="<?php echo esc_attr($post->ID); ?>"
                            data-nonce="<?php echo esc_attr($nonce); ?>">
                        <?php esc_html_e('Cerrar preinscripción', 'flacso-uruguay'); ?>
                    </button>
                </div>
                <?php else: ?>
                <button type="button" id="flacso-abrir-preinscripcion-edicion"
                        class="button button-primary"
                        data-edicion-id="<?php echo esc_attr($post->ID); ?>"
                        data-nonce="<?php echo esc_attr($nonce); ?>">
                    <?php esc_html_e('Abrir preinscripción', 'flacso-uruguay'); ?>
                </button>
                <?php endif; ?>

                <div id="flacso-preinscripcion-edicion-notice" role="status" style="margin-top:10px;display:none;"></div>

                <script>
                (function($) {
                    function preinscripcionEdicionAction(action, btn) {
                        var originalText = btn.text();
                        btn.prop('disabled', true).text('<?php echo esc_js(__('Procesando…', 'flacso-uruguay')); ?>');
                        $.post(ajaxurl, {
                            action: action,
                            edicion_id: btn.data('edicion-id'),
                            _wpnonce: btn.data('nonce')
                        }, function(res) {
                            var notice = $('#flacso-preinscripcion-edicion-notice');
                            if (res.success) {
                                notice.css('color', '#166534').text(res.data.message).show();
                                setTimeout(function() { location.reload(); }, 1200);
                            } else {
                                notice.css('color', '#991b1b').text(
                                    (res.data && res.data.message)
                                        ? res.data.message
                                        : '<?php echo esc_js(__('Error al comunicarse con el sistema de preinscripciones.', 'flacso-uruguay')); ?>'
                                ).show();
                                btn.prop('disabled', false).text(originalText);
                            }
                        }).fail(function() {
                            $('#flacso-preinscripcion-edicion-notice')
                                .css('color', '#991b1b')
                                .text('<?php echo esc_js(__('Error de red. Inténtelo nuevamente.', 'flacso-uruguay')); ?>')
                                .show();
                            btn.prop('disabled', false).text(originalText);
                        });
                    }

                    $(document).on('click', '#flacso-abrir-preinscripcion-edicion', function() {
                        preinscripcionEdicionAction('flacso_abrir_preinscripcion_edicion', $(this));
                    });
                    $(document).on('click', '#flacso-cerrar-preinscripcion-edicion', function() {
                        if (!confirm('<?php echo esc_js(__('¿Cerrar la preinscripción para esta edición?', 'flacso-uruguay')); ?>')) return;
                        preinscripcionEdicionAction('flacso_cerrar_preinscripcion_edicion', $(this));
                    });
                })(jQuery);
                </script>

                <?php if ($link_preinscripcion !== ''): ?>
                <input type="hidden" name="link_preinscripcion" value="<?php echo esc_attr($link_preinscripcion); ?>">
                <?php endif; ?>

                <p class="flacso-academic-help">
                    <?php printf(
                        esc_html__('La URL de preinscripción es: %s', 'flacso-uruguay'),
                        $url_preinscripcion
                            ? '<code>' . esc_html($url_preinscripcion) . '</code>'
                            : esc_html__('(asigne un enlace canónico al seminario)', 'flacso-uruguay')
                    ); ?>
                </p>
            <?php FLACSO_Academic_Admin_UI::section_end(); ?>
        </div>
        <?php
    }

    public static function save_post_data(int $post_id, $post): void {
        if (!isset($_POST['edicion_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['edicion_nonce'])), 'save_edicion_meta')) {
            return;
        }
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
            return;
        }

        if (isset($_POST['seminario_id'])) {
            $parent_id = absint($_POST['seminario_id']);
            if (!FLACSO_Academic_Assistant::is_assistant() || FLACSO_Academic_Assistant::can_manage_academic_post($parent_id)) {
                update_post_meta($post_id, self::META_PARENT_ID, $parent_id);
            }
        }
        if (isset($_POST['estado'])) {
            update_post_meta($post_id, 'estado', self::sanitize_state(sanitize_text_field(wp_unslash($_POST['estado']))));
        }
        if (isset($_POST['modalidad'])) {
            update_post_meta($post_id, 'modalidad', FLACSO_Cohorte::sanitize_modality(sanitize_text_field(wp_unslash($_POST['modalidad']))));
        }
        if (isset($_POST['tabla_precio_id'])) {
            update_post_meta($post_id, 'tabla_precio_id', absint($_POST['tabla_precio_id']));
        }
        update_post_meta($post_id, 'es_gratuito', isset($_POST['es_gratuito']) ? 1 : 0);
        if (isset($_POST['fecha_inicio'])) {
            update_post_meta($post_id, 'fecha_inicio', self::sanitize_date(sanitize_text_field(wp_unslash($_POST['fecha_inicio']))));
        }
        if (isset($_POST['fecha_fin'])) {
            update_post_meta($post_id, 'fecha_fin', self::sanitize_date(sanitize_text_field(wp_unslash($_POST['fecha_fin']))));
        }
        if (isset($_POST['link_preinscripcion'])) {
            update_post_meta($post_id, 'link_preinscripcion', self::sanitize_registration_url(esc_url_raw(wp_unslash($_POST['link_preinscripcion']))));
        }

        self::sync_title($post_id);
    }

    public static function register_columns(array $columns): array {
        return [
            'cb'             => $columns['cb'] ?? '<input type="checkbox" />',
            'title'          => __('Edición', 'flacso-uruguay'),
            'seminario'      => __('Seminario (Padre)', 'flacso-uruguay'),
            'estado'         => __('Estado', 'flacso-uruguay'),
            'modalidad'      => __('Modalidad', 'flacso-uruguay'),
            'fechas'         => __('Fechas', 'flacso-uruguay'),
            'preinscripcion' => __('Preinscripción', 'flacso-uruguay'),
            'date'           => __('Publicada', 'flacso-uruguay'),
        ];
    }

    public static function render_column(string $column, int $post_id): void {
        switch ($column) {
            case 'seminario':
                $parent_id = absint(get_post_meta($post_id, self::META_PARENT_ID, true));
                if ($parent_id > 0) {
                    $parent_title = get_the_title($parent_id);
                    $edit_url = get_edit_post_link($parent_id);
                    $filter_url = admin_url('edit.php?post_type=' . self::POST_TYPE . '&seminario_id=' . $parent_id);
                    echo '<strong><a href="' . esc_url($edit_url) . '" title="Editar Seminario">💾 ' . esc_html($parent_title) . '</a></strong><br>';
                    echo '<small><a href="' . esc_url($filter_url) . '" style="color:#0284c7;">🔍 Filtrar sólo este seminario</a></small>';
                } else {
                    echo '<span style="color:#ef4444;font-weight:600;">⚠️ Sin Seminario asignado</span>';
                }
                break;
            case 'estado':
                $estado = self::sanitize_state(get_post_meta($post_id, 'estado', true));
                $colors = [
                    'planificada' => ['bg' => '#e0f2fe', 'color' => '#0369a1', 'label' => 'Planificada'],
                    'en_curso'    => ['bg' => '#dcfce7', 'color' => '#15803d', 'label' => 'En curso'],
                    'finalizada'  => ['bg' => '#f1f5f9', 'color' => '#475569', 'label' => 'Finalizada'],
                    'cancelada'   => ['bg' => '#fee2e2', 'color' => '#b91c1c', 'label' => 'Cancelada'],
                ];
                $conf = $colors[$estado] ?? $colors['planificada'];
                echo '<span style="background:' . esc_attr($conf['bg']) . ';color:' . esc_attr($conf['color']) . ';padding:3px 8px;border-radius:4px;font-size:11px;font-weight:700;">' . esc_html($conf['label']) . '</span>';
                break;
            case 'modalidad':
                $mod = FLACSO_Cohorte::modality_label(get_post_meta($post_id, 'modalidad', true));
                echo $mod !== '' ? esc_html($mod) : '<span style="color:#94a3b8;">—</span>';
                break;
            case 'fechas':
                $inicio = (string) get_post_meta($post_id, 'fecha_inicio', true);
                $fin = (string) get_post_meta($post_id, 'fecha_fin', true);
                echo $inicio !== '' ? esc_html($inicio) : '—';
                if ($fin !== '') {
                    echo ' al ' . esc_html($fin);
                }
                break;
            case 'preinscripcion':
                $url = (string) get_post_meta($post_id, 'link_preinscripcion', true);
                $abierta = self::accepts_registration($post_id);
                if ($url) {
                    if ($abierta) {
                        echo '<span style="color:#16a34a;font-weight:700;">🟢 Abierta</span><br>';
                    } else {
                        echo '<span style="color:#94a3b8;">⚪ Cerrada</span><br>';
                    }
                    echo '<small><a href="' . esc_url($url) . '" target="_blank">Portal externo ↗</a></small>';
                } else {
                    echo '<span style="color:#94a3b8;">Sin enlace</span>';
                }
                break;
        }
    }

    public static function render_admin_filters(): void {
        global $typenow;
        if ($typenow !== self::POST_TYPE) {
            return;
        }

        $current_parent = isset($_GET['seminario_id']) ? absint($_GET['seminario_id']) : 0;
        $seminarios = get_posts(['post_type' => 'seminario', 'posts_per_page' => -1, 'orderby' => 'title', 'order' => 'ASC']);
        ?>
        <select name="seminario_id">
            <option value=""><?php esc_html_e('Todos los Seminarios', 'flacso-uruguay'); ?></option>
            <?php foreach ($seminarios as $sem) : ?>
                <option value="<?php echo esc_attr((string) $sem->ID); ?>" <?php selected($current_parent, $sem->ID); ?>>
                    <?php echo esc_html($sem->post_title); ?>
                </option>
            <?php endforeach; ?>
        </select>
        <?php
    }

    public static function filter_query_by_parent($query): void {
        global $pagenow, $typenow;
        if (!is_admin() || $pagenow !== 'edit.php' || $typenow !== self::POST_TYPE) {
            return;
        }
        if (!empty($_GET['seminario_id'])) {
            $parent_id = absint($_GET['seminario_id']);
            if ($parent_id > 0) {
                $meta_query = $query->get('meta_query') ?: [];
                $meta_query[] = [
                    'key'   => self::META_PARENT_ID,
                    'value' => $parent_id,
                ];
                $query->set('meta_query', $meta_query);
            }
        }
    }
}

class_alias('FLACSO_Edicion', 'FLACSO_Edicion_Seminario');
