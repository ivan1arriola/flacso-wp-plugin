<?php

if (!defined('ABSPATH')) {
    exit;
}

/** @var array<string,mixed> $page */
$entity = $page['entity'];
$record = $page['record'];
$parent = $page['parent'];
$cohorts = $entity === 'cohortes';
$seminar = $entity === 'seminarios';
$is_new = empty($record['id']);
$parent_path = $page['section'] . '/' . ($parent ? $parent['id'] . '/' : '');
$steps = [[$cohorts ? __('Ofertas', 'flacso-uruguay') : __('Seminarios', 'flacso-uruguay'), $page['section'] . '/']];
if ($parent) {
    $steps[] = [$parent['nombre'], $parent_path];
}
$steps[] = [$page['title']];
FLACSO_Panel_Forms::load_people($record);
wp_enqueue_media();
FLACSO_Panel_Page::breadcrumb($steps);
?>
<div class="cabeza"><div><h1><?php echo esc_html($page['title']); ?></h1><p><?php echo $seminar ? esc_html__('Se crea en borrador. Después de guardarlo, agregale su primera edición.', 'flacso-uruguay') : esc_html($parent['nombre'] ?? __('No tiene oferta ni seminario asignado. Elegilo en «Estado y precios».', 'flacso-uruguay')); ?></p></div></div>
<noscript><div class="aviso"><h2><?php esc_html_e('Para guardar hace falta JavaScript', 'flacso-uruguay'); ?></h2><p><?php esc_html_e('Activalo en tu navegador y volvé a cargar la página.', 'flacso-uruguay'); ?></p></div></noscript>
<div class="aviso" id="aviso" role="alert" tabindex="-1" hidden></div>
<?php if ($seminar) : ?>
<?php elseif ($is_new) : ?>
    <p class="nota"><?php esc_html_e('La preinscripción se abre después de guardar.', 'flacso-uruguay'); ?></p>
<?php else :
    $level = 2;
    include __DIR__ . '/preinscripcion.php';
endif; ?>
<form id="formulario" novalidate>
    <div data-entidad="<?php echo esc_attr($entity); ?>"><?php FLACSO_Panel_Forms::render($entity, $record);
    if (!$is_new) {
        $editions = 0;
        include __DIR__ . '/papelera.php';
    } ?></div>
    <div class="guardar"><p id="estado-guardado" role="status"><?php esc_html_e('Sin cambios', 'flacso-uruguay'); ?></p><a class="boton" href="<?php echo esc_url(FLACSO_Panel_Page::url($parent_path)); ?>"><?php echo $seminar ? esc_html__('Volver a seminarios', 'flacso-uruguay') : ($cohorts ? esc_html__('Volver a la oferta', 'flacso-uruguay') : esc_html__('Volver al seminario', 'flacso-uruguay')); ?></a><button class="boton boton--fuerte" id="guardar" disabled><?php echo $is_new ? ($seminar ? esc_html__('Crear seminario', 'flacso-uruguay') : ($cohorts ? esc_html__('Crear cohorte', 'flacso-uruguay') : esc_html__('Crear edición', 'flacso-uruguay'))) : esc_html__('Guardar cambios', 'flacso-uruguay'); ?></button></div>
</form>
<?php FLACSO_Panel_Forms::render_people(); ?>
<?php include __DIR__ . '/dialogo.php'; ?>
<script type="application/json" id="panel-config"><?php echo FLACSO_Panel_Page::config([$entity => $record]); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON con < > & escapados. ?></script>
