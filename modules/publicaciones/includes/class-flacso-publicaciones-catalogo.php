<?php
/**
 * Lectura de publicaciones para el tema: consulta del catálogo, datos de cada ficha y Schema.org.
 *
 * @package FLACSO_Uruguay
 */

if (!defined('ABSPATH')) {
    exit;
}

final class FLACSO_Publicaciones_Catalogo {
    public const POR_PAGINA = 12;

    /** Roles que se nombran abreviados junto al nombre: singular y plural. Autoría no lleva aclaración. */
    private const ABREVIATURAS = [
        'autoria' => ['', ''], 'coautoria' => ['', ''],
        'coordinacion' => ['coord.', 'coords.'], 'compilacion' => ['comp.', 'comps.'], 'edicion' => ['ed.', 'eds.'],
    ];
    private const LICENCIAS = [
        'cc-by' => 'by', 'cc-by-sa' => 'by-sa', 'cc-by-nc' => 'by-nc', 'cc-by-nc-sa' => 'by-nc-sa', 'cc-by-nd' => 'by-nd', 'cc-by-nc-nd' => 'by-nc-nd',
    ];

    public static function init(): void {
        add_action('pre_get_posts', [self::class, 'consulta']);
        add_filter('rank_math/json_ld', [self::class, 'rank_math'], 99);
        add_action('wp_head', [self::class, 'schema_propio']);
        foreach (['facebook', 'twitter'] as $red) {
            add_filter("rank_math/opengraph/{$red}/image", [self::class, 'imagen_compartida']);
        }
    }

    /** Filtros pedidos en la dirección, ya saneados. @return array{buscar:string,tipo:string,area:string,anio:int,programa:int} */
    public static function filtros(): array {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- filtros públicos de lectura.
        $texto = static fn(string $clave): string => is_string($_GET[$clave] ?? null) ? sanitize_text_field(wp_unslash($_GET[$clave])) : '';
        // phpcs:enable
        return [
            'buscar' => mb_substr($texto('buscar'), 0, 100),
            'tipo' => sanitize_title($texto('tipo')),
            'area' => sanitize_title($texto('area')),
            'anio' => absint($texto('anio')),
            'programa' => absint($texto('programa')),
        ];
    }

    /** @param WP_Query $query */
    public static function consulta($query): void {
        if (is_admin() || !$query->is_main_query() || !$query->is_post_type_archive(FLACSO_Publicaciones::POST_TYPE)) {
            return;
        }
        $prefijo = FLACSO_Publicaciones_Campos::PREFIJO;
        $filtros = self::filtros();
        $metas = ['orden' => ['key' => $prefijo . 'orden', 'compare' => 'EXISTS', 'type' => 'NUMERIC']];
        $palabras = array_slice(array_filter(explode(' ', FLACSO_Publicaciones::normalizar($filtros['buscar'])), 'strlen'), 0, 8);
        if ($filtros['buscar'] !== '' && !$palabras) {
            // El índice solo tiene letras latinas y números: sin ellos no hay coincidencia posible.
            $query->set('post__in', [0]);
        }
        foreach ($palabras as $palabra) {
            $metas[] = ['key' => $prefijo . 'indice', 'value' => $palabra, 'compare' => 'LIKE'];
        }
        if ($filtros['anio']) {
            $metas[] = ['key' => $prefijo . 'orden', 'value' => $filtros['anio'], 'type' => 'NUMERIC'];
        }
        if ($filtros['programa']) {
            $metas[] = ['key' => $prefijo . 'programas_asociados', 'value' => $filtros['programa']];
        }
        $terminos = [];
        foreach (['tipo' => FLACSO_Publicaciones::TIPO, 'area' => FLACSO_Publicaciones::AREA] as $filtro => $taxonomia) {
            if ($filtros[$filtro] !== '') {
                $terminos[] = ['taxonomy' => $taxonomia, 'field' => 'slug', 'terms' => $filtros[$filtro]];
            }
        }
        $query->set('posts_per_page', self::POR_PAGINA);
        $query->set('meta_query', $metas);
        $query->set('tax_query', $terminos);
        $query->set('orderby', ['orden' => 'DESC', 'title' => 'ASC', 'ID' => 'ASC']);
    }

    /** Valores que existen en publicaciones visibles. @return array<string,array<int|string,string>> */
    public static function opciones(): array {
        global $wpdb;
        $valores = static fn(string $campo): array => array_map('intval', $wpdb->get_col($wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            "SELECT DISTINCT m.meta_value FROM {$wpdb->postmeta} m JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE m.meta_key = %s AND p.post_type = %s AND p.post_status = 'publish'",
            FLACSO_Publicaciones_Campos::PREFIJO . $campo,
            FLACSO_Publicaciones::POST_TYPE
        )));
        $terminos = static function (string $taxonomia): array {
            $lista = get_terms(['taxonomy' => $taxonomia, 'hide_empty' => true]);
            return is_array($lista) ? array_column($lista, 'name', 'slug') : [];
        };
        $anios = array_filter($valores('orden'));
        rsort($anios);
        $programas = array_filter($valores('programas_asociados'));
        $programas = $programas ? array_column(get_posts(['post_type' => 'programa-academico', 'post_status' => 'publish', 'post__in' => $programas, 'posts_per_page' => -1, 'orderby' => 'title', 'order' => 'ASC']), 'post_title', 'ID') : [];
        return [
            'tipo' => $terminos(FLACSO_Publicaciones::TIPO),
            'area' => $terminos(FLACSO_Publicaciones::AREA),
            'anio' => array_combine($anios, array_map('strval', $anios)),
            'programa' => $programas,
        ];
    }

    private static function opcion(string $tipo, string $valor): string {
        return FLACSO_Publicaciones_Campos::OPCIONES[$tipo][$valor] ?? '';
    }

    /** «Ana, Luz e Inés». @param string[] $nombres HTML ya escapado */
    private static function unir(array $nombres): string {
        $ultimo = (string) array_pop($nombres);
        if (!$nombres) {
            return $ultimo;
        }
        $y = preg_match('/^(i|hi(?!e))/i', remove_accents(wp_strip_all_tags($ultimo))) ? ' e ' : ' y ';
        return implode(', ', $nombres) . $y . $ultimo;
    }

    /** Nombre escapado, con enlace si apunta a contenido publicado o a un sitio. */
    private static function enlazar(string $nombre, int $post, string $url = ''): string {
        if ($post && get_post_status($post) === 'publish') {
            $url = (string) get_permalink($post);
        }
        return $url !== '' ? '<a href="' . esc_url($url) . '">' . esc_html($nombre) . '</a>' : esc_html($nombre);
    }

    /** Separa a quienes firman la obra del resto de los créditos. @return array{0:array<int,array<string,mixed>>,1:array<int,array<string,mixed>>} */
    private static function repartir(int $id): array {
        $personas = FLACSO_Publicaciones::lista($id, 'participantes');
        $firman = array_filter($personas, static fn(array $p): bool => $p['principal']);
        foreach ([['coordinacion', 'compilacion'], ['autoria', 'coautoria'], ['edicion']] as $roles) {
            $firman = $firman ?: array_filter($personas, static fn(array $p): bool => in_array($p['rol'], $roles, true));
        }
        return [$firman, array_diff_key($personas, $firman)];
    }

    /** Responsables de la obra con su rol; si no hay personas, las instituciones. HTML ya escapado. */
    public static function firma(int $id, bool $con_enlaces): string {
        $grupos = [];
        foreach (self::repartir($id)[0] as $persona) {
            $rol = $persona['rol'] === 'coautoria' ? 'autoria' : $persona['rol'];
            $grupos[$rol][] = self::enlazar($persona['nombre'], $con_enlaces ? $persona['docente_id'] : 0);
        }
        $partes = [];
        foreach ($grupos as $rol => $nombres) {
            $aclaracion = self::ABREVIATURAS[$rol][count($nombres) > 1 ? 1 : 0] ?? mb_strtolower(self::opcion('rol_persona', $rol));
            $partes[] = self::unir($nombres) . ($aclaracion !== '' ? ' (' . esc_html($aclaracion) . ')' : '');
        }
        if (!$partes) {
            $partes[] = self::unir(array_map(static fn(array $i): string => esc_html($i['nombre']), FLACSO_Publicaciones::lista($id, 'instituciones')));
        }
        return implode('; ', $partes);
    }

    /** Dirección, peso y texto de acción de un recurso o capítulo. @param array<string,mixed> $fila @return array{url:string,peso:string} */
    private static function destino(array $fila): array {
        $archivo = (int) $fila['archivo_id'];
        $url = $archivo ? (string) wp_get_attachment_url($archivo) : '';
        if ($url === '') {
            return ['url' => (string) $fila['url'], 'peso' => ''];
        }
        $bytes = (int) (wp_get_attachment_metadata($archivo)['filesize'] ?? 0);
        $ruta = (string) get_attached_file($archivo);
        if (!$bytes && is_file($ruta)) {
            $bytes = (int) filesize($ruta);
        }
        return ['url' => $url, 'peso' => $bytes ? (string) size_format($bytes, 1) : ''];
    }

    /** El marcado como principal o, si no hay, el primero que permite leer la obra. @param array<int,array<string,mixed>> $recursos */
    private static function principal(array $recursos): ?int {
        foreach ($recursos as $i => $recurso) {
            if ($recurso['principal']) {
                return $i;
            }
        }
        foreach ($recursos as $i => $recurso) {
            if (in_array($recurso['tipo'], ['pdf', 'epub', 'web'], true)) {
                return $i;
            }
        }
        return null;
    }

    /** Portada elegida o, si no hay, la primera página del PDF principal. */
    public static function tapa(int $id): int {
        $tapa = (int) get_post_thumbnail_id($id);
        if ($tapa) {
            return $tapa;
        }
        $recursos = FLACSO_Publicaciones::lista($id, 'recursos');
        $archivo = (int) ($recursos[self::principal($recursos) ?? -1]['archivo_id'] ?? 0);
        return $archivo && wp_get_attachment_image_src($archivo, 'large') ? $archivo : 0;
    }

    /** @return array<string,string> slug => nombre */
    private static function terminos(int $id, string $taxonomia): array {
        $terminos = get_the_terms($id, $taxonomia);
        return is_array($terminos) ? array_column($terminos, 'name', 'slug') : [];
    }

    /** @return array{titulo:string,subtitulo:string,url:string,firma:string,anio:int,tipo:string,tapa_id:int} «firma» es HTML ya escapado. */
    public static function tarjeta(int $id): array {
        return [
            'titulo' => (string) get_the_title($id),
            'subtitulo' => (string) FLACSO_Publicaciones::meta($id, 'subtitulo'),
            'url' => (string) get_permalink($id),
            'firma' => self::firma($id, false),
            'anio' => (int) FLACSO_Publicaciones::meta($id, 'anio_publicacion'),
            'tipo' => implode(', ', self::terminos($id, FLACSO_Publicaciones::TIPO)),
            'tapa_id' => self::tapa($id),
        ];
    }

    /** Datos bibliográficos cargados. @return array<int,array{0:string,1:string}> [etiqueta, HTML ya escapado] */
    public static function bibliografia(int $id): array {
        $dato = static fn(string $campo): string => esc_html((string) (FLACSO_Publicaciones::meta($id, $campo) ?: ''));
        $archivo = (string) get_post_type_archive_link(FLACSO_Publicaciones::POST_TYPE);
        $editoriales = array_filter(FLACSO_Publicaciones::lista($id, 'instituciones'), static fn(array $i): bool => in_array($i['rol'], ['editorial', 'coeditorial'], true));
        $mes = self::opcion('mes', (string) FLACSO_Publicaciones::meta($id, 'mes_publicacion'));
        $mes = FLACSO_Publicaciones::meta($id, 'mes_publicacion') ? mb_strtolower($mes) . ' de ' : '';
        $doi = $dato('doi');
        $idiomas = array_map(static fn(string $i): string => self::opcion('idioma', $i), (array) (FLACSO_Publicaciones::meta($id, 'idioma') ?: []));
        $areas = [];
        foreach (self::terminos($id, FLACSO_Publicaciones::AREA) as $slug => $nombre) {
            $areas[] = '<a href="' . esc_url(add_query_arg('area', $slug, $archivo)) . '">' . esc_html($nombre) . '</a>';
        }
        $concurso = $dato('concurso_origen');
        $filas = [
            [__('Editorial', 'flacso-uruguay'), self::unir(array_map(static fn(array $i): string => self::enlazar($i['nombre'], (int) $i['convenio_id'], (string) $i['url']), $editoriales))],
            [__('Año', 'flacso-uruguay'), $dato('anio_publicacion') !== '' ? esc_html($mes) . $dato('anio_publicacion') : ''],
            [__('Edición', 'flacso-uruguay'), $dato('edicion')],
            [__('Lugar de publicación', 'flacso-uruguay'), $dato('lugar_publicacion')],
            [__('ISBN', 'flacso-uruguay'), $dato('isbn')],
            [__('ISSN', 'flacso-uruguay'), $dato('issn')],
            [__('DOI', 'flacso-uruguay'), $doi !== '' ? '<a href="' . esc_url('https://doi.org/' . FLACSO_Publicaciones::meta($id, 'doi')) . '">' . $doi . '</a>' : ''],
            [__('Páginas', 'flacso-uruguay'), $dato('paginas')],
            [__('Idioma', 'flacso-uruguay'), esc_html(self::unir($idiomas))],
            /* translators: %s: cantidad de ejemplares */
            [__('Tiraje', 'flacso-uruguay'), $dato('tiraje') !== '' ? sprintf(esc_html__('%s ejemplares', 'flacso-uruguay'), $dato('tiraje')) : ''],
            [__('Depósito legal', 'flacso-uruguay'), $dato('deposito_legal')],
            [__('Proyecto de origen', 'flacso-uruguay'), $dato('proyecto_origen')],
            [__('Concurso de origen', 'flacso-uruguay'), $concurso !== '' && $dato('anio_concurso') !== '' ? "{$concurso} ({$dato('anio_concurso')})" : $concurso],
            [__('Áreas temáticas', 'flacso-uruguay'), implode(', ', $areas)],
            [__('Palabras clave', 'flacso-uruguay'), esc_html(implode(', ', self::terminos($id, FLACSO_Publicaciones::PALABRA)))],
        ];
        return array_values(array_filter($filas, static fn(array $fila): bool => $fila[1] !== ''));
    }

    /**
     * Personas que no firman la obra e instituciones que no la editan, por rol.
     *
     * @return array{personas:array<int,array{0:string,1:string}>,instituciones:array<int,array{0:string,1:string,2:int}>} [rol, HTML ya escapado, logotipo]
     */
    public static function creditos(int $id): array {
        $personas = [];
        foreach (self::repartir($id)[1] as $p) {
            $personas[$p['rol']][] = self::enlazar($p['nombre'], (int) $p['docente_id']) . ($p['institucion'] !== '' ? ' (' . esc_html($p['institucion']) . ')' : '');
        }
        $filas = [];
        foreach ($personas as $rol => $nombres) {
            $filas[] = [self::opcion('rol_persona', $rol), self::unir($nombres)];
        }
        $instituciones = [];
        foreach (FLACSO_Publicaciones::lista($id, 'instituciones') as $i) {
            if (!in_array($i['rol'], ['editorial', 'coeditorial'], true)) {
                $instituciones[] = [self::opcion('rol_institucion', $i['rol']), self::enlazar($i['nombre'], (int) $i['convenio_id'], (string) $i['url']), (int) $i['logo_id']];
            }
        }
        return ['personas' => $filas, 'instituciones' => $instituciones];
    }

    /**
     * Acción principal y el resto de los recursos.
     *
     * @return array{principal:?array{texto:string,url:string},otros:array<int,array{texto:string,url:string,descripcion:string}>}
     */
    public static function recursos(int $id): array {
        $recursos = FLACSO_Publicaciones::lista($id, 'recursos');
        $elegido = self::principal($recursos);
        $salida = ['principal' => null, 'otros' => []];
        $acciones = ['pdf' => __('Descargar PDF', 'flacso-uruguay'), 'epub' => __('Descargar EPUB', 'flacso-uruguay'), 'web' => __('Leer en línea', 'flacso-uruguay'), 'video' => __('Ver video', 'flacso-uruguay')];
        foreach ($recursos as $i => $recurso) {
            ['url' => $url, 'peso' => $peso] = self::destino($recurso);
            if ($url === '') {
                continue; // El archivo se borró de la biblioteca.
            }
            $peso = $peso !== '' ? " ({$peso})" : '';
            $accion = $acciones[$recurso['tipo']] ?? '';
            if ($i === $elegido) {
                $salida['principal'] = ['texto' => ($accion ?: ($recurso['etiqueta'] ?: self::opcion('tipo_recurso', $recurso['tipo']))) . $peso, 'url' => $url];
                continue;
            }
            $texto = $recurso['etiqueta'] ?: ($accion ?: self::opcion('tipo_recurso', $recurso['tipo']));
            $idioma = $recurso['idioma'] !== '' ? ', ' . mb_strtolower(self::opcion('idioma', $recurso['idioma'])) : '';
            $salida['otros'][] = ['texto' => $texto . $idioma . $peso, 'url' => $url, 'descripcion' => (string) $recurso['descripcion']];
        }
        return $salida;
    }

    /**
     * Índice agrupado por partes.
     *
     * @return array<int,array{titulo:string,paginas:string,items:array<int,array{titulo:string,autores:string,paginas:string,distincion:string,url:string,peso:string}>}>
     */
    public static function indice(int $id): array {
        $grupos = [];
        $actual = '';
        foreach (FLACSO_Publicaciones::lista($id, 'contenidos') as $fila) {
            $paginas = $fila['pagina_inicio'] . ($fila['pagina_inicio'] !== '' && $fila['pagina_fin'] !== '' ? ' a ' . $fila['pagina_fin'] : '');
            if (in_array($fila['tipo'], ['parte', 'seccion'], true)) {
                $actual = $fila['titulo'];
                $grupos[] = ['titulo' => $actual, 'paginas' => $paginas, 'items' => []];
                continue;
            }
            if (!$grupos || ($fila['parte'] !== '' && $fila['parte'] !== $actual)) {
                $actual = $fila['parte'];
                $grupos[] = ['titulo' => $actual, 'paginas' => '', 'items' => []];
            }
            $grupos[count($grupos) - 1]['items'][] = ['titulo' => $fila['titulo'], 'autores' => $fila['autores'], 'paginas' => $paginas, 'distincion' => $fila['distincion']] + self::destino($fila);
        }
        return $grupos;
    }

    /** Programas y ofertas publicados. @return array<int,array{0:string,1:string}> [nombre, dirección] */
    public static function vinculos(int $id): array {
        $vinculos = [];
        foreach (array_keys(FLACSO_Publicaciones_Campos::RELACIONES) as $campo) {
            foreach (get_post_meta($id, FLACSO_Publicaciones_Campos::PREFIJO . $campo) as $relacion) {
                if (get_post_status((int) $relacion) === 'publish') {
                    $vinculos[] = [(string) get_the_title((int) $relacion), (string) get_permalink((int) $relacion)];
                }
            }
        }
        return $vinculos;
    }

    /** @return array{texto:string,url:string,derechos:string} «derechos» es HTML ya saneado. */
    public static function licencia(int $id): array {
        $licencia = (string) FLACSO_Publicaciones::meta($id, 'licencia');
        return [
            'texto' => $licencia !== '' ? self::opcion('licencia', $licencia) : '',
            'url' => isset(self::LICENCIAS[$licencia]) ? 'https://creativecommons.org/licenses/' . self::LICENCIAS[$licencia] . '/4.0/deed.es' : '',
            'derechos' => wp_kses_post((string) FLACSO_Publicaciones::meta($id, 'derechos_autor')),
        ];
    }

    /** Otras publicaciones de la misma área y, si faltan, del mismo programa. @return int[] */
    public static function relacionadas(int $id, int $cantidad = 4): array {
        $prefijo = FLACSO_Publicaciones_Campos::PREFIJO;
        $base = [
            'post_type' => FLACSO_Publicaciones::POST_TYPE, 'post_status' => 'publish', 'fields' => 'ids', 'posts_per_page' => $cantidad + 1,
            'meta_key' => $prefijo . 'orden', 'orderby' => ['meta_value_num' => 'DESC', 'title' => 'ASC'], // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
        ];
        $areas = array_keys(self::terminos($id, FLACSO_Publicaciones::AREA));
        $programas = get_post_meta($id, $prefijo . 'programas_asociados');
        $ids = $areas ? get_posts($base + ['tax_query' => [['taxonomy' => FLACSO_Publicaciones::AREA, 'field' => 'slug', 'terms' => $areas]]]) : []; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
        if (count($ids) <= $cantidad && $programas) {
            $ids = array_merge($ids, get_posts($base + ['meta_query' => [['key' => $prefijo . 'programas_asociados', 'value' => $programas, 'compare' => 'IN']]])); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
        }
        return array_slice(array_values(array_diff(array_unique($ids), [$id])), 0, $cantidad);
    }

    /** Schema.org con los datos cargados. @return array<string,mixed> */
    public static function schema(int $id): array {
        $clases = ['libro' => 'Book', 'articulo' => 'ScholarlyArticle'];
        $tipo = (string) array_key_first(self::terminos($id, FLACSO_Publicaciones::TIPO));
        $clase = $clases[$tipo] ?? 'CreativeWork';
        $personas = static fn(array $roles): array => array_values(array_map(
            static fn(array $p): array => ['@type' => 'Person', 'name' => $p['nombre']],
            array_filter(FLACSO_Publicaciones::lista($id, 'participantes'), static fn(array $p): bool => in_array($p['rol'], $roles, true))
        ));
        $anio = (int) FLACSO_Publicaciones::meta($id, 'anio_publicacion');
        $mes = (int) FLACSO_Publicaciones::meta($id, 'mes_publicacion');
        $tapa = self::tapa($id);
        $url = (string) get_permalink($id);
        $datos = [
            '@type' => $clase,
            '@id' => $url . '#publicacion',
            'name' => html_entity_decode(wp_strip_all_tags(get_the_title($id)), ENT_QUOTES, 'UTF-8'),
            'alternativeHeadline' => FLACSO_Publicaciones::meta($id, 'subtitulo'),
            'url' => $url,
            'description' => wp_strip_all_tags((string) get_the_excerpt($id)),
            'image' => $tapa ? (string) wp_get_attachment_image_url($tapa, 'large') : '',
            'author' => $personas(['autoria', 'coautoria', 'investigacion']),
            'editor' => $personas(['coordinacion', 'compilacion', 'edicion']),
            'publisher' => array_values(array_map(
                static fn(array $i): array => ['@type' => 'Organization', 'name' => $i['nombre']],
                array_filter(FLACSO_Publicaciones::lista($id, 'instituciones'), static fn(array $i): bool => in_array($i['rol'], ['editorial', 'coeditorial'], true))
            )),
            'datePublished' => $anio ? ($mes ? sprintf('%d-%02d', $anio, $mes) : (string) $anio) : '',
            'inLanguage' => array_values(array_diff((array) (FLACSO_Publicaciones::meta($id, 'idioma') ?: []), ['otro'])),
            'keywords' => implode(', ', self::terminos($id, FLACSO_Publicaciones::PALABRA)),
            'license' => self::licencia($id)['url'],
            'sameAs' => FLACSO_Publicaciones::meta($id, 'doi') ? 'https://doi.org/' . FLACSO_Publicaciones::meta($id, 'doi') : '',
        ];
        if ($clase === 'Book') {
            $datos += [
                'isbn' => str_replace([' ', '-'], '', (string) FLACSO_Publicaciones::meta($id, 'isbn')),
                'bookEdition' => FLACSO_Publicaciones::meta($id, 'edicion'),
                'numberOfPages' => (int) FLACSO_Publicaciones::meta($id, 'paginas'),
            ];
        }
        return array_filter($datos);
    }

    /** Reemplaza el artículo genérico de Rank Math. @param mixed $data @return mixed */
    public static function rank_math($data) {
        if (!is_array($data) || !is_singular(FLACSO_Publicaciones::POST_TYPE)) {
            return $data;
        }
        unset($data['richSnippet']);
        return $data + ['publicacion' => self::schema((int) get_queried_object_id())];
    }

    /** Al compartir una ficha sin portada elegida, va la primera página del PDF y no el logotipo. @param mixed $url @return mixed */
    public static function imagen_compartida($url) {
        $id = is_singular(FLACSO_Publicaciones::POST_TYPE) ? (int) get_queried_object_id() : 0;
        if (!$id || get_post_thumbnail_id($id) || get_post_meta($id, 'rank_math_facebook_image', true)) {
            return $url;
        }
        return wp_get_attachment_image_url(self::tapa($id), 'large') ?: $url;
    }

    /** Sin Rank Math, el sitio emite sus propios datos. */
    public static function schema_propio(): void {
        if (defined('RANK_MATH_VERSION') || !is_singular(FLACSO_Publicaciones::POST_TYPE)) {
            return;
        }
        echo '<script type="application/ld+json">' . wp_json_encode(['@context' => 'https://schema.org'] + self::schema((int) get_queried_object_id()), JSON_HEX_TAG | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "</script>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
    }
}
