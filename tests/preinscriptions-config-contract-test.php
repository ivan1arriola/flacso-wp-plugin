<?php

declare(strict_types=1);

define('ABSPATH', __DIR__ . '/');

require __DIR__ . '/../modules/preinscripciones/includes/class-preinscriptions-config.php';

function flacso_preinscriptions_assert_same($expected, $actual, string $message): void {
    if ($expected !== $actual) {
        fwrite(STDERR, "FAIL: {$message}\nExpected: " . var_export($expected, true) . "\nActual: " . var_export($actual, true) . "\n");
        exit(1);
    }
}

flacso_preinscriptions_assert_same([], FLACSO_Preinscriptions_Config::sanitize_text_list(null), 'a non-list value becomes an empty list');
flacso_preinscriptions_assert_same(
    ['Educación', 'Gestión'],
    FLACSO_Preinscriptions_Config::sanitize_text_list([' Educación ', '<b>Gestión</b>', 'EDUCACIÓN', '', ['anidado']]),
    'texts are trimmed, stripped of tags and deduplicated without case'
);

$revision = FLACSO_Preinscriptions_Config::revision(['b' => ['y' => 1, 'x' => 'á'], 'a' => ['uno', 'dos']]);
flacso_preinscriptions_assert_same(
    'sha256:' . hash('sha256', '{"a":["uno","dos"],"b":{"x":"á","y":1}}'),
    $revision,
    'revision hashes the payload with sorted keys'
);
flacso_preinscriptions_assert_same(
    $revision,
    FLACSO_Preinscriptions_Config::revision(['a' => ['uno', 'dos'], 'b' => ['x' => 'á', 'y' => 1]]),
    'key order does not change the revision'
);
flacso_preinscriptions_assert_same(
    false,
    $revision === FLACSO_Preinscriptions_Config::revision(['a' => ['dos', 'uno'], 'b' => ['x' => 'á', 'y' => 1]]),
    'list order changes the revision'
);

echo "PASS: preinscriptions configuration contract\n";
