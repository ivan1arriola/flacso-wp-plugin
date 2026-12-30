<?php

if (!defined('ABSPATH')) {
    exit;
}

/** Apertura y cierre de la preinscripción de una cohorte o edición guardada. */
/** @var string $entity */
/** @var array<string,mixed> $record */
/** @var array<string,mixed>|null $parent */
/** @var int $level Nivel del título. */
$open = (bool) $record['preinscripcion']['abierta'];
$block = FLACSO_Panel_Data::registration_block($entity, $record);
$siblings = $parent ? array_filter(FLACSO_Panel_Data::children($entity, $parent['id']), static fn(array $item): bool => $item['id'] !== $record['id'] && $item['preinscripcion']['abierta']) : [];
$describe = static fn(array $item): string => $item['nombre'] . ' (' . (FLACSO_Panel_Data::start($item) ?: __('sin fecha', 'flacso-uruguay')) . ')';
?>
<section class="preins<?php echo $open ? ' es-abierta' : ''; ?>" id="preinscripcion" aria-labelledby="preinscripcion-estado" data-nombre="<?php echo esc_attr($record['nombre']); ?>" data-hermanas="<?php echo esc_attr(implode(', ', array_map($describe, $siblings))); ?>"<?php echo $open ? ' data-abierta' : ''; ?>>
    <div><h<?php echo (int) $level; ?> id="preinscripcion-estado"><?php echo $open ? esc_html__('Preinscripción abierta', 'flacso-uruguay') : esc_html__('Preinscripción cerrada', 'flacso-uruguay'); ?></h<?php echo (int) $level; ?>><p><?php echo esc_html($block ?: ($open ? __('El portal recibe preinscripciones.', 'flacso-uruguay') : __('No recibe preinscripciones.', 'flacso-uruguay'))); ?></p></div>
    <?php if ($parent && ($open || $block === '')) : ?><button type="button" class="boton" id="alternar"><?php echo $open ? esc_html__('Cerrar preinscripción', 'flacso-uruguay') : esc_html__('Abrir preinscripción', 'flacso-uruguay'); ?></button><?php endif; ?>
</section>
