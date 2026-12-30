<?php

if (!defined('ABSPATH')) {
    exit;
}

/** @var array<string,mixed> $page */
$entity = $page['entity'];
$record = $page['record'];
$parent = $page['parent'];
$cohorts = $entity === 'cohortes';
$is_new = empty($record['id']);
$parent_path = $page['section'] . '/' . ($parent ? $parent['id'] . '/' : '');
$steps = [[$cohorts ? __('Ofertas', 'flacso-uruguay') : __('Seminarios', 'flacso-uruguay'), $page['section'] . '/']];
if ($parent) {
    $steps[] = [$parent['nombre'], $parent_path];
}
$steps[] = [$page['title']];
FLACSO_Panel_Forms::load_people($record);
FLACSO_Panel_Page::breadcrumb($steps);
?>
<div class="cabeza"><div><h1><?php echo esc_html($page['title']); ?></h1><p><?php echo esc_html($parent['nombre'] ?? __('No tiene oferta ni seminario asignado. Elegilo en «Estado y precios».', 'flacso-uruguay')); ?></p></div></div>
<noscript><div class="aviso"><h2><?php esc_html_e('Para guardar hace falta JavaScript', 'flacso-uruguay'); ?></h2><p><?php esc_html_e('Activalo en tu navegador y volvé a cargar la página.', 'flacso-uruguay'); ?></p></div></noscript>
<div class="aviso" id="aviso" role="alert" tabindex="-1" hidden></div>
<?php if ($is_new) : ?>
    <p class="nota"><?php esc_html_e('La preinscripción se abre después de guardar.', 'flacso-uruguay'); ?></p>
<?php else :
    $open = (bool) $record['preinscripcion']['abierta'];
    $block = FLACSO_Panel_Data::registration_block($entity, $record);
    $siblings = $parent ? array_filter(FLACSO_Panel_Data::children($entity, $parent['id']), static fn(array $item): bool => $item['id'] !== $record['id'] && $item['preinscripcion']['abierta']) : [];
    $describe = static fn(array $item): string => $item['nombre'] . ' (' . (FLACSO_Panel_Data::start($item) ?: __('sin fecha', 'flacso-uruguay')) . ')';
    ?>
    <section class="preins<?php echo $open ? ' es-abierta' : ''; ?>" id="preinscripcion" aria-labelledby="preinscripcion-estado" data-nombre="<?php echo esc_attr($page['title']); ?>" data-hermanas="<?php echo esc_attr(implode(', ', array_map($describe, $siblings))); ?>"<?php echo $open ? ' data-abierta' : ''; ?>>
        <div><h2 id="preinscripcion-estado"><?php echo $open ? esc_html__('Preinscripción abierta', 'flacso-uruguay') : esc_html__('Preinscripción cerrada', 'flacso-uruguay'); ?></h2><p role="status"><?php echo $open ? esc_html__('El portal recibe preinscripciones.', 'flacso-uruguay') : esc_html($block ?: __('No recibe preinscripciones.', 'flacso-uruguay')); ?></p></div>
        <?php if ($parent && ($open || $block === '')) : ?><button type="button" class="boton" id="alternar"><?php echo $open ? esc_html__('Cerrar preinscripción', 'flacso-uruguay') : esc_html__('Abrir preinscripción', 'flacso-uruguay'); ?></button><?php endif; ?>
    </section>
<?php endif; ?>
<form id="formulario" novalidate>
    <?php FLACSO_Panel_Forms::render($entity, $record); ?>
    <div class="guardar"><p id="estado-guardado" role="status"><?php esc_html_e('Sin cambios', 'flacso-uruguay'); ?></p><a class="boton" href="<?php echo esc_url(FLACSO_Panel_Page::url($parent_path)); ?>"><?php echo $cohorts ? esc_html__('Volver a la oferta', 'flacso-uruguay') : esc_html__('Volver al seminario', 'flacso-uruguay'); ?></a><button class="boton boton--fuerte" id="guardar" disabled><?php echo $is_new ? ($cohorts ? esc_html__('Crear cohorte', 'flacso-uruguay') : esc_html__('Crear edición', 'flacso-uruguay')) : esc_html__('Guardar cambios', 'flacso-uruguay'); ?></button></div>
</form>
<?php FLACSO_Panel_Forms::render_people(); ?>
<dialog id="dialogo" aria-labelledby="dialogo-titulo"><h2 id="dialogo-titulo"></h2><p id="dialogo-texto"></p><form method="dialog"><button class="boton" value=""><?php esc_html_e('Cancelar', 'flacso-uruguay'); ?></button><button class="boton boton--fuerte" value="si" id="dialogo-si"></button></form></dialog>
<script type="application/json" id="panel-config"><?php echo FLACSO_Panel_Page::config($entity, $record); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON con < > & escapados. ?></script>
