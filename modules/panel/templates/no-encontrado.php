<?php

if (!defined('ABSPATH')) {
    exit;
}

/** @var array<string,mixed> $page */
?>
<div class="cabeza"><div><h1><?php echo esc_html($page['title']); ?></h1><p><?php esc_html_e('Puede que el registro se haya borrado, que la dirección esté mal escrita o que no lo tengas asignado.', 'flacso-uruguay'); ?></p></div></div>
<a class="boton" href="<?php echo esc_url(FLACSO_Panel_Page::url()); ?>"><?php esc_html_e('Ir al inicio del panel', 'flacso-uruguay'); ?></a>
