<?php
/** Migración a publicaciones: datos de las obras, limpieza de la reseña, simulacro, borradores, duplicados y repetición. */
require __DIR__ . '/support/publicaciones-dobles.php';

const P = '_flacso_publicacion_';
$ruta = dirname(__DIR__) . '/scripts/migrar-publicaciones.php';
function correr(array $args = []): string {
    // Las funciones se declaran una sola vez; lo demás se ejecuta en cada corrida.
    static $codigo;
    $primera = $codigo === null;
    $codigo ??= str_replace('__DIR__', var_export(dirname($GLOBALS['ruta']), true), substr(file_get_contents($GLOBALS['ruta']), strlen('<?php')));
    ob_start();
    (static function (array $args, string $codigo): void { eval($codigo); })($args, $primera ? $codigo : strstr($codigo, "\n\$opciones = "));
    return ob_get_clean();
}
$post = fn(int $id, string $tipo, string $titulo, array $extra = []) => nuevo($id, $tipo, $titulo, $extra);
$pdf = ['mime' => 'application/pdf', 'post_status' => 'inherit', 'vista_previa' => true];
FLACSO_Publicaciones::register();
FLACSO_Publicaciones::install();

// Los datos: nada se pierde al sanear y cada identificador es válido.
$datos = json_decode(file_get_contents(dirname($ruta) . '/datos/publicaciones.json'), true);
$porEntrada = array_column($datos['obras'], null, 'origen');
check([16987, 16981, 25069, 1564, 3300, 3231, 1914, 594, 418, 0], array_keys($porEntrada), 'las diez obras');
$C = 'FLACSO_Publicaciones_Campos';
foreach ($datos['obras'] as $obra) {
    check([], array_diff_key($obra['campos'], $C::SIMPLES), "{$obra['titulo']}: campos conocidos");
    foreach ($obra['campos'] as $campo => $valor) { check($valor, $C::valor($C::SIMPLES[$campo][1], $valor), "{$obra['titulo']}: $campo válido"); }
    foreach (['participantes', 'instituciones', 'contenidos'] as $campo) {
        $limpias = $C::lista($campo, $obra[$campo]);
        check(count($obra[$campo]), count($limpias), "{$obra['titulo']}: $campo completos");
        foreach ($obra[$campo] as $i => $fila) { check($fila, array_intersect_key($limpias[$i], $fila), "{$obra['titulo']}: $campo, fila $i"); }
    }
    $paginas = array_map('intval', array_filter(array_column($obra['contenidos'], 'pagina_inicio')));
    $ordenadas = $paginas; sort($ordenadas);
    check($ordenadas, $paginas, "{$obra['titulo']}: índice en orden de página");
}

$entradas = array_filter(array_keys($porEntrada));
foreach ($entradas as $id) { $post($id, 'post', "Entrada $id", ['post_content' => "Texto de la entrada $id con barra \\ y \"comillas\".", 'post_excerpt' => $id === 418 ? 'Extracto propio' : '']); }
foreach ([16990, 15258, 14981, 10123, 5002, 595, 391, 9000] as $id) { $post($id, 'attachment', 'pdf', $pdf); }
$post(1920, 'attachment', 'pdf', $pdf + ['url' => 'https://flacso.edu.uy/wp-content/uploads/2019/11/Educacion-inclusiva_WEB-1.pdf']);
foreach ([3301, 1915, 597] as $id) { $post($id, 'attachment', 'tapa', ['mime' => 'image/jpeg', 'post_status' => 'inherit']); }
$post(50, 'docente', 'Silvana Darre'); $post(51, 'docente', 'Sofía García Cabeza', ['post_status' => 'draft']);
$post(52, 'docente', 'Lena Fontela Kopl'); $post(53, 'docente', 'Lena Fontela Kopl');
$post(60, 'convenio', 'UNICEF');
foreach (['maestria-en-genero' => 70, 'maestria-educacion-sociedad-politica' => 71, 'especializacion-en-analisis-produccion-y-edicion-de-textos' => 72] as $slug => $id) { $post($id, 'oferta-academica', $slug, ['post_name' => $slug]); }
$meta[16987]['rank_math_title'] = ['Libro: Aportes'] ; $meta[16987]['rank_math_description'] = ['Descripción con "comillas"']; $meta[16987]['rank_math_canonical_url'] = ['https://vieja.test'];
$respaldo = tempnam(sys_get_temp_dir(), 'pub'); file_put_contents($respaldo, 'x');
$aplicar = ['apply', 'antologia=9000', "respaldo=$respaldo"];

// Simulacro y requisitos para aplicar.
$foto = fn() => serialize([$GLOBALS['posts'], $GLOBALS['meta'], $GLOBALS['relaciones']]);
$antes = $foto();
$salida = correr();
check(true, str_contains($salida, 'simulacro') && str_contains($salida, 'Resumen: 9 por crear, 1 omitidas.') && str_contains($salida, 'falta indicar su PDF con antologia=<id>'), 'el simulacro anuncia nueve y pide el PDF de la Antología');
check(true, str_contains(correr(['--antologia=9000']), 'Resumen: 10 por crear, 0 omitidas.'), 'con el PDF, las diez');
check(5, preg_match_all('/^    entrada #/m', $salida), 'lista las cinco candidatas');
$can = false; check(true, str_contains(correr($aplicar), 'administrador'), 'aplicar exige administrador'); $can = true;
check(true, str_contains(correr(['apply', 'antologia=9000']), 'ERROR: para aplicar hay que indicar un respaldo'), 'aplicar exige un respaldo');
touch($respaldo, time() - 90000); check(true, str_contains(correr($aplicar), 'últimas 24 horas'), 'un respaldo viejo no alcanza');
file_put_contents($respaldo, ''); check(true, str_contains(correr($aplicar), 'ERROR'), 'un respaldo vacío no alcanza');
file_put_contents($respaldo, 'x'); clearstatcache();
check($antes, $foto(), 'nada de lo anterior escribe');

// Limpieza de la reseña.
$r = 'flacso_publicaciones_resumen';
$t = 'Aportes desde la perspectiva de género. 10 años';
check("<p>Uno</p>\n\n<p>Dos</p>", $r('<p class="x" style="y">Uno</p><p> </p><p>&nbsp;</p><p><img src="a.jpg"></p><p>Dos</p>', $t), 'quita atributos, vacíos e imágenes');
check('<p>Uno</p>', $r('<p>Uno</p><p>Uno</p>', $t), 'quita párrafos repetidos');
check('<p>Uno</p>', $r('<h2>APORTES DESDE LA PERSPECTIVA<br>DE GÉNERO</h2><p>10 años</p><p>Uno</p>', $t), 'quita el título y el subtítulo');
check('<p>Uno</p>', $r('<p><a href="https://x.test/a.pdf"><strong>DESCARGAR LIBRO</strong></a></p><p>Descarga el libro <a href="https://goo.gl/x"><strong>AQUÍ</strong></a>.</p><p>Uno</p><div><a href="/a.pdf">Descargar</a></div>', $t), 'quita los botones de descarga');
check('<p>Uno.</p>', $r('<p>Uno. <strong><a href="https://x.test/">Consultar el libro y descargar</a></strong></p>', $t), 'quita el enlace de descarga dentro de un párrafo');
$largo = 'Descargar un libro no alcanza: ' . str_repeat('leerlo en grupo cambia la experiencia ', 3) . 'siempre.';
check("<p>$largo</p>", $r("<p>$largo</p>", $t), 'un párrafo largo que empieza parecido se conserva');
check('<p>Este libro.</p>', $r('<p>Ana y Luz (Comp)<br><br>Este libro.</p>', $t), 'quita la compilación al comienzo');
check('', $r('<p>Silvana Darré Compiladora</p>', $t), 'quita la línea de compilación');
check('<p>La compiladora eligió ocho textos.</p>', $r('<p>La compiladora eligió ocho textos.</p>', $t), 'no recorta una oración que menciona a la compiladora');
check('<p>sobre la realidad de la pobreza.<br>El curso</p>', $r("<p>sobre la realidad<br />\nde la pobreza.<br />\nEl curso</p>", $t), 'une oraciones cortadas y conserva los saltos reales');
check('<p>Ve <a href="https://x.test/?a=1&amp;b=2">la nota</a>, <em>en serio</em> &amp; ya</p>', $r('<p>Ve <a href="https://x.test/?a=1&amp;b=2" target="_blank" onclick="x()">la nota</a>, <span><i>en serio</i></span> &amp; ya</p>', $t), 'conserva enlaces y énfasis');
check('<p>Zona &lt;b&gt;</p>', $r('<p>Zona &lt;b&gt;<script>x()</script><style>p{}</style></p>', $t), 'conserva el escape y quita scripts');
check('<ul><li>Uno</li><li>Dos</li></ul>', $r('<ul class="z"><li><p>Uno</p></li><li>Dos</li></ul>', $t), 'conserva listas sin duplicar sus párrafos');
check("<p>Texto</p>\n\n<p>Ana Ruiz<br>Directora</p>", $r('<blockquote><p>Texto</p><cite>Ana Ruiz<br>Directora</cite></blockquote>', $t), 'conserva la firma de una cita');
check("<p>Video:</p>\n\nhttps://www.youtube.com/watch?v=UU", $r("<p>Video:</p><figure class=\"wp-block-embed\"><div class=\"wp-block-embed__wrapper\">\nhttps://www.youtube.com/watch?v=UU\n</div><figcaption>Pie</figcaption></figure>", $t), 'conserva un video como dirección en su línea');
check('', $r('', $t), 'entrada vacía');

// Aplicar, con problemas en cuatro obras y un duplicado.
unset($posts[5002]); $posts[597]->mime = 'application/pdf'; $posts[418]->post_status = 'draft';
$post(8000, 'publicacion', 'Otro título', ['post_status' => 'trash']); $meta[8000][P . 'isbn'] = ['9789915932934'];
$falla = 2;
$salida = correr($aplicar);
check(true, str_contains($salida, 'Resumen: 5 borradores creados, 5 omitidas.'), 'omite lo que no puede cargar bien');
foreach (['En la frontera' => 'no se encontró su PDF', '10 años' => 'no es una imagen', 'Aula en línea' => 'no está publicada', 'El arte del buen pensar' => 'fallo simulado', 'Primera infancia' => 'POSIBLE DUPLICADO de la publicación #8000'] as $titulo => $motivo) {
    check(1, preg_match('/^(OMITIDA|ERROR) .*' . preg_quote($titulo, '/') . '.*' . preg_quote($motivo, '/') . '/m', $salida), "explica por qué omite «{$titulo}»");
}
check([], $meta[16981] ?? [], 'si WordPress falla, la entrada no queda enlazada');
$ficha = fn(int $entrada) => (int) FLACSO_Publicaciones::meta($entrada, 'migrated_id');
$dato = fn(int $entrada, string $campo) => FLACSO_Publicaciones::meta($ficha($entrada), $campo);
$id = $ficha(16987);
check(['publicacion', 'draft', '2020-01-02 03:04:05', 'Aportes de los estudios de género a las políticas públicas', 'aportes-de-los-estudios-de-genero-a-las-politicas-publicas'], [$posts[$id]->post_type, $posts[$id]->post_status, $posts[$id]->post_date, $posts[$id]->post_title, $posts[$id]->post_name], 'borrador con la fecha de la entrada');
check('<p>Texto de la entrada 16987 con barra \\ y "comillas".</p>', $posts[$id]->post_content, 'el texto conserva barras y comillas');
check([16987, '18 años de FLACSO Uruguay', 2024, '978-9915-9590-2-3', 2024, 11], [$dato(16987, 'origen'), $dato(16987, 'subtitulo'), $dato(16987, 'anio_publicacion'), $dato(16987, 'isbn'), $dato(16987, 'orden'), count($dato(16987, 'contenidos'))], 'guarda datos, índice y año de orden');
check([['libro'], ['genero', 'politicas-publicas'], [70]], [$relaciones[$id]['tipo_publicacion'], $relaciones[$id]['area_publicacion'], get_post_meta($id, P . 'ofertas_asociadas')], 'tipo, áreas y oferta');
check(['Aportes', 'Descripción con "comillas"', ''], [get_post_meta($id, 'rank_math_title', true), get_post_meta($id, 'rank_math_description', true), get_post_meta($id, 'rank_math_canonical_url', true)], 'copia el SEO sin «Libro:» ni la dirección canónica vieja');
check([0, 0, 0], array_slice(array_column($dato(16987, 'participantes'), 'docente_id'), 0, 3), 'dos perfiles iguales no se eligen al azar');
check([16990, true], [$dato(16987, 'recursos')[0]['archivo_id'], $dato(16987, 'recursos')[0]['principal']], 'PDF directo como recurso principal');
check(['', [0, 0, 60]], [$posts[$ficha(25069)]->post_content, array_column($dato(25069, 'instituciones'), 'convenio_id')], 'los créditos no pasan a la reseña; el convenio se asocia por nombre exacto');
check([3301, 'https://publicaciones.flacso.edu.uy/index.php/edutic/issue/view/3', 0], [get_post_thumbnail_id($ficha(3300)), $dato(3300, 'recursos')[0]['url'], $dato(3300, 'participantes')[1]['docente_id']], 'obra con enlace y portada; un perfil en borrador no se usa');
check(1920, $dato(1914, 'recursos')[0]['archivo_id'], 'resuelve el PDF por su dirección');
$antologia = max(array_keys($posts));
check(['Antología de ensayos', 'draft', 9000, 8, [72]], [$posts[$antologia]->post_title, $posts[$antologia]->post_status, FLACSO_Publicaciones::meta($antologia, 'recursos')[0]['archivo_id'], count($relaciones[$antologia]['palabra_clave']), get_post_meta($antologia, P . 'ofertas_asociadas')], 'Antología con su PDF, palabras clave y oferta');
check(true, str_contains(FLACSO_Publicaciones::meta($antologia, 'indice'), 'analisis del discurso'), 'las palabras clave entran al buscador');
foreach ($entradas as $e) { check(['post', "Entrada $e"], [$posts[$e]->post_type, $posts[$e]->post_title], "la entrada $e no cambia"); }

// Repetir.
unset($posts[8000], $meta[8000]); $post(5002, 'attachment', 'pdf', $pdf); $posts[597]->mime = 'image/jpeg'; $posts[418]->post_status = 'publish'; $falla = 0;
check(true, str_contains($salida = correr($aplicar), 'Resumen: 5 borradores creados, 5 omitidas.'), 'la segunda corrida completa lo que faltaba');
check(true, str_contains($salida, 'Antología de ensayos. Oralidad, lectura y escritura en contextos diversos: POSIBLE DUPLICADO'), 'la Antología no se repite aunque no tenga entrada');
check([50, 'Extracto propio'], [$dato(16981, 'participantes')[0]['docente_id'], $posts[$ficha(418)]->post_excerpt], 'enlaza a Equipo sin mirar tildes y conserva el extracto');
$antes = $foto();
check(true, str_contains(correr($aplicar), 'Resumen: 0 borradores creados, 10 omitidas.'), 'la tercera no crea nada');
check($antes, $foto(), 'repetir no duplica');
unlink($respaldo);

echo "OK migración de publicaciones\n";
