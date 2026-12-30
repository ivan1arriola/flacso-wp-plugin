<?php
/**
 * Script de un solo uso: carga como borradores del tipo Publicación las obras de scripts/datos/publicaciones.json.
 * Las entradas originales no se modifican, salvo el metadato que las une a su ficha: empiezan a redirigir al publicarla.
 *
 * Uso (la carpeta «datos» va junto al script):
 *   wp eval-file migrar-publicaciones.php [antologia=<id del PDF>]          simulacro, no escribe
 *   wp db export /ruta/respaldo.sql
 *   wp eval-file migrar-publicaciones.php apply antologia=<id del PDF> respaldo=/ruta/respaldo.sql --user=<admin>
 *
 * Se puede repetir: lo ya cargado se omite.
 */
// phpcs:disable WordPress.Security.EscapeOutput -- Script de consola: la salida no es HTML.

if (!defined('ABSPATH')) {
    exit;
}

/** Deja solo letras y números en minúscula, para comparar textos. */
function flacso_publicaciones_clave(string $texto): string {
    return str_replace(' ', '', FLACSO_Publicaciones::normalizar($texto));
}

/** Contenido de un nodo con negrita, cursiva, enlaces, saltos y listas; sin atributos ni imágenes. */
function flacso_publicaciones_inline(DOMNode $nodo): string {
    $html = '';
    foreach ($nodo->childNodes as $hijo) {
        if ($hijo instanceof DOMText) {
            $html .= htmlspecialchars((string) preg_replace('/\s+/u', ' ', $hijo->data), ENT_NOQUOTES);
        } elseif ($hijo->nodeName === 'br') {
            $html .= '<br>';
        } elseif ($hijo instanceof DOMElement && !in_array($hijo->nodeName, ['style', 'script', 'iframe'], true)) {
            $dentro = flacso_publicaciones_inline($hijo);
            $etiqueta = ['b' => 'strong', 'i' => 'em'][$hijo->nodeName] ?? $hijo->nodeName;
            $enlace = $etiqueta === 'a';
            // El botón de descarga lo pone la ficha.
            if (trim(strip_tags($dentro)) === '' || ($enlace && preg_match('/^\s*(descarga|consultar el libro)/iu', strip_tags($dentro)))) {
                continue;
            }
            if ($enlace) {
                $html .= '<a href="' . esc_url($hijo->getAttribute('href')) . '">' . $dentro . '</a>';
            } else {
                $html .= in_array($etiqueta, ['strong', 'em', 'ul', 'ol', 'li'], true) ? "<{$etiqueta}>{$dentro}</{$etiqueta}>" : $dentro;
            }
        }
    }
    return $html;
}

/** Texto de la entrada sin botones, imágenes, título ni créditos, que en la ficha tienen su lugar. */
function flacso_publicaciones_resumen(string $html, string $titulo): string {
    $dom = new DOMDocument();
    $previo = libxml_use_internal_errors(true);
    $dom->loadHTML('<?xml encoding="UTF-8"><body>' . $html . '</body>');
    libxml_clear_errors();
    libxml_use_internal_errors($previo);

    $bloques = [];
    $consulta = '//*[self::p or self::h2 or self::h3 or self::h4 or self::ul or self::ol or self::cite or contains(@class, "wp-block-embed__wrapper")][not(ancestor::ul or ancestor::ol or ancestor::p)]';
    foreach ((new DOMXPath($dom))->query($consulta) as $nodo) {
        if ($nodo->nodeName === 'div') {
            // Una dirección sola en su línea: WordPress la vuelve a mostrar como video.
            $bloques[] = esc_url(trim($nodo->textContent));
            continue;
        }
        $dentro = flacso_publicaciones_inline($nodo);
        // Un salto antes de minúscula corta una oración: viene de copiar el texto de un PDF.
        $dentro = (string) preg_replace('/\s*<br>\s*(?=\p{Ll})/u', ' ', $dentro);
        // «Nombre y Nombre (Comp)» o «Nombre Compiladora», solos o al comienzo de un párrafo.
        $dentro = (string) preg_replace('/^[^<.]{1,120}(\(comps?\.?\)|\scompilador[ae]s?)\s*(<br>\s*)*(?=$|(?-i:\p{Lu}))/iu', '', trim($dentro));
        $dentro = (string) preg_replace('/^(\s*<br>\s*)+|(\s*<br>\s*)+$/', '', $dentro);
        $dentro = (string) preg_replace('/\s*<br>\s*/', '<br>', $dentro);
        $texto = trim(html_entity_decode(strip_tags($dentro), ENT_QUOTES));
        $clave = flacso_publicaciones_clave($texto);
        if (
            $clave === ''
            || str_contains(flacso_publicaciones_clave($titulo), $clave)
            || (mb_strlen($texto) < 80 && preg_match('/^(descarga|consultar el libro)/iu', $texto))
        ) {
            continue;
        }
        $etiqueta = $nodo->nodeName === 'cite' ? 'p' : $nodo->nodeName;
        $bloques[] = "<{$etiqueta}>" . trim($dentro) . "</{$etiqueta}>";
    }
    return implode("\n\n", array_unique(array_filter($bloques)));
}

$opciones = [];
foreach ((array) ($args ?? []) as $argumento) {
    [$clave, $valor] = explode('=', ltrim((string) $argumento, '-'), 2) + [1 => '1'];
    $opciones[$clave] = $valor;
}
$aplicar = isset($opciones['apply']);

if (!class_exists('FLACSO_Publicaciones')) {
    echo "ERROR: el módulo Publicaciones no está activo en este sitio.\n";
    return;
}
$datos = json_decode((string) file_get_contents(__DIR__ . '/datos/publicaciones.json'), true);
if (!is_array($datos)) {
    echo "ERROR: no se pudo leer datos/publicaciones.json.\n";
    return;
}
// Sin este permiso, wp_insert_post pasa el contenido por kses y puede recortarlo.
if ($aplicar && !current_user_can('unfiltered_html')) {
    echo "ERROR: para aplicar hay que indicar un administrador con --user=<id|login>.\n";
    return;
}
$respaldo = $opciones['respaldo'] ?? '';
if ($aplicar && (!is_file($respaldo) || filesize($respaldo) === 0 || filemtime($respaldo) < time() - DAY_IN_SECONDS)) {
    echo "ERROR: para aplicar hay que indicar un respaldo de la base de las últimas 24 horas con respaldo=<archivo>.\n";
    return;
}

$por_nombre = static function (string $tipo): array {
    $ids = [];
    foreach (get_posts(['post_type' => $tipo, 'post_status' => 'publish', 'posts_per_page' => -1]) as $contenido) {
        $ids[flacso_publicaciones_clave($contenido->post_title)][] = (int) $contenido->ID;
    }
    // Dos perfiles con el mismo nombre no se eligen al azar.
    return array_map('current', array_filter($ids, static fn(array $iguales): bool => count($iguales) === 1));
};
$equipo = $por_nombre('docente');
$convenios = $por_nombre('convenio');

$prefijo = FLACSO_Publicaciones_Campos::PREFIJO;
$cargadas = [];
foreach (get_posts(['post_type' => FLACSO_Publicaciones::POST_TYPE, 'post_status' => ['publish', 'future', 'draft', 'pending', 'private', 'trash'], 'posts_per_page' => -1]) as $ficha) {
    $cargadas[] = [(int) $ficha->ID, flacso_publicaciones_clave($ficha->post_title . FLACSO_Publicaciones::meta($ficha->ID, 'subtitulo')), flacso_publicaciones_clave((string) FLACSO_Publicaciones::meta($ficha->ID, 'isbn'))];
}

$creadas = 0;
$omitidas = 0;
echo $aplicar ? "MODO: aplicar\n" : "MODO: simulacro (no se escribe nada)\n";
foreach ($datos['obras'] as $obra) {
    $origen = (int) $obra['origen'];
    $entrada = $origen ? get_post($origen) : null;
    $nombre = $obra['titulo'] . ($obra['subtitulo'] !== '' ? '. ' . $obra['subtitulo'] : '');
    $pendientes = $obra['notas'] ?? [];
    $motivo = '';

    foreach ($obra['recursos'] as &$recurso) {
        if (isset($recurso['archivo'])) {
            $archivo = $recurso['archivo'] === 'antologia' ? (int) ($opciones['antologia'] ?? 0) : $recurso['archivo'];
            $recurso['archivo_id'] = is_string($archivo) ? attachment_url_to_postid($archivo) : $archivo;
            if (!$recurso['archivo_id'] || get_post_mime_type($recurso['archivo_id']) !== 'application/pdf') {
                $motivo = $recurso['archivo'] === 'antologia' ? 'falta indicar su PDF con antologia=<id>' : 'no se encontró su PDF en la biblioteca de medios';
            }
        }
    }
    unset($recurso);
    $portada = (int) ($obra['portada'] ?? 0);
    if ($portada && !wp_attachment_is_image($portada)) {
        $motivo = "la portada #{$portada} no es una imagen";
    }
    if ($origen && (!$entrada || $entrada->post_type !== 'post' || $entrada->post_status !== 'publish')) {
        $motivo = 'la entrada no existe o no está publicada';
    }
    $previa = $origen ? (int) FLACSO_Publicaciones::meta($origen, 'migrated_id') : 0;
    if ($previa && get_post_type($previa) === FLACSO_Publicaciones::POST_TYPE) {
        $motivo = "ya se copió a la publicación #{$previa}";
    } else {
        $isbn = flacso_publicaciones_clave((string) ($obra['campos']['isbn'] ?? ''));
        foreach ($cargadas as [$id, $clave, $otro_isbn]) {
            if ($clave === flacso_publicaciones_clave($nombre) || ($isbn !== '' && $isbn === $otro_isbn)) {
                $motivo = "POSIBLE DUPLICADO de la publicación #{$id}: no se fusiona, revisar a mano";
            }
        }
    }

    $terminos = [];
    foreach ([FLACSO_Publicaciones::TIPO => [$obra['tipo']], FLACSO_Publicaciones::AREA => $obra['areas']] as $taxonomia => $slugs) {
        foreach ($slugs as $slug) {
            $termino = get_term_by('slug', $slug, $taxonomia);
            if ($termino) {
                $terminos[$taxonomia][] = (int) $termino->term_id;
            } else {
                $motivo = "falta el término «{$slug}»: entrar una vez al administrador para que se creen";
            }
        }
    }
    if ($motivo) {
        echo "OMITIDA {$nombre}" . ($origen ? " (entrada #{$origen})" : '') . ": {$motivo}\n";
        $omitidas++;
        continue;
    }

    foreach ($obra['participantes'] as &$persona) {
        $persona['docente_id'] = $equipo[flacso_publicaciones_clave($persona['nombre'])] ?? 0;
    }
    unset($persona);
    foreach ($obra['instituciones'] as &$institucion) {
        $institucion['convenio_id'] = $convenios[flacso_publicaciones_clave($institucion['nombre'])] ?? 0;
    }
    unset($institucion);
    $ofertas = [];
    foreach ($obra['ofertas'] ?? [] as $slug) {
        $oferta = get_page_by_path($slug, OBJECT, 'oferta-academica');
        if ($oferta) {
            $ofertas[] = (int) $oferta->ID;
        } else {
            $pendientes[] = "No se encontró la oferta «{$slug}» para asociarla.";
        }
    }

    $resena = '';
    if ($entrada && empty($obra['sin_resena'])) {
        $contenido = has_blocks($entrada->post_content) ? $entrada->post_content : wpautop($entrada->post_content);
        $resena = flacso_publicaciones_resumen($contenido, $nombre);
    }
    $metas = array_filter(['subtitulo' => $obra['subtitulo'], 'origen' => $origen] + $obra['campos']);
    foreach (array_keys(FLACSO_Publicaciones_Campos::LISTAS) as $campo) {
        $metas[$campo] = FLACSO_Publicaciones_Campos::lista($campo, $obra[$campo]);
    }
    $metas = array_combine(array_map(static fn(string $campo): string => $prefijo . $campo, array_keys($metas)), $metas);
    if ($portada) {
        $metas['_thumbnail_id'] = $portada;
    }
    // El título SEO pierde el «Libro:» inicial, igual que el título.
    foreach ($origen ? ['title', 'description', 'focus_keyword', 'facebook_title', 'facebook_description', 'facebook_image', 'facebook_image_id', 'twitter_title', 'twitter_description', 'twitter_image', 'twitter_image_id'] : [] as $campo) {
        $valor = get_post_meta($origen, 'rank_math_' . $campo, true);
        if ($valor) {
            $metas['rank_math_' . $campo] = is_string($valor) ? preg_replace('/^Libro:\s*/iu', '', $valor) : $valor;
        }
    }

    if ($resena === '') {
        $pendientes[] = 'Falta la reseña: escribirla antes de publicar.';
    }
    if (preg_match('#https?://(goo\.gl|bit\.ly|tinyurl\.com)/\S*#', $resena, $acortado)) {
        $pendientes[] = "La reseña conserva un enlace acortado: {$acortado[0]}";
    }
    if (empty($metas['rank_math_description'])) {
        $pendientes[] = 'Sin descripción para buscadores: se usará el comienzo de la reseña.';
    }
    if (!$portada) {
        $pendientes[] = 'Portada: se usa la primera página del PDF. Revisar que se vea bien.';
    }
    if (empty($obra['campos']['paginas'])) {
        $pendientes[] = 'Falta la cantidad de páginas según la obra.';
    }

    $id = 0;
    if ($aplicar) {
        $id = wp_insert_post(wp_slash([
            'post_type' => FLACSO_Publicaciones::POST_TYPE,
            'post_status' => 'draft',
            'post_title' => $obra['titulo'],
            'post_name' => sanitize_title($obra['titulo']),
            'post_content' => $resena,
            'post_excerpt' => $entrada ? $entrada->post_excerpt : '',
            'meta_input' => $metas,
        ] + ($entrada ? ['post_date' => $entrada->post_date, 'post_date_gmt' => $entrada->post_date_gmt] : [])), true);
        if (is_wp_error($id)) {
            echo "ERROR {$nombre}: " . $id->get_error_message() . "\n";
            $omitidas++;
            continue;
        }
        foreach ($terminos as $taxonomia => $ids) {
            wp_set_object_terms($id, $ids, $taxonomia);
        }
        wp_set_object_terms($id, $obra['palabras'] ?? [], FLACSO_Publicaciones::PALABRA);
        foreach ($ofertas as $oferta) {
            add_post_meta($id, $prefijo . 'ofertas_asociadas', $oferta);
        }
        FLACSO_Publicaciones::indexar($id);
        if ($origen) {
            update_post_meta($origen, $prefijo . 'migrated_id', $id);
        }
    }
    $creadas++;
    echo ($aplicar ? "CREADA #{$id} " : 'SE CREARÍA ') . $nombre . ($origen ? " (entrada #{$origen})" : ' (sin entrada de origen)') . "\n";
    foreach ($obra['participantes'] as $persona) {
        echo "    {$persona['rol']}: {$persona['nombre']}" . ($persona['docente_id'] ? " (Equipo #{$persona['docente_id']})" : '') . "\n";
    }
    echo '    índice: ' . count($obra['contenidos']) . ' contenidos. Ofertas asociadas: ' . (implode(', ', $ofertas) ?: 'ninguna') . "\n";
    foreach ($pendientes as $pendiente) {
        echo "    PENDIENTE: {$pendiente}\n";
    }
}
echo "\nCANDIDATAS que no se migran:\n";
foreach ($datos['candidatas'] as $candidata) {
    echo "    entrada #{$candidata['entrada']}: {$candidata['titulo']}\n";
}
printf("\nResumen: %d %s, %d omitidas.\n", $creadas, $aplicar ? 'borradores creados' : 'por crear', $omitidas);
