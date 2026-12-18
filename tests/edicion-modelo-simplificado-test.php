<?php
/**
 * Edición: el año sale de la fecha de inicio, la modalidad de una lista cerrada, y un seminario puede dictarse
 * dos veces por año pero no dos veces desde el mismo día. Seminario integrado y semestre ya no existen.
 */
define('ABSPATH', __DIR__ . '/../');

$GLOBALS['posts'] = [];
$GLOBALS['meta'] = [];

class WP_Error {
    public $code;
    public function __construct($code, $message = '', $data = null) { $this->code = $code; }
}
function is_wp_error($value) { return $value instanceof WP_Error; }
function __($text, $domain = null) { return $text; }
function absint($value) { return abs((int) $value); }
function sanitize_key($value) { return preg_replace('/[^a-z0-9_-]/', '', strtolower((string) $value)); }
function sanitize_text_field($value) { return trim(strip_tags((string) $value)); }
function wp_slash($value) { return $value; }
function current_time($type, $gmt = 0) { return $type === 'timestamp' ? time() : date('Y-m-d'); }
function get_option($key, $default = false) { return $default; }
function rest_sanitize_boolean($value) { return filter_var($value, FILTER_VALIDATE_BOOLEAN); }
function metadata_exists($type, $id, $key) { return isset($GLOBALS['meta'][$id][$key]); }
function get_the_post_thumbnail_url($post, $size = '') { return false; }
function get_post($id) { return $GLOBALS['posts'][$id] ?? null; }
function get_post_type($id) { return $GLOBALS['posts'][$id]->post_type ?? false; }
function get_post_meta($id, $key, $single = true) { return $GLOBALS['meta'][$id][$key] ?? ''; }
function delete_post_meta($id, $key) { unset($GLOBALS['meta'][$id][$key]); }
function update_post_meta($id, $key, $value) {
    $value = $key === 'modalidad' ? FLACSO_Cohorte::sanitize_modality($value) : $value;
    if (($GLOBALS['meta'][$id][$key] ?? null) === $value) {
        return;
    }
    $GLOBALS['meta'][$id][$key] = $value;
    FLACSO_Edicion::on_meta_change(0, $id, $key, $value);
}
function wp_update_post($data) { $GLOBALS['posts'][$data['ID']]->post_title = $data['post_title']; }
function wp_insert_post($data, $wp_error = false) {
    $id = $data['ID'] ?? count($GLOBALS['posts']) + 100;
    $GLOBALS['posts'][$id] = (object) array_merge(
        ['ID' => $id, 'post_title' => '', 'post_name' => '', 'post_status' => 'draft', 'post_excerpt' => ''],
        (array) ($GLOBALS['posts'][$id] ?? []),
        $data
    );
    return $id;
}
function get_posts($args) {
    return array_values(array_filter(array_keys($GLOBALS['posts']), static function ($id) use ($args): bool {
        if ($GLOBALS['posts'][$id]->post_type !== $args['post_type'] || in_array($id, $args['post__not_in'], true)) {
            return false;
        }
        foreach ($args['meta_query'] as $clause) {
            if (is_array($clause) && (string) get_post_meta($id, $clause['key']) !== (string) $clause['value']) {
                return false;
            }
        }
        return true;
    }));
}

$root = dirname(__DIR__);
require_once $root . '/modules/oferta-academica/includes/class-oferta-academica.php';
require_once $root . '/modules/oferta-academica/includes/class-cohorte.php';
require_once $root . '/modules/oferta-academica/includes/class-cpt-programa-academico.php';
require_once $root . '/modules/seminarios/includes/class-seminario.php';
require_once $root . '/modules/seminarios/includes/class-edicion.php';
require_once $root . '/modules/oferta-academica/includes/class-academic-repositories.php';

function edicion_assert($condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
}

$GLOBALS['posts'][1] = (object) ['ID' => 1, 'post_type' => 'seminario', 'post_title' => 'Género y trabajo', 'post_name' => 'g', 'post_status' => 'publish', 'post_excerpt' => ''];
$base = ['nombre' => 'x', 'seminario_id' => 1];

// Año calculado: se ignora el que llegue por la API.
$a = FLACSO_Academic_Repository::save('ediciones', $base + ['fecha_inicio' => '2026-03-18', 'anio' => 2031, 'modalidad' => 'virtual-sincronica']);
edicion_assert(!is_wp_error($a) && $a['anio'] === 2026 && $a['nombre'] === 'Edición 2026', 'el año sale de la fecha de inicio y no del valor enviado');
edicion_assert($a['modalidad'] === 'virtual-sincronica', 'se guarda una modalidad de la lista');
edicion_assert(get_post($a['id'])->post_title === 'Género y trabajo — Edición 2026 (inicia 18/03/2026)', 'el título interno distingue por fecha');
edicion_assert(!array_key_exists('semestre', $a) && !array_key_exists('ediciones_componentes', $a), 'la API ya no expone semestre ni componentes');

// Dos por año sí; la misma fecha no.
$b = FLACSO_Academic_Repository::save('ediciones', $base + ['fecha_inicio' => '2026-08-05']);
edicion_assert(!is_wp_error($b), 'se permiten dos ediciones en el mismo año');
$dup = FLACSO_Academic_Repository::save('ediciones', $base + ['fecha_inicio' => '2026-08-05']);
edicion_assert(is_wp_error($dup) && $dup->code === 'duplicate_edition', 'se rechaza la misma fecha de inicio');
edicion_assert(!is_wp_error(FLACSO_Academic_Repository::save('ediciones', ['estado' => 'en_curso'], $b['id'])), 'actualizar una edición no choca consigo misma');

// Cambiar la fecha cambia año y título; sin fecha no se guarda.
$moved = FLACSO_Academic_Repository::save('ediciones', ['fecha_inicio' => '2027-03-01'], $b['id']);
edicion_assert($moved['anio'] === 2027 && get_post($b['id'])->post_title === 'Género y trabajo — Edición 2027 (inicia 01/03/2027)', 'al mover la fecha cambian año y título');
$only_year = FLACSO_Academic_Repository::save('ediciones', ['anio' => 2030], $b['id']);
edicion_assert($only_year['anio'] === 2027, 'enviar solo el año no lo cambia');
foreach (['', '2027-02-30'] as $invalid) {
    $missing = FLACSO_Academic_Repository::save('ediciones', $base + ['fecha_inicio' => $invalid]);
    edicion_assert(is_wp_error($missing) && $missing->code === 'required_start_date', 'la fecha de inicio es obligatoria y válida');
}
update_post_meta($b['id'], 'fecha_inicio', '');
edicion_assert(get_post_meta($b['id'], 'anio') === '' && FLACSO_Edicion::display_name(0) === 'Edición', 'sin fecha no queda un año viejo');

// Modalidad: lista cerrada con etiqueta legible.
edicion_assert(FLACSO_Cohorte::sanitize_modality('Modalidad virtual con encuentros') === '', 'se rechaza un texto libre');
edicion_assert(FLACSO_Cohorte::modality_label('virtual-sincronica') === 'Virtual con encuentros sincrónicos', 'la etiqueta es legible');

// El editor no deja escribir año ni semestre, y no quedan restos de seminario integrado.
$editor = file_get_contents($root . '/modules/seminarios/includes/class-edicion.php');
edicion_assert(!preg_match('/name="(anio|semestre)"/', $editor) && preg_match('/name="fecha_inicio"[^>]*\\?>"[^>]*required/', $editor), 'el editor pide la fecha de inicio y no el año');
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/modules', FilesystemIterator::SKIP_DOTS)) as $file) {
    if ($file->getExtension() === 'php') {
        edicion_assert(!preg_match('/Seminario_?Integrado|ediciones_componentes|META_COMPONENTES|sanitize_semester/', file_get_contents($file->getPathname())), 'sin referencias a seminario integrado ni semestre: ' . $file->getFilename());
    }
}

echo "OK: modelo simplificado de Edición\n";
