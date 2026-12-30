<?php
/**
 * Script de un solo uso: copia los libros publicados como entradas al tipo Libro, en borrador.
 * La entrada sigue a la vista hasta que se publica su libro; ahí empieza a redirigir.
 *
 * Uso:
 *   wp eval-file migrar-libros.php                        (simulacro, no escribe)
 *   wp eval-file migrar-libros.php apply --user=<admin>   (escribe)
 *
 * Los datos bibliográficos salen de los créditos de cada PDF y, en la 25069, también de la entrada.
 */
// phpcs:disable WordPress.Security.EscapeOutput -- Script de consola: la salida no es HTML.

if (!defined('ABSPATH')) {
    exit;
}

/** Deja solo letras y números en minúscula, para comparar textos. */
function flacso_libros_clave(string $texto): string {
    return (string) preg_replace('/[^a-z0-9]+/', '', strtolower(remove_accents($texto)));
}

/** Contenido de un nodo con negrita, cursiva, enlaces, saltos y listas; sin atributos ni imágenes. */
function flacso_libros_inline(DOMNode $nodo): string {
    $html = '';
    foreach ($nodo->childNodes as $hijo) {
        if ($hijo instanceof DOMText) {
            $html .= htmlspecialchars((string) preg_replace('/\s+/u', ' ', $hijo->data), ENT_NOQUOTES);
        } elseif ($hijo->nodeName === 'br') {
            $html .= '<br>';
        } elseif ($hijo instanceof DOMElement && !in_array($hijo->nodeName, ['style', 'script', 'iframe'], true)) {
            $dentro = flacso_libros_inline($hijo);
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
function flacso_libros_resumen(string $html, string $titulo): string {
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
        $dentro = flacso_libros_inline($nodo);
        // Un salto antes de minúscula corta una oración: viene de copiar el texto de un PDF.
        $dentro = (string) preg_replace('/\s*<br>\s*(?=\p{Ll})/u', ' ', $dentro);
        // «Nombre y Nombre (Comp)» o «Nombre Compiladora», solos o al comienzo de un párrafo.
        $dentro = (string) preg_replace('/^[^<.]{1,120}(\(comps?\.?\)|\scompilador[ae]s?)\s*(<br>\s*)*(?=$|\p{Lu})/iu', '', trim($dentro));
        $dentro = (string) preg_replace('/^(\s*<br>\s*)+|(\s*<br>\s*)+$/', '', $dentro);
        $dentro = (string) preg_replace('/\s*<br>\s*/', '<br>', $dentro);
        $texto = trim(html_entity_decode(strip_tags($dentro), ENT_QUOTES));
        $clave = flacso_libros_clave($texto);
        if (
            $clave === ''
            || str_contains(flacso_libros_clave($titulo), $clave)
            || (mb_strlen($texto) < 80 && preg_match('/^(descarga|consultar el libro)/iu', $texto))
        ) {
            continue;
        }
        $etiqueta = $nodo->nodeName === 'cite' ? 'p' : $nodo->nodeName;
        $bloques[] = "<{$etiqueta}>" . trim($dentro) . "</{$etiqueta}>";
    }
    return implode("\n\n", array_unique(array_filter($bloques)));
}

$flacso = ['editorial' => 'FLACSO Programa Uruguay', 'lugar' => 'Montevideo, Uruguay', 'idioma' => 'Español'];
$primera = ['edicion' => 'Primera edición'];
// Entrada => libro. «pdf» es el id del adjunto o su dirección; «tapa», el adjunto cuando no sirve la primera página del PDF.
$libros = [
    16987 => [
        'titulo' => 'Aportes de los estudios de género a las políticas públicas. 18 años de FLACSO Uruguay',
        'personas' => ['comp' => ['Lena Fontela Kopl', 'Elizabeth Oria Giordan', 'Paula Pereira Ferreyra']],
        'pdf' => 16990,
        'datos' => ['anio' => 2024, 'isbn' => '978-9915-9590-2-3'] + $primera + $flacso,
    ],
    16981 => [
        'titulo' => 'El arte del buen pensar',
        'personas' => ['comp' => ['Silvana Darré', 'Gabriela Salsamendi']],
        'pdf' => 15258,
        'datos' => ['anio' => 2024, 'isbn' => '978-9915-9569-9-2'] + $primera + $flacso,
    ],
    25069 => [
        'titulo' => 'Explotación sexual hacia niñas, niños y adolescentes. Un diagnóstico de los abordajes en Uruguay',
        'personas' => [
            'coord' => ['Ana Gabriela Fernández Saavedra', 'Lena Fontela Kopl'],
            'autor' => ['Magdalena Caccia Lijtenstein', 'Carolina Camilo Zabala', 'Elizabeth Oria Giordan', 'Isabel Pérez de Sierra'],
        ],
        'pdf' => 14981,
        'sin_resumen' => true, // La entrada solo trae créditos.
        'datos' => [
            'anio' => 2023,
            'editorial' => 'FLACSO Uruguay, UNFPA y UNICEF',
            'creditos' => "Revisión: Lucía Vernazza (UNICEF), María Gutiérrez (UNICEF) y Valeria Ramos (UNFPA)\nCorrección de estilo: Ana Gómez\nDiseño gráfico editorial: Carlos Ramón Sanabria\nImpresión: Mastergraf\nImagen de portada: Fernando Lagarde",
        ] + $primera + $flacso,
    ],
    1564 => [
        'titulo' => 'Primera infancia e igualdad de género en las prácticas cotidianas de educación y cuidados',
        'personas' => ['comp' => ['Isabel Pérez de Sierra']],
        'pdf' => 10123,
        'datos' => ['anio' => 2022, 'isbn' => '978-9915-9329-3-4'] + $primera + $flacso,
    ],
    3300 => [
        'titulo' => 'Las tecnologías en (y para) la educación',
        'personas' => ['comp' => ['José Miguel García', 'Sofía García Cabeza']],
        'enlace' => 'https://publicaciones.flacso.edu.uy/index.php/edutic/issue/view/3',
        'tapa' => 3301,
        'datos' => ['anio' => 2020] + $flacso,
    ],
    3231 => [
        'titulo' => 'En la frontera: investigaciones en educación',
        'personas' => ['comp' => ['Silvana Darré', 'Lena Fontela Kopl']],
        'pdf' => 5002,
        'datos' => ['anio' => 2020, 'isbn' => '978-9915-9329-1-0'] + $primera + $flacso,
    ],
    1914 => [
        'titulo' => 'Educación inclusiva, un camino a recorrer',
        'personas' => ['coord' => ['Patricia Mauri', 'Sofía García Cabeza']],
        'pdf' => 'https://flacso.edu.uy/wp-content/uploads/2019/11/Educacion-inclusiva_WEB-1.pdf',
        'tapa' => 1915,
        'datos' => ['anio' => 2019, 'isbn' => '978-9974-8576-9-8'] + $flacso,
    ],
    594 => [
        'titulo' => 'Aportes a las políticas públicas desde la perspectiva de género. 10 años de FLACSO Uruguay',
        'personas' => ['comp' => ['Silvana Darré']],
        'pdf' => 595,
        'tapa' => 597,
        'datos' => ['anio' => 2016, 'isbn' => '978-9974-8576-0-5'] + $primera + $flacso,
    ],
    418 => [
        'titulo' => 'Aula en línea. Rediseño de prácticas educativas para entornos virtuales',
        'personas' => ['comp' => ['Graciela Rabajoli', 'Sofía García Cabeza']],
        'pdf' => 391,
        'datos' => ['anio' => 2018] + $flacso,
    ],
];

$apply = (bool) array_intersect(['apply', '--apply'], (array) ($args ?? []));

if (!class_exists('FLACSO_Libros')) {
    echo "ERROR: el módulo Libros no está activo en este sitio.\n";
    return;
}
// Sin este permiso, wp_insert_post pasa el contenido por kses y puede recortarlo.
if ($apply && !current_user_can('unfiltered_html')) {
    echo "ERROR: para aplicar hay que indicar un administrador con --user=<id|login>.\n";
    return;
}

$equipo = [];
foreach (get_posts(['post_type' => 'docente', 'post_status' => 'publish', 'posts_per_page' => -1]) as $docente) {
    $equipo[flacso_libros_clave($docente->post_title)][] = (int) $docente->ID;
}

$meta = FLACSO_Libros::META_PREFIX;
$creados = 0;
$omitidos = 0;
echo $apply ? "MODO: aplicar\n" : "MODO: simulacro (no se escribe nada)\n";
foreach ($libros as $origen => $libro) {
    $entrada = get_post($origen);
    $pdf = $libro['pdf'] ?? 0;
    $pdf = is_string($pdf) ? attachment_url_to_postid($pdf) : $pdf;
    $tapa = $libro['tapa'] ?? 0;
    $previo = (int) get_post_meta($origen, $meta . 'migrated_id', true);
    $motivo = '';
    if (!$entrada || $entrada->post_type !== 'post' || $entrada->post_status !== 'publish') {
        $motivo = 'la entrada no existe o no está publicada';
    } elseif ($previo && get_post_type($previo) === FLACSO_Libros::POST_TYPE) {
        $motivo = "ya se copió al libro #{$previo}";
    } elseif (isset($libro['pdf']) && (!$pdf || get_post_mime_type($pdf) !== 'application/pdf')) {
        $motivo = 'no se encontró su PDF en la biblioteca de medios';
    } elseif ($tapa && !wp_attachment_is_image($tapa)) {
        $motivo = "la tapa #{$tapa} no es una imagen";
    }
    if ($motivo) {
        echo "OMITIDO #{$origen} {$libro['titulo']}: {$motivo}\n";
        $omitidos++;
        continue;
    }

    $autores = [];
    foreach ($libro['personas'] as $rol => $nombres) {
        foreach ($nombres as $nombre) {
            $perfiles = $equipo[flacso_libros_clave($nombre)] ?? [];
            $autores[] = ['docente_id' => count($perfiles) === 1 ? $perfiles[0] : 0, 'nombre' => $nombre, 'rol' => $rol];
        }
    }
    $contenido = has_blocks($entrada->post_content) ? $entrada->post_content : wpautop($entrada->post_content);
    $resumen = empty($libro['sin_resumen']) ? flacso_libros_resumen($contenido, $libro['titulo']) : '';
    $metas = ['autores' => $autores, 'source_post_id' => $origen] + $libro['datos'];
    $metas += array_filter(['pdf_id' => $pdf, 'enlace' => $libro['enlace'] ?? '']);
    $metas = array_combine(array_map(static fn(string $campo): string => $meta . $campo, array_keys($metas)), $metas);
    if ($tapa) {
        $metas['_thumbnail_id'] = $tapa;
    }

    $id = 0;
    if ($apply) {
        $id = wp_insert_post(wp_slash([
            'post_type' => FLACSO_Libros::POST_TYPE,
            'post_status' => 'draft',
            'post_title' => $libro['titulo'],
            'post_name' => sanitize_title($libro['titulo']),
            'post_content' => $resumen,
            'post_date' => $entrada->post_date,
            'post_date_gmt' => $entrada->post_date_gmt,
            'meta_input' => $metas,
        ]), true);
        if (is_wp_error($id)) {
            echo "ERROR #{$origen} {$libro['titulo']}: " . $id->get_error_message() . "\n";
            $omitidos++;
            continue;
        }
        update_post_meta($origen, $meta . 'migrated_id', $id);
    }
    $creados++;
    printf("%s #%d %s\n", $apply ? "CREADO #{$id} desde" : 'CREARÍA desde', $origen, $libro['titulo']);
    foreach ($autores as $autor) {
        echo '    ' . $autor['rol'] . ': ' . $autor['nombre'] . ($autor['docente_id'] ? " (Equipo #{$autor['docente_id']})" : ' (nombre libre)') . "\n";
    }
    echo $resumen === '' ? "    SIN RESUMEN: hay que escribirlo antes de publicar\n" : '    resumen: ' . mb_substr(wp_strip_all_tags($resumen), 0, 90) . "\n";
}
printf("Resumen: %d %s, %d omitidos.\n", $creados, $apply ? 'borradores creados' : 'por crear', $omitidos);
