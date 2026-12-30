<?php
/**
 * Esquema de los campos de una publicación. De aquí salen la API, el saneo y la pantalla de carga.
 *
 * @package FLACSO_Uruguay
 */

if (!defined('ABSPATH')) {
    exit;
}

final class FLACSO_Publicaciones_Campos {
    public const PREFIJO = '_flacso_publicacion_';

    /** Campo => [etiqueta, tipo, sección]. */
    public const SIMPLES = [
        'subtitulo' => ['Subtítulo', 'texto', 'general'],
        'anio_publicacion' => ['Año de publicación', 'anio', 'bibliografia'],
        'mes_publicacion' => ['Mes de publicación', 'mes', 'bibliografia'],
        'edicion' => ['Edición', 'texto', 'bibliografia'],
        'isbn' => ['ISBN', 'isbn', 'bibliografia'],
        'issn' => ['ISSN', 'issn', 'bibliografia'],
        'doi' => ['DOI', 'doi', 'bibliografia'],
        'lugar_publicacion' => ['Lugar de publicación', 'texto', 'bibliografia'],
        'paginas' => ['Cantidad de páginas', 'entero', 'bibliografia'],
        'idioma' => ['Idiomas', 'idiomas', 'bibliografia'],
        'tiraje' => ['Tiraje', 'entero', 'bibliografia'],
        'deposito_legal' => ['Depósito legal', 'texto', 'bibliografia'],
        'licencia' => ['Licencia', 'licencia', 'bibliografia'],
        'derechos_autor' => ['Derechos de autor', 'html', 'bibliografia'],
        'referencia_bibliografica' => ['Referencia bibliográfica oficial', 'html', 'bibliografia'],
        'proyecto_origen' => ['Proyecto o investigación de origen', 'texto', 'vinculacion'],
        'concurso_origen' => ['Concurso de origen', 'texto', 'vinculacion'],
        'anio_concurso' => ['Año del concurso', 'anio', 'vinculacion'],
    ];

    /** Campo => [etiqueta, tipos de contenido]. Una fila de metadatos por relación. */
    public const RELACIONES = [
        'programas_asociados' => ['Programas institucionales', ['programa-academico']],
        'ofertas_asociadas' => ['Ofertas académicas', ['oferta-academica', 'seminario']],
    ];

    /** Campo => [etiqueta, singular, dato que no puede faltar en la fila, columnas => [etiqueta, tipo]]. */
    public const LISTAS = [
        'participantes' => ['Personas participantes', 'persona', ['nombre'], [
            'nombre' => ['Nombre completo', 'texto'],
            'docente_id' => ['Perfil en Equipo (opcional)', 'docente'],
            'rol' => ['Rol', 'rol_persona'],
            'institucion' => ['Institución (opcional)', 'texto'],
            'principal' => ['Responsable principal', 'si_no'],
        ]],
        'instituciones' => ['Instituciones participantes', 'institución', ['nombre'], [
            'nombre' => ['Nombre', 'texto'],
            'convenio_id' => ['Convenio en el sitio (opcional)', 'convenio'],
            'rol' => ['Rol', 'rol_institucion'],
            'url' => ['Sitio web (opcional)', 'url'],
            'logo_id' => ['Logotipo (opcional)', 'imagen'],
        ]],
        'recursos' => ['Recursos digitales', 'recurso', ['archivo_id', 'url'], [
            'etiqueta' => ['Título', 'texto'],
            'tipo' => ['Tipo', 'tipo_recurso'],
            'archivo_id' => ['Archivo de la biblioteca', 'archivo'],
            'url' => ['O dirección externa', 'url'],
            'idioma' => ['Idioma (opcional)', 'idioma'],
            'descripcion' => ['Descripción (opcional)', 'texto'],
            'principal' => ['Recurso principal', 'si_no'],
        ]],
        'contenidos' => ['Índice de contenidos', 'contenido', ['titulo'], [
            'tipo' => ['Tipo', 'tipo_contenido'],
            'titulo' => ['Título', 'texto'],
            'autores' => ['Autoría', 'texto'],
            'parte' => ['Parte o sección (opcional)', 'texto'],
            'pagina_inicio' => ['Página inicial', 'pagina'],
            'pagina_fin' => ['Página final (opcional)', 'pagina'],
            'distincion' => ['Premio o distinción (opcional)', 'texto'],
            'archivo_id' => ['Descarga individual (opcional)', 'archivo'],
            'url' => ['O dirección externa', 'url'],
        ]],
    ];

    /** La primera opción es la que se usa si llega un valor desconocido. */
    public const OPCIONES = [
        'rol_persona' => [
            'autoria' => 'Autoría', 'coautoria' => 'Coautoría', 'coordinacion' => 'Coordinación', 'compilacion' => 'Compilación',
            'investigacion' => 'Investigación', 'edicion' => 'Edición', 'coordinacion_editorial' => 'Coordinación editorial',
            'correccion' => 'Corrección', 'revision' => 'Revisión de contenidos', 'diseno' => 'Diseño gráfico', 'maquetacion' => 'Maquetación',
            'ilustracion' => 'Ilustración', 'fotografia' => 'Fotografía', 'prologo' => 'Prólogo', 'presentacion' => 'Presentación',
            'traduccion' => 'Traducción', 'evaluacion' => 'Evaluación académica', 'otro' => 'Otra participación',
        ],
        'rol_institucion' => [
            'editorial' => 'Editorial', 'coeditorial' => 'Coeditorial', 'responsable' => 'Institución responsable',
            'colaboradora' => 'Institución colaboradora', 'financiadora' => 'Institución financiadora',
            'patrocinadora' => 'Institución patrocinadora', 'organizadora' => 'Institución organizadora', 'otra' => 'Otra institución',
        ],
        'tipo_recurso' => ['pdf' => 'PDF', 'epub' => 'EPUB', 'web' => 'Sitio web', 'video' => 'Video', 'complementario' => 'Material complementario', 'otro' => 'Otro'],
        'tipo_contenido' => [
            'capitulo' => 'Capítulo', 'parte' => 'Parte', 'seccion' => 'Sección', 'articulo' => 'Artículo', 'ensayo' => 'Ensayo', 'prologo' => 'Prólogo',
            'prefacio' => 'Prefacio', 'introduccion' => 'Introducción', 'presentacion' => 'Presentación', 'anexo' => 'Anexo', 'otro' => 'Otro',
        ],
        'idioma' => ['' => 'Sin indicar', 'es' => 'Español', 'pt' => 'Portugués', 'en' => 'Inglés', 'fr' => 'Francés', 'zh' => 'Chino', 'otro' => 'Otro'],
        'licencia' => [
            '' => 'Sin indicar', 'reservados' => 'Todos los derechos reservados', 'cc-by' => 'CC BY 4.0', 'cc-by-sa' => 'CC BY-SA 4.0', 'cc-by-nc' => 'CC BY-NC 4.0',
            'cc-by-nc-sa' => 'CC BY-NC-SA 4.0', 'cc-by-nd' => 'CC BY-ND 4.0', 'cc-by-nc-nd' => 'CC BY-NC-ND 4.0', 'dominio-publico' => 'Dominio público',
        ],
        'mes' => [
            '' => 'Sin indicar', '1' => 'Enero', '2' => 'Febrero', '3' => 'Marzo', '4' => 'Abril', '5' => 'Mayo', '6' => 'Junio', '7' => 'Julio',
            '8' => 'Agosto', '9' => 'Setiembre', '10' => 'Octubre', '11' => 'Noviembre', '12' => 'Diciembre',
        ],
    ];

    /** Tipos de campo que guardan un id, con el tipo de contenido al que apuntan. */
    private const IDS = ['docente' => 'docente', 'convenio' => 'convenio', 'archivo' => 'attachment', 'imagen' => 'attachment'];

    public static function anio_maximo(): int {
        return (int) current_time('Y') + 1;
    }

    /**
     * Valor listo para guardar. Lo que no es válido queda vacío.
     *
     * @param mixed $valor
     * @return mixed
     */
    public static function valor(string $tipo, $valor) {
        if ($tipo === 'idiomas') {
            return array_values(array_intersect(array_map('strval', array_keys(array_filter(self::OPCIONES['idioma'], 'strlen', ARRAY_FILTER_USE_KEY))), (array) $valor));
        }
        if (!is_scalar($valor)) {
            $valor = '';
        }
        if (isset(self::IDS[$tipo])) {
            $id = absint($valor);
            return $id && get_post_type($id) === self::IDS[$tipo] && ($tipo !== 'imagen' || wp_attachment_is_image($id)) ? $id : 0;
        }
        if (isset(self::OPCIONES[$tipo])) {
            $valor = (string) $valor;
            return isset(self::OPCIONES[$tipo][$valor]) ? $valor : (string) array_key_first(self::OPCIONES[$tipo]);
        }
        switch ($tipo) {
            case 'si_no':
                return (bool) $valor;
            case 'entero':
                return max(0, (int) $valor);
            case 'anio':
                $anio = (int) $valor;
                return $anio >= 1900 && $anio <= self::anio_maximo() ? $anio : 0;
            case 'html':
                return trim(wp_kses_post((string) $valor));
            case 'url':
                return esc_url_raw(trim((string) $valor), ['http', 'https']);
            case 'isbn':
                return self::isbn((string) $valor);
            case 'issn':
                return self::issn((string) $valor);
            case 'doi':
                $doi = (string) preg_replace('#^(https?://(dx\.)?doi\.org/|doi:\s*)#i', '', trim((string) $valor));
                return preg_match('#^10\.\d{4,9}/[^\s<>"]+$#', $doi) ? $doi : '';
            case 'pagina':
                return preg_match('/^(\d{1,5}|[ivxlcdm]{1,10})$/i', trim((string) $valor)) ? trim((string) $valor) : '';
            default:
                return sanitize_text_field((string) $valor);
        }
    }

    private static function isbn(string $valor): string {
        $valor = trim((string) preg_replace('/^ISBN(-1[03])?:?\s*/i', '', trim($valor)));
        $digitos = strtoupper((string) preg_replace('/[\s-]+/', '', $valor));
        $suma = 0;
        if (preg_match('/^97[89]\d{10}$/', $digitos)) {
            foreach (str_split($digitos) as $i => $d) {
                $suma += (int) $d * ($i % 2 ? 3 : 1);
            }
            return $suma % 10 === 0 ? $valor : '';
        }
        if (preg_match('/^\d{9}[\dX]$/', $digitos)) {
            foreach (str_split($digitos) as $i => $d) {
                $suma += ($d === 'X' ? 10 : (int) $d) * (10 - $i);
            }
            return $suma % 11 === 0 ? $valor : '';
        }
        return '';
    }

    private static function issn(string $valor): string {
        $digitos = strtoupper((string) preg_replace('/^ISSN:?|[\s-]+/i', '', trim($valor)));
        if (!preg_match('/^\d{7}[\dX]$/', $digitos)) {
            return '';
        }
        $suma = 0;
        foreach (str_split($digitos) as $i => $d) {
            $suma += ($d === 'X' ? 10 : (int) $d) * (8 - $i);
        }
        return $suma % 11 === 0 ? substr($digitos, 0, 4) . '-' . substr($digitos, 4) : '';
    }

    /** Filas válidas de una lista, en su orden. @param mixed $filas @return array<int,array<string,mixed>> */
    public static function lista(string $campo, $filas): array {
        [, , $necesarios, $columnas] = self::LISTAS[$campo];
        $limpias = [];
        foreach (is_array($filas) ? $filas : [] as $fila) {
            if (!is_array($fila)) {
                continue;
            }
            $limpia = [];
            foreach ($columnas as $columna => [, $tipo]) {
                $limpia[$columna] = self::valor($tipo, $fila[$columna] ?? '');
            }
            // Elegir un perfil o un convenio alcanza: el nombre se completa solo.
            $relacion = $limpia['docente_id'] ?? $limpia['convenio_id'] ?? 0;
            if (($limpia['nombre'] ?? null) === '' && $relacion) {
                $limpia['nombre'] = sanitize_text_field(get_post_field('post_title', $relacion));
            }
            if (array_filter(array_intersect_key($limpia, array_flip($necesarios)))) {
                $limpias[] = $limpia;
            }
        }
        return $limpias;
    }

    public static function registrar(string $post_type): void {
        $comun = ['auth_callback' => static fn($permitido, $clave, $id): bool => current_user_can('edit_post', $id)];
        foreach (self::SIMPLES as $campo => [, $tipo]) {
            $numero = in_array($tipo, ['entero', 'anio'], true);
            $lista = $tipo === 'idiomas';
            register_post_meta($post_type, self::PREFIJO . $campo, $comun + [
                'type' => $lista ? 'array' : ($numero ? 'integer' : 'string'),
                'single' => true,
                'default' => $lista ? [] : ($numero ? 0 : ''),
                'show_in_rest' => $lista ? ['schema' => ['type' => 'array', 'items' => ['type' => 'string']]] : true,
                'sanitize_callback' => static fn($valor) => self::valor($tipo, $valor),
            ]);
        }
        foreach (array_keys(self::RELACIONES) as $campo) {
            register_post_meta($post_type, self::PREFIJO . $campo, $comun + [
                'type' => 'integer',
                'single' => false,
                'show_in_rest' => true,
                'sanitize_callback' => 'absint',
            ]);
        }
        foreach (self::LISTAS as $campo => [, , , $columnas]) {
            $propiedades = [];
            foreach ($columnas as $columna => [, $tipo]) {
                $propiedades[$columna] = ['type' => isset(self::IDS[$tipo]) ? 'integer' : ($tipo === 'si_no' ? 'boolean' : 'string')];
            }
            register_post_meta($post_type, self::PREFIJO . $campo, $comun + [
                'type' => 'array',
                'single' => true,
                'default' => [],
                'show_in_rest' => ['schema' => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => $propiedades]]],
                'sanitize_callback' => static fn($filas): array => self::lista($campo, $filas),
            ]);
        }
    }

    /** Identificadores y años que se escribieron pero no son válidos. @param array<string,mixed> $valores @return string[] */
    public static function invalidos(array $valores): array {
        $malos = [];
        foreach (self::SIMPLES as $campo => [$etiqueta, $tipo]) {
            $valor = $valores[$campo] ?? '';
            if (in_array($tipo, ['isbn', 'issn', 'doi', 'anio'], true) && is_scalar($valor) && !in_array(trim((string) $valor), ['', '0'], true) && !self::valor($tipo, $valor)) {
                $malos[] = "{$etiqueta} «" . sanitize_text_field((string) $valor) . '»';
            }
        }
        return $malos;
    }
}
