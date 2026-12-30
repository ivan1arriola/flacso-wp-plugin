<?php
/**
 * Módulo de Publicaciones académicas.
 */

if (!defined('ABSPATH')) {
    exit;
}

flacso_require('modules/publicaciones/includes/class-flacso-publicaciones-campos.php');
flacso_require('modules/publicaciones/includes/class-flacso-publicaciones.php');
flacso_require('modules/publicaciones/includes/class-flacso-publicaciones-catalogo.php');
flacso_require('modules/publicaciones/includes/class-flacso-publicaciones-admin.php');

FLACSO_Publicaciones::init();
FLACSO_Publicaciones_Catalogo::init();
FLACSO_Publicaciones_Admin::init();
