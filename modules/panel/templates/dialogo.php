<?php

if (!defined('ABSPATH')) {
    exit;
}

/** Confirmación de abrir o cerrar la preinscripción y de mandar a la papelera; panel.js pone los textos. */
?>
<dialog id="dialogo" aria-labelledby="dialogo-titulo"><h2 id="dialogo-titulo"></h2><p id="dialogo-texto"></p><form method="dialog"><button class="boton" value=""><?php esc_html_e('Cancelar', 'flacso-uruguay'); ?></button><button class="boton boton--fuerte" value="si" id="dialogo-si"></button></form></dialog>
