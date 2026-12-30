<?php
/**
 * Carga de publicaciones en el administrador: secciones, guardado, requisitos y listado.
 *
 * @package FLACSO_Uruguay
 */

if (!defined('ABSPATH')) {
    exit;
}

final class FLACSO_Publicaciones_Admin {
    private const SECCIONES = [
        'general' => 'Información general',
        'bibliografia' => 'Información bibliográfica',
        'participantes' => 'Personas participantes',
        'instituciones' => 'Instituciones participantes',
        'vinculacion' => 'Vinculación académica',
        'recursos' => 'Recursos digitales',
        'contenidos' => 'Índice de contenidos',
    ];

    public static function init(): void {
        $tipo = FLACSO_Publicaciones::POST_TYPE;
        add_action('add_meta_boxes_' . $tipo, [self::class, 'add_meta_boxes']);
        add_action('admin_enqueue_scripts', [self::class, 'enqueue']);
        add_action('save_post_' . $tipo, [self::class, 'save'], 20);
        add_action('save_post_' . $tipo, [self::class, 'enforce_required'], 100, 2);
        add_action('admin_notices', [self::class, 'notice']);
        add_action('wp_ajax_flacso_publicacion_avisos', [self::class, 'ajax_avisos']);
        add_filter('manage_' . $tipo . '_posts_columns', [self::class, 'columns']);
        add_action('manage_' . $tipo . '_posts_custom_column', [self::class, 'column'], 10, 2);
    }

    public static function add_meta_boxes(): void {
        foreach (self::SECCIONES as $seccion => $titulo) {
            add_meta_box('flacso-publicacion-' . $seccion, $titulo, [self::class, 'render'], FLACSO_Publicaciones::POST_TYPE, 'normal', 'high', $seccion);
        }
    }

    public static function enqueue(): void {
        $pantalla = get_current_screen();
        if (!$pantalla || $pantalla->base !== 'post' || $pantalla->post_type !== FLACSO_Publicaciones::POST_TYPE) {
            return;
        }
        wp_enqueue_media();
        foreach (['css', 'js'] as $extension) {
            $archivo = 'modules/publicaciones/assets/admin.' . $extension;
            $argumentos = ['flacso-publicaciones-admin', FLACSO_URUGUAY_URL . $archivo, [], (string) filemtime(FLACSO_URUGUAY_PATH . $archivo)];
            $extension === 'css' ? wp_enqueue_style(...$argumentos) : wp_enqueue_script(...array_merge($argumentos, [true]));
        }
        wp_localize_script('flacso-publicaciones-admin', 'flacsoPublicaciones', [
            'ajax' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('flacso_publicacion_avisos'),
            'elegir' => __('Elegir archivo', 'flacso-uruguay'),
            'vacio' => __('Sin archivo', 'flacso-uruguay'),
            'recargar' => __('Recargar la página', 'flacso-uruguay'),
        ]);
    }

    /** Título de un contenido o nombre de archivo, para mostrar lo ya elegido. */
    private static function nombre_archivo(int $id): string {
        return $id ? wp_basename((string) wp_get_attachment_url($id)) : __('Sin archivo', 'flacso-uruguay');
    }

    /** @return array<int,string> Contenidos publicados del tipo pedido. */
    private static function contenidos(string $tipo): array {
        static $listas = [];
        return $listas[$tipo] ??= array_column(get_posts(['post_type' => $tipo, 'post_status' => 'publish', 'posts_per_page' => -1, 'orderby' => 'title', 'order' => 'ASC']), 'post_title', 'ID');
    }

    /** @param mixed $valor */
    private static function campo(string $nombre, string $etiqueta, string $tipo, $valor): void {
        $opciones = FLACSO_Publicaciones_Campos::OPCIONES[$tipo] ?? null;
        if ($tipo === 'docente' || $tipo === 'convenio') {
            $opciones = ['' => __('Ninguno', 'flacso-uruguay')] + self::contenidos($tipo);
            if ($valor && !isset($opciones[$valor])) {
                /* translators: %s: nombre del contenido */
                $opciones[$valor] = sprintf(__('%s (sin publicar)', 'flacso-uruguay'), get_post_field('post_title', (int) $valor));
            }
            $valor = $valor ?: '';
        }
        if ($tipo === 'si_no') {
            printf('<label class="flacso-pub-check"><input type="checkbox" name="%s" value="1"%s> %s</label>', esc_attr($nombre), $valor ? ' checked' : '', esc_html($etiqueta));
        } elseif ($tipo === 'idiomas') {
            echo '<fieldset class="flacso-pub-ancho"><legend>' . esc_html($etiqueta) . '</legend>';
            foreach (array_filter(FLACSO_Publicaciones_Campos::OPCIONES['idioma'], 'strlen', ARRAY_FILTER_USE_KEY) as $clave => $texto) {
                self::campo($nombre . '[' . $clave . ']', $texto, 'si_no', in_array($clave, (array) $valor, true));
            }
            echo '</fieldset>';
        } elseif ($tipo === 'archivo' || $tipo === 'imagen') {
            printf(
                '<div class="flacso-pub-archivo" role="group" aria-label="%1$s"><span class="flacso-pub-etiqueta">%1$s</span><input type="hidden" name="%2$s" value="%3$s"><span data-pub-archivo>%4$s</span> <button type="button" class="button" data-pub-elegir="%5$s">%6$s</button> <button type="button" class="button-link button-link-delete" data-pub-vaciar>%7$s</button></div>',
                esc_attr($etiqueta),
                esc_attr($nombre),
                $valor ? (int) $valor : '',
                esc_html(self::nombre_archivo((int) $valor)),
                $tipo === 'imagen' ? 'image' : '',
                esc_html__('Elegir', 'flacso-uruguay'),
                esc_html__('Quitar archivo', 'flacso-uruguay')
            );
        } elseif ($opciones !== null) {
            echo '<label>' . esc_html($etiqueta) . '<select name="' . esc_attr($nombre) . '">';
            foreach ($opciones as $clave => $texto) {
                echo '<option value="' . esc_attr((string) $clave) . '"' . ((string) $clave === (string) $valor ? ' selected' : '') . '>' . esc_html($texto) . '</option>';
            }
            echo '</select></label>';
        } elseif ($tipo === 'html') {
            $id = trim((string) preg_replace('/\W+/', '_', $nombre), '_');
            echo '<div class="flacso-pub-ancho"><label for="' . esc_attr($id) . '">' . esc_html($etiqueta) . '</label>';
            wp_editor((string) $valor, $id, ['textarea_name' => $nombre, 'textarea_rows' => 4, 'media_buttons' => false, 'teeny' => true]);
            echo '</div>';
        } else {
            $atributos = ['anio' => 'type="number" min="1900" max="' . FLACSO_Publicaciones_Campos::anio_maximo() . '"', 'entero' => 'type="number" min="0"', 'url' => 'type="url" placeholder="https://"'][$tipo] ?? 'type="text"';
            echo '<label>' . esc_html($etiqueta) . '<input ' . $atributos . ' name="' . esc_attr($nombre) . '" value="' . esc_attr((string) ($valor ?: '')) . '"></label>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- atributos fijos.
        }
    }

    /** @param array<string,mixed> $fila */
    private static function fila(string $campo, string $indice, array $fila): void {
        [, $singular, , $columnas] = FLACSO_Publicaciones_Campos::LISTAS[$campo];
        echo '<div class="flacso-pub-fila" role="group" aria-label="' . esc_attr(ucfirst($singular)) . '" data-pub-fila><div class="flacso-pub-grilla">';
        foreach ($columnas as $columna => [$etiqueta, $tipo]) {
            self::campo("publicacion[{$campo}][{$indice}][{$columna}]", $etiqueta, $tipo, $fila[$columna] ?? '');
        }
        echo '</div><p><button type="button" class="button" data-pub-mover="-1">' . esc_html__('Subir', 'flacso-uruguay') . '</button> <button type="button" class="button" data-pub-mover="1">' . esc_html__('Bajar', 'flacso-uruguay') . '</button> <button type="button" class="button-link button-link-delete" data-pub-quitar>' . esc_html(sprintf(/* translators: %s: persona, institución, recurso o contenido */ __('Quitar %s', 'flacso-uruguay'), $singular)) . '</button></p></div>';
    }

    public static function render($post, array $caja): void {
        $seccion = $caja['args'];
        wp_nonce_field('flacso_publicacion_save', 'flacso_publicacion_nonce', false);
        echo '<input type="hidden" name="publicacion_inicio[]" value="' . esc_attr($seccion) . '"><div class="flacso-pub" data-pub-seccion>';
        $ayudas = [
            'general' => __('El título, la reseña, el extracto y la portada se cargan en el editor. Para publicar hacen falta el título y al menos una persona o institución.', 'flacso-uruguay'),
            'participantes' => __('Una fila por persona y rol. No hace falta que tenga perfil en Equipo. Quien se marca como responsable principal aparece junto al título; el resto, en los créditos.', 'flacso-uruguay'),
            'recursos' => __('El recurso principal es el botón de la ficha. Si no se elige una portada, se usa la primera página del PDF principal.', 'flacso-uruguay'),
            'contenidos' => __('Opcional. Para agrupar capítulos, agregá una fila de tipo Parte antes de ellos.', 'flacso-uruguay'),
        ];
        if (isset($ayudas[$seccion])) {
            echo '<p class="description">' . esc_html($ayudas[$seccion]) . '</p>';
        }
        if (isset(FLACSO_Publicaciones_Campos::LISTAS[$seccion])) {
            echo '<div data-pub-filas>';
            foreach (FLACSO_Publicaciones::lista($post->ID, $seccion) as $i => $fila) {
                self::fila($seccion, (string) $i, $fila);
            }
            echo '</div><template>';
            self::fila($seccion, '__i__', []);
            /* translators: %s: persona, institución, recurso o contenido */
            echo '</template><p><button type="button" class="button" data-pub-agregar>' . esc_html(sprintf(__('Agregar %s', 'flacso-uruguay'), FLACSO_Publicaciones_Campos::LISTAS[$seccion][1])) . '</button></p>';
        } else {
            echo '<div class="flacso-pub-grilla">';
            foreach (FLACSO_Publicaciones_Campos::SIMPLES as $campo => [$etiqueta, $tipo, $lugar]) {
                if ($lugar === $seccion) {
                    self::campo("publicacion[{$campo}]", $etiqueta, $tipo, FLACSO_Publicaciones::meta($post->ID, $campo));
                }
            }
            echo '</div>';
            if ($seccion === 'vinculacion') {
                self::relaciones($post->ID);
            }
        }
        // Si PHP recorta un formulario muy largo, esta marca no llega y la sección no se guarda a medias.
        echo '</div><input type="hidden" name="publicacion_fin[]" value="' . esc_attr($seccion) . '">';
    }

    private static function relaciones(int $post_id): void {
        foreach (FLACSO_Publicaciones_Campos::RELACIONES as $campo => [$etiqueta, $tipos]) {
            $elegidos = array_map('intval', get_post_meta($post_id, FLACSO_Publicaciones_Campos::PREFIJO . $campo));
            $lista = [];
            foreach ($tipos as $tipo) {
                $lista += self::contenidos($tipo);
            }
            // Las relaciones con contenido despublicado se conservan a la vista para no perderlas al guardar.
            foreach (array_diff($elegidos, array_keys($lista)) as $id) {
                /* translators: %s: nombre del contenido */
                $lista[$id] = sprintf(__('%s (sin publicar)', 'flacso-uruguay'), get_post_field('post_title', $id));
            }
            uksort($lista, static fn(int $a, int $b): int => in_array($b, $elegidos, true) <=> in_array($a, $elegidos, true));
            echo '<fieldset class="flacso-pub-relacion"><legend>' . esc_html($etiqueta) . '</legend>';
            foreach ($lista as $id => $titulo) {
                self::campo("publicacion[{$campo}][{$id}]", $titulo, 'si_no', in_array($id, $elegidos, true));
            }
            echo '</fieldset>';
        }
    }

    public static function save(int $post_id): void {
        if (
            !isset($_POST['flacso_publicacion_nonce'])
            || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['flacso_publicacion_nonce'])), 'flacso_publicacion_save')
            || (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE)
            || !current_user_can('edit_post', $post_id)
        ) {
            return;
        }
        // phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- FLACSO_Publicaciones_Campos sanea cada valor.
        $enviado = (array) wp_unslash($_POST['publicacion'] ?? []);
        $inicio = (array) wp_unslash($_POST['publicacion_inicio'] ?? []);
        $completas = array_intersect($inicio, (array) wp_unslash($_POST['publicacion_fin'] ?? []));
        // phpcs:enable
        if (count($completas) < count($inicio)) {
            self::avisar(__('Una sección tiene demasiados datos para enviarla de una vez y no se guardó. Avisale al equipo técnico.', 'flacso-uruguay'));
        }
        $prefijo = FLACSO_Publicaciones_Campos::PREFIJO;
        $valores = [];
        foreach (FLACSO_Publicaciones_Campos::SIMPLES as $campo => [, $tipo, $seccion]) {
            if (in_array($seccion, $completas, true)) {
                $valor = $enviado[$campo] ?? '';
                $valores[$campo] = FLACSO_Publicaciones_Campos::valor($tipo, $tipo === 'idiomas' ? array_keys((array) $valor) : $valor);
            }
        }
        foreach (array_keys(FLACSO_Publicaciones_Campos::LISTAS) as $campo) {
            if (in_array($campo, $completas, true)) {
                $valores[$campo] = FLACSO_Publicaciones_Campos::lista($campo, $enviado[$campo] ?? []);
            }
        }
        foreach ($valores as $campo => $valor) {
            if ($valor) {
                update_post_meta($post_id, $prefijo . $campo, wp_slash($valor));
            } else {
                delete_post_meta($post_id, $prefijo . $campo);
            }
        }
        if (in_array('vinculacion', $completas, true)) {
            foreach (FLACSO_Publicaciones_Campos::RELACIONES as $campo => [, $tipos]) {
                delete_post_meta($post_id, $prefijo . $campo);
                foreach (array_map('absint', array_keys((array) ($enviado[$campo] ?? []))) as $id) {
                    if (in_array(get_post_type($id), $tipos, true)) {
                        add_post_meta($post_id, $prefijo . $campo, $id);
                    }
                }
            }
        }
        $malos = FLACSO_Publicaciones_Campos::invalidos($enviado);
        if ($malos) {
            /* translators: %s: datos que no son válidos */
            self::avisar(sprintf(__('No son válidos y no se guardaron: %s.', 'flacso-uruguay'), implode(', ', $malos)));
        }
    }

    public static function enforce_required(int $post_id, $post): void {
        // El editor de bloques publica por la API y recién después envía estos campos: se controla en ese segundo guardado.
        if (
            (defined('REST_REQUEST') && REST_REQUEST)
            || wp_is_post_revision($post_id)
            || wp_is_post_autosave($post_id)
            || !in_array($post->post_status, ['publish', 'future', 'private'], true)
        ) {
            return;
        }
        $faltan = array_keys(array_filter([
            __('el título', 'flacso-uruguay') => trim(wp_strip_all_tags($post->post_title)) === '',
            __('una persona o institución', 'flacso-uruguay') => !FLACSO_Publicaciones::lista($post_id, 'participantes') && !FLACSO_Publicaciones::lista($post_id, 'instituciones'),
        ]));
        if ($faltan) {
            // Vuelve a disparar save_post, pero ya en borrador: no entra de nuevo.
            wp_update_post(['ID' => $post_id, 'post_status' => 'draft']);
            /* translators: %s: lista de datos que faltan */
            self::avisar(sprintf(__('La publicación quedó en borrador. Falta: %s.', 'flacso-uruguay'), implode(', ', $faltan)));
        } elseif (!FLACSO_Publicaciones::lista($post_id, 'recursos')) {
            self::avisar(__('La publicación está visible, pero no tiene un archivo ni un enlace para leerla.', 'flacso-uruguay'));
        }
    }

    private static function clave(): string {
        return 'flacso_publicacion_aviso_' . get_current_user_id();
    }

    private static function avisar(string $mensaje): void {
        $previo = (string) get_transient(self::clave());
        if (!str_contains($previo, $mensaje)) {
            set_transient(self::clave(), trim($previo . ' ' . $mensaje), 5 * MINUTE_IN_SECONDS);
        }
    }

    private static function tomar_aviso(): string {
        $mensaje = (string) get_transient(self::clave());
        if ($mensaje !== '') {
            delete_transient(self::clave());
        }
        return $mensaje;
    }

    public static function notice(): void {
        $pantalla = get_current_screen();
        // El editor de bloques oculta estos avisos: ahí los muestra admin.js.
        if (!$pantalla || $pantalla->post_type !== FLACSO_Publicaciones::POST_TYPE || $pantalla->is_block_editor()) {
            return;
        }
        $mensaje = self::tomar_aviso();
        if ($mensaje !== '') {
            printf('<div class="notice notice-warning is-dismissible"><p>%s</p></div>', esc_html($mensaje));
        }
    }

    public static function ajax_avisos(): void {
        check_ajax_referer('flacso_publicacion_avisos');
        $id = absint($_POST['id'] ?? 0);
        if (!$id || !current_user_can('edit_post', $id)) {
            wp_send_json_error(null, 403);
        }
        wp_send_json_success(['mensaje' => self::tomar_aviso(), 'estado' => get_post_status($id)]);
    }

    public static function columns(array $columnas): array {
        $orden = [];
        foreach ($columnas as $clave => $etiqueta) {
            if ($clave === 'title') {
                $orden['pub_tapa'] = __('Portada', 'flacso-uruguay');
            }
            $orden[$clave] = $etiqueta;
            if ($clave === 'title') {
                $orden += ['pub_firma' => __('Responsables', 'flacso-uruguay'), 'pub_tipo' => __('Tipo', 'flacso-uruguay'), 'pub_anio' => __('Año', 'flacso-uruguay'), 'pub_isbn' => __('ISBN', 'flacso-uruguay')];
            }
        }
        return $orden;
    }

    public static function column(string $columna, int $post_id): void {
        if ($columna === 'pub_tapa') {
            $tapa = FLACSO_Publicaciones_Catalogo::tapa($post_id);
            echo $tapa ? wp_get_attachment_image($tapa, 'thumbnail', false, ['alt' => '', 'style' => 'width:48px;height:auto']) : '';
        } elseif ($columna === 'pub_firma') {
            echo FLACSO_Publicaciones_Catalogo::firma($post_id, false); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- firma() escapa.
        } elseif ($columna === 'pub_tipo') {
            $terminos = get_the_terms($post_id, FLACSO_Publicaciones::TIPO);
            echo esc_html(is_array($terminos) ? implode(', ', wp_list_pluck($terminos, 'name')) : '');
        } elseif ($columna === 'pub_anio' || $columna === 'pub_isbn') {
            echo esc_html((string) (FLACSO_Publicaciones::meta($post_id, $columna === 'pub_anio' ? 'anio_publicacion' : 'isbn') ?: ''));
        }
    }
}
