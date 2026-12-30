<?php
/**
 * Migración de entradas a libros: limpieza del resumen, simulacro sin escrituras, borradores y repetición.
 * Los dobles imitan a WordPress: wp_insert_post y update_post_meta quitan las barras.
 */
define('ABSPATH', __DIR__ . '/');
class WP_Error { public function get_error_message() { return 'fallo simulado'; } }
final class FLACSO_Libros { public const POST_TYPE = 'libro'; public const META_PREFIX = '_flacso_libro_'; }

$posts = $meta = [];
$puede = true;
$falla = 0;
function remove_accents($v) { return strtr($v, ['Á' => 'A', 'É' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ú' => 'U', 'Ñ' => 'N', 'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ñ' => 'n']); }
function esc_url($u) { return preg_match('#^(https?://|/)#', $u) ? htmlspecialchars($u, ENT_QUOTES) : ''; }
function sanitize_title($t) { return trim(preg_replace('/[^a-z0-9]+/', '-', strtolower(remove_accents($t))), '-'); }
function wp_strip_all_tags($t) { return trim(strip_tags($t)); }
function wp_slash($v) { return is_array($v) ? array_map('wp_slash', $v) : (is_string($v) ? addslashes($v) : $v); }
function wp_unslash($v) { return is_array($v) ? array_map('wp_unslash', $v) : (is_string($v) ? stripslashes($v) : $v); }
function current_user_can($c) { return $c === 'unfiltered_html' && $GLOBALS['puede']; }
function get_post($id) { return $GLOBALS['posts'][$id] ?? null; }
function get_post_type($id) { return $GLOBALS['posts'][$id]->post_type ?? false; }
function get_post_mime_type($id) { return $GLOBALS['posts'][$id]->mime ?? false; }
function wp_attachment_is_image($id) { return str_starts_with((string) get_post_mime_type($id), 'image/'); }
function attachment_url_to_postid($u) { return str_ends_with($u, '/2019/11/Educacion-inclusiva_WEB-1.pdf') ? 1920 : 0; }
function get_post_meta($id, $k, $s) { return $GLOBALS['meta'][$id][$k] ?? ''; }
function update_post_meta($id, $k, $v) { $GLOBALS['meta'][$id][$k] = wp_unslash($v); }
function get_posts($a) { return array_values(array_filter($GLOBALS['posts'], fn($p) => $p->post_type === $a['post_type'] && $p->post_status === $a['post_status'])); }
function has_blocks($c) { return str_contains($c, '<!-- wp:'); }
function wpautop($c) { return '<p>' . preg_replace('/\n\n+/', "</p>\n<p>", $c) . '</p>'; }
function is_wp_error($v) { return $v instanceof WP_Error; }
function wp_insert_post($a, $e = false) {
    if ($GLOBALS['falla']-- === 1) { return new WP_Error(); }
    $a = wp_unslash(array_diff_key($a, ['meta_input' => 1])) + ['meta_input' => $a['meta_input']];
    $id = max(array_keys($GLOBALS['posts'])) + 1;
    foreach ($a['meta_input'] as $k => $v) { update_post_meta($id, $k, $v); }
    $GLOBALS['posts'][$id] = (object) $a;
    return $id;
}

function check($esperado, $real, string $caso): void {
    if ($esperado !== $real) {
        fwrite(STDERR, "FAIL: $caso\n  esperado: " . var_export($esperado, true) . "\n  real:     " . var_export($real, true) . "\n");
        exit(1);
    }
}
function correr(array $args = []): string {
    // Las funciones se declaran una sola vez; lo demás se ejecuta en cada corrida.
    static $codigo;
    $primera = $codigo === null;
    $codigo ??= substr(file_get_contents(dirname(__DIR__) . '/scripts/migrar-libros.php'), strlen('<?php'));
    $parte = $primera ? $codigo : strstr($codigo, "\n\$flacso = ");
    ob_start();
    (static function (array $args, string $codigo): void { eval($codigo); })($args, $parte);
    return ob_get_clean();
}
$post = function (int $id, string $tipo, string $titulo, array $extra = []): void {
    $GLOBALS['posts'][$id] = (object) ($extra + ['ID' => $id, 'post_type' => $tipo, 'post_title' => $titulo, 'post_status' => 'publish', 'post_content' => '', 'post_date' => '2020-01-02 03:04:05', 'post_date_gmt' => '2020-01-02 06:04:05']);
};

$entradas = [16987, 16981, 25069, 1564, 3300, 3231, 1914, 594, 418];
foreach ($entradas as $id) { $post($id, 'post', "Entrada $id", ['post_content' => "Texto de la entrada $id con barra \\ y \"comillas\"."]); }
foreach ([16990, 15258, 14981, 10123, 5002, 1920, 595, 391] as $id) { $post($id, 'attachment', 'pdf', ['mime' => 'application/pdf', 'post_status' => 'inherit']); }
foreach ([3301, 1915, 597] as $id) { $post($id, 'attachment', 'tapa', ['mime' => 'image/jpeg', 'post_status' => 'inherit']); }
$post(50, 'docente', 'Silvana Darre');
$post(51, 'docente', 'Sofía García Cabeza', ['post_status' => 'draft']);
$post(52, 'docente', 'Lena Fontela Kopl'); $post(53, 'docente', 'Lena Fontela Kopl');

// Simulacro.
$antes = serialize([$posts, $meta]);
$salida = correr();
check($antes, serialize([$posts, $meta]), 'el simulacro no escribe');
check(true, str_contains($salida, 'simulacro') && str_contains($salida, 'Resumen: 9 por crear, 0 omitidos.'), 'el simulacro anuncia los 9');
$puede = false;
check(true, str_starts_with(correr(['apply']), 'ERROR'), 'aplicar exige administrador');
check($antes, serialize([$posts, $meta]), 'sin permiso no escribe');
$puede = true;

// Resumen.
$r = 'flacso_libros_resumen';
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
check('<p>a &lt;b&gt;</p>', $r('<p>a &lt;b&gt;<script>x()</script><style>p{}</style></p>', $t), 'conserva el escape y quita scripts');
check('<ul><li>Uno</li><li>Dos</li></ul>', $r('<ul class="z"><li><p>Uno</p></li><li>Dos</li></ul>', $t), 'conserva listas sin duplicar sus párrafos');
check("<p>Texto</p>\n\n<p>Ana Ruiz<br>Directora</p>", $r('<blockquote><p>Texto</p><cite>Ana Ruiz<br>Directora</cite></blockquote>', $t), 'conserva la firma de una cita');
check("<p>Video:</p>\n\nhttps://www.youtube.com/watch?v=UU", $r("<p>Video:</p><figure class=\"wp-block-embed\"><div class=\"wp-block-embed__wrapper\">\nhttps://www.youtube.com/watch?v=UU\n</div><figcaption>Pie</figcaption></figure>", $t), 'conserva un video como dirección en su línea');
check('', $r('', $t), 'entrada vacía');

// Aplicar.
unset($posts[5002]); $posts[597]->mime = 'application/pdf'; $posts[418]->post_status = 'draft'; $falla = 2;
$salida = correr(['apply']);
check(true, str_contains($salida, 'Resumen: 5 borradores creados, 4 omitidos.'), 'omite sin PDF, tapa inválida, entrada en borrador y error de WordPress');
foreach (['#3231 ' => 'no se encontró su PDF', '#594 ' => 'no es una imagen', '#418 ' => 'no está publicada', '#16981 ' => 'fallo simulado'] as $id => $motivo) {
    check(1, preg_match('/^(OMITIDO|ERROR) ' . $id . '.*' . $motivo . '/m', $salida), "explica por qué omite $id");
}
check(false, isset($meta[16981]), 'si WordPress falla, la entrada no queda enlazada');
$nuevo = $meta[16987]['_flacso_libro_migrated_id'];
$libro = $posts[$nuevo];
check(['libro', 'draft', '2020-01-02 03:04:05', '2020-01-02 06:04:05', 'aportes-de-los-estudios-de-genero-a-las-politicas-publicas-18-anos-de-flacso-uruguay'], [$libro->post_type, $libro->post_status, $libro->post_date, $libro->post_date_gmt, $libro->post_name], 'crea un borrador con la fecha de la entrada');
check('<p>Texto de la entrada 16987 con barra \\ y "comillas".</p>', $libro->post_content, 'el texto conserva barras y comillas');
check([16987, 16990, 2024, '978-9915-9590-2-3'], [$meta[$nuevo]['_flacso_libro_source_post_id'], $meta[$nuevo]['_flacso_libro_pdf_id'], $meta[$nuevo]['_flacso_libro_anio'], $meta[$nuevo]['_flacso_libro_isbn']], 'guarda los datos');
check([0, 0, 0], array_column($meta[$nuevo]['_flacso_libro_autores'], 'docente_id'), 'dos perfiles con el mismo nombre no se eligen al azar');
$explotacion = $meta[25069]['_flacso_libro_migrated_id'];
check(['', 5], [$posts[$explotacion]->post_content, substr_count($meta[$explotacion]['_flacso_libro_creditos'], ':')], 'los créditos de la 25069 van a su campo, no al resumen');
$tecno = $meta[3300]['_flacso_libro_migrated_id'];
check([false, 3301, 'https://publicaciones.flacso.edu.uy/index.php/edutic/issue/view/3', 0], [isset($meta[$tecno]['_flacso_libro_pdf_id']), $meta[$tecno]['_thumbnail_id'], $meta[$tecno]['_flacso_libro_enlace'], $meta[$tecno]['_flacso_libro_autores'][1]['docente_id']], 'libro con enlace y tapa; un perfil en borrador no se usa');
check(1920, $meta[$meta[1914]['_flacso_libro_migrated_id']]['_flacso_libro_pdf_id'], 'resuelve el PDF por su dirección');

// Repetir.
$post(5002, 'attachment', 'pdf', ['mime' => 'application/pdf']); $posts[597]->mime = 'image/jpeg'; $posts[418]->post_status = 'publish'; $falla = 0;
$salida = correr(['apply']);
check(true, str_contains($salida, 'Resumen: 4 borradores creados, 5 omitidos.'), 'la segunda corrida solo completa lo que faltaba');
check(50, $meta[$meta[16981]['_flacso_libro_migrated_id']]['_flacso_libro_autores'][0]['docente_id'], 'enlaza a Equipo sin mirar tildes');
$antes = serialize([$posts, $meta]);
check(true, str_contains(correr(['apply']), 'Resumen: 0 borradores creados, 9 omitidos.'), 'la tercera no crea nada');
check($antes, serialize([$posts, $meta]), 'repetir no duplica');

echo "OK migración de libros\n";
