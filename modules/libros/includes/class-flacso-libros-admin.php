<?php
/**
 * Carga de libros en el administrador: campos, guardado y requisitos para publicar.
 *
 * @package FLACSO_Uruguay
 */

if (!defined('ABSPATH')) {
    exit;
}

final class FLACSO_Libros_Admin {
    public static function init(): void {
        $tipo = FLACSO_Libros::POST_TYPE;
        add_action('add_meta_boxes_' . $tipo, [self::class, 'add_meta_box']);
        add_action('admin_enqueue_scripts', [self::class, 'enqueue']);
        add_action('save_post_' . $tipo, [self::class, 'save'], 20, 2);
        add_action('save_post_' . $tipo, [self::class, 'enforce_required'], 100, 2);
        add_action('admin_notices', [self::class, 'notice']);
        add_filter('manage_' . $tipo . '_posts_columns', [self::class, 'columns']);
        add_action('manage_' . $tipo . '_posts_custom_column', [self::class, 'column'], 10, 2);
    }

    public static function add_meta_box(): void {
        add_meta_box('flacso-libro', __('Datos del libro', 'flacso-uruguay'), [self::class, 'render_meta_box'], FLACSO_Libros::POST_TYPE, 'normal', 'high');
    }

    public static function enqueue(): void {
        $pantalla = get_current_screen();
        if ($pantalla && $pantalla->base === 'post' && $pantalla->post_type === FLACSO_Libros::POST_TYPE) {
            wp_enqueue_media();
        }
    }

    public static function render_meta_box($post): void {
        $personas = array_column(get_posts(['post_type' => 'docente', 'post_status' => 'publish', 'posts_per_page' => -1, 'orderby' => 'title', 'order' => 'ASC']), 'post_title', 'ID');
        $autores = (array) (FLACSO_Libros::meta($post->ID, 'autores') ?: [['docente_id' => 0, 'nombre' => '', 'rol' => 'autor']]);
        $pdf = FLACSO_Libros::pdf_id($post->ID);
        $fila = static function (array $autor) use ($personas): void {
            $id = (int) $autor['docente_id'];
            if ($id && !isset($personas[$id])) {
                /* translators: %s: nombre de la persona */
                $personas[$id] = sprintf(__('%s (perfil sin publicar)', 'flacso-uruguay'), $autor['nombre']);
            }
            ?>
            <div class="flacso-libro-autor">
                <label><?php esc_html_e('Persona de Equipo', 'flacso-uruguay'); ?>
                    <select name="libro_autor_docente[]">
                        <option value=""><?php esc_html_e('No está en Equipo', 'flacso-uruguay'); ?></option>
                        <?php foreach ($personas as $persona => $nombre) : ?>
                            <option value="<?php echo (int) $persona; ?>"<?php selected($id, (int) $persona); ?>><?php echo esc_html($nombre); ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label><?php esc_html_e('O nombre libre', 'flacso-uruguay'); ?>
                    <input type="text" name="libro_autor_nombre[]" value="<?php echo esc_attr($id ? '' : $autor['nombre']); ?>">
                </label>
                <label><?php esc_html_e('Rol', 'flacso-uruguay'); ?>
                    <select name="libro_autor_rol[]">
                        <?php foreach (FLACSO_Libros::ROLES as $rol => $textos) : ?>
                            <option value="<?php echo esc_attr($rol); ?>"<?php selected($autor['rol'], $rol); ?>><?php echo esc_html($textos[0]); ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <button type="button" class="button-link button-link-delete" data-libro-quitar><?php esc_html_e('Quitar', 'flacso-uruguay'); ?></button>
            </div>
            <?php
        };
        wp_nonce_field('flacso_libro_save', 'flacso_libro_nonce');
        ?>
        <style>
            .flacso-libro-autor, .flacso-libro-datos { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 10px; align-items: end; margin: 0 0 12px; }
            .flacso-libro label { display: block; font-weight: 600; }
            .flacso-libro :is(input:not([type=hidden]), select, textarea) { display: block; width: 100%; max-width: none; margin-top: 4px; font-weight: 400; }
            .flacso-libro [data-libro-quitar] { justify-self: start; min-height: 30px; }
        </style>
        <div class="flacso-libro">
            <p><?php esc_html_e('Para publicar hacen falta el título, al menos una persona y un PDF o un enlace externo. El resumen se escribe en el editor de arriba. Lo demás es opcional.', 'flacso-uruguay'); ?></p>
            <h3><?php esc_html_e('Autores', 'flacso-uruguay'); ?></h3>
            <p class="description"><?php esc_html_e('Cada nombre va en su fila. Si está en Equipo, enlaza a su perfil; si no, se escribe el nombre. En el listado aparece quien coordina o compila y, si no hay, los autores.', 'flacso-uruguay'); ?></p>
            <div data-libro-autores><?php array_map($fila, $autores); ?></div>
            <template data-libro-fila><?php $fila(['docente_id' => 0, 'nombre' => '', 'rol' => 'autor']); ?></template>
            <p><button type="button" class="button" data-libro-agregar><?php esc_html_e('Agregar persona', 'flacso-uruguay'); ?></button></p>

            <h3><?php esc_html_e('PDF del libro', 'flacso-uruguay'); ?></h3>
            <p>
                <input type="hidden" name="libro_pdf_id" value="<?php echo $pdf ? (int) $pdf : ''; ?>">
                <span data-libro-pdf-nombre data-vacio="<?php esc_attr_e('Sin PDF', 'flacso-uruguay'); ?>"><?php echo esc_html($pdf ? wp_basename((string) wp_get_attachment_url($pdf)) : __('Sin PDF', 'flacso-uruguay')); ?></span>
                <button type="button" class="button" data-libro-pdf data-titulo="<?php esc_attr_e('Elegir el PDF del libro', 'flacso-uruguay'); ?>"><?php esc_html_e('Elegir PDF', 'flacso-uruguay'); ?></button>
                <button type="button" class="button-link button-link-delete" data-libro-pdf-quitar><?php esc_html_e('Quitar PDF', 'flacso-uruguay'); ?></button>
            </p>
            <p class="description"><?php esc_html_e('Si no se elige una tapa, se usa la primera página del PDF.', 'flacso-uruguay'); ?></p>
            <p><label><?php esc_html_e('Enlace externo, si el libro se lee en otro sitio', 'flacso-uruguay'); ?>
                <input type="url" name="libro_enlace" value="<?php echo esc_attr(FLACSO_Libros::meta($post->ID, 'enlace')); ?>" placeholder="https://"></label></p>

            <h3><?php esc_html_e('Datos bibliográficos', 'flacso-uruguay'); ?></h3>
            <div class="flacso-libro-datos">
                <?php foreach (array_diff_key(FLACSO_Libros::TEXTOS, ['creditos' => 1, 'palabras' => 1]) as $campo => $etiqueta) : ?>
                    <label><?php echo esc_html($etiqueta); ?>
                        <input <?php echo $campo === 'anio' ? 'type="number" min="1900" max="' . (int) self::anio_maximo() . '"' : 'type="text"'; ?> name="libro_<?php echo esc_attr($campo); ?>" value="<?php echo esc_attr(FLACSO_Libros::meta($post->ID, $campo)); ?>">
                    </label>
                <?php endforeach; ?>
            </div>
            <p><label><?php esc_html_e('Créditos, uno por línea. Por ejemplo, «Corrección: Nombre y apellido»', 'flacso-uruguay'); ?>
                <textarea name="libro_creditos" rows="3"><?php echo esc_textarea(FLACSO_Libros::meta($post->ID, 'creditos')); ?></textarea></label></p>
            <p><label><?php esc_html_e('Palabras clave, separadas por comas', 'flacso-uruguay'); ?>
                <input type="text" name="libro_palabras" value="<?php echo esc_attr(FLACSO_Libros::meta($post->ID, 'palabras')); ?>"></label></p>
        </div>
        <script>
        (function () {
            var caja = document.querySelector('.flacso-libro');
            var lista = caja.querySelector('[data-libro-autores]');
            var pdf = caja.querySelector('[name="libro_pdf_id"]');
            var nombre = caja.querySelector('[data-libro-pdf-nombre]');
            var marco;
            caja.addEventListener('click', function (e) {
                var boton = e.target.closest('button');
                if (!boton) return;
                if (boton.hasAttribute('data-libro-agregar')) {
                    lista.appendChild(caja.querySelector('[data-libro-fila]').content.cloneNode(true));
                    lista.lastElementChild.querySelector('select').focus();
                } else if (boton.hasAttribute('data-libro-quitar')) {
                    boton.closest('.flacso-libro-autor').remove();
                    caja.querySelector('[data-libro-agregar]').focus();
                } else if (boton.hasAttribute('data-libro-pdf-quitar')) {
                    pdf.value = '';
                    nombre.textContent = nombre.dataset.vacio;
                } else if (boton.hasAttribute('data-libro-pdf')) {
                    if (!marco) {
                        marco = wp.media({ title: boton.dataset.titulo, library: { type: 'application/pdf' }, multiple: false });
                        marco.on('select', function () {
                            var archivo = marco.state().get('selection').first().toJSON();
                            pdf.value = archivo.id;
                            nombre.textContent = archivo.filename;
                        });
                    }
                    marco.open();
                }
            });
        })();
        </script>
        <?php
    }

    private static function anio_maximo(): int {
        return (int) current_time('Y') + 1;
    }

    /** @return array<int,array{docente_id:int,nombre:string,rol:string}> */
    private static function autores_enviados(): array {
        // phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput -- save() verificó el nonce; cada valor se sanea abajo.
        $docentes = (array) wp_unslash($_POST['libro_autor_docente'] ?? []);
        $nombres = (array) wp_unslash($_POST['libro_autor_nombre'] ?? []);
        $roles = (array) wp_unslash($_POST['libro_autor_rol'] ?? []);
        // phpcs:enable
        $autores = [];
        foreach ($docentes as $i => $docente) {
            $docente = is_scalar($docente) ? absint($docente) : 0;
            $docente = $docente && get_post_type($docente) === 'docente' ? $docente : 0;
            // El nombre se guarda también para Equipo: sobrevive si el perfil se retira.
            $nombre = $docente ? (string) get_post_field('post_title', $docente) : sanitize_text_field($nombres[$i] ?? '');
            $rol = sanitize_key($roles[$i] ?? '');
            if ($nombre !== '') {
                $autores[] = ['docente_id' => $docente, 'nombre' => $nombre, 'rol' => isset(FLACSO_Libros::ROLES[$rol]) ? $rol : 'autor'];
            }
        }
        return $autores;
    }

    public static function save(int $post_id, $post): void {
        if (
            !isset($_POST['flacso_libro_nonce'])
            || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['flacso_libro_nonce'])), 'flacso_libro_save')
            || (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE)
            || !current_user_can('edit_post', $post_id)
        ) {
            return;
        }
        // phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- cada valor se sanea al asignarlo.
        $valores = [
            'autores' => self::autores_enviados(),
            'pdf_id' => absint($_POST['libro_pdf_id'] ?? 0),
            'enlace' => esc_url_raw((string) wp_unslash($_POST['libro_enlace'] ?? ''), ['http', 'https']),
        ];
        foreach (array_keys(FLACSO_Libros::TEXTOS) as $campo) {
            $valor = wp_unslash($_POST['libro_' . $campo] ?? '');
            $valores[$campo] = $campo === 'creditos' ? sanitize_textarea_field($valor) : sanitize_text_field($valor);
        }
        // phpcs:enable
        if ($valores['anio'] !== '') {
            $anio = absint($valores['anio']);
            if ($anio < 1900 || $anio > self::anio_maximo()) {
                self::avisar(__('El año no es válido y no se guardó.', 'flacso-uruguay'));
                $anio = '';
            }
            $valores['anio'] = $anio;
        }
        foreach ($valores as $campo => $valor) {
            if ($valor) {
                update_post_meta($post_id, FLACSO_Libros::META_PREFIX . $campo, wp_slash($valor));
            } else {
                delete_post_meta($post_id, FLACSO_Libros::META_PREFIX . $campo);
            }
        }
    }

    /** @return string[] Requisitos que faltan para publicar. */
    private static function faltantes(int $post_id, $post): array {
        return array_keys(array_filter([
            __('el título', 'flacso-uruguay') => trim(wp_strip_all_tags($post->post_title)) === '',
            __('una persona en Autores', 'flacso-uruguay') => !FLACSO_Libros::meta($post_id, 'autores'),
            __('un PDF o un enlace externo', 'flacso-uruguay') => !FLACSO_Libros::pdf_id($post_id) && !FLACSO_Libros::meta($post_id, 'enlace'),
        ]));
    }

    public static function enforce_required(int $post_id, $post): void {
        if (wp_is_post_revision($post_id) || wp_is_post_autosave($post_id) || !in_array($post->post_status, ['publish', 'future'], true)) {
            return;
        }
        $faltan = self::faltantes($post_id, $post);
        if (!$faltan) {
            return;
        }
        // Vuelve a disparar save_post, pero ya en borrador: no entra de nuevo.
        wp_update_post(['ID' => $post_id, 'post_status' => 'draft']);
        /* translators: %s: lista de datos que faltan */
        self::avisar(sprintf(__('El libro quedó en borrador. Falta: %s.', 'flacso-uruguay'), implode(', ', $faltan)));
    }

    private static function avisar(string $mensaje): void {
        $clave = 'flacso_libro_aviso_' . get_current_user_id();
        $previo = (string) get_transient($clave);
        if (!str_contains($previo, $mensaje)) {
            set_transient($clave, trim($previo . ' ' . $mensaje), MINUTE_IN_SECONDS);
        }
    }

    public static function notice(): void {
        $clave = 'flacso_libro_aviso_' . get_current_user_id();
        $mensaje = get_transient($clave);
        if ($mensaje) {
            delete_transient($clave);
            printf('<div class="notice notice-error is-dismissible"><p>%s</p></div>', esc_html($mensaje));
        }
    }

    public static function columns(array $columnas): array {
        $orden = [];
        foreach ($columnas as $clave => $etiqueta) {
            $orden[$clave] = $etiqueta;
            if ($clave === 'title') {
                $orden['libro_firma'] = __('Autores', 'flacso-uruguay');
                $orden['libro_anio'] = __('Año', 'flacso-uruguay');
            }
        }
        return $orden;
    }

    public static function column(string $columna, int $post_id): void {
        if ($columna === 'libro_firma') {
            echo FLACSO_Libros::firma($post_id, false); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- firma() escapa.
        } elseif ($columna === 'libro_anio') {
            echo esc_html(FLACSO_Libros::meta($post_id, 'anio'));
        }
    }
}
