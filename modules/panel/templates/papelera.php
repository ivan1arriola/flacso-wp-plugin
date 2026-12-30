<?php

if (!defined('ABSPATH')) {
    exit;
}

/** Botón para mandar a la papelera un registro guardado. */
/** @var string $entity */
/** @var array<string,mixed> $record */
/** @var int $editions Ediciones que dependen del registro. */
if (!current_user_can('delete_post', $record['id'])) {
    return;
}
$labels = ['seminarios' => __('Mandar el seminario a la papelera', 'flacso-uruguay'), 'ediciones' => __('Mandar la edición a la papelera', 'flacso-uruguay'), 'cohortes' => __('Mandar la cohorte a la papelera', 'flacso-uruguay')];
?>
<div class="retirar">
    <?php if ($editions) : ?>
        <p><?php
            /* translators: %d: cantidad de ediciones. */
            echo esc_html(sprintf(_n('Tiene %d edición. Para mandar el seminario a la papelera, mandá primero la edición.', 'Tiene %d ediciones. Para mandar el seminario a la papelera, mandalas primero.', $editions, 'flacso-uruguay'), $editions));
        ?></p>
    <?php else : ?>
        <button type="button" class="boton boton--peligro" data-papelera="<?php echo esc_attr($entity); ?>"><?php echo esc_html($labels[$entity]); ?></button>
    <?php endif; ?>
</div>
