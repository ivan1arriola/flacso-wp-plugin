<?php
/**
 * Tipo Libro: autores, campos, validación al publicar, lectura para el tema y redirecciones.
 * Los dobles imitan a WordPress: wp_update_post vuelve a disparar save_post_libro y update_post_meta quita barras.
 */
define('ABSPATH', __DIR__ . '/');
define('MINUTE_IN_SECONDS', 60);

#[AllowDynamicProperties]
class WP_Post { public $ID = 0; public $post_type = 'libro'; public $post_status = 'draft'; public $post_title = ''; public function __construct(array $d = []) { foreach ($d as $k => $v) { $this->$k = $v; } } }
class WP_Error {}
class Salida extends Exception {}

$hooks = $posts = $meta = $transients = $options = $types = [];
$can = $nonce = $admin = true;
$vista = ['tipo' => '', 'id' => 0, 'feed' => false, 'preview' => false];
$categoria = true;
$flushes = 0;

function add_action($h, $c, $p = 10, $n = 1) { $GLOBALS['hooks'][$h][$p][] = $c; }
function add_filter(...$a) { add_action(...$a); }
function __($t) { return $t; }
function esc_html__($t) { return htmlspecialchars($t, ENT_QUOTES); }
function esc_html_e($t) { echo esc_html__($t); }
function esc_attr_e($t) { echo esc_html__($t); }
function esc_html($t) { return htmlspecialchars((string) $t, ENT_QUOTES); }
function esc_attr($t) { return esc_html($t); }
function esc_url($t) { return esc_html($t); }
function esc_url_raw($u, $p = null) { $u = trim((string) $u); return preg_match('#^(' . implode('|', $p ?? ['http', 'https', 'ftp']) . ')://#', $u) ? $u : ''; }
function absint($v) { return abs((int) $v); }
function wp_unslash($v) { return is_array($v) ? array_map('wp_unslash', $v) : (is_string($v) ? stripslashes($v) : $v); }
function wp_slash($v) { return is_array($v) ? array_map('wp_slash', $v) : (is_string($v) ? addslashes($v) : $v); }
function sanitize_text_field($v) { return is_scalar($v) ? trim(preg_replace('/\s+/', ' ', strip_tags((string) $v))) : ''; }
function sanitize_textarea_field($v) { return is_scalar($v) ? trim(strip_tags((string) $v)) : ''; }
function esc_textarea($t) { return esc_html($t); }
function sanitize_key($v) { return is_scalar($v) ? preg_replace('/[^a-z0-9_\-]/', '', strtolower((string) $v)) : ''; }
function wp_strip_all_tags($v) { return trim(strip_tags((string) $v)); }
function remove_accents($v) { return strtr($v, ['Á' => 'A', 'É' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ú' => 'U', 'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ñ' => 'n']); }
function register_post_type($t, $a) { $GLOBALS['types'][$t] = $a; }
function get_post_type($id) { return isset($GLOBALS['posts'][$id]) ? $GLOBALS['posts'][$id]->post_type : false; }
function get_post_status($id) { return isset($GLOBALS['posts'][$id]) ? $GLOBALS['posts'][$id]->post_status : false; }
function get_the_title($id) { return $GLOBALS['posts'][$id]->post_title ?? ''; }
function get_post_field($f, $id) { return $GLOBALS['posts'][$id]->$f ?? ''; }
function get_permalink($id) { return "https://x.test/?p=$id"; }
function get_post_meta($id, $k, $s = false) { return $GLOBALS['meta'][$id][$k] ?? ''; }
function update_post_meta($id, $k, $v) { $GLOBALS['meta'][$id][$k] = wp_unslash($v); }
function delete_post_meta($id, $k) { unset($GLOBALS['meta'][$id][$k]); }
function get_post_mime_type($id) { return $GLOBALS['posts'][$id]->mime ?? false; }
function wp_basename($v) { return basename($v); }
function wp_get_attachment_url($id) { return isset($GLOBALS['posts'][$id]) ? "https://x.test/$id.pdf" : false; }
function wp_get_attachment_metadata($id) { return $GLOBALS['posts'][$id]->data ?? false; }
function get_attached_file($id) { return '/no/existe'; }
function wp_get_attachment_image_src($id, $s) { return !empty($GLOBALS['posts'][$id]->vista_previa) ? ['u', 1, 1, true] : false; }
function size_format($b, $d = 0) { return number_format($b / 1048576, $d, ',', '') . ' MB'; }
function get_post_thumbnail_id($id) { return $GLOBALS['meta'][$id]['_thumbnail_id'] ?? 0; }
function get_the_post_thumbnail($id) { return ''; }
function get_posts($a) {
    $r = array_filter($GLOBALS['posts'], fn($p) => $p->post_type === $a['post_type'] && $p->post_status === ($a['post_status'] ?? 'publish'));
    $n = $a['posts_per_page'] ?? $a['numberposts'] ?? 5;
    $r = $n === -1 ? $r : array_slice($r, 0, $n, true);
    return ($a['fields'] ?? '') === 'ids' ? array_keys($r) : array_values($r);
}
function wp_verify_nonce(...$a) { return $GLOBALS['nonce']; }
function wp_nonce_field(...$a) { echo '<nonce>'; }
function current_user_can(...$a) { return $GLOBALS['can']; }
function get_current_user_id() { return 9; }
function wp_is_post_revision($id) { return false; }
function wp_is_post_autosave($id) { return false; }
function set_transient($k, $v, $t) { $GLOBALS['transients'][$k] = $v; }
function get_transient($k) { return $GLOBALS['transients'][$k] ?? false; }
function delete_transient($k) { unset($GLOBALS['transients'][$k]); }
function get_option($k, $d = false) { return $GLOBALS['options'][$k] ?? $d; }
function update_option($k, $v, $a = null) { $GLOBALS['options'][$k] = $v; }
function flush_rewrite_rules($h = true) { $GLOBALS['flushes']++; }
function flacso_is_maintenance_request() { return $GLOBALS['admin']; }
function current_time($f) { return date($f); }
function selected($a, $b, $e = true) { $r = (string) $a === (string) $b ? " selected='selected'" : ''; if ($e) { echo $r; } return $r; }
function wp_update_post($a) { $p = $GLOBALS['posts'][$a['ID']]; $p->post_status = $a['post_status']; disparar($p); }
function is_feed() { return $GLOBALS['vista']['feed']; }
function is_preview() { return $GLOBALS['vista']['preview']; }
function is_singular($t) { return $GLOBALS['vista']['tipo'] === "ficha-$t"; }
function is_category($c) { return $GLOBALS['vista']['tipo'] === "categoria-$c"; }
function is_post_type_archive($t) { return $GLOBALS['vista']['tipo'] === "archivo-$t"; }
function get_queried_object_id() { return $GLOBALS['vista']['id']; }
function get_post_type_archive_link($t) { return "https://x.test/libros/"; }
function get_term_link($s, $t) { return $GLOBALS['categoria'] ? "https://x.test/categoria/$s/" : new WP_Error(); }
function is_wp_error($v) { return $v instanceof WP_Error; }
function wp_safe_redirect($u, $c = 302) { throw new Salida("$c $u"); }

function check($esperado, $real, $mensaje) {
    if ($esperado !== $real) { fwrite(STDERR, "FAIL: $mensaje\n  esperado: " . var_export($esperado, true) . "\n  real:     " . var_export($real, true) . "\n"); exit(1); }
}
function disparar($post) {
    $por = $GLOBALS['hooks']['save_post_libro'] ?? [];
    ksort($por);
    foreach (array_merge(...$por) as $c) { $c($post->ID, $post); }
}
function nuevo(int $id, string $tipo, string $titulo, string $estado = 'publish', array $extra = []) {
    $GLOBALS['posts'][$id] = new WP_Post(['ID' => $id, 'post_type' => $tipo, 'post_title' => $titulo, 'post_status' => $estado] + $extra);
}
/** Guarda como el editor: $_POST llega con barras. */
function guardar(int $id, array $campos, string $estado = 'draft') {
    $GLOBALS['transients'] = [];
    $GLOBALS['posts'][$id]->post_status = $estado;
    $_POST = wp_slash($campos) + ['flacso_libro_nonce' => 'n'];
    disparar($GLOBALS['posts'][$id]);
    $_POST = [];
    return $GLOBALS['posts'][$id]->post_status;
}
function aviso() { return (string) ($GLOBALS['transients']['flacso_libro_aviso_9'] ?? ''); }
function autores(array ...$filas) {
    return ['libro_autor_docente' => array_column($filas, 0), 'libro_autor_nombre' => array_column($filas, 1), 'libro_autor_rol' => array_column($filas, 2)];
}

$raiz = dirname(__DIR__);
require $raiz . '/modules/libros/includes/class-flacso-libros.php';
require $raiz . '/modules/libros/includes/class-flacso-libros-admin.php';
FLACSO_Libros::init();
FLACSO_Libros_Admin::init();

// Registro.
FLACSO_Libros::register_post_type();
$tipo = $types['libro'];
check(['libros', ['slug' => 'libros', 'with_front' => false], true, false], [$tipo['has_archive'], $tipo['rewrite'], $tipo['public'], $tipo['show_in_rest']], 'direcciones en /libros/ y editor clásico');
check(['title', 'editor', 'thumbnail', 'revisions'], $tipo['supports'], 'título, resumen y portada son los de WordPress');
$admin = false; FLACSO_Libros::maybe_flush_rewrite_rules(); check(0, $flushes, 'una visita pública no regenera las reglas');
$admin = true; FLACSO_Libros::maybe_flush_rewrite_rules(); FLACSO_Libros::maybe_flush_rewrite_rules(); check(1, $flushes, 'las reglas se regeneran una sola vez');
check(true, str_contains(file_get_contents($raiz . '/flacso-uruguay.php'), "load_module('libros')"), 'el plugin carga el módulo');

// Datos.
nuevo(1, 'docente', 'Silvana Darré');
nuevo(2, 'docente', 'Lena Fontela Kopl');
nuevo(3, 'docente', 'Perfil Oculto', 'draft');
nuevo(4, 'page', 'No es docente');
nuevo(50, 'attachment', 'pdf', 'inherit', ['mime' => 'application/pdf', 'data' => ['filesize' => 1442973], 'vista_previa' => true]);
nuevo(51, 'attachment', 'foto', 'inherit', ['mime' => 'image/png', 'vista_previa' => true]);
nuevo(52, 'attachment', 'pdf sin vista', 'inherit', ['mime' => 'application/pdf']);
nuevo(100, 'libro', 'El arte del buen pensar', 'draft');
$completo = autores([1, '', 'comp']) + ['libro_pdf_id' => '50'];

// Autores: qué se guarda.
guardar(100, autores([1, 'se ignora', 'comp'], ['', '  Ana "Nani" O\'Neill ', 'autor'], ['', '   ', 'coord'], [4, 'Con id ajeno', 'inventado'], [999, '', 'comp'], [3, '', 'coord']));
check([
    ['docente_id' => 1, 'nombre' => 'Silvana Darré', 'rol' => 'comp'],
    ['docente_id' => 0, 'nombre' => 'Ana "Nani" O\'Neill', 'rol' => 'autor'],
    ['docente_id' => 0, 'nombre' => 'Con id ajeno', 'rol' => 'autor'],
    ['docente_id' => 3, 'nombre' => 'Perfil Oculto', 'rol' => 'coord'],
], $meta[100]['_flacso_libro_autores'], 'autores: orden, nombre libre, filas vacías, id que no es de Equipo y rol inválido');
guardar(100, ['libro_autor_docente' => 'x', 'libro_autor_nombre' => [['a']]]);
check(false, isset($meta[100]['_flacso_libro_autores']), 'una entrada mal formada no guarda autores ni rompe');

// Firma.
$firma = function (array $filas, bool $enlaces = false) { guardar(100, autores(...$filas)); return FLACSO_Libros::firma(100, $enlaces); };
check('', $firma([]), 'sin autores no hay firma');
check('Ana', $firma([[0, 'Ana', 'autor']]), 'autoría sin etiqueta');
check('Ana (comp.)', $firma([[0, 'Ana', 'comp']]), 'una compiladora');
check('Ana y Luz (comps.)', $firma([[0, 'Ana', 'comp'], [0, 'Luz', 'comp']]), 'dos compiladoras');
check('Ana, Luz y Eva (coords.)', $firma([[0, 'Ana', 'coord'], [0, 'Luz', 'coord'], [0, 'Eva', 'coord']]), 'tres coordinadoras');
check('Ana (coord.)', $firma([[0, 'Luz', 'autor'], [0, 'Ana', 'coord'], [0, 'Eva', 'autor']]), 'quien coordina firma antes que las autoras');
check('Ana (coord.); Luz (comp.)', $firma([[0, 'Ana', 'coord'], [0, 'Luz', 'comp']]), 'coordinación y compilación, en el orden cargado');
check('Ana y Eva (comps.)', $firma([[0, 'Ana', 'comp'], [0, 'Luz', 'autor'], [0, 'Eva', 'comp']]), 'roles intercalados');
check('Ana e Inés', $firma([[0, 'Ana', 'autor'], [0, 'Inés', 'autor']]), '«e» ante sonido i, con tilde');
check('Ana e Hilda', $firma([[0, 'Ana', 'autor'], [0, 'Hilda', 'autor']]), '«e» ante hi');
check('Ana y Hiedra', $firma([[0, 'Ana', 'autor'], [0, 'Hiedra', 'autor']]), '«y» ante diptongo hie');
check('&lt;b&gt;', (function () { $GLOBALS['meta'][100]['_flacso_libro_autores'] = [['docente_id' => 0, 'nombre' => '<b>', 'rol' => 'autor']]; return FLACSO_Libros::firma(100, true); })(), 'la firma se escapa');
check('<a href="https://x.test/?p=1">Silvana Darré</a> y Ana (comps.)', $firma([[1, '', 'comp'], [0, 'Ana', 'comp']], true), 'solo Equipo lleva enlace');
check('Silvana Darré', $firma([[1, '', 'autor']]), 'sin enlaces en el listado');
check('Perfil Oculto', $firma([[3, '', 'autor']], true), 'un perfil sin publicar no se enlaza');
$firma([[1, '', 'autor']]); unset($posts[1]);
check('Silvana Darré', FLACSO_Libros::firma(100, true), 'un perfil borrado conserva el nombre');
nuevo(1, 'docente', 'Silvana Darré Núñez');
check('<a href="https://x.test/?p=1">Silvana Darré Núñez</a>', FLACSO_Libros::firma(100, true), 'el nombre sigue al perfil publicado');
nuevo(1, 'docente', 'Silvana Darré');

// Validación al publicar.
$casos = [
    'completo con PDF' => [$completo, 'publish', []],
    'enlace en vez de PDF' => [autores([0, 'Ana', 'autor']) + ['libro_enlace' => 'https://y.test/l'], 'publish', []],
    'sin autores' => [['libro_pdf_id' => '50'], 'draft', ['una persona en Autores']],
    'sin PDF ni enlace' => [autores([1, '', 'autor']), 'draft', ['un PDF o un enlace externo']],
    'sin nada' => [[], 'draft', ['una persona en Autores', 'un PDF o un enlace externo']],
    'adjunto que no es PDF' => [autores([1, '', 'autor']) + ['libro_pdf_id' => '51'], 'draft', ['un PDF o un enlace externo']],
    'PDF inexistente' => [autores([1, '', 'autor']) + ['libro_pdf_id' => '777'], 'draft', ['un PDF o un enlace externo']],
    'enlace que no es web' => [autores([1, '', 'autor']) + ['libro_enlace' => 'javascript:alert(1)'], 'draft', ['un PDF o un enlace externo']],
];
foreach ($casos as $nombre => [$campos, $estado, $faltan]) {
    check($estado, guardar(100, $campos, 'publish'), "$nombre: estado al publicar");
    check($faltan ? 'El libro quedó en borrador. Falta: ' . implode(', ', $faltan) . '.' : '', aviso(), "$nombre: aviso");
    check('draft', guardar(100, $campos), "$nombre: el borrador se guarda");
    check('', aviso(), "$nombre: un borrador incompleto no avisa");
}
check('draft', guardar(100, [], 'future'), 'un libro incompleto no se programa');
check('future', guardar(100, $completo, 'future'), 'un libro completo se programa');
$posts[100]->post_title = ' <b></b> ';
check('draft', guardar(100, $completo, 'publish'), 'sin título no se publica');
check('El libro quedó en borrador. Falta: el título.', aviso(), 'el aviso nombra el título');
$posts[100]->post_title = 'El arte del buen pensar';

// Edición rápida: sin nonce propio, vale lo guardado.
guardar(100, $completo);
$_POST = ['post_title' => 'x']; $posts[100]->post_status = 'publish'; disparar($posts[100]);
check(['publish', 50], [$posts[100]->post_status, $meta[100]['_flacso_libro_pdf_id']], 'la edición rápida conserva los datos y publica');
guardar(100, []); $posts[100]->post_status = 'publish'; disparar($posts[100]);
check('draft', $posts[100]->post_status, 'la edición rápida no publica un libro incompleto');
foreach (['nonce', 'can'] as $permiso) {
    guardar(100, $completo); $antes = $meta[100]; $$permiso = false;
    guardar(100, autores([2, '', 'autor']));
    check($antes, $meta[100], "sin $permiso no se escribe nada"); $$permiso = true;
}

// Campos opcionales.
$tope = (int) date('Y') + 1;
foreach (['2024' => 2024, '1899' => 0, '1900' => 1900, (string) $tope => $tope, (string) ($tope + 1) => 0, 'abc' => 0, '' => 0] as $dado => $queda) {
    guardar(100, $completo + ['libro_anio' => (string) $dado]);
    check($queda, FLACSO_Libros::datos(100)['anio'], "año «{$dado}»");
    check($queda === 0 && (string) $dado !== '', str_contains(aviso(), 'año'), "aviso por el año «{$dado}»");
}
guardar(100, $completo + ['libro_anio' => '2024', 'libro_isbn' => ' 978-9915-9569-9-2 ', 'libro_enlace' => 'https://y.test/l']);
check(['titulo' => 'El arte del buen pensar', 'url' => 'https://x.test/?p=100', 'anio' => 2024, 'pdf_url' => 'https://x.test/50.pdf', 'pdf_peso' => '1,4 MB', 'enlace' => 'https://y.test/l', 'tapa_id' => 50], FLACSO_Libros::datos(100), 'datos completos para el tema');
guardar(100, []);
check([], array_filter($meta[100]), 'vaciar los campos borra los datos');
check(['', '', [], 0, 0], [FLACSO_Libros::datos(100)['pdf_url'], FLACSO_Libros::datos(100)['pdf_peso'], FLACSO_Libros::detalles(100), FLACSO_Libros::datos(100)['tapa_id'], FLACSO_Libros::datos(100)['anio']], 'datos vacíos');

// Datos bibliográficos: el ejemplo que dio el usuario.
$antologia = autores([0, 'Iris Caramés', 'coord'], [0, 'Lourdes García', 'coord'], [0, 'Carina Bóveda', 'autor'], [1, '', 'autor'], [0, 'Raquel Souto', 'autor']) + [
    'libro_pdf_id' => '50', 'libro_anio' => '2026', 'libro_editorial' => 'FLACSO Programa Uruguay', 'libro_edicion' => 'Primera edición', 'libro_isbn' => ' 978-9915-9590-4-7 ',
    'libro_lugar' => 'Montevideo, Uruguay', 'libro_paginas' => '250', 'libro_idioma' => 'Español', 'libro_formato' => 'Libro digital (PDF)',
    'libro_programa' => 'Especialización en Análisis, Producción y Edición de Textos (EAPET)',
    'libro_creditos' => "Edición, corrección y diseño: Rodrigo Barbano\r\n\r\nDatos <b>sueltos</b>\n: Sin función\nTapa:",
    'libro_palabras' => 'Oralidad, lectura & escritura',
];
check('publish', guardar(100, $antologia, 'publish'), 'la antología se publica con nombres libres');
check('Iris Caramés y Lourdes García (coords.)', FLACSO_Libros::firma(100, true), 'firman las coordinadoras');
$tabla = [
    ['Autoría', 'Carina Bóveda, <a href="https://x.test/?p=1">Silvana Darré</a> y Raquel Souto'],
    ['Editorial', 'FLACSO Programa Uruguay'],
    ['Año', '2026'],
    ['Edición', 'Primera edición'],
    ['ISBN', '978-9915-9590-4-7'],
    ['Lugar de publicación', 'Montevideo, Uruguay'],
    ['Páginas', '250'],
    ['Idioma', 'Español'],
    ['Formato', 'Libro digital (PDF)'],
    ['Programa académico', 'Especialización en Análisis, Producción y Edición de Textos (EAPET)'],
    ['Edición, corrección y diseño', 'Rodrigo Barbano'],
    ['Créditos', 'Datos sueltos'],
    ['Créditos', ': Sin función'],
    ['Créditos', 'Tapa:'],
    ['Palabras clave', 'Oralidad, lectura &amp; escritura'],
];
check($tabla, FLACSO_Libros::detalles(100), 'tabla de datos completa, en orden y escapada');
guardar(100, $completo);
check([], FLACSO_Libros::detalles(100), 'quien ya firma no se repite y lo vacío no aparece');

// Tapa y PDF.
guardar(100, ['libro_pdf_id' => '52'] + $completo);
check([0, ''], [FLACSO_Libros::datos(100)['tapa_id'], FLACSO_Libros::datos(100)['pdf_peso']], 'PDF sin vista previa ni peso conocido');
$meta[100]['_thumbnail_id'] = 51;
check(51, FLACSO_Libros::datos(100)['tapa_id'], 'la portada elegida gana');
guardar(100, $completo);
check(51, FLACSO_Libros::datos(100)['tapa_id'], 'la portada elegida gana a la vista previa del PDF');
unset($posts[50], $meta[100]['_thumbnail_id']);
check(['', 0], [FLACSO_Libros::datos(100)['pdf_url'], FLACSO_Libros::datos(100)['tapa_id']], 'un PDF borrado no deja una descarga rota');
nuevo(50, 'attachment', 'pdf', 'inherit', ['mime' => 'application/pdf', 'data' => ['filesize' => 1442973], 'vista_previa' => true]);

// Pantalla de carga.
guardar(100, autores([3, '', 'coord'], [0, 'Ana <i>', 'autor']) + ['libro_pdf_id' => '50']);
$meta[100]['_flacso_libro_autores'][1]['nombre'] = 'Ana <i>';
ob_start(); FLACSO_Libros_Admin::render_meta_box($posts[100]); $html = ob_get_clean();
check(true, str_contains($html, 'value="3" selected=') && str_contains($html, 'Perfil Oculto (perfil sin publicar)'), 'la pantalla conserva a quien ya no tiene perfil publicado');
check(1, substr_count($html, 'value="coord" selected='), 'la pantalla conserva el rol');
check(true, str_contains($html, 'Ana &lt;i&gt;') && !str_contains($html, 'Ana <i>'), 'la pantalla escapa los nombres');
preg_match_all('/name="(libro_[a-z_]+)(\[\])?"/', $html, $m);
check(['libro_anio', 'libro_autor_docente', 'libro_autor_nombre', 'libro_autor_rol', 'libro_creditos', 'libro_edicion', 'libro_editorial', 'libro_enlace', 'libro_formato', 'libro_idioma', 'libro_isbn', 'libro_lugar', 'libro_paginas', 'libro_palabras', 'libro_pdf_id', 'libro_programa'], array_values(array_unique((function ($n) { sort($n); return $n; })($m[1]))), 'la pantalla envía los mismos campos que se guardan');
$transients = ['flacso_libro_aviso_9' => 'Falta <b>']; $GLOBALS['transients'] = $transients;
ob_start(); FLACSO_Libros_Admin::notice(); FLACSO_Libros_Admin::notice(); $html = ob_get_clean();
check([1, true], [substr_count($html, 'notice-error'), str_contains($html, 'Falta &lt;b&gt;')], 'el aviso se muestra una vez y escapado');

// Listado.
$anio = fn(int $id, string $t, $a, string $e = 'publish') => [nuevo($id, 'libro', $t, $e), $GLOBALS['meta'][$id]['_flacso_libro_anio'] = $a];
$anio(201, 'Zeta', 2020); $anio(202, 'Área', 2024); $anio(203, 'Beta', 2024); $anio(204, 'Sin año', ''); $anio(205, 'Borrador', 2025, 'draft'); $anio(206, 'alfa', 2020);
$anio(207, 'Vieja', 2001); $anio(208, 'Vieja 2', 2000);
check([202, 203, 206, 201, 207, 208, 204], FLACSO_Libros::listado(), 'por año descendente, título sin tildes ni mayúsculas, y sin año al final');

// Redirecciones.
$ir = function (string $tipo, int $id = 0, array $extra = []) {
    $GLOBALS['vista'] = $extra + ['tipo' => $tipo, 'id' => $id, 'feed' => false, 'preview' => false];
    try { FLACSO_Libros::redirect(); } catch (Salida $s) { return $s->getMessage(); }
    return '';
};
nuevo(300, 'post', 'Libro: Zeta'); $meta[300]['_flacso_libro_migrated_id'] = 201;
nuevo(301, 'post', 'Libro: Borrador'); $meta[301]['_flacso_libro_migrated_id'] = 205;
nuevo(302, 'post', 'Novedad');
nuevo(303, 'post', 'Apunta a otra cosa'); $meta[303]['_flacso_libro_migrated_id'] = 4;
check('301 https://x.test/?p=201', $ir('ficha-post', 300), 'la entrada vieja lleva a su libro publicado');
check('', $ir('ficha-post', 301), 'con el libro en borrador, la entrada vieja sigue visible');
check('', $ir('ficha-post', 302), 'una entrada común no redirige');
check('', $ir('ficha-post', 303), 'solo se redirige a un libro');
check('', $ir('ficha-post', 300, ['preview' => true]), 'la vista previa no redirige');
check('301 https://x.test/libros/', $ir('categoria-libros'), 'con libros publicados, la categoría lleva al listado');
check('', $ir('categoria-libros', 0, ['feed' => true]), 'el feed de la categoría no redirige');
check('', $ir('archivo-libro'), 'con libros publicados, el listado se muestra');
check('', $ir('ficha-libro', 201), 'la ficha no redirige');
check('', $ir('categoria-novedades'), 'otras categorías no redirigen');
foreach ($posts as $p) { if ($p->post_type === 'libro') { $p->post_status = 'draft'; } }
check('', $ir('categoria-libros'), 'sin libros publicados, la categoría se muestra');
check('302 https://x.test/categoria/libros/', $ir('archivo-libro'), 'sin libros publicados, el listado lleva a la categoría de forma temporal');
$categoria = false;
check('', $ir('archivo-libro'), 'sin categoría ni libros se muestra el listado vacío');

echo "OK libros\n";
