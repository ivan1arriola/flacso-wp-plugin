<?php

if (!defined('ABSPATH')) {
    exit;
}

/** Campos y controles de los formularios de cohorte, edición y seminario. */
final class FLACSO_Panel_Forms {
    /** Campos de la API que el formulario no muestra: calculados, en desuso o con acción propia. */
    public const NOT_SHOWN = [
        'cohortes' => ['fecha_fin', 'anio_fin', 'preinscripcion_habilitada'],
        'ediciones' => ['anio', 'link_preinscripcion', 'preinscripcion_habilitada'],
        'seminarios' => [],
    ];

    /** @return array<string,array{ayuda:string,campos:array<string,array<string,mixed>>}> Secciones con sus campos. */
    public static function sections(string $entity, array $record = []): array {
        $states = ['' => __('Sin completar', 'flacso-uruguay'), 'planificada' => __('Planificada', 'flacso-uruguay'), 'en_curso' => __('En curso', 'flacso-uruguay'), 'finalizada' => __('Finalizada', 'flacso-uruguay'), 'cancelada' => __('Cancelada', 'flacso-uruguay')];
        $modality = ['label' => __('Modalidad', 'flacso-uruguay'), 'type' => 'select', 'options' => ['' => __('Sin completar', 'flacso-uruguay')] + FLACSO_Cohorte::modality_options()];
        $status = [
            'label' => __('Publicación', 'flacso-uruguay'), 'type' => 'select',
            'options' => ['draft' => __('Borrador', 'flacso-uruguay'), 'publish' => __('Publicada', 'flacso-uruguay')],
            'help' => __('En borrador no se muestra en el sitio.', 'flacso-uruguay'),
        ];
        if ($entity === 'seminarios') {
            $status['options']['publish'] = __('Publicado', 'flacso-uruguay');
            return [
                __('Datos generales', 'flacso-uruguay') => ['ayuda' => '', 'campos' => [
                    'nombre' => ['label' => __('Nombre', 'flacso-uruguay'), 'type' => 'text', 'full' => true, 'attrs' => ['required' => true]],
                    'oferta_academica_id' => ['label' => __('Pertenece a', 'flacso-uruguay'), 'type' => 'offer', 'full' => true],
                    'programa_academico_id' => ['label' => __('Programa académico', 'flacso-uruguay'), 'type' => 'program'],
                    'estado_publicacion' => $status,
                    'correo' => ['label' => __('Correo de contacto', 'flacso-uruguay'), 'type' => 'email', 'help' => __('Se publica. Si queda vacío, se usa el del posgrado.', 'flacso-uruguay')],
                    'correo_seminario' => ['label' => __('Correos que reciben las preinscripciones', 'flacso-uruguay'), 'type' => 'emails', 'help' => __('Uno por línea. No se publican.', 'flacso-uruguay')],
                    'creditos' => ['label' => __('Créditos', 'flacso-uruguay'), 'type' => 'number', 'attrs' => ['min' => 0, 'step' => '0.1']],
                    'carga_horaria' => ['label' => __('Carga horaria (horas)', 'flacso-uruguay'), 'type' => 'number', 'attrs' => ['min' => 0, 'step' => '0.1']],
                    'carga_horaria_descripcion' => ['label' => __('Descripción de la carga horaria', 'flacso-uruguay'), 'type' => 'text', 'full' => true],
                    'acredita_maestria' => ['label' => __('Acredita para Maestría', 'flacso-uruguay'), 'type' => 'checkbox'],
                    'acredita_doctorado' => ['label' => __('Acredita para Doctorado', 'flacso-uruguay'), 'type' => 'checkbox'],
                ]],
                __('Presentación y objetivos', 'flacso-uruguay') => ['ayuda' => '', 'campos' => [
                    'presentacion' => ['label' => __('Presentación del seminario', 'flacso-uruguay'), 'type' => 'editor', 'full' => true],
                    'objetivo_general' => ['label' => __('Objetivo general', 'flacso-uruguay'), 'type' => 'editor', 'full' => true],
                    'objetivos_especificos' => ['label' => __('Objetivos específicos', 'flacso-uruguay'), 'type' => 'texts', 'full' => true],
                ]],
                __('Composición académica y aprobación', 'flacso-uruguay') => ['ayuda' => '', 'campos' => [
                    'composicion_academica' => ['label' => __('Unidades o secciones académicas', 'flacso-uruguay'), 'type' => 'parts', 'full' => true],
                    'forma_aprobacion' => ['label' => __('Forma de aprobación', 'flacso-uruguay'), 'type' => 'editor', 'full' => true],
                ]],
                __('Encabezado de la página', 'flacso-uruguay') => ['ayuda' => __('Lo que acompaña al nombre arriba de la página del seminario.', 'flacso-uruguay'), 'campos' => [
                    'imagen_id' => ['label' => __('Imagen destacada', 'flacso-uruguay'), 'type' => 'image', 'full' => true],
                    'etiqueta_encabezado' => ['label' => __('Etiqueta sobre el nombre', 'flacso-uruguay'), 'type' => 'text', 'full' => true, 'help' => __('Opcional. Es el texto corto con fondo amarillo; si queda vacío, dice «Seminario». No cambia el nombre.', 'flacso-uruguay')],
                ]],
            ];
        }
        if ($entity === 'cohortes') {
            // La API compara esta fecha con la de inicio: si hay una vieja guardada, tiene que poder corregirse.
            $end = empty($record['fecha_fin']) ? [] : ['fecha_fin' => ['label' => __('Fecha de fin', 'flacso-uruguay'), 'type' => 'date', 'help' => __('No se muestra en el sitio. Podés vaciarla.', 'flacso-uruguay')]];
            return [
                __('Comienzo', 'flacso-uruguay') => ['ayuda' => '', 'campos' => [
                    'numero' => ['label' => __('Número de cohorte', 'flacso-uruguay'), 'type' => 'number', 'attrs' => ['min' => 1, 'max' => 999, 'required' => true], 'help' => __('Se muestra en números romanos.', 'flacso-uruguay')],
                    'fecha_inicio' => ['label' => __('Fecha de inicio', 'flacso-uruguay'), 'type' => 'date', 'help' => __('Puede quedar vacía si solo se conoce el año.', 'flacso-uruguay')],
                    'precision_fecha_inicio' => ['label' => __('Mostrar en el sitio', 'flacso-uruguay'), 'type' => 'select', 'options' => ['' => __('Sin completar', 'flacso-uruguay'), 'dia' => __('Día exacto', 'flacso-uruguay'), 'mes' => __('Mes y año', 'flacso-uruguay'), 'anio' => __('Solo año', 'flacso-uruguay')]],
                    'anio_inicio' => ['label' => __('Año de inicio', 'flacso-uruguay'), 'type' => 'number', 'attrs' => ['min' => 2000, 'max' => 2100], 'help' => __('Si queda vacío, sale de la fecha.', 'flacso-uruguay')],
                ] + $end],
                __('Estado y precios', 'flacso-uruguay') => ['ayuda' => '', 'campos' => [
                    'oferta_academica_id' => ['label' => __('Oferta a la que pertenece', 'flacso-uruguay'), 'type' => 'parent', 'full' => true],
                    'estado' => ['label' => __('Estado', 'flacso-uruguay'), 'type' => 'select', 'options' => $states],
                    'estado_publicacion' => $status,
                    'tabla_precio_id' => ['label' => __('Tabla de precios', 'flacso-uruguay'), 'type' => 'price', 'help' => __('Las tablas se editan en WordPress.', 'flacso-uruguay')],
                ]],
                __('Cursada', 'flacso-uruguay') => ['ayuda' => '', 'campos' => [
                    'modalidad' => $modality,
                    'calendario_academico' => ['label' => __('Calendario académico (enlace)', 'flacso-uruguay'), 'type' => 'pdf', 'help' => __('Elegí un PDF de la biblioteca de medios o pegá la dirección de una página pública.', 'flacso-uruguay')],
                    'modalidad_descripcion' => ['label' => __('Descripción de la cursada', 'flacso-uruguay'), 'type' => 'textarea', 'full' => true],
                    'instancias_presenciales' => ['label' => __('Incluye instancias solamente presenciales', 'flacso-uruguay'), 'type' => 'checkbox', 'full' => true, 'help' => __('Marcá solo si hay actividades sin opción virtual. No equivale a modalidad híbrida.', 'flacso-uruguay')],
                ]],
                __('Información extra para la carta', 'flacso-uruguay') => ['ayuda' => __('Promociones, becas u otras novedades de esta cohorte.', 'flacso-uruguay'), 'campos' => [
                    'carta_info_extra_html' => ['label' => __('Texto', 'flacso-uruguay'), 'type' => 'editor', 'full' => true],
                    'carta_info_extra_hasta' => ['label' => __('Mostrar hasta', 'flacso-uruguay'), 'type' => 'date', 'help' => __('Incluye ese día. Si queda vacía, no vence.', 'flacso-uruguay')],
                ]],
                __('Equipos', 'flacso-uruguay') => ['ayuda' => __('Pertenecen solo a esta cohorte.', 'flacso-uruguay'), 'campos' => [
                    'equipos' => ['label' => __('Grupos', 'flacso-uruguay'), 'type' => 'teams', 'full' => true],
                ]],
            ];
        }
        return [
            __('Fechas', 'flacso-uruguay') => ['ayuda' => __('El año de la edición sale de la fecha de inicio.', 'flacso-uruguay'), 'campos' => [
                'fecha_inicio' => ['label' => __('Fecha de inicio', 'flacso-uruguay'), 'type' => 'date', 'attrs' => ['min' => '2000-01-01', 'max' => '2200-12-31', 'required' => true]],
                'fecha_fin' => ['label' => __('Fecha de fin', 'flacso-uruguay'), 'type' => 'date'],
            ]],
            __('Estado y precios', 'flacso-uruguay') => ['ayuda' => '', 'campos' => [
                'seminario_id' => ['label' => __('Seminario al que pertenece', 'flacso-uruguay'), 'type' => 'parent', 'full' => true],
                'estado' => ['label' => __('Estado', 'flacso-uruguay'), 'type' => 'select', 'options' => $states],
                'estado_publicacion' => $status,
                'tabla_precio_id' => ['label' => __('Tabla de precios', 'flacso-uruguay'), 'type' => 'price', 'help' => __('Sin tabla, el sitio dice «Precio a confirmar» mientras la inscripción esté abierta.', 'flacso-uruguay')],
                'es_gratuito' => ['label' => __('Seminario gratuito', 'flacso-uruguay'), 'type' => 'checkbox', 'help' => __('Muestra «Gratuito» en lugar de los montos.', 'flacso-uruguay')],
            ]],
            __('Docentes', 'flacso-uruguay') => ['ayuda' => __('Se muestran en este orden. Quien coordina aparece aparte.', 'flacso-uruguay'), 'campos' => [
                'docentes' => ['label' => __('Docentes', 'flacso-uruguay'), 'type' => 'teachers', 'full' => true],
            ]],
            __('Cursada', 'flacso-uruguay') => ['ayuda' => '', 'campos' => [
                'modalidad' => $modality,
                'encuentros_sincronicos' => ['label' => __('Encuentros sincrónicos', 'flacso-uruguay'), 'type' => 'meetings', 'full' => true],
            ]],
            __('Inscripción', 'flacso-uruguay') => ['ayuda' => '', 'campos' => [
                'fecha_cierre_inscripcion' => ['label' => __('Inscripciones hasta', 'flacso-uruguay'), 'type' => 'date', 'help' => sprintf(
                    /* translators: %d: días después del inicio. */
                    __('Se cierra sola al terminar ese día. Si queda vacía, cierra %d días después del inicio.', 'flacso-uruguay'),
                    FLACSO_Edicion::get_days_after_start_limit((int) ($record['id'] ?? 0))
                )],
                'fecha_descuento_anticipado' => ['label' => __('Descuento por inscripción anticipada hasta', 'flacso-uruguay'), 'type' => 'date', 'help' => __('Solo informa la fecha; no cambia los precios.', 'flacso-uruguay')],
                'requisitos_ingreso' => ['label' => __('Cupos y requisitos de ingreso', 'flacso-uruguay'), 'type' => 'textarea', 'full' => true],
                'mostrar_en_formulario' => ['label' => __('Mostrar en formularios y selectores del sitio', 'flacso-uruguay'), 'type' => 'checkbox', 'full' => true],
            ]],
        ];
    }

    /** Valores iniciales de un alta. */
    public static function blank(string $entity, int $parent_id): array {
        return [
            FLACSO_Academic_Repository::parent_key($entity) => $parent_id,
            'estado' => 'planificada',
            'estado_publicacion' => 'draft',
            'precision_fecha_inicio' => 'dia',
        ];
    }

    /** @param array<string,mixed> $record Vacío de `id` en un alta. */
    public static function render(string $entity, array $record, int $level = 2): void {
        foreach (self::sections($entity, $record) as $title => $section) {
            echo '<section class="seccion"><header><h' . (int) $level . '>' . esc_html($title) . '</h' . (int) $level . '>';
            if ($section['ayuda'] !== '') {
                echo '<p>' . esc_html($section['ayuda']) . '</p>';
            }
            echo '</header><div class="campos">';
            foreach ($section['campos'] as $name => $field) {
                self::render_field($entity, $name, $field + ['heading' => $title, 'level' => $level + 1], $record);
            }
            echo '</div></section>';
        }
    }

    private static function render_field(string $entity, string $name, array $field, array $record): void {
        $value = $record[$name] ?? '';
        $id = "{$entity}_{$name}"; // Seminario y edición comparten página y nombres de campo.
        if ($name === 'mostrar_en_formulario' && (empty($record['id']) || !metadata_exists('post', $record['id'], $name))) {
            $value = true; // Sin dato guardado, el sitio la muestra.
        }
        $type = $field['type'];
        $help = $field['help'] ?? '';
        $describedby = trim(($help !== '' ? "ayuda-{$id} " : '') . "error-{$id}");
        $common = sprintf('id="%s" data-field="%s" aria-describedby="%s"', esc_attr($id), esc_attr($name), esc_attr($describedby));
        foreach ($field['attrs'] ?? [] as $attr => $setting) {
            $common .= $setting === true ? ' ' . esc_attr($attr) : sprintf(' %s="%s"', esc_attr($attr), esc_attr((string) $setting));
        }
        $list = in_array($type, ['teams', 'teachers', 'meetings', 'texts', 'parts', 'image'], true);
        echo '<div class="campo' . (empty($field['full']) ? '' : ' todo') . '">';
        if ($type === 'checkbox') {
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $common se escapa al armarlo.
            echo '<label class="opcion"><input type="checkbox" ' . $common . checked(rest_sanitize_boolean($value), true, false) . '> ' . esc_html($field['label']) . '</label>';
        } elseif ($list) {
            echo '<h' . (int) $field['level'] . ' class="rotulo' . ($field['heading'] === $field['label'] ? ' oculto' : '') . '" id="' . esc_attr($id) . '" tabindex="-1">' . esc_html($field['label']) . '</h' . (int) $field['level'] . '>';
        } else {
            echo '<label for="' . esc_attr($id) . '">' . esc_html($field['label']) . (empty($field['attrs']['required']) ? '' : ' ' . esc_html__('(obligatorio)', 'flacso-uruguay')) . '</label>';
        }
        // phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- $common y las opciones se escapan al armarlas.
        switch ($type) {
            case 'number':
            case 'date':
            case 'url':
            case 'text':
            case 'email':
                echo '<input type="' . esc_attr($type) . '" ' . $common . ' value="' . esc_attr($type === 'number' && !(float) $value ? '' : (string) $value) . '">';
                break;
            case 'pdf':
                echo '<input type="url" ' . $common . ' value="' . esc_attr((string) $value) . '"><button type="button" class="boton" data-elegir-pdf="' . esc_attr($id) . '">' . esc_html__('Elegir PDF', 'flacso-uruguay') . '</button>';
                break;
            case 'emails':
                echo '<textarea rows="3" ' . $common . '>' . esc_textarea(implode("\n", (array) $value)) . '</textarea>';
                break;
            case 'image':
                self::image_control((int) $value);
                break;
            case 'texts':
                self::list_control($name, __('Agregar objetivo', 'flacso-uruguay'), array_filter((array) $value), [self::class, 'text_row']);
                break;
            case 'parts':
                self::list_control($name, __('Agregar sección', 'flacso-uruguay'), array_filter((array) $value), [self::class, 'part_row']);
                break;
            case 'textarea':
                echo '<textarea rows="4" ' . $common . '>' . esc_textarea((string) $value) . '</textarea>';
                break;
            case 'select':
                $options = $field['options'];
                if (!isset($options[$value])) {
                    $options[$value] = $name === 'estado_publicacion' ? (['pending' => __('Pendiente de revisión', 'flacso-uruguay'), 'private' => __('Privada', 'flacso-uruguay')][$value] ?? $value) : $value;
                }
                echo "<select {$common}>" . self::options($options, (string) $value) . '</select>';
                break;
            case 'parent':
                $names = FLACSO_Panel_Data::names($field['of'] ?? FLACSO_Panel_Data::PARENTS[$entity]);
                if (!isset($names[$value])) {
                    /* translators: %d: número de registro. */
                    $names = [$value => $value ? sprintf(__('No disponible (%d)', 'flacso-uruguay'), $value) : __('Sin asignar', 'flacso-uruguay')] + $names;
                }
                echo "<select {$common}>" . self::options($names, (string) $value) . '</select>';
                break;
            case 'program':
                $names = FLACSO_Panel_Data::names('programas-academicos');
                $inherited = !empty($record['id']) && FLACSO_Oferta_Academica::program_of_offer((int) $record['id']);
                echo "<select {$common}" . ($inherited ? ' disabled' : '') . '>' . self::options(isset($names[$value]) ? $names : [$value => __('Sin asignar', 'flacso-uruguay')] + $names, (string) $value) . '</select>';
                echo '<small data-programa-heredado' . ($inherited ? '' : ' hidden') . '>' . esc_html__('Es el programa del posgrado. Para usar otro, cambiá «Pertenece a».', 'flacso-uruguay') . '</small>';
                break;
            case 'offer':
                self::offer_control((int) $value, $common);
                break;
            case 'price':
                echo "<select {$common}><option value=\"0\">" . esc_html__('Sin tabla', 'flacso-uruguay') . '</option>';
                self::price_options($entity, (int) $value);
                echo '</select>';
                break;
            case 'editor':
                echo '<div data-editor="' . esc_attr($name) . '">';
                wp_editor((string) $value, $id, [
                    'textarea_rows' => 7,
                    'media_buttons' => false,
                    'teeny' => true,
                    'quicktags' => ['buttons' => 'strong,em,link,ul,ol,li'],
                    'tinymce' => ['toolbar1' => 'formatselect,bold,italic,link,bullist,numlist,undo,redo', 'toolbar2' => ''],
                ]);
                echo '</div>';
                break;
            case 'teachers':
                $coordinators = array_map('intval', (array) ($record['coordinacion_academica'] ?? []));
                self::list_control($name, __('Agregar docente', 'flacso-uruguay'), array_filter((array) $value), static function ($id = 0) use ($coordinators): void {
                    self::teacher_row((int) $id, in_array((int) $id, $coordinators, true));
                });
                break;
            case 'meetings':
                self::list_control($name, __('Agregar encuentro', 'flacso-uruguay'), array_filter((array) $value), [self::class, 'meeting_row']);
                break;
            case 'teams':
                self::list_control($name, __('Agregar grupo', 'flacso-uruguay'), array_filter((array) $value), [self::class, 'team_group']);
                echo '<template data-fila="integrantes">';
                self::member_row();
                echo '</template>';
                break;
        }
        // phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
        if ($help !== '') {
            echo '<small id="' . esc_attr("ayuda-{$id}") . '">' . esc_html($help) . '</small>';
        }
        echo '<p class="falla" id="' . esc_attr("error-{$id}") . '" hidden></p></div>';
    }

    /** @param array<int|string,string> $options */
    private static function options(array $options, string $selected): string {
        $html = '';
        foreach ($options as $value => $label) {
            $html .= sprintf('<option value="%s"%s>%s</option>', esc_attr((string) $value), selected((string) $value, $selected, false), esc_html($label));
        }
        return $html;
    }

    private static function price_options(string $entity, int $selected): void {
        $scope = $entity === 'cohortes' ? 'oferta' : 'seminario';
        $found = $selected < 1;
        foreach (FLACSO_Price_Table_Repository::grouped_options($scope) as $group) {
            echo '<optgroup label="' . esc_attr($group['label']) . '">';
            foreach ($group['tables'] as $table) {
                $found = $found || (int) $table->ID === $selected;
                $label = $table->post_title . ($table->post_status === 'publish' ? '' : ' ' . __('(no publicada)', 'flacso-uruguay'));
                printf('<option value="%d"%s>%s</option>', (int) $table->ID, selected((int) $table->ID, $selected, false), esc_html($label));
            }
            echo '</optgroup>';
        }
        if (!$found) {
            /* translators: %d: número de registro. */
            printf('<option value="%d" selected>%s</option>', (int) $selected, esc_html(sprintf(__('Tabla no disponible (%d)', 'flacso-uruguay'), $selected)));
        }
    }

    /** Lista repetible: filas guardadas y una plantilla para las nuevas. */
    private static function list_control(string $name, string $add, array $items, callable $row): void {
        echo '<ul class="filas" data-lista="' . esc_attr($name) . '">';
        foreach ($items as $item) {
            $row($item);
        }
        echo '</ul><template data-fila="' . esc_attr($name) . '">';
        $row();
        echo '</template><button type="button" class="boton" data-agregar="' . esc_attr($name) . '">' . esc_html($add) . '</button>';
    }

    private static function row_buttons(string $what): void {
        foreach (['subir' => __('Subir', 'flacso-uruguay'), 'bajar' => __('Bajar', 'flacso-uruguay'), 'quitar' => __('Quitar', 'flacso-uruguay')] as $action => $label) {
            printf('<button type="button" class="boton" data-%s aria-label="%s">%s</button>', esc_attr($action), esc_attr($label . ' ' . $what), esc_html($label));
        }
    }

    /** Campo de una fila: la etiqueta envuelve al control, así no hacen falta ids por fila. */
    private static function row_input(string $label, string $type, string $key, string $value, string $extra = ''): void {
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $extra son atributos fijos de esta clase.
        printf('<label><span>%s</span><input type="%s" data-k="%s" value="%s"%s></label>', esc_html($label), esc_attr($type), esc_attr($key), esc_attr($value), $extra);
    }

    private static function row_textarea(string $label, string $key, string $value): void {
        printf('<label class="todo"><span>%s</span><textarea rows="3" data-k="%s">%s</textarea></label>', esc_html($label), esc_attr($key), esc_textarea($value));
    }

    public static function text_row(string $text = ''): void {
        echo '<li class="fila">';
        self::row_textarea(__('Objetivo', 'flacso-uruguay'), 'texto', $text);
        echo '<span class="acciones">';
        self::row_buttons(__('objetivo', 'flacso-uruguay'));
        echo '</span></li>';
    }

    public static function part_row(array $part = []): void {
        echo '<li class="fila">';
        self::row_input(__('Título', 'flacso-uruguay'), 'text', 'titulo', (string) ($part['titulo'] ?? ''));
        self::row_textarea(__('Contenido', 'flacso-uruguay'), 'contenido', (string) ($part['contenido'] ?? ''));
        echo '<span class="acciones">';
        self::row_buttons(__('sección', 'flacso-uruguay'));
        echo '</span></li>';
    }

    /** Posgrado del seminario o seminario libre. panel.js repite el color al cambiar la opción. */
    private static function offer_control(int $current, string $common): void {
        $offers = FLACSO_Panel_Data::offers_with_color($current);
        // Cambiarlo modifica también al posgrado: hace falta poder editarlo.
        $locked = $current && !current_user_can('edit_post', $current);
        echo '<select ' . $common . ($locked ? ' disabled' : '') . '><option value="0"' . selected($current, 0, false) . '>' . esc_html__('Seminario libre (no integra un posgrado)', 'flacso-uruguay') . '</option>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Atributos escapados en render_field().
        foreach ($offers as $id => $offer) {
            printf('<option value="%d" data-color="%s" data-programa="%d"%s>%s</option>', (int) $id, esc_attr($offer['color']), (int) $offer['programa'], selected($id, $current, false), esc_html($offer['nombre'])); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- selected() devuelve un atributo fijo.
        }
        echo '</select><p class="herencia" data-herencia' . ($current ? '' : ' hidden') . '>' . esc_html__('Hereda el color de', 'flacso-uruguay') . ' <b>' . esc_html($offers[$current]['nombre'] ?? '') . '</b></p>';
        echo '<p class="herencia" data-libre' . ($current ? ' hidden' : '') . '>' . esc_html__('Usa el azul institucional', 'flacso-uruguay') . '</p>';
        if ($locked) {
            echo '<small>' . esc_html__('Para cambiarlo hace falta permiso sobre ese posgrado.', 'flacso-uruguay') . '</small>';
        }
    }

    /** panel.js abre la biblioteca de medios de WordPress y actualiza el campo oculto. */
    private static function image_control(int $id): void {
        echo '<div class="imagen" data-imagen><input type="hidden" data-field="imagen_id" value="' . (int) $id . '"><span class="imagen__vista">' . wp_kses_post(wp_get_attachment_image($id, 'medium', false, ['alt' => ''])) . '</span><span class="acciones">';
        echo '<button type="button" class="boton" data-elegir-imagen>' . esc_html__('Elegir imagen', 'flacso-uruguay') . '</button><button type="button" class="boton" data-quitar-imagen' . ($id ? '' : ' hidden') . '>' . esc_html__('Quitar imagen', 'flacso-uruguay') . '</button></span></div>';
    }

    private static function person_input(int $id): void {
        self::row_input(__('Persona', 'flacso-uruguay'), 'text', 'persona', self::people()[$id] ?? '', ' list="personas" autocomplete="off" placeholder="' . esc_attr__('Buscar por nombre', 'flacso-uruguay') . '"');
    }

    private static function teacher_row(int $id = 0, bool $coordinates = false): void {
        echo '<li class="fila">';
        self::person_input($id);
        echo '<label class="opcion"><input type="checkbox" data-k="coordina"' . checked($coordinates, true, false) . '> ' . esc_html__('Coordina', 'flacso-uruguay') . '</label><span class="acciones">';
        self::row_buttons(__('docente', 'flacso-uruguay'));
        echo '</span></li>';
    }

    public static function meeting_row(array $meeting = []): void {
        echo '<li class="fila fila--encuentro">';
        self::row_input(__('Fecha', 'flacso-uruguay'), 'date', 'fecha', (string) ($meeting['fecha'] ?? ''));
        self::row_input(__('Desde', 'flacso-uruguay'), 'time', 'hora_inicio', (string) ($meeting['hora_inicio'] ?? ''));
        self::row_input(__('Hasta', 'flacso-uruguay'), 'time', 'hora_fin', (string) ($meeting['hora_fin'] ?? ''));
        self::row_input(__('Nombre (opcional)', 'flacso-uruguay'), 'text', 'titulo', (string) ($meeting['titulo'] ?? ''));
        self::row_input(__('Zona horaria', 'flacso-uruguay'), 'text', 'zona_horaria', (string) (($meeting['zona_horaria'] ?? '') ?: 'America/Montevideo'));
        echo '<span class="acciones">';
        self::row_buttons(__('encuentro', 'flacso-uruguay'));
        echo '</span></li>';
    }

    public static function member_row(array $member = []): void {
        echo '<li class="fila">';
        self::person_input((int) ($member['id'] ?? 0));
        self::row_input(__('Rol en este grupo', 'flacso-uruguay'), 'text', 'rol', (string) ($member['rol'] ?? ''));
        self::row_input(__('Correo específico (opcional)', 'flacso-uruguay'), 'email', 'correo', (string) ($member['correo'] ?? ''));
        echo '<input type="hidden" data-k="carta" value="' . (empty($member['carta']) ? '' : '1') . '">'; // Se conserva: solo se cambia en WordPress.
        echo '<span class="acciones">';
        self::row_buttons(__('integrante', 'flacso-uruguay'));
        echo '</span></li>';
    }

    public static function team_group(array $team = []): void {
        echo '<li class="grupo"><div class="fila">';
        self::row_input(__('Nombre del grupo', 'flacso-uruguay'), 'text', 'nombre', (string) ($team['nombre'] ?? ''));
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- options() escapa.
        echo '<label><span>' . esc_html__('Importancia visual', 'flacso-uruguay') . '</span><select data-k="importancia">' . self::options(['1' => __('Alta', 'flacso-uruguay'), '2' => __('Media', 'flacso-uruguay'), '3' => __('Normal', 'flacso-uruguay')], (string) ($team['importancia'] ?? '3')) . '</select></label>';
        echo '<label class="todo"><span>' . esc_html__('Descripción', 'flacso-uruguay') . '</span><textarea rows="2" data-k="descripcion">' . esc_textarea((string) ($team['descripcion'] ?? '')) . '</textarea></label><span class="acciones">';
        self::row_buttons(__('grupo', 'flacso-uruguay'));
        echo '</span></div><ul class="filas" data-lista="integrantes">';
        foreach ((array) ($team['docentes'] ?? []) as $member) {
            self::member_row((array) $member);
        }
        echo '</ul><button type="button" class="boton" data-agregar="integrantes">' . esc_html__('Agregar integrante', 'flacso-uruguay') . '</button></li>';
    }

    /** @var array<int,string> */
    private static array $people = [];

    /**
     * Etiqueta única por persona, también para las guardadas que ya no están disponibles:
     * sin ellas, guardar la lista las borraría.
     *
     * @return array<int,string>
     */
    private static function people(): array {
        return self::$people;
    }

    public static function load_people(array $record): void {
        $labels = [];
        foreach (get_posts(['post_type' => 'docente', 'post_status' => ['publish', 'private', 'draft', 'pending'], 'posts_per_page' => -1, 'orderby' => 'title', 'order' => 'ASC']) as $person) {
            $labels[(int) $person->ID] = $person->post_title . ($person->post_status === 'publish' ? '' : ' ' . __('(no publicado)', 'flacso-uruguay'));
        }
        $saved = array_merge((array) ($record['docentes'] ?? []), (array) ($record['coordinacion_academica'] ?? []));
        foreach ((array) ($record['equipos'] ?? []) as $team) {
            $saved = array_merge($saved, array_column((array) ($team['docentes'] ?? []), 'id'));
        }
        foreach (array_filter(array_map('intval', $saved)) as $id) {
            $labels[$id] ??= __('Persona no disponible', 'flacso-uruguay');
        }
        $repeated = array_count_values($labels);
        foreach ($labels as $id => $label) {
            self::$people[$id] = $repeated[$label] > 1 ? "{$label} ({$id})" : $label;
        }
    }

    public static function render_people(): void {
        echo '<datalist id="personas">';
        foreach (self::$people as $id => $label) {
            printf('<option value="%s" data-id="%d"></option>', esc_attr($label), (int) $id);
        }
        echo '</datalist>';
    }
}
