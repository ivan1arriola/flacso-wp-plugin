<?php

if (!defined('ABSPATH')) {
    exit;
}

/** Seminario y una de sus ediciones: dos bloques separados y un solo guardado. */
/** @var array<string,mixed> $page */
$seminar = $page['record'];
$edition = $page['edition'];
$is_new = $edition && empty($edition['id']);
$path = $edition ? FLACSO_Panel_Page::edition_path($seminar['id'], $edition['id'] ?? 0) : 'seminarios/' . $seminar['id'] . '/';
$new_url = FLACSO_Panel_Page::url(FLACSO_Panel_Page::edition_path($seminar['id'], 0));
$color = $seminar['oferta_academica_id'] ? FLACSO_Panel_Data::offers_with_color($seminar['oferta_academica_id'])[$seminar['oferta_academica_id']]['color'] : '';
$labels = [];
foreach (FLACSO_Panel_Forms::sections('seminarios') as $section) {
    foreach ($section['campos'] as $name => $field) {
        if (in_array($name, $seminar['heredados'], true)) {
            $labels[] = $field['label'];
        }
    }
}
FLACSO_Panel_Forms::load_people($edition ?? []);
wp_enqueue_media();
FLACSO_Panel_Page::breadcrumb([[__('Seminarios', 'flacso-uruguay'), 'seminarios/'], [$page['title']]]);
?>
<div class="cabeza"><div><h1><?php echo esc_html($page['title']); ?></h1>
    <?php if ($seminar['estado_publicacion'] === 'publish') : ?><p class="enlaces"><a href="<?php echo esc_url((string) get_permalink($seminar['id'])); ?>"><?php esc_html_e('Ver en el sitio', 'flacso-uruguay'); ?></a></p><?php endif; ?>
</div></div>
<noscript><div class="aviso"><h2><?php esc_html_e('Para guardar hace falta JavaScript', 'flacso-uruguay'); ?></h2><p><?php esc_html_e('Activalo en tu navegador y volvé a cargar la página.', 'flacso-uruguay'); ?></p></div></noscript>
<div class="aviso" id="aviso" role="alert" tabindex="-1" hidden></div>
<form id="formulario" novalidate>
    <section class="bloque" data-entidad="seminarios" aria-labelledby="bloque-seminario"<?php echo $color === '' ? '' : ' style="--oferta:' . esc_attr($color) . '"'; ?>>
        <header><h2 id="bloque-seminario"><?php esc_html_e('Seminario', 'flacso-uruguay'); ?></h2><p><?php esc_html_e('Vale para todas las ediciones', 'flacso-uruguay'); ?></p></header>
        <?php if ($labels) : ?>
            <p class="nota" id="heredados"><?php
                /* translators: %s: nombres de campos. */
                echo esc_html(sprintf(__('Estos datos vienen del formato anterior y hoy no se ven en el sitio: %s. Revisalos: se publican la próxima vez que guardes el seminario.', 'flacso-uruguay'), implode(', ', $labels)));
            ?></p>
        <?php endif; ?>
        <?php FLACSO_Panel_Forms::render('seminarios', $seminar, 3);
        [$entity, $record, $editions] = ['seminarios', $seminar, count($page['editions'])];
        include __DIR__ . '/papelera.php'; ?>
    </section>
    <section class="bloque" data-entidad="ediciones" aria-labelledby="bloque-edicion">
        <header><h2 id="bloque-edicion"><?php esc_html_e('Edición', 'flacso-uruguay'); ?></h2>
            <?php if ($edition) : ?>
                <nav aria-label="<?php esc_attr_e('Ediciones del seminario', 'flacso-uruguay'); ?>"><ul class="ediciones">
                    <?php foreach ($page['editions'] as $item) : ?>
                        <li><a href="<?php echo esc_url(FLACSO_Panel_Page::url(FLACSO_Panel_Page::edition_path($seminar['id'], $item['id']))); ?>"<?php echo $item['id'] === ($edition['id'] ?? 0) ? ' aria-current="page"' : ''; ?>><?php echo esc_html($item['nombre']); ?> <span><?php echo esc_html(($item['estado_publicacion'] === 'publish' ? '' : __('sin publicar', 'flacso-uruguay') . ', ') . (FLACSO_Panel_Data::start($item) ?: __('sin fecha', 'flacso-uruguay'))); ?></span></a></li>
                    <?php endforeach; ?>
                    <li><a href="<?php echo esc_url($new_url); ?>"<?php echo $is_new ? ' aria-current="page"' : ''; ?>><?php esc_html_e('Nueva edición', 'flacso-uruguay'); ?></a></li>
                </ul></nav>
            <?php endif; ?>
        </header>
        <?php if (!$edition) : ?>
            <div class="vacio"><h3><?php esc_html_e('Este seminario no tiene ediciones', 'flacso-uruguay'); ?></h3><p><?php esc_html_e('Creá la primera con su fecha de inicio y sus docentes.', 'flacso-uruguay'); ?></p><a class="boton boton--fuerte" href="<?php echo esc_url($new_url); ?>"><?php esc_html_e('Nueva edición', 'flacso-uruguay'); ?></a></div>
        <?php else :
            if ($is_new) : ?>
                <p class="nota"><?php esc_html_e('La edición se crea al guardar. La preinscripción se abre después.', 'flacso-uruguay'); ?></p>
            <?php else :
                [$entity, $record, $parent, $level] = ['ediciones', $edition, $seminar, 3];
                include __DIR__ . '/preinscripcion.php';
            endif;
            FLACSO_Panel_Forms::render('ediciones', $edition, 3);
            if (!$is_new) {
                [$entity, $record, $editions] = ['ediciones', $edition, 0];
                include __DIR__ . '/papelera.php';
            }
        endif; ?>
    </section>
    <div class="guardar"><p id="estado-guardado" role="status"><?php esc_html_e('Sin cambios', 'flacso-uruguay'); ?></p><a class="boton" href="<?php echo esc_url(FLACSO_Panel_Page::url('seminarios/')); ?>"><?php esc_html_e('Volver a seminarios', 'flacso-uruguay'); ?></a><button class="boton boton--fuerte" id="guardar" disabled><?php esc_html_e('Guardar cambios', 'flacso-uruguay'); ?></button></div>
</form>
<?php FLACSO_Panel_Forms::render_people(); ?>
<?php include __DIR__ . '/dialogo.php'; ?>
<script type="application/json" id="panel-config"><?php echo FLACSO_Panel_Page::config(['seminarios' => $seminar] + ($edition ? ['ediciones' => $edition] : []), $path); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON con < > & escapados. ?></script>
