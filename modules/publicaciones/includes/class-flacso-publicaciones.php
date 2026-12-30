<?php
/**
 * Tipo de contenido Publicación: registro, taxonomías, datos calculados y redirecciones desde las direcciones anteriores.
 *
 * @package FLACSO_Uruguay
 */

if (!defined('ABSPATH')) {
    exit;
}

final class FLACSO_Publicaciones {
    public const POST_TYPE = 'publicacion';
    public const TIPO = 'tipo_publicacion';
    /** No es `area_tematica`: los comandos de limpieza académica borran las relaciones de esa taxonomía retirada. */
    public const AREA = 'area_publicacion';
    public const PALABRA = 'palabra_clave';

    /** Términos iniciales. */
    private const TERMINOS = [
        self::TIPO => [
            'libro' => 'Libro', 'articulo' => 'Artículo', 'informe' => 'Informe', 'documento-de-trabajo' => 'Documento de trabajo', 'guia' => 'Guía',
            'revista' => 'Revista', 'actas-de-congreso' => 'Actas de congreso', 'policy-brief' => 'Policy brief', 'otra-publicacion' => 'Otra publicación',
        ],
        self::AREA => [
            'educacion' => 'Educación', 'genero' => 'Género', 'infancias-y-adolescencias' => 'Infancias y adolescencias', 'comunicacion' => 'Comunicación',
            'politicas-publicas' => 'Políticas públicas', 'tecnologias-educativas' => 'Tecnologías educativas', 'derechos-humanos' => 'Derechos humanos',
            'ciencias-sociales' => 'Ciencias sociales',
        ],
    ];

    public static function init(): void {
        add_action('init', [self::class, 'register']);
        add_action('init', [self::class, 'install'], 30);
        add_action('template_redirect', [self::class, 'redirect']);
        // Después de guardar los campos y las etiquetas, tanto en wp-admin como por la API.
        add_action('save_post_' . self::POST_TYPE, [self::class, 'indexar'], 110);
        add_action('rest_after_insert_' . self::POST_TYPE, static fn($post) => self::indexar($post->ID));
        add_filter('rest_pre_insert_' . self::POST_TYPE, [self::class, 'validar_api'], 10, 2);
        // Rank Math deja fuera del sitemap los tipos nuevos hasta que alguien guarda sus ajustes.
        add_filter('option_rank-math-options-sitemap', static fn($opciones) => is_array($opciones) ? $opciones + ['pt_' . self::POST_TYPE . '_sitemap' => 'on'] : $opciones);
    }

    public static function register(): void {
        register_post_type(self::POST_TYPE, [
            'labels' => [
                'name' => __('Publicaciones', 'flacso-uruguay'),
                'singular_name' => __('Publicación', 'flacso-uruguay'),
                'add_new' => __('Agregar publicación', 'flacso-uruguay'),
                'add_new_item' => __('Agregar publicación', 'flacso-uruguay'),
                'edit_item' => __('Editar publicación', 'flacso-uruguay'),
                'new_item' => __('Nueva publicación', 'flacso-uruguay'),
                'view_item' => __('Ver publicación', 'flacso-uruguay'),
                'view_items' => __('Ver publicaciones', 'flacso-uruguay'),
                'search_items' => __('Buscar publicaciones', 'flacso-uruguay'),
                'not_found' => __('No se encontraron publicaciones.', 'flacso-uruguay'),
                'not_found_in_trash' => __('No hay publicaciones en la papelera.', 'flacso-uruguay'),
                'all_items' => __('Todas las publicaciones', 'flacso-uruguay'),
                'featured_image' => __('Portada', 'flacso-uruguay'),
                'set_featured_image' => __('Elegir portada', 'flacso-uruguay'),
                'remove_featured_image' => __('Quitar portada', 'flacso-uruguay'),
                'use_featured_image' => __('Usar como portada', 'flacso-uruguay'),
            ],
            'public' => true,
            'show_in_rest' => true,
            'menu_icon' => 'dashicons-book',
            'menu_position' => 27,
            'has_archive' => 'publicaciones',
            'rewrite' => ['slug' => 'publicaciones', 'with_front' => false],
            // La API solo expone metadatos de los tipos que admiten campos personalizados.
            'supports' => ['title', 'editor', 'excerpt', 'thumbnail', 'revisions', 'custom-fields'],
            'map_meta_cap' => true,
        ]);
        $taxonomias = [
            self::TIPO => [__('Tipos de publicación', 'flacso-uruguay'), __('Tipo de publicación', 'flacso-uruguay'), true],
            self::AREA => [__('Áreas temáticas', 'flacso-uruguay'), __('Área temática', 'flacso-uruguay'), true],
            self::PALABRA => [__('Palabras clave', 'flacso-uruguay'), __('Palabra clave', 'flacso-uruguay'), false],
        ];
        foreach ($taxonomias as $taxonomia => [$plural, $singular, $jerarquica]) {
            register_taxonomy($taxonomia, self::POST_TYPE, [
                'labels' => ['name' => $plural, 'singular_name' => $singular],
                // Sin páginas propias: el catálogo filtrado cumple esa función.
                'public' => false,
                'show_ui' => true,
                'show_in_rest' => true,
                'hierarchical' => $jerarquica,
                'rewrite' => false,
                'query_var' => false,
            ]);
        }
        FLACSO_Publicaciones_Campos::registrar(self::POST_TYPE);
    }

    /** Una sola vez por sitio: direcciones y términos iniciales. */
    public static function install(): void {
        if (!flacso_is_maintenance_request() || get_option('flacso_publicaciones_version') === '1') {
            return;
        }
        foreach (self::TERMINOS as $taxonomia => $terminos) {
            foreach ($terminos as $slug => $nombre) {
                if (!term_exists($slug, $taxonomia)) {
                    wp_insert_term($nombre, $taxonomia, ['slug' => $slug]);
                }
            }
        }
        flush_rewrite_rules(false);
        update_option('flacso_publicaciones_version', '1', false);
    }

    /** @return mixed */
    public static function meta(int $id, string $campo) {
        return get_post_meta($id, FLACSO_Publicaciones_Campos::PREFIJO . $campo, true);
    }

    /** @return array<int,array<string,mixed>> */
    public static function lista(int $id, string $campo): array {
        $filas = self::meta($id, $campo);
        return is_array($filas) ? $filas : [];
    }

    /** Minúsculas, sin tildes ni signos. */
    public static function normalizar(string $texto): string {
        return trim((string) preg_replace('/[^a-z0-9]+/', ' ', strtolower(remove_accents(wp_strip_all_tags($texto)))));
    }

    /** Guarda el año para ordenar y el texto que recorre el buscador. */
    public static function indexar(int $id): void {
        if (wp_is_post_revision($id)) {
            return;
        }
        $palabras = get_the_terms($id, self::PALABRA);
        $isbn = (string) self::meta($id, 'isbn');
        $partes = array_merge(
            [get_post_field('post_title', $id), self::meta($id, 'subtitulo'), $isbn, str_replace('-', '', $isbn)],
            array_column(self::lista($id, 'participantes'), 'nombre'),
            array_column(self::lista($id, 'instituciones'), 'nombre'),
            array_column(self::lista($id, 'contenidos'), 'autores'),
            is_array($palabras) ? wp_list_pluck($palabras, 'name') : []
        );
        update_post_meta($id, FLACSO_Publicaciones_Campos::PREFIJO . 'orden', (int) self::meta($id, 'anio_publicacion'));
        update_post_meta($id, FLACSO_Publicaciones_Campos::PREFIJO . 'indice', self::normalizar(implode(' ', $partes)));
    }

    /** @param mixed $post @return mixed */
    public static function validar_api($post, $request) {
        $valores = [];
        foreach ((array) $request['meta'] as $clave => $valor) {
            $valores[substr((string) $clave, strlen(FLACSO_Publicaciones_Campos::PREFIJO))] = $valor;
        }
        $malos = FLACSO_Publicaciones_Campos::invalidos($valores);
        /* translators: %s: datos que no son válidos */
        return $malos ? new WP_Error('invalid_field', sprintf(__('No son válidos: %s.', 'flacso-uruguay'), implode(', ', $malos)), ['status' => 400]) : $post;
    }

    private static function hay(array $filtro = []): bool {
        return (bool) get_posts($filtro + ['post_type' => self::POST_TYPE, 'post_status' => 'publish', 'posts_per_page' => 1, 'fields' => 'ids']);
    }

    /** Las direcciones anteriores llevan a la nueva solo cuando la nueva tiene algo para mostrar. */
    public static function redirect(): void {
        if (is_feed() || is_preview()) {
            return;
        }
        if (is_post_type_archive(self::POST_TYPE) && !self::hay()) {
            // Hasta que se publique la primera ficha, los libros se siguen viendo en su categoría.
            $categoria = get_term_link('libros', 'category');
            if (!is_wp_error($categoria)) {
                wp_safe_redirect($categoria, 302);
                exit;
            }
        }
        $destino = '';
        if (is_singular('post')) {
            $nueva = (int) self::meta((int) get_queried_object_id(), 'migrated_id');
            if ($nueva && get_post_type($nueva) === self::POST_TYPE && get_post_status($nueva) === 'publish') {
                $destino = get_permalink($nueva);
            }
        } elseif ((is_category('libros') || is_page('libros')) && self::hay(['tax_query' => [['taxonomy' => self::TIPO, 'field' => 'slug', 'terms' => 'libro']]])) {
            $destino = add_query_arg('tipo', 'libro', get_post_type_archive_link(self::POST_TYPE));
        }
        if ($destino) {
            wp_safe_redirect($destino, 301);
            exit;
        }
    }
}
