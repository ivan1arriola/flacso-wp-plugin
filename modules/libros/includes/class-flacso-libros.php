<?php
/**
 * Tipo de contenido Libro: registro, lectura para el tema y redirecciones desde las direcciones anteriores.
 *
 * @package FLACSO_Uruguay
 */

if (!defined('ABSPATH')) {
    exit;
}

final class FLACSO_Libros {
    public const POST_TYPE = 'libro';
    public const META_PREFIX = '_flacso_libro_';
    /** Categoría de entradas donde se publicaban los libros. */
    public const CATEGORY = 'libros';
    /** Rol => [etiqueta, abreviatura en singular, en plural]. */
    public const ROLES = [
        'coord' => ['Coordinación', 'coord.', 'coords.'],
        'comp' => ['Compilación', 'comp.', 'comps.'],
        'autor' => ['Autoría', '', ''],
    ];
    /** Datos de texto opcionales, en el orden de la ficha. */
    public const TEXTOS = [
        'editorial' => 'Editorial',
        'anio' => 'Año',
        'edicion' => 'Edición',
        'isbn' => 'ISBN',
        'lugar' => 'Lugar de publicación',
        'paginas' => 'Páginas',
        'idioma' => 'Idioma',
        'formato' => 'Formato',
        'programa' => 'Programa académico',
        'creditos' => 'Créditos',
        'palabras' => 'Palabras clave',
    ];

    public static function init(): void {
        add_action('init', [self::class, 'register_post_type']);
        add_action('init', [self::class, 'maybe_flush_rewrite_rules'], 30);
        add_action('template_redirect', [self::class, 'redirect']);
    }

    public static function register_post_type(): void {
        register_post_type(self::POST_TYPE, [
            'labels' => [
                'name' => __('Libros', 'flacso-uruguay'),
                'singular_name' => __('Libro', 'flacso-uruguay'),
                'add_new' => __('Agregar libro', 'flacso-uruguay'),
                'add_new_item' => __('Agregar libro', 'flacso-uruguay'),
                'edit_item' => __('Editar libro', 'flacso-uruguay'),
                'new_item' => __('Nuevo libro', 'flacso-uruguay'),
                'view_item' => __('Ver libro', 'flacso-uruguay'),
                'view_items' => __('Ver libros', 'flacso-uruguay'),
                'search_items' => __('Buscar libros', 'flacso-uruguay'),
                'not_found' => __('No se encontraron libros.', 'flacso-uruguay'),
                'not_found_in_trash' => __('No hay libros en la papelera.', 'flacso-uruguay'),
                'all_items' => __('Todos los libros', 'flacso-uruguay'),
                'featured_image' => __('Tapa', 'flacso-uruguay'),
                'set_featured_image' => __('Elegir tapa', 'flacso-uruguay'),
                'remove_featured_image' => __('Quitar tapa', 'flacso-uruguay'),
                'use_featured_image' => __('Usar como tapa', 'flacso-uruguay'),
            ],
            'public' => true,
            // Con el editor de bloques los campos llegan después de publicar, y la validación no los vería.
            'show_in_rest' => false,
            'menu_icon' => 'dashicons-book',
            'menu_position' => 27,
            'has_archive' => 'libros',
            'rewrite' => ['slug' => 'libros', 'with_front' => false],
            'supports' => ['title', 'editor', 'thumbnail', 'revisions'],
            'map_meta_cap' => true,
        ]);
    }

    public static function maybe_flush_rewrite_rules(): void {
        if (!flacso_is_maintenance_request() || get_option('flacso_libros_rewrite_version') === '1') {
            return;
        }
        flush_rewrite_rules(false);
        update_option('flacso_libros_rewrite_version', '1', false);
    }

    /** @return mixed */
    public static function meta(int $id, string $campo) {
        return get_post_meta($id, self::META_PREFIX . $campo, true);
    }

    /** Id del PDF, o 0 si ya no existe o el adjunto es otra cosa. */
    public static function pdf_id(int $id): int {
        $pdf = absint(self::meta($id, 'pdf_id'));
        return $pdf && get_post_mime_type($pdf) === 'application/pdf' ? $pdf : 0;
    }

    /** @return array{titulo:string,url:string,anio:int,pdf_url:string,pdf_peso:string,enlace:string,tapa_id:int} */
    public static function datos(int $id): array {
        $pdf = self::pdf_id($id);
        $bytes = 0;
        if ($pdf) {
            $bytes = (int) (wp_get_attachment_metadata($pdf)['filesize'] ?? 0);
            $archivo = (string) get_attached_file($pdf);
            if (!$bytes && is_file($archivo)) {
                $bytes = (int) filesize($archivo);
            }
        }
        $tapa = (int) get_post_thumbnail_id($id);
        if (!$tapa && $pdf && wp_get_attachment_image_src($pdf, 'large')) {
            $tapa = $pdf; // WordPress guarda la primera página del PDF como imagen.
        }
        return [
            'titulo' => (string) get_the_title($id),
            'url' => (string) get_permalink($id),
            'anio' => (int) self::meta($id, 'anio'),
            'pdf_url' => $pdf ? (string) wp_get_attachment_url($pdf) : '',
            'pdf_peso' => $bytes ? (string) size_format($bytes, 1) : '',
            'enlace' => (string) self::meta($id, 'enlace'),
            'tapa_id' => $tapa,
        ];
    }

    /** @return array<string,string[]> Rol => nombres en HTML ya escapado, en el orden cargado. */
    private static function personas(int $id, bool $con_enlaces): array {
        $grupos = [];
        foreach ((array) (self::meta($id, 'autores') ?: []) as $autor) {
            $docente = (int) $autor['docente_id'];
            $publicado = $docente && get_post_type($docente) === 'docente' && get_post_status($docente) === 'publish';
            $nombre = esc_html($publicado ? get_post_field('post_title', $docente) : $autor['nombre']);
            $grupos[$autor['rol']][] = $publicado && $con_enlaces
                ? '<a href="' . esc_url(get_permalink($docente)) . '">' . $nombre . '</a>'
                : $nombre;
        }
        return $grupos;
    }

    /** «Ana, Luz e Inés». @param string[] $nombres */
    private static function unir(array $nombres): string {
        $ultimo = (string) array_pop($nombres);
        if (!$nombres) {
            return $ultimo;
        }
        $y = preg_match('/^(i|hi(?!e))/i', remove_accents(wp_strip_all_tags($ultimo))) ? ' e ' : ' y ';
        return implode(', ', $nombres) . $y . $ultimo;
    }

    /** Quienes coordinan o compilan y, si no hay, los autores. HTML ya escapado. */
    public static function firma(int $id, bool $con_enlaces): string {
        $grupos = self::personas($id, $con_enlaces);
        if (count($grupos) > 1) {
            unset($grupos['autor']);
        }
        $partes = [];
        foreach ($grupos as $rol => $nombres) {
            $abreviatura = self::ROLES[$rol][count($nombres) > 1 ? 2 : 1];
            $partes[] = self::unir($nombres) . ($abreviatura !== '' ? " ({$abreviatura})" : '');
        }
        return implode('; ', $partes);
    }

    /** Datos cargados que no están en la firma: [etiqueta, HTML ya escapado]. @return array<int,array{0:string,1:string}> */
    public static function detalles(int $id): array {
        $filas = [];
        $grupos = self::personas($id, true);
        if (count($grupos) > 1 && isset($grupos['autor'])) {
            $filas[] = [self::ROLES['autor'][0], self::unir($grupos['autor'])];
        }
        foreach (self::TEXTOS as $campo => $etiqueta) {
            $valor = (string) self::meta($id, $campo);
            // Los créditos llevan una línea por función: «Diseño: Nombre».
            foreach ($campo === 'creditos' ? preg_split('/\R/', $valor) : [$valor] as $linea) {
                $linea = trim($linea);
                if ($linea === '') {
                    continue;
                }
                $filas[] = $campo === 'creditos' && preg_match('/^([^:]+):\s*(\S.*)$/u', $linea, $m)
                    ? [$m[1], esc_html($m[2])]
                    : [$etiqueta, esc_html($linea)];
            }
        }
        return $filas;
    }

    /** @return int[] Publicados, del más nuevo al más viejo; los que no tienen año van al final. */
    public static function listado(): array {
        $ids = get_posts(['post_type' => self::POST_TYPE, 'post_status' => 'publish', 'posts_per_page' => -1, 'fields' => 'ids']);
        $clave = static fn(int $id): string => strtolower(remove_accents(get_post_field('post_title', $id)));
        usort($ids, static fn(int $a, int $b): int => [(int) self::meta($b, 'anio'), $clave($a)] <=> [(int) self::meta($a, 'anio'), $clave($b)]);
        return $ids;
    }

    private static function hay_publicados(): bool {
        return (bool) get_posts(['post_type' => self::POST_TYPE, 'post_status' => 'publish', 'posts_per_page' => 1, 'fields' => 'ids']);
    }

    /** Las direcciones anteriores llevan a la nueva solo cuando la nueva tiene algo para mostrar. */
    public static function redirect(): void {
        if (is_feed() || is_preview()) {
            return;
        }
        $destino = '';
        $codigo = 301;
        if (is_singular('post')) {
            $libro = (int) self::meta((int) get_queried_object_id(), 'migrated_id');
            if ($libro && get_post_type($libro) === self::POST_TYPE && get_post_status($libro) === 'publish') {
                $destino = get_permalink($libro);
            }
        } elseif (is_category(self::CATEGORY)) {
            $destino = self::hay_publicados() ? get_post_type_archive_link(self::POST_TYPE) : '';
        } elseif (is_post_type_archive(self::POST_TYPE) && !self::hay_publicados()) {
            $categoria = get_term_link(self::CATEGORY, 'category');
            $destino = is_wp_error($categoria) ? '' : $categoria;
            $codigo = 302;
        }
        if ($destino) {
            wp_safe_redirect($destino, $codigo);
            exit;
        }
    }
}
