<?php

if (!defined('ABSPATH')) {
    exit;
}

/** @var array<string,mixed> $page */
/** @var callable $asset */
$sections = ['inicio' => [__('Inicio', 'flacso-uruguay'), ''], 'ofertas' => [__('Ofertas', 'flacso-uruguay'), 'ofertas/'], 'seminarios' => [__('Seminarios', 'flacso-uruguay'), 'seminarios/']];
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?php echo esc_html($page['title'] . ' · ' . __('Panel de FLACSO Uruguay', 'flacso-uruguay')); ?></title>
<?php // phpcs:disable WordPress.WP.EnqueuedResources -- Documento propio, sin wp_head(): encolar no imprimiría nada. ?>
<link rel="stylesheet" href="<?php echo esc_url($asset('panel.css')); ?>">
<script src="<?php echo esc_url($asset('panel.js')); ?>" defer></script>
<?php // phpcs:enable WordPress.WP.EnqueuedResources ?>
</head>
<body>
<a class="saltar" href="#contenido"><?php esc_html_e('Ir al contenido', 'flacso-uruguay'); ?></a>
<header class="barra">
    <a class="marca" href="<?php echo esc_url(FLACSO_Panel_Page::url()); ?>"><img src="<?php echo esc_url($asset('emblema.png')); ?>" width="44" height="40" alt="FLACSO Uruguay"><span><?php esc_html_e('Panel', 'flacso-uruguay'); ?></span></a>
    <nav aria-label="<?php esc_attr_e('Secciones', 'flacso-uruguay'); ?>"><ul>
        <?php foreach ($sections as $key => [$label, $path]) : ?>
            <li><a href="<?php echo esc_url(FLACSO_Panel_Page::url($path)); ?>"<?php echo $page['section'] === $key ? ' aria-current="page"' : ''; ?>><?php echo esc_html($label); ?></a></li>
        <?php endforeach; ?>
    </ul></nav>
    <div class="cuenta">
        <p class="quien"><b><?php echo esc_html(wp_get_current_user()->display_name); ?></b><span><?php echo esc_html(FLACSO_Panel_Router::role_label(wp_get_current_user())); ?></span></p>
        <a href="<?php echo esc_url(home_url('/')); ?>"><?php esc_html_e('Ver sitio', 'flacso-uruguay'); ?></a>
        <a class="boton" href="<?php echo esc_url(wp_logout_url(home_url('/'))); ?>"><?php esc_html_e('Cerrar sesión', 'flacso-uruguay'); ?></a>
    </div>
</header>
<main id="contenido" tabindex="-1">
<?php include __DIR__ . '/' . $page['template'] . '.php'; ?>
</main>
<?php
// Editor de texto y biblioteca de medios; no se llama a wp_footer() para no cargar el tema.
if ($page['template'] === 'seminario') {
    wp_print_media_templates();
}
if (in_array($page['template'], ['formulario', 'seminario'], true)) {
    wp_print_footer_scripts();
}
?>
</body>
</html>
