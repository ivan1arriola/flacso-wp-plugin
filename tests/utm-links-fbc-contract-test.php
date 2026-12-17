<?php

$root = dirname(__DIR__);
$js = file_get_contents($root . '/includes/core/assets/utm-links.js');
$php = file_get_contents($root . '/includes/core/class-flacso-meta-tracking.php');

function utm_links_fbc_assert($condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
}

utm_links_fbc_assert(strpos($js, "'fbclid'") !== false, 'el fbclid debe seguir entre las claves que viajan al portal');
utm_links_fbc_assert(strpos($js, "link.hostname !== FORM_HOST") !== false, 'solo se decoran los enlaces al portal de preinscripciones');
utm_links_fbc_assert(strpos($js, "cfg.writeFbc === true") !== false, 'la cookie _fbc solo se escribe si PHP habilita el seguimiento de Meta');
utm_links_fbc_assert(strpos($js, "domain=.flacso.edu.uy") !== false, 'la cookie _fbc debe compartirse con el portal (.flacso.edu.uy)');
utm_links_fbc_assert(strpos($js, "readCookie('_fbc')) return") !== false, 'no se debe pisar una cookie _fbc escrita por el píxel');
utm_links_fbc_assert(strpos($js, "TTL_MS / 1000") !== false, 'la cookie _fbc debe vivir lo mismo que la campaña guardada (30 días)');
utm_links_fbc_assert(strpos($js, 'fbclidFromFbc(readCookie') !== false, 'sin fbclid guardado se recupera de la cookie _fbc para anexarlo al enlace');
utm_links_fbc_assert(strpos($php, "window.flacsoUtmConfig = ") !== false, 'PHP debe pasar la configuración al script de enlaces');
utm_links_fbc_assert(strpos($php, "'writeFbc' => \$settings['enabled'] && \$settings['pixel_id'] !== ''") !== false, 'writeFbc depende de que Meta esté habilitado y tenga píxel');

echo "OK utm-links fbc contract\n";
