<?php
/**
 * Gestión de assets (estilos y scripts) del plugin
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Registra assets en init para permitir que el bloque los use por handle.
 */
function fc_register_assets() {
	// Siempre registrar; se encolarán cuando sea necesario.
	wp_register_style( 'fc-bootstrap', 'https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css', [], '5.3.3' );

	wp_register_style( 'fc-iti', 'https://cdn.jsdelivr.net/npm/intl-tel-input@18.6.1/build/css/intlTelInput.min.css', [], '18.6.1' );
	wp_register_script( 'fc-iti', 'https://cdn.jsdelivr.net/npm/intl-tel-input@18.6.1/build/js/intlTelInput.min.js', [], '18.6.1', true );

	$css_path = FC_PLUGIN_DIR . 'assets/css/formulario-consultas.css';
	$js_path  = FC_PLUGIN_DIR . 'assets/js/formulario-consultas.js';
	$css_ver  = is_readable( $css_path ) ? (string) filemtime( $css_path ) : FC_PLUGIN_VERSION;
	$js_ver   = is_readable( $js_path ) ? (string) filemtime( $js_path ) : FC_PLUGIN_VERSION;

	wp_register_style( 'fc-styles', FC_PLUGIN_URL . 'assets/css/formulario-consultas.css', [], $css_ver );
	wp_register_script( 'fc-scripts', FC_PLUGIN_URL . 'assets/js/formulario-consultas.js', [ 'jquery' ], $js_ver, true );
}
add_action( 'init', 'fc_register_assets' );

/**
 * Encola estilos y scripts del plugin cuando se renderiza el formulario.
 */
function fc_enqueue_assets() {
    $load_bootstrap = get_option( 'fc_cargar_bootstrap', '1' ) === '1';
	if ( $load_bootstrap ) {
		// Otra copia, impresa después, repondría la fuente y los colores por defecto de Bootstrap.
		wp_enqueue_style( wp_style_is( 'bootstrap-css', 'registered' ) ? 'bootstrap-css' : 'fc-bootstrap' );
	}
	wp_enqueue_style( 'fc-styles' );
	wp_enqueue_script( 'fc-scripts' );

	// Cargar reCAPTCHA v3 si está activo y configurado con ambas claves
	if ( get_option( 'fc_use_recaptcha', '0' ) === '1' ) {
		$site_key   = trim( (string) get_option( 'fc_recaptcha_site_key', '' ) );
		$secret_key = trim( (string) get_option( 'fc_recaptcha_secret_key', '' ) );
		if ( '' !== $site_key && '' !== $secret_key ) {
			wp_enqueue_script( 'fc-recaptcha', 'https://www.google.com/recaptcha/api.js?render=' . rawurlencode( $site_key ), [], null, true );
			wp_add_inline_script( 'fc-recaptcha', '
				window.fcAcquireRecaptchaToken = function() {
					return new Promise(function(resolve, reject) {
						if (typeof grecaptcha === "undefined" || !grecaptcha.ready) {
							reject(new Error("reCAPTCHA unavailable"));
							return;
						}
						grecaptcha.ready(function() {
							grecaptcha.execute("' . esc_js( $site_key ) . '", {action: "fc_submit"}).then(resolve, reject);
						});
					});
				};
				document.addEventListener("DOMContentLoaded", function() {
					var form = document.getElementById("fc-form");
					if (!form || form.getAttribute("data-fc-js-v2") === "1" || form.getAttribute("data-fc-available") === "0") {
						return;
					}
					form.addEventListener("submit", function(e) {
						if (form.getAttribute("data-fc-js-v2") === "1") {
							return;
						}
						e.preventDefault();
						window.fcAcquireRecaptchaToken().then(function(token) {
							var input = form.querySelector("input[name=\"fc_recaptcha_token\"]");
							if (!input) {
								input = document.createElement("input");
								input.type = "hidden";
								input.name = "fc_recaptcha_token";
								form.appendChild(input);
							}
							input.value = token;
							HTMLFormElement.prototype.submit.call(form);
						});
					});
				});
			' );
		}
	}
}
