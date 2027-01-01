<?php

$root = dirname(__DIR__);
$meta_js = file_get_contents($root . '/includes/core/assets/meta-tracking.js');
$ga4_js = file_get_contents($root . '/includes/core/assets/ga4-events.js');
$php = file_get_contents($root . '/includes/core/class-flacso-meta-tracking.php');
$doc = file_get_contents($root . '/docs/integraciones/mapa-de-eventos-medicion.md');

function ga4_alias_assert($condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
}

ga4_alias_assert(strpos($php, "apply_filters('flacso_ga4_preinscripcion_click_alias', true)") !== false, 'el alias debe poder apagarse con un filtro y estar activo por defecto');
ga4_alias_assert(substr_count($php, "'legacyClickAlias' => \$legacy_click_alias") === 2, 'la configuración debe llegar a ga4-events.js y a meta-tracking.js');
ga4_alias_assert(strpos($meta_js, 'ga4Name === "begin_checkout" && config.legacyClickAlias') !== false, 'el espejo de Meta solo emite el alias para begin_checkout y con el interruptor activo');
ga4_alias_assert(strpos($meta_js, 'window.flacsoTrackGA4("preinscripcion_click"') !== false, 'el alias debe salir por GA4');
ga4_alias_assert(strpos($ga4_js, 'trackGA4("preinscripcion_click", Object.assign({ alias_of: "begin_checkout" }, params))') !== false, 'el respaldo de GA4 debe emitir el alias con alias_of');
ga4_alias_assert(strpos($meta_js, 'track("track", "preinscripcion_click"') === false, 'el alias nunca debe enviarse a Meta');
ga4_alias_assert(strpos($doc, 'preinscripcion_click') !== false && strpos($doc, 'generate_lead') !== false && strpos($doc, 'begin_checkout') !== false, 'el mapa de eventos debe documentar los tres eventos');
ga4_alias_assert(strpos($doc, 'flacso_ga4_preinscripcion_click_alias') !== false, 'la documentación debe explicar cómo apagar el alias');

echo "OK ga4 click alias contract\n";
