<?php
/**
 * Panel propio de contenido académico en /wp-flacso-admin/, fuera de wp-admin.
 *
 * @package FLACSO_Uruguay
 */

if (!defined('ABSPATH')) {
    exit;
}

require_once __DIR__ . '/includes/class-panel-router.php';
require_once __DIR__ . '/includes/class-panel-data.php';
require_once __DIR__ . '/includes/class-panel-forms.php';
require_once __DIR__ . '/includes/class-panel-page.php';
require_once __DIR__ . '/includes/class-panel-wp-admin.php';

FLACSO_Panel_Page::init();
FLACSO_Panel_WP_Admin::init();
