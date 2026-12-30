<?php
/** Tipo Publicación: registro, saneo, guardado, requisitos, catálogo, ficha, Schema.org y redirecciones. */
require __DIR__ . '/support/publicaciones-dobles.php';

const P = '_flacso_publicacion_';
$raiz = dirname(__DIR__);
$C = 'FLACSO_Publicaciones_Campos';
$K = 'FLACSO_Publicaciones_Catalogo';

/** Guarda como el formulario: todas las secciones completas y $_POST con barras. */
function guardar(int $id, array $campos, string $estado = 'draft', ?array $inicio = null, ?array $fin = null): string {
    $todas = ['general', 'bibliografia', 'participantes', 'instituciones', 'vinculacion', 'recursos', 'contenidos'];
    $GLOBALS['transients'] = [];
    $GLOBALS['posts'][$id]->post_status = $estado;
    $_POST = wp_slash(['publicacion' => $campos, 'publicacion_inicio' => $inicio ?? $todas, 'publicacion_fin' => $fin ?? $inicio ?? $todas]) + ['flacso_publicacion_nonce' => 'n'];
    disparar($GLOBALS['posts'][$id]);
    $_POST = [];
    return $GLOBALS['posts'][$id]->post_status;
}
function aviso(): string { return (string) ($GLOBALS['transients']['flacso_publicacion_aviso_9'] ?? ''); }
function m(string $campo, int $id = 100) { return FLACSO_Publicaciones::meta($id, $campo); }
function persona(string $nombre, string $rol = 'autoria', array $extra = []): array { return ['nombre' => $nombre, 'rol' => $rol] + $extra; }

// Registro.
FLACSO_Publicaciones::register();
$tipo = $types['publicacion'];
check(['publicaciones', ['slug' => 'publicaciones', 'with_front' => false], true, true], [$tipo['has_archive'], $tipo['rewrite'], $tipo['public'], $tipo['show_in_rest']], 'direcciones, público y API');
check([], array_diff(['title', 'editor', 'excerpt', 'thumbnail', 'revisions', 'custom-fields'], $tipo['supports']), 'soportes; sin custom-fields la API no expone los campos');
check(['tipo_publicacion', 'area_publicacion', 'palabra_clave'], array_keys($taxonomias), 'taxonomías; area_tematica la borra la limpieza académica');
check(true, array_key_exists('libro', $types) === false, 'no queda un tipo libro en paralelo');
foreach ($registradas as $clave => $a) {
    check(true, str_starts_with($clave, P) && $a['show_in_rest'] !== false && is_callable($a['auth_callback']), "$clave: prefijo, API y permiso");
    $can = false; check(false, $a['auth_callback'](true, $clave, 1), "$clave: exige editar la publicación"); $can = true;
}
foreach ($C::LISTAS as $campo => [, , , $columnas]) {
    check(array_keys($columnas), array_keys($registradas[P . $campo]['show_in_rest']['schema']['items']['properties']), "$campo: la API describe todas las columnas");
}
$admin = false; FLACSO_Publicaciones::install(); check([0, []], [$flushes, $terminos], 'una visita pública no instala nada');
$admin = true; FLACSO_Publicaciones::install(); FLACSO_Publicaciones::install();
check([1, 9, 8], [$flushes, count($terminos['tipo_publicacion']), count($terminos['area_publicacion'])], 'instala una vez, con sus términos');
check(true, str_contains(file_get_contents($raiz . '/flacso-uruguay.php'), "load_module('publicaciones')"), 'el plugin carga el módulo');
$sitemap = $hooks['option_rank-math-options-sitemap'][10][0];
check([['a' => 1, 'pt_publicacion_sitemap' => 'on'], ['pt_publicacion_sitemap' => 'off'], false], [$sitemap(['a' => 1]), $sitemap(['pt_publicacion_sitemap' => 'off']), $sitemap(false)], 'sitemap activado, salvo que alguien lo apague');

// Saneo de cada tipo de dato.
nuevo(1, 'docente', 'Silvana Darré'); nuevo(3, 'docente', 'Perfil Oculto', ['post_status' => 'draft']); nuevo(4, 'page', 'Página');
nuevo(10, 'programa-academico', 'Género y Cultura'); nuevo(11, 'programa-academico', 'Cerrado', ['post_status' => 'draft']);
nuevo(20, 'oferta-academica', 'Maestría en Género'); nuevo(21, 'seminario', 'Seminario'); nuevo(30, 'convenio', 'UNICEF');
nuevo(50, 'attachment', 'pdf', ['post_status' => 'inherit', 'mime' => 'application/pdf', 'data' => ['filesize' => 1442973], 'vista_previa' => true]);
nuevo(51, 'attachment', 'foto', ['post_status' => 'inherit', 'mime' => 'image/png', 'vista_previa' => true]);
$tope = (int) date('Y') + 1;
$casos = [
    'isbn' => ['978-9915-9590-4-7' => '978-9915-9590-4-7', ' ISBN: 978-9974-8576-0-5 ' => '978-9974-8576-0-5', '9789915959047' => '9789915959047', '978-9915-9590-4-8' => '', '0-306-40615-2' => '0-306-40615-2', '0-306-40615-3' => '', '0-8044-2957-X' => '0-8044-2957-X', '977-9915-9590-4-7' => '', '123' => '', '' => '', 'ISBN-13: 978-9915-9590-4-7' => '978-9915-9590-4-7'],
    'issn' => ['0378-5955' => '0378-5955', '03785955' => '0378-5955', '0378-5954' => '', '2434-561X' => '2434-561X', '2434-561x' => '2434-561X', 'x' => ''],
    'doi' => ['10.1000/xyz123' => '10.1000/xyz123', 'https://doi.org/10.1000/xyz123' => '10.1000/xyz123', 'doi: 10.1000/a(b)c' => '10.1000/a(b)c', '10.1000/a b' => '', '11.1/x' => '', '10.1000/<b>' => ''],
    'anio' => ['1899' => 0, '1900' => 1900, (string) $tope => $tope, (string) ($tope + 1) => 0, 'abc' => 0, '' => 0],
    'entero' => ['250' => 250, '-3' => 0, 'x' => 0],
    'mes' => ['9' => '9', '13' => '', '' => ''],
    'licencia' => ['cc-by' => 'cc-by', 'otra' => ''],
    'rol_persona' => ['prologo' => 'prologo', 'nada' => 'autoria'],
    'pagina' => ['12' => '12', 'xiv' => 'xiv', '12-14' => '', '<b>' => ''],
    'url' => ['https://y.test/l' => 'https://y.test/l', 'javascript:alert(1)' => '', 'ftp://y.test' => ''],
    'docente' => ['1' => 1, '3' => 3, '4' => 0, '999' => 0],
    'archivo' => ['50' => 50, '1' => 0],
    'imagen' => ['51' => 51, '50' => 0],
    'texto' => [' <b>a</b>  b ' => 'a b'],
    'html' => ['<em>a</em><script>x</script>' => '<em>a</em>'],
];
foreach ($casos as $t => $pares) { foreach ($pares as $dado => $queda) { check($queda, $C::valor($t, (string) $dado), "$t «{$dado}»"); } }
check(['es', 'pt'], $C::valor('idiomas', ['pt', 'es', '', 'xx']), 'idiomas conocidos');
foreach (['texto', 'isbn', 'anio', 'archivo', 'rol_persona', 'html'] as $t) { $C::valor($t, ['x' => ['y']]); }
check([], $C::lista('participantes', 'texto'), 'una lista mal formada queda vacía');

// Listas: filas vacías, orden, nombres tomados del perfil.
nuevo(100, 'publicacion', 'El arte del buen pensar', ['post_status' => 'draft']);
guardar(100, ['participantes' => [
    9 => persona('  Ana "Nani" O\'Neill ', 'coordinacion', ['institucion' => 'UNICEF', 'principal' => '1']),
    2 => persona('   ', 'prologo'),
    5 => persona('', 'compilacion', ['docente_id' => '1']),
    1 => persona('Con id ajeno', 'inventado', ['docente_id' => '4']),
    'x' => 'basura',
]]);
check([
    ['nombre' => 'Ana "Nani" O\'Neill', 'docente_id' => 0, 'rol' => 'coordinacion', 'institucion' => 'UNICEF', 'principal' => true],
    ['nombre' => 'Silvana Darré', 'docente_id' => 1, 'rol' => 'compilacion', 'institucion' => '', 'principal' => false],
    ['nombre' => 'Con id ajeno', 'docente_id' => 0, 'rol' => 'autoria', 'institucion' => '', 'principal' => false],
], m('participantes'), 'conserva el orden enviado, comillas y barras; descarta lo vacío');
guardar(100, ['recursos' => [['etiqueta' => 'Sin destino', 'tipo' => 'pdf'], ['tipo' => 'web', 'url' => 'https://y.test']], 'contenidos' => [['autores' => 'Sin título'], ['titulo' => 'Uno', 'pagina_inicio' => '7']], 'instituciones' => [['convenio_id' => '30', 'rol' => 'financiadora']]]);
check([1, 1, 'UNICEF', []], [count(m('recursos')), count(m('contenidos')), m('instituciones')[0]['nombre'], m('participantes')], 'recurso sin destino y contenido sin título no se guardan; lo que se quita se borra');

// Relaciones: una fila por contenido y solo del tipo que corresponde.
guardar(100, ['programas_asociados' => [10 => '1', 20 => '1', 999 => '1'], 'ofertas_asociadas' => [20 => '1', 21 => '1', 10 => '1']]);
check([[10], [20, 21]], [get_post_meta(100, P . 'programas_asociados'), get_post_meta(100, P . 'ofertas_asociadas')], 'relaciones del tipo correcto');
guardar(100, []); check([], get_post_meta(100, P . 'ofertas_asociadas'), 'desmarcar borra la relación');

// Formulario cortado: la sección incompleta conserva lo guardado y avisa.
guardar(100, ['subtitulo' => 'S', 'contenidos' => [['titulo' => 'Uno'], ['titulo' => 'Dos']]]);
guardar(100, ['subtitulo' => 'T', 'contenidos' => [['titulo' => 'Uno']]], 'draft', ['general', 'contenidos'], ['general']);
check(['T', 2, true], [m('subtitulo'), count(m('contenidos')), str_contains(aviso(), 'no se guardó')], 'un formulario recortado no pierde el índice');

// Permisos y guardados ajenos al formulario.
$antes = $meta[100];
foreach (['nonce', 'can'] as $permiso) { $$permiso = false; guardar(100, ['subtitulo' => 'Otro']); check($antes, $meta[100], "sin $permiso no se escribe"); $$permiso = true; }
$_POST = ['post_title' => 'x']; disparar($posts[100]); check($antes, $meta[100], 'la edición rápida conserva los campos');

// Requisitos para publicar.
$pdf = ['recursos' => [['tipo' => 'pdf', 'archivo_id' => '50']]];
$ana = ['participantes' => [persona('Ana')]];
foreach ([
    'persona y PDF' => [$ana + $pdf, 'publish', ''],
    'solo institución' => [['instituciones' => [['nombre' => 'FLACSO']]] + $pdf, 'publish', ''],
    'sin responsables' => [$pdf, 'draft', 'La publicación quedó en borrador. Falta: una persona o institución.'],
    'sin recurso' => [$ana, 'publish', 'La publicación está visible, pero no tiene un archivo ni un enlace para leerla.'],
] as $nombre => [$campos, $estado, $mensaje]) {
    check([$estado, $mensaje], [guardar(100, $campos, 'publish'), aviso()], "$nombre: publicar");
    check(['draft', ''], [guardar(100, $campos), aviso()], "$nombre: un borrador se guarda sin avisos");
}
check(['draft', 'draft'], [guardar(100, [], 'future'), guardar(100, [], 'private')], 'incompleta no se programa ni se publica en privado');
guardar(100, ['subtitulo' => 'C:\\dir "x"']); check('C:\\dir "x"', m('subtitulo'), 'las barras y comillas se conservan');
$posts[100]->post_title = ' <b></b> '; check('draft', guardar(100, $ana, 'publish'), 'sin título no se publica'); check(true, str_contains(aviso(), 'el título'), 'el aviso nombra el título');
$posts[100]->post_title = 'El arte del buen pensar';
guardar(100, $ana + $pdf + ['isbn' => '978-1', 'anio_publicacion' => '1500'], 'publish');
check(['', 'No son válidos y no se guardaron: Año de publicación «1500», ISBN «978-1».'], [m('isbn'), aviso()], 'los datos inválidos no se guardan y se nombran');

// Por la API: los mismos datos inválidos se rechazan.
$pedido = fn(array $meta) => FLACSO_Publicaciones::validar_api('ok', ['meta' => $meta]);
check('ok', $pedido([P . 'isbn' => '978-9915-9590-4-7', P . 'anio_publicacion' => 0, P . 'doi' => '']), 'la API acepta datos válidos y vacíos');
check(400, $pedido([P . 'isbn' => '978-9915-9590-4-8'])->data['status'], 'la API rechaza un ISBN inválido');
check('ok', FLACSO_Publicaciones::validar_api('ok', ['meta' => null]), 'la API acepta un pedido sin metadatos');

// Aviso en el editor de bloques.
$pantalla = new class { public $post_type = 'publicacion'; public $bloques = true; public function is_block_editor() { return $this->bloques; } };
$transients['flacso_publicacion_aviso_9'] = 'Falta <b>';
ob_start(); FLACSO_Publicaciones_Admin::notice(); check(['', true], [ob_get_clean(), isset($transients['flacso_publicacion_aviso_9'])], 'el editor de bloques no consume el aviso');
$pedir = function () { try { FLACSO_Publicaciones_Admin::ajax_avisos(); } catch (Salida $s) { return $s->getMessage(); } };
$_POST = ['id' => '100'];
$can = false; check('error 403', $pedir(), 'el aviso exige permiso'); $can = true;
check('{"mensaje":"Falta <b>","estado":"publish"}', $pedir(), 'el editor pide el aviso y el estado');
check('{"mensaje":"","estado":"publish"}', $pedir(), 'el aviso se muestra una vez');
$pantalla->bloques = false; $transients['flacso_publicacion_aviso_9'] = 'Falta <b>'; $_POST = [];
ob_start(); FLACSO_Publicaciones_Admin::notice(); check(true, str_contains(ob_get_clean(), 'Falta &lt;b&gt;'), 'en el listado el aviso sale escapado');

// Pantalla: envía lo que se guarda. Se arma el envío con sus propios campos y se compara.
$completa = [
    'subtitulo' => 'Sub "x"', 'anio_publicacion' => '2026', 'mes_publicacion' => '9', 'edicion' => 'Primera edición', 'isbn' => '978-9915-9590-4-7', 'issn' => '0378-5955', 'doi' => '10.1000/xyz', 'lugar_publicacion' => 'Montevideo', 'paginas' => '250',
    'idioma' => ['es' => '1', 'pt' => '1'], 'tiraje' => '300', 'deposito_legal' => '379.261', 'licencia' => 'cc-by-nc-sa', 'derechos_autor' => '<em>D</em>', 'referencia_bibliografica' => 'Ref', 'proyecto_origen' => 'Proy', 'concurso_origen' => 'Conc', 'anio_concurso' => '2022',
    'programas_asociados' => [10 => '1', 11 => '1'], 'ofertas_asociadas' => [20 => '1'],
    'participantes' => [persona('', 'coordinacion', ['docente_id' => '3']), persona('Ana <i>x</i>', 'autoria'), persona('Luz', 'autoria', ['institucion' => 'UdelaR'])],
    'instituciones' => [['nombre' => 'FLACSO Uruguay', 'rol' => 'editorial', 'url' => 'https://y.test'], ['nombre' => 'UNICEF', 'convenio_id' => '30', 'rol' => 'financiadora', 'logo_id' => '51']],
    'recursos' => [['etiqueta' => 'Anexo', 'tipo' => 'complementario', 'url' => 'https://y.test/a', 'descripcion' => 'Tablas', 'idioma' => 'en'], ['tipo' => 'pdf', 'archivo_id' => '50', 'principal' => '1']],
    'contenidos' => [['tipo' => 'prologo', 'titulo' => 'Prólogo', 'pagina_inicio' => 'vii'], ['tipo' => 'parte', 'titulo' => 'Parte I'], ['tipo' => 'capitulo', 'titulo' => 'Uno', 'autores' => 'Ana', 'pagina_inicio' => '11', 'pagina_fin' => '20', 'distincion' => 'Mención', 'archivo_id' => '50'], ['titulo' => 'Dos', 'parte' => 'Parte II', 'url' => 'https://y.test/2']],
];
guardar(100, $completa);
$antes = $meta[100];
$secciones = [];
function add_meta_box($id, $titulo, $render, $tipo, $contexto, $prioridad, $args) { $GLOBALS['secciones'][] = $args; }
FLACSO_Publicaciones_Admin::add_meta_boxes();
check(7, count($secciones), 'siete secciones');
ob_start(); foreach ($secciones as $s) { FLACSO_Publicaciones_Admin::render($posts[100], ['args' => $s]); } $html = ob_get_clean();
$dom = new DOMDocument(); libxml_use_internal_errors(true); $dom->loadHTML('<?xml encoding="UTF-8"><form>' . $html . '</form>'); $xp = new DOMXPath($dom);
$pares = [];
foreach ($xp->query('//*[@name][not(ancestor::template)]') as $n) {
    $valor = match (true) {
        $n->nodeName === 'select' => ($o = $xp->query('.//option[@selected]', $n)->item(0) ?? $xp->query('.//option', $n)->item(0))->getAttribute('value'),
        $n->nodeName === 'textarea' => $n->textContent,
        $n->getAttribute('type') === 'checkbox' && !$n->hasAttribute('checked') => null,
        default => $n->getAttribute('value'),
    };
    if ($valor !== null) { $pares[] = rawurlencode($n->getAttribute('name')) . '=' . rawurlencode($valor); }
}
parse_str(implode('&', $pares), $envio);
check([$secciones, $secciones], [$envio['publicacion_inicio'], $envio['publicacion_fin']], 'cada sección marca su inicio y su fin');
guardar(100, $envio['publicacion']);
check($antes, $meta[100], 'abrir y guardar sin tocar nada conserva todo');
check(true, str_contains($html, 'Perfil Oculto (sin publicar)') && str_contains($html, 'Cerrado (sin publicar)'), 'lo despublicado sigue a la vista');
check(4, substr_count($html, '<template>'), 'una plantilla de fila por lista');
foreach ($xp->query('//input[not(@type="hidden")]|//select|//textarea') as $n) {
    check(true, $xp->query('ancestor::label', $n)->length > 0 || $xp->query('//label[@for="' . $n->getAttribute('id') . '"]')->length > 0, 'todo campo tiene etiqueta: ' . $n->getAttribute('name'));
}

// Búsqueda y orden.
check([2026, true, true, true], [m('orden'), str_contains(m('indice'), '978 9915 9590 4 7') && str_contains(m('indice'), '9789915959047'), str_contains(m('indice'), 'el arte del buen pensar'), str_contains(m('indice'), 'ana')], 'índice con ISBN con y sin guiones, título y nombres');
wp_set_object_terms(100, ['Análisis del discurso'], 'palabra_clave'); wp_set_object_terms(100, ['libro'], 'tipo_publicacion'); wp_set_object_terms(100, ['genero', 'educacion'], 'area_publicacion');
($hooks['rest_after_insert_publicacion'][10][0])($posts[100]);
check(true, str_contains(m('indice'), 'analisis del discurso'), 'las palabras clave entran al índice al guardar por la API');

class Consulta { public $v = []; public function __construct(public $principal = true, public $tipo = 'publicacion') {} public function is_main_query() { return $this->principal; } public function is_post_type_archive($t) { return $t === $this->tipo; } public function set($k, $v) { $this->v[$k] = $v; } }
$consulta = function (array $get, ...$a) { $_GET = $get; $q = new Consulta(...$a); FLACSO_Publicaciones_Catalogo::consulta($q); $_GET = []; return $q->v; };
$q = $consulta([]);
check([12, ['orden' => 'DESC', 'title' => 'ASC', 'ID' => 'ASC'], ['orden'], []], [$q['posts_per_page'], $q['orderby'], array_keys($q['meta_query']), $q['tax_query']], 'sin filtros: año descendente con desempate');
$q = $consulta(['buscar' => ' Género  978-9915 ', 'tipo' => 'libro', 'area' => 'genero', 'anio' => '2026', 'programa' => '10']);
check(['genero', '978', '9915', 2026, 10], array_column($q['meta_query'], 'value'), 'busca cada palabra sin tildes y filtra año y programa');
check([['tipo_publicacion', 'libro'], ['area_publicacion', 'genero']], array_map(fn($t) => [$t['taxonomy'], $t['terms']], $q['tax_query']), 'filtra tipo y área');
$q = $consulta(['buscar' => ['x'], 'tipo' => ['a' => 'b'], 'anio' => 'abc', 'programa' => "1' OR 1"]);
check([['orden', 0], [], 1], [array_keys($q['meta_query']), $q['tax_query'], $q['meta_query'][0]['value']], 'filtros mal formados se ignoran o quedan en número');
check(9, count($consulta(['buscar' => str_repeat('palabra ', 40)])['meta_query']), 'como mucho ocho palabras');
check([0], $consulta(['buscar' => '中文'])['post__in'] ?? null, 'una búsqueda sin letras latinas no devuelve todo');
check(null, $consulta([])['post__in'] ?? null, 'sin búsqueda no se limita');
check([[], [], []], [$consulta([], false), $consulta([], true, 'seminario'), (function () use ($consulta) { $GLOBALS['vista'] = ['admin' => true]; $r = $consulta([]); $GLOBALS['vista'] = []; return $r; })()], 'no toca otras consultas ni el administrador');
$wpdb = new class { public $postmeta = 'pm'; public $posts = 'p'; public function prepare($s, ...$a) { return $a[0]; } public function get_col($clave) { $r = []; foreach ($GLOBALS['posts'] as $p) { if ($p->post_type === 'publicacion' && $p->post_status === 'publish') { $r = array_merge($r, get_post_meta($p->ID, $clave)); } } return array_unique($r); } };
check(['tipo' => ['libro' => 'Libro'], 'area' => ['educacion' => 'Educación', 'genero' => 'Género'], 'anio' => [], 'programa' => []], $K::opciones(), 'sin publicadas no hay años ni programas');
$posts[100]->post_status = 'publish';
check([[2026 => '2026'], [10 => 'Género y Cultura']], [$K::opciones()['anio'], $K::opciones()['programa']], 'solo programas publicados');
nuevo(190, 'publicacion', 'Vieja'); nuevo(191, 'publicacion', 'Futura');
update_post_meta(190, P . 'orden', 2019); update_post_meta(191, P . 'orden', 2030);
check([2030, 2026, 2019], array_keys($K::opciones()['anio']), 'los años van del más reciente al más viejo');
unset($posts[190], $posts[191], $meta[190], $meta[191]);

// Firma.
$firma = function (array $filas, bool $enlaces = false) { guardar(100, ['participantes' => $filas]); return FLACSO_Publicaciones_Catalogo::firma(100, $enlaces); };
foreach ([
    ['', []],
    ['Ana', [persona('Ana')]],
    ['Ana y Luz', [persona('Ana'), persona('Luz', 'coautoria')]],
    ['Ana (comp.)', [persona('Ana', 'compilacion')]],
    ['Ana, Luz y Eva (coords.)', [persona('Ana', 'coordinacion'), persona('Luz', 'coordinacion'), persona('Eva', 'coordinacion')]],
    ['Ana (coord.)', [persona('Luz'), persona('Ana', 'coordinacion'), persona('Eva', 'diseno')]],
    ['Ana (coord.); Luz (comp.)', [persona('Ana', 'coordinacion'), persona('Luz', 'compilacion')]],
    ['Ana (ed.)', [persona('Ana', 'edicion'), persona('Luz', 'diseno')]],
    ['Ana e Inés', [persona('Ana'), persona('Inés')]],
    ['Ana e Hilda', [persona('Ana'), persona('Hilda')]],
    ['Ana y Hiedra', [persona('Ana'), persona('Hiedra')]],
    ['Eva (investigación)', [persona('Ana', 'coordinacion'), persona('Eva', 'investigacion', ['principal' => '1'])]],
    ['', [persona('Ana', 'diseno')]],
] as [$esperado, $filas]) { check($esperado, $firma($filas), "firma «{$esperado}»"); }
check('<a href="https://x.test/?p=1">Silvana Darré</a> y Ana', $firma([persona('', 'autoria', ['docente_id' => '1']), persona('Ana')], true), 'solo Equipo lleva enlace');
check('Perfil Oculto', $firma([persona('', 'autoria', ['docente_id' => '3'])], true), 'un perfil sin publicar no se enlaza');
guardar(100, ['instituciones' => [['nombre' => 'FLACSO & UNFPA']]]); check('FLACSO &amp; UNFPA', $K::firma(100, true), 'sin personas firma la institución, escapada');

// Ficha.
guardar(100, $completa, 'publish');
wp_set_object_terms(100, ['genero'], 'area_publicacion');
check(['titulo' => 'El arte del buen pensar', 'subtitulo' => 'Sub "x"', 'url' => 'https://x.test/?p=100', 'firma' => 'Perfil Oculto (coord.)', 'anio' => 2026, 'tipo' => 'Libro', 'tapa_id' => 50], $K::tarjeta(100), 'tarjeta');
check([
    ['Editorial', '<a href="https://y.test">FLACSO Uruguay</a>'], ['Año', 'setiembre de 2026'], ['Edición', 'Primera edición'], ['Lugar de publicación', 'Montevideo'], ['ISBN', '978-9915-9590-4-7'], ['ISSN', '0378-5955'],
    ['DOI', '<a href="https://doi.org/10.1000/xyz">10.1000/xyz</a>'], ['Páginas', '250'], ['Idioma', 'Español y Portugués'], ['Tiraje', '300 ejemplares'], ['Depósito legal', '379.261'], ['Proyecto de origen', 'Proy'], ['Concurso de origen', 'Conc (2022)'],
    ['Áreas temáticas', '<a href="https://x.test/publicaciones/?area=genero">Género</a>'], ['Palabras clave', 'Análisis del discurso'],
], $K::bibliografia(100), 'ficha bibliográfica completa');
check(['personas' => [['Autoría', 'Ana x y Luz (UdelaR)']], 'instituciones' => [['Institución financiadora', '<a href="https://x.test/?p=30">UNICEF</a>', 51]]], $K::creditos(100), 'créditos sin repetir a quien firma ni a la editorial');
check(['principal' => ['texto' => 'Descargar PDF (1,4 MB)', 'url' => 'https://x.test/50.pdf'], 'otros' => [['texto' => 'Anexo, inglés', 'url' => 'https://y.test/a', 'descripcion' => 'Tablas']]], $K::recursos(100), 'acción principal y otros recursos');
$indice = $K::indice(100);
check([['', 1], ['Parte I', 1], ['Parte II', 1]], array_map(fn($g) => [$g['titulo'], count($g['items'])], $indice), 'índice agrupado por partes, con filas de tipo Parte o por columna');
check(['titulo' => 'Uno', 'autores' => 'Ana', 'paginas' => '11 a 20', 'distincion' => 'Mención', 'url' => 'https://x.test/50.pdf', 'peso' => '1,4 MB'], $indice[1]['items'][0], 'capítulo');
check([['Género y Cultura', 'https://x.test/?p=10'], ['Maestría en Género', 'https://x.test/?p=20']], $K::vinculos(100), 'solo vínculos publicados');
check(['CC BY-NC-SA 4.0', 'https://creativecommons.org/licenses/by-nc-sa/4.0/deed.es', '<em>D</em>'], array_values($K::licencia(100)), 'licencia');

// Recursos y portada: sin principal marcado, archivo borrado, portada elegida.
$recursos = function (array $filas) use ($K) { guardar(100, ['recursos' => $filas]); return $K::recursos(100); };
check('Leer en línea', $recursos([['tipo' => 'video', 'url' => 'https://y.test/v'], ['tipo' => 'web', 'url' => 'https://y.test/w']])['principal']['texto'], 'sin marcar, el primero que permite leer');
check([null, 1], (fn($r) => [$r['principal'], count($r['otros'])])($recursos([['tipo' => 'video', 'url' => 'https://y.test/v']])), 'un video solo no es la acción principal');
$recursos([['tipo' => 'pdf', 'archivo_id' => '50']]); check(50, $K::tapa(100), 'portada: primera página del PDF');
$meta[100]['_thumbnail_id'] = [51]; check(51, $K::tapa(100), 'la portada elegida gana'); unset($meta[100]['_thumbnail_id']);
$pdf_guardado = $posts[50]; unset($posts[50]); check([null, 0], [$K::recursos(100)['principal'], $K::tapa(100)], 'un archivo borrado no deja una descarga rota'); $posts[50] = $pdf_guardado;

// Sin datos no hay secciones.
nuevo(101, 'publicacion', 'Vacía');
check([[], ['personas' => [], 'instituciones' => []], ['principal' => null, 'otros' => []], [], [], ['texto' => '', 'url' => '', 'derechos' => ''], 0], [$K::bibliografia(101), $K::creditos(101), $K::recursos(101), $K::indice(101), $K::vinculos(101), $K::licencia(101), $K::tapa(101)], 'una publicación vacía no muestra nada');

// Relacionadas.
guardar(100, $completa, 'publish'); wp_set_object_terms(100, ['genero'], 'area_publicacion');
foreach ([[110, 2020, 'genero'], [111, 2024, 'genero'], [112, 2025, 'educacion'], [113, 2023, 'genero']] as [$id, $anio, $area]) { nuevo($id, 'publicacion', "P$id"); $meta[$id][P . 'orden'] = [$anio]; wp_set_object_terms($id, [$area], 'area_publicacion'); }
$posts[113]->post_status = 'draft'; $meta[112][P . 'programas_asociados'] = [10];
check([111, 110, 112], $K::relacionadas(100), 'misma área por año, después mismo programa; sin borradores ni ella misma');
check([111], $K::relacionadas(100, 1), 'respeta la cantidad');

// Schema.org.
$s = $K::schema(100);
check(['Book', 'El arte del buen pensar', '9789915959047', 250, '2026-09', ['es', 'pt'], ['Ana x', 'Luz'], ['Perfil Oculto'], ['FLACSO Uruguay']], [$s['@type'], $s['name'], $s['isbn'], $s['numberOfPages'], $s['datePublished'], $s['inLanguage'], array_column($s['author'], 'name'), array_column($s['editor'], 'name'), array_column($s['publisher'], 'name')], 'libro');
foreach (['articulo' => 'ScholarlyArticle', 'informe' => 'CreativeWork'] as $slug => $clase) { wp_set_object_terms(100, [$slug], 'tipo_publicacion'); check([$clase, false], [$K::schema(100)['@type'], isset($K::schema(100)['isbn'])], $clase); }
check(['@type', '@id', 'name', 'url'], array_keys($K::schema(101)), 'sin datos no hay propiedades vacías');
$vista = ['tipo' => 'ficha-publicacion', 'id' => 100];
check(['WebPage', 'publicacion'], array_keys($K::rank_math(['WebPage' => 1, 'richSnippet' => 1])), 'reemplaza el artículo de Rank Math');
check('https://x.test/50.jpg', $K::imagen_compartida('logo'), 'al compartir, la primera página del PDF reemplaza al logotipo');
$meta[100]['_thumbnail_id'] = [51]; check('propia', $K::imagen_compartida('propia'), 'la portada elegida se respeta'); unset($meta[100]['_thumbnail_id']);
$posts[100]->post_title = 'A</script><b>'; ob_start(); $K::schema_propio(); $salida = ob_get_clean(); $posts[100]->post_title = 'El arte del buen pensar';
check(1, substr_count($salida, '</script>'), 'el título no puede cerrar el script');
$vista = ['tipo' => 'ficha-post']; check(['richSnippet' => 1], $K::rank_math(['richSnippet' => 1]), 'otras páginas conservan su esquema');
check('logo', $K::imagen_compartida('logo'), 'otras páginas conservan su imagen');
ob_start(); $K::schema_propio(); check('', ob_get_clean(), 'sin salida fuera de la ficha');

// Listado del administrador.
check(['cb', 'pub_tapa', 'title', 'pub_firma', 'pub_tipo', 'pub_anio', 'pub_isbn', 'date'], array_keys(FLACSO_Publicaciones_Admin::columns(['cb' => 1, 'title' => 1, 'date' => 1])), 'columnas');
$columna = function (string $c) { ob_start(); FLACSO_Publicaciones_Admin::column($c, 100); return ob_get_clean(); };
check(['<img 50>', 'Perfil Oculto (coord.)', 'Informe', '2026', '978-9915-9590-4-7'], array_map($columna, ['pub_tapa', 'pub_firma', 'pub_tipo', 'pub_anio', 'pub_isbn']), 'contenido de las columnas');

// Redirecciones.
$ir = function (string $tipo, int $id = 0, array $extra = []) {
    $GLOBALS['vista'] = $extra + ['tipo' => $tipo, 'id' => $id];
    try { FLACSO_Publicaciones::redirect(); } catch (Salida $s) { return $s->getMessage(); }
    return '';
};
foreach ([300 => 100, 301 => 113, 303 => 4] as $id => $destino) { nuevo($id, 'post', "Entrada $id"); $meta[$id][P . 'migrated_id'] = [$destino]; }
nuevo(302, 'post', 'Novedad');
check('301 https://x.test/?p=100', $ir('ficha-post', 300), 'la entrada lleva a su ficha publicada');
foreach ([301 => 'con la ficha en borrador la entrada sigue visible', 302 => 'una entrada común no redirige', 303 => 'solo se redirige a una publicación'] as $id => $caso) { check('', $ir('ficha-post', $id), $caso); }
check('', $ir('ficha-post', 300, ['preview' => true]), 'la vista previa no redirige');
check('', $ir('categoria-libros'), 'sin libros publicados, la categoría se muestra');
wp_set_object_terms(100, ['libro'], 'tipo_publicacion');
foreach (['categoria-libros', 'pagina-libros'] as $vieja) { check('301 https://x.test/publicaciones/?tipo=libro', $ir($vieja), "$vieja lleva al catálogo de libros"); }
check(['', '', ''], [$ir('categoria-libros', 0, ['feed' => true]), $ir('categoria-novedades'), $ir('ficha-publicacion', 100)], 'el feed, otras categorías y la ficha no redirigen');
check('', $ir('archivo-publicacion'), 'con publicaciones, el catálogo se muestra');
foreach ($posts as $p) { if ($p->post_type === 'publicacion') { $p->post_status = 'draft'; } }
check('302 https://x.test/categoria/libros/', $ir('archivo-publicacion'), 'sin publicaciones, el catálogo lleva a la categoría de forma temporal');
check('', $ir('categoria-libros'), 'y la categoría no devuelve al catálogo');
$categoria = false; check('', $ir('archivo-publicacion'), 'sin categoría se muestra el catálogo vacío');

echo "OK publicaciones\n";
