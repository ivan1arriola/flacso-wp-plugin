<?php

declare(strict_types=1);

define('ABSPATH', __DIR__ . '/../');

function get_option($key, $default = false) {
    return $default;
}

function get_post_meta(int $post_id, string $key = '', bool $single = false) {
    return $GLOBALS['flacso_test_post_meta'][$post_id][$key] ?? ($single ? '' : []);
}

function metadata_exists(string $meta_type, int $post_id, string $key): bool {
    return array_key_exists($key, $GLOBALS['flacso_test_post_meta'][$post_id] ?? []);
}

function rest_sanitize_boolean($value): bool {
    return filter_var($value, FILTER_VALIDATE_BOOLEAN);
}

function sanitize_key($value): string {
    return preg_replace('/[^a-z0-9_-]/', '', strtolower((string) $value));
}

function wp_timezone(): DateTimeZone {
    return new DateTimeZone('UTC');
}

require_once __DIR__ . '/../modules/seminarios/includes/class-edicion.php';

function availability_assert($condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
}

function test_timestamp(string $value): int {
    return (new DateTimeImmutable($value, new DateTimeZone('UTC')))->getTimestamp();
}

$GLOBALS['flacso_test_post_meta'] = [
    501 => [
        'estado' => 'planificada',
        'fecha_inicio' => '2026-10-01',
        'preinscripcion_habilitada' => true,
    ],
    502 => [
        'estado' => 'planificada',
        'fecha_inicio' => '2026-10-01',
        'preinscripcion_habilitada' => true,
    ],
    503 => [
        'estado' => 'planificada',
        'preinscripcion_habilitada' => true,
    ],
];

$open = FLACSO_Edicion::registration_availability(501, test_timestamp('2026-10-11 23:59:59'));
availability_assert($open['status'] === 'open', 'la edición permanece abierta durante el décimo día');
availability_assert($open['from'] === null, 'sin fecha explícita de apertura, from es null');
availability_assert($open['until'] === '2026-10-11T23:59:59+00:00', 'until representa el final del décimo día');

$closed = FLACSO_Edicion::registration_availability(502, test_timestamp('2026-10-12 00:00:00'));
availability_assert($closed['status'] === 'closed', 'la edición se cierra al comenzar el día posterior');

$missing_start = FLACSO_Edicion::registration_availability(503, test_timestamp('2026-10-01 12:00:00'));
availability_assert($missing_start['status'] === 'closed', 'una edición sin fecha de inicio queda cerrada');
availability_assert($missing_start['until'] === null, 'una edición sin fecha no inventa una ventana');

$GLOBALS['flacso_test_post_meta'][504] = [
    'estado' => 'cancelada',
    'fecha_inicio' => '2026-11-04',
    'preinscripcion_habilitada' => true,
];
$cancelled = FLACSO_Edicion::registration_availability(504, test_timestamp('2026-10-21 12:00:00'));
availability_assert($cancelled['status'] === 'closed', 'la cancelación prevalece sobre el booleano habilitado');

$GLOBALS['flacso_test_post_meta'][505] = [
    'estado' => 'planificada',
    'fecha_inicio' => '2027-03-18',
    'fecha_cierre_inscripcion' => '2027-02-27',
    'preinscripcion_habilitada' => true,
];
$own = FLACSO_Edicion::registration_availability(505, test_timestamp('2027-02-27 23:59:59'));
availability_assert($own['status'] === 'open', 'con fecha propia permanece abierta durante todo ese día');
availability_assert($own['until'] === '2027-02-27T23:59:59+00:00', 'until usa la fecha propia de la edición');
$own_closed = FLACSO_Edicion::registration_availability(505, test_timestamp('2027-02-28 00:00:00'));
availability_assert($own_closed['status'] === 'closed', 'con fecha propia se cierra al comenzar el día siguiente');

$GLOBALS['flacso_test_post_meta'][505]['estado'] = 'cancelada';
$own_cancelled = FLACSO_Edicion::registration_availability(505, test_timestamp('2027-01-10 12:00:00'));
availability_assert($own_cancelled['status'] === 'closed', 'la cancelación prevalece sobre la fecha propia');

$GLOBALS['flacso_test_post_meta'][505] = ['estado' => 'planificada', 'fecha_inicio' => '2027-03-18', 'fecha_cierre_inscripcion' => '2027-02-31', 'preinscripcion_habilitada' => true];
$invalid = FLACSO_Edicion::registration_availability(505, test_timestamp('2027-03-28 12:00:00'));
availability_assert($invalid['until'] === '2027-03-28T23:59:59+00:00', 'una fecha propia inválida vuelve a la regla general');

function sanitize_text_field($value): string { return trim(strip_tags((string) $value)); }
$meetings = FLACSO_Edicion::sanitize_meetings([
    ['fecha' => '2027-03-18', 'titulo' => ' Encuentro inaugural '],
    ['fecha' => '2027-04-07', 'titulo' => ''],
]);
availability_assert($meetings[0]['titulo'] === 'Encuentro inaugural', 'se conserva el nombre del encuentro');
availability_assert(!array_key_exists('titulo', $meetings[1]), 'un encuentro sin nombre no guarda la clave');

echo "OK: seminar registration availability\n";
