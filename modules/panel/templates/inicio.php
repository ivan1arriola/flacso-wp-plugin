<?php

if (!defined('ABSPATH')) {
    exit;
}

/** @var array<string,mixed> $page */
$upcoming = $page['data']['proximos'];
$incomplete = $page['data']['incompletos'];
$months = [];
foreach ($upcoming as $item) {
    $months[substr($item['fecha_inicio'], 0, 7)][] = $item;
}
?>
<div class="cabeza"><div><h1><?php echo esc_html($page['title']); ?></h1><p><?php esc_html_e('Cohortes y ediciones que todavía no empezaron.', 'flacso-uruguay'); ?></p></div></div>
<div class="dos">
    <div>
        <?php if (!$months) : ?>
            <div class="vacio"><h2><?php esc_html_e('No hay comienzos cargados', 'flacso-uruguay'); ?></h2><p><?php esc_html_e('Para cargar uno, abrí una oferta o un seminario y creá su cohorte o edición.', 'flacso-uruguay'); ?></p><a class="boton" href="<?php echo esc_url(FLACSO_Panel_Page::url('ofertas/')); ?>"><?php esc_html_e('Ver ofertas', 'flacso-uruguay'); ?></a></div>
        <?php endif; ?>
        <?php foreach ($months as $month => $items) : ?>
            <section class="panel">
                <header><h2><?php echo esc_html(ucfirst((string) wp_date('F', strtotime($month . '-15 12:00:00'))) . ' ' . substr((string) $month, 0, 4)); ?></h2><span><?php
                    /* translators: %d: cantidad. */
                    echo esc_html(sprintf(_n('%d comienzo', '%d comienzos', count($items), 'flacso-uruguay'), count($items)));
                ?></span></header>
                <ul>
                    <?php foreach ($items as $item) :
                        $exact = in_array($item['precision_fecha_inicio'] ?? 'dia', ['dia', ''], true); ?>
                        <li><a class="fecha" href="<?php echo esc_url(FLACSO_Panel_Page::url($item['entidad'] . '/' . $item['id'] . '/')); ?>">
                            <?php if ($exact) : ?><time datetime="<?php echo esc_attr($item['fecha_inicio']); ?>"><?php echo (int) substr($item['fecha_inicio'], 8, 2); ?></time><?php else : ?><span class="sin-dia"><?php esc_html_e('Día a confirmar', 'flacso-uruguay'); ?></span><?php endif; ?>
                            <span><b><?php echo esc_html($item['padre'] ?: __('Sin oferta ni seminario', 'flacso-uruguay')); ?></b><span><?php echo esc_html($item['nombre'] . ($item['estado_publicacion'] === 'publish' ? '' : ' · ' . __('sin publicar', 'flacso-uruguay'))); ?></span></span>
                            <?php if ($item['preinscripcion']['abierta']) : ?><span class="abierta"><?php esc_html_e('Preinscripción abierta', 'flacso-uruguay'); ?></span><?php else : ?><span class="cerrada"><?php esc_html_e('Preinscripción cerrada', 'flacso-uruguay'); ?></span><?php endif; ?>
                        </a></li>
                    <?php endforeach; ?>
                </ul>
            </section>
        <?php endforeach; ?>
    </div>
    <div class="lado">
        <section class="panel">
            <header><h2><?php esc_html_e('Preinscripciones abiertas', 'flacso-uruguay'); ?></h2></header>
            <ul>
                <?php foreach (['ofertas' => __('Ofertas', 'flacso-uruguay'), 'seminarios' => __('Seminarios', 'flacso-uruguay')] as $entity => $label) : ?>
                    <li><a href="<?php echo esc_url(FLACSO_Panel_Page::url($entity . '/?abiertas=1')); ?>"><b><?php echo esc_html($label); ?></b><span><?php
                        /* translators: %d: cantidad. */
                        echo esc_html(sprintf(_n('%d abierta', '%d abiertas', $page['data']['abiertas'][$entity], 'flacso-uruguay'), $page['data']['abiertas'][$entity]));
                    ?></span></a></li>
                <?php endforeach; ?>
            </ul>
        </section>
        <section class="panel">
            <header><h2><?php esc_html_e('Datos incompletos', 'flacso-uruguay'); ?></h2><?php if ($incomplete) : ?><span><?php echo count($incomplete); ?></span><?php endif; ?></header>
            <?php if (!$incomplete) : ?><p><?php esc_html_e('No falta ningún dato en lo que está por comenzar.', 'flacso-uruguay'); ?></p><?php endif; ?>
            <ul>
                <?php foreach ($incomplete as $item) : ?>
                    <li><a href="<?php echo esc_url(FLACSO_Panel_Page::url($item['entidad'] . '/' . $item['id'] . '/')); ?>"><b><?php echo esc_html($item['padre'] ?: $item['nombre']); ?></b><span><?php
                        /* translators: 1: cohorte o edición, 2: datos que faltan. */
                        echo esc_html(sprintf(__('%1$s. Falta: %2$s', 'flacso-uruguay'), $item['nombre'], implode(', ', $item['faltan'])));
                    ?></span></a></li>
                <?php endforeach; ?>
            </ul>
        </section>
    </div>
</div>
