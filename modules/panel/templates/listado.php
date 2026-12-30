<?php

if (!defined('ABSPATH')) {
    exit;
}

/** @var array<string,mixed> $page */
$offers = $page['section'] === 'ofertas';
$create = !$offers && FLACSO_Panel_Page::can_create_seminar() ? '<a class="boton boton--fuerte" href="' . esc_url(FLACSO_Panel_Page::url('seminarios/nuevo/')) . '">' . esc_html__('Nuevo seminario', 'flacso-uruguay') . '</a>' : '';
$trash = $offers ? [] : array_filter([
    __('Papelera de seminarios', 'flacso-uruguay') => FLACSO_Panel_WP_Admin::trash_url('seminario'),
    __('Papelera de ediciones', 'flacso-uruguay') => FLACSO_Panel_WP_Admin::trash_url('edicion'),
]);
// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- $create se escapa al armarlo.
?>
<?php if (!$page['items']) : ?>
    <div class="cabeza"><h1><?php echo esc_html($page['title']); ?></h1><?php echo $create; ?></div>
    <div class="vacio"><h2><?php echo $offers ? esc_html__('No tenés ofertas asignadas', 'flacso-uruguay') : esc_html__('No tenés seminarios asignados', 'flacso-uruguay'); ?></h2><p><?php esc_html_e('Pedí la asignación a quien administra el sitio.', 'flacso-uruguay'); ?></p></div>
    <?php return; ?>
<?php endif; ?>
<div class="cabeza"><div><h1><?php echo esc_html($page['title']); ?></h1><p id="cuenta" role="status"><?php echo count($page['items']); ?> <?php esc_html_e('en total', 'flacso-uruguay'); ?></p>
    <?php if ($trash) : ?><p class="enlaces"><?php foreach ($trash as $label => $url) : ?><a href="<?php echo esc_url($url); ?>"><?php echo esc_html($label); ?></a><?php endforeach; ?></p><?php endif; ?>
</div><?php echo $create; ?></div>
<div class="filtros">
    <div class="campo"><label for="buscar"><?php esc_html_e('Buscar por nombre', 'flacso-uruguay'); ?></label><input id="buscar" type="search" autocomplete="off"></div>
    <label class="opcion"><input type="checkbox" id="solo-abiertas"> <?php esc_html_e('Solo con preinscripción abierta', 'flacso-uruguay'); ?></label>
</div>
<table class="tabla" id="listado">
    <thead><tr><th scope="col"><?php echo $offers ? esc_html__('Oferta', 'flacso-uruguay') : esc_html__('Seminario', 'flacso-uruguay'); ?></th><th scope="col"><?php echo $offers ? esc_html__('Cohorte más reciente', 'flacso-uruguay') : esc_html__('Edición más reciente', 'flacso-uruguay'); ?></th><th scope="col"><?php esc_html_e('Comienza', 'flacso-uruguay'); ?></th><th scope="col"><?php esc_html_e('Preinscripción', 'flacso-uruguay'); ?></th></tr></thead>
    <tbody>
        <?php foreach ($page['items'] as $item) :
            $latest = $item['ultima'];
            $open = $item['abierta']; ?>
            <tr<?php echo $open ? ' data-abierta' : ''; ?>>
                <td><a href="<?php echo esc_url(FLACSO_Panel_Page::url($page['section'] . '/' . $item['id'] . '/')); ?>"><?php echo esc_html($item['nombre'] ?: __('(sin nombre)', 'flacso-uruguay')); ?></a><?php echo $item['estado_publicacion'] === 'publish' ? '' : ' <span class="cerrada">' . esc_html__('sin publicar', 'flacso-uruguay') . '</span>'; ?></td>
                <td data-t="<?php echo $offers ? esc_attr__('Cohorte', 'flacso-uruguay') : esc_attr__('Edición', 'flacso-uruguay'); ?>"><?php echo $latest ? esc_html($latest['nombre']) : esc_html__('Ninguna', 'flacso-uruguay'); ?></td>
                <td data-t="<?php esc_attr_e('Comienza', 'flacso-uruguay'); ?>" class="num"><?php echo esc_html(($latest ? FLACSO_Panel_Data::start($latest) : '') ?: __('Sin fecha', 'flacso-uruguay')); ?></td>
                <td data-t="<?php esc_attr_e('Preinscripción', 'flacso-uruguay'); ?>"><?php FLACSO_Panel_Page::registration_mark($open); ?></td>
            </tr>
        <?php endforeach; ?>
    </tbody>
</table>
<div class="vacio" id="nada" hidden><h2><?php esc_html_e('No hay resultados', 'flacso-uruguay'); ?></h2><p><?php esc_html_e('Ningún nombre coincide con lo que buscás.', 'flacso-uruguay'); ?></p><button type="button" class="boton" id="limpiar"><?php esc_html_e('Ver todo', 'flacso-uruguay'); ?></button></div>
