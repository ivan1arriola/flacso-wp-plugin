<?php
/**
 * Módulo de Libros.
 */

if (!defined('ABSPATH')) {
    exit;
}

flacso_require('modules/libros/includes/class-flacso-libros.php');
flacso_require('modules/libros/includes/class-flacso-libros-admin.php');

FLACSO_Libros::init();
FLACSO_Libros_Admin::init();
