<?php

if (!defined('ABSPATH')) {
    exit;
}

/** @var array<string,mixed> $page */
$record = $page['record'];
$new = FLACSO_Panel_Page::url('cohortes/nueva/?oferta=' . $record['id']);
$new_label = __('Nueva cohorte', 'flacso-uruguay');
$states = ['planificada' => __('Planificada', 'flacso-uruguay'), 'en_curso' => __('En curso', 'flacso-uruguay'), 'finalizada' => __('Finalizada', 'flacso-uruguay'), 'cancelada' => __('Cancelada', 'flacso-uruguay')];
FLACSO_Panel_Page::breadcrumb([[__('Ofertas', 'flacso-uruguay'), 'ofertas/'], [$page['title']]]);
?>
<div class="cabeza">
    <div><h1><?php echo esc_html($page['title']); ?></h1><p class="enlaces">
        <?php if ($record['estado_publicacion'] === 'publish') : ?><a href="<?php echo esc_url((string) get_permalink($record['id'])); ?>"><?php esc_html_e('Ver en el sitio', 'flacso-uruguay'); ?></a><?php endif; ?>
        <a href="<?php echo esc_url((string) get_edit_post_link($record['id'], 'raw')); ?>"><?php echo esc_html__('Editar la oferta en WordPress', 'flacso-uruguay'); ?></a>
        <?php if (FLACSO_Panel_WP_Admin::trash_url('cohorte') !== '') : ?><a href="<?php echo esc_url(FLACSO_Panel_WP_Admin::trash_url('cohorte')); ?>"><?php esc_html_e('Papelera de cohortes', 'flacso-uruguay'); ?></a><?php endif; ?>
    </p></div>
    <?php if ($page['children']) : ?><a class="boton boton--fuerte" href="<?php echo esc_url($new); ?>"><?php echo esc_html($new_label); ?></a><?php endif; ?>
</div>
<h2><?php echo esc_html__('Cohortes', 'flacso-uruguay'); ?></h2>
<?php if (!$page['children']) : ?>
    <div class="vacio"><h3><?php echo esc_html__('Esta oferta no tiene cohortes', 'flacso-uruguay'); ?></h3><p><?php echo esc_html__('Creá la primera con su número y su comienzo.', 'flacso-uruguay'); ?></p><a class="boton boton--fuerte" href="<?php echo esc_url($new); ?>"><?php echo esc_html($new_label); ?></a></div>
<?php else : ?>
    <table class="tabla">
        <thead><tr><th scope="col"><?php echo esc_html__('Cohorte', 'flacso-uruguay'); ?></th><th scope="col"><?php esc_html_e('Comienza', 'flacso-uruguay'); ?></th><th scope="col"><?php esc_html_e('Estado', 'flacso-uruguay'); ?></th><th scope="col"><?php esc_html_e('Preinscripción', 'flacso-uruguay'); ?></th></tr></thead>
        <tbody>
            <?php foreach ($page['children'] as $child) : ?>
                <tr>
                    <td><a href="<?php echo esc_url(FLACSO_Panel_Page::url('cohortes/' . $child['id'] . '/')); ?>"><?php echo esc_html($child['nombre']); ?></a><?php echo $child['estado_publicacion'] === 'publish' ? '' : ' <span class="cerrada">' . esc_html__('sin publicar', 'flacso-uruguay') . '</span>'; ?></td>
                    <td data-t="<?php esc_attr_e('Comienza', 'flacso-uruguay'); ?>" class="num"><?php echo esc_html(FLACSO_Panel_Data::start($child) ?: __('Sin fecha', 'flacso-uruguay')); ?></td>
                    <td data-t="<?php esc_attr_e('Estado', 'flacso-uruguay'); ?>"><?php echo esc_html($states[$child['estado']] ?? __('Sin completar', 'flacso-uruguay')); ?></td>
                    <td data-t="<?php esc_attr_e('Preinscripción', 'flacso-uruguay'); ?>"><?php FLACSO_Panel_Page::registration_mark((bool) $child['preinscripcion']['abierta']); ?></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
<?php endif; ?>
