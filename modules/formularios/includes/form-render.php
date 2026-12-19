<?php
/**
 * Renderizado del formulario y registro de bloques Gutenberg
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Render del formulario (usado por el bloque y shortcode)
 */
function fc_render_form( $atts = [] ) {
    $atts = shortcode_atts(
        [
            'titulo'             => '',
            'mostrar_encabezado' => true,
        ],
        $atts
    );
    $mostrar_encabezado = wp_validate_boolean( $atts['mostrar_encabezado'] );
    fc_enqueue_assets();

    $recaptcha_required = function_exists( 'fc_is_recaptcha_required' )
        ? fc_is_recaptcha_required()
        : ( function_exists( 'get_option' ) && get_option( 'fc_use_recaptcha', '0' ) === '1' );
    $form_available = function_exists( 'fc_is_general_form_available' )
        ? fc_is_general_form_available()
        : true;
    $reception_email = function_exists( 'fc_get_reception_email' )
        ? fc_get_reception_email()
        : 'inscripciones@flacso.edu.uy';

    $error_code      = isset( $_GET['fc_error'] ) ? sanitize_key( wp_unslash( $_GET['fc_error'] ) ) : '';
    $error_reference = isset( $_GET['fc_reference'] ) ? sanitize_text_field( wp_unslash( $_GET['fc_reference'] ) ) : '';
    $saved_token     = preg_replace( '/[^A-Za-z0-9]/', '', (string) wp_unslash( $_GET['fc_token'] ?? '' ) );
    $saved           = '' !== $saved_token ? get_transient( fc_confirmation_key( $saved_token ) ) : false;
    $saved           = is_array( $saved ) ? $saved : array();
    $saved_ok        = ! empty( $saved['ok'] );
    $exito           = $saved_ok && (
        ( isset( $_GET['fc_exito'] ) && (int) $_GET['fc_exito'] === 1 )
        || ( isset( $_GET['fc_confirmacion_consulta'] ) && (int) $_GET['fc_confirmacion_consulta'] === 1 )
    );

    $nombre   = ! $saved_ok ? sanitize_text_field( (string) ( $saved['nombre'] ?? '' ) ) : '';
    $apellido = ! $saved_ok ? sanitize_text_field( (string) ( $saved['apellido'] ?? '' ) ) : '';
    $email    = ! $saved_ok ? sanitize_email( (string) ( $saved['email'] ?? '' ) ) : '';
    $telefono = ! $saved_ok ? sanitize_text_field( (string) ( $saved['telefono'] ?? '' ) ) : '';
    $asunto   = ! $saved_ok ? sanitize_text_field( (string) ( $saved['asunto'] ?? '' ) ) : '';
    $mensaje  = ! $saved_ok
        ? ( function_exists( 'sanitize_textarea_field' )
            ? sanitize_textarea_field( (string) ( $saved['mensaje'] ?? '' ) )
            : sanitize_text_field( (string) ( $saved['mensaje'] ?? '' ) ) )
        : '';

    $error_message = '';
    if ( '' !== $error_code ) {
        $error_message = function_exists( 'fc_form_public_error_message' )
            ? fc_form_public_error_message( $error_code, $error_reference )
            : __( 'No pudimos enviar el formulario en este momento. Tus datos no fueron confirmados; intentá nuevamente en unos minutos.', 'flacso-flacso-formulario-consultas' );
    }

    ob_start();
    ?>
    <div class="flacso-formulario-consultas">
    <div class="fc-form-wrapper">
        <div class="fc-form-inner">
            <!-- Encabezado -->
            <div class="fc-form-header">
                <?php if ( ! $mostrar_encabezado ) : ?>
                    <p class="fc-required-note"><span class="fc-req" aria-hidden="true">*</span> <?php esc_html_e( 'Campos obligatorios', 'flacso-flacso-formulario-consultas' ); ?></p>
                <?php else : ?>
                <?php if ( ! empty( $atts['titulo'] ) ) : ?>
                    <h2 class="fc-form-title"><?php echo esc_html( $atts['titulo'] ); ?></h2>
                <?php else : ?>
                    <h2 class="fc-form-title"><?php esc_html_e( 'Formulario de consulta', 'flacso-flacso-formulario-consultas' ); ?></h2>
                <?php endif; ?>
                <p class="fc-form-lead"><?php esc_html_e( 'Completá los datos y te responderemos a la brevedad.', 'flacso-flacso-formulario-consultas' ); ?></p>
                <p class="fc-required-note"><span class="fc-req" aria-hidden="true">*</span> <?php esc_html_e( 'Campos obligatorios', 'flacso-flacso-formulario-consultas' ); ?></p>
                <?php endif; ?>
            </div>

            <!-- Aviso previo si el formulario está indisponible por configuración -->
            <?php if ( ! $form_available ) : ?>
                <div class="fc-alert fc-unavailable-notice" role="alert">
                    <svg class="fc-alert__icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true" focusable="false"><circle cx="12" cy="12" r="9"/><path d="M12 7v6m0 3h.01"/></svg>
                    <div>
                    <strong class="fc-alert__title"><?php esc_html_e( 'Formulario temporalmente no disponible', 'flacso-flacso-formulario-consultas' ); ?></strong>
                    <p class="fc-alert__text">
                        <?php esc_html_e( 'El envío de consultas por este formulario no está disponible en este momento. Podés escribirnos directamente a:', 'flacso-flacso-formulario-consultas' ); ?>
                        <a href="mailto:<?php echo esc_attr( $reception_email ); ?>">
                            <?php echo esc_html( $reception_email ); ?>
                        </a>
                    </p>
                    </div>
                </div>
            <?php endif; ?>

            <!-- Alerta de éxito (solo con confirmación real del servidor) -->
            <?php if ( $exito ) : ?>
                <div class="fc-alert fc-alert--success" role="status">
                    <svg class="fc-alert__icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true" focusable="false"><path d="m5 12 4 4L19 6"/></svg>
                    <div>
                        <strong class="fc-alert__title"><?php esc_html_e( '¡Consulta enviada!', 'flacso-flacso-formulario-consultas' ); ?></strong>
                        <?php if ( ! empty( $saved['duplicate'] ) ) : ?>
                            <p><?php esc_html_e( 'Tu consulta ya había sido recibida previamente. El equipo responderá al correo que indicaste.', 'flacso-flacso-formulario-consultas' ); ?></p>
                        <?php elseif ( 'failed' === ( $saved['acuse'] ?? '' ) ) : ?>
                            <p><?php esc_html_e( 'Recibimos tu consulta en FLACSO Uruguay, aunque no pudimos enviarte la copia automática de confirmación por correo.', 'flacso-flacso-formulario-consultas' ); ?></p>
                        <?php else : ?>
                            <p><?php echo esc_html__( 'Recibimos tu consulta. El equipo responderá al correo que indicaste.', 'flacso-flacso-formulario-consultas' ); ?></p>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>

            <?php if ( '' !== $error_code ) : ?>
                <div class="fc-alert fc-alert--error" role="alert">
                    <svg class="fc-alert__icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true" focusable="false"><circle cx="12" cy="12" r="9"/><path d="M12 7v6m0 3h.01"/></svg>
                    <div>
                        <strong class="fc-alert__title"><?php esc_html_e( 'No se pudo enviar la consulta', 'flacso-flacso-formulario-consultas' ); ?></strong>
                        <p><?php echo esc_html( $error_message ); ?></p>
                        <?php if ( in_array( $error_code, array( 'config_unavailable', 'recaptcha_unreachable', 'unavailable', 'unconfirmed' ), true ) ) : ?>
                            <p><a href="mailto:<?php echo esc_attr( $reception_email ); ?>"><?php echo esc_html( $reception_email ); ?></a></p>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>

            <!-- Formulario -->
            <form id="fc-form" class="needs-validation" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post" novalidate data-fc-recaptcha="<?php echo $recaptcha_required ? '1' : '0'; ?>" data-fc-available="<?php echo $form_available ? '1' : '0'; ?>">
                <input type="hidden" name="action" value="fc_submit_consulta" />
                <?php wp_nonce_field( 'fc_form_submit', 'fc_nonce' ); ?>
                <input type="hidden" name="fc_timestamp" value="<?php echo esc_attr( time() ); ?>" />
                <input type="hidden" name="fc_recaptcha_token" value="" />
                <input type="hidden" name="website" id="website" class="fc-hp" tabindex="-1" autocomplete="off" aria-hidden="true">
                <input type="hidden" name="fc_company" id="fc_company" class="fc-hp" tabindex="-1" autocomplete="off" aria-hidden="true">
                <?php if ( function_exists( 'fc_render_campaign_attribution_hidden_fields' ) ) { fc_render_campaign_attribution_hidden_fields( function_exists( 'fc_get_current_request_url' ) ? fc_get_current_request_url() : '', wp_get_referer() ?: '' ); } ?>

                <fieldset<?php echo $form_available ? '' : ' disabled aria-disabled="true"'; ?> class="fc-fieldset">
                    <legend class="fc-visually-hidden"><?php esc_html_e( 'Datos de tu consulta', 'flacso-flacso-formulario-consultas' ); ?></legend>
                <!-- Nombre y apellido -->
                <div class="fc-row-2col">
                    <div class="fc-field">
                        <label for="fc_nombre"><?php esc_html_e( 'Nombre', 'flacso-flacso-formulario-consultas' ); ?> <span class="fc-req" aria-hidden="true">*</span></label>
                        <input type="text" id="fc_nombre" name="fc_nombre" class="form-control" autocomplete="given-name" value="<?php echo esc_attr( $nombre ); ?>" required minlength="2" aria-describedby="fc_nombre_error">
                        <small id="fc_nombre_error" class="invalid-feedback" role="alert"><?php esc_html_e( 'Mínimo 2 caracteres', 'flacso-flacso-formulario-consultas' ); ?></small>
                    </div>
                    <div class="fc-field">
                        <label for="fc_apellido"><?php esc_html_e( 'Apellido', 'flacso-flacso-formulario-consultas' ); ?> <span class="fc-req" aria-hidden="true">*</span></label>
                        <input type="text" id="fc_apellido" name="fc_apellido" class="form-control" autocomplete="family-name" value="<?php echo esc_attr( $apellido ); ?>" required minlength="2" aria-describedby="fc_apellido_error">
                        <small id="fc_apellido_error" class="invalid-feedback" role="alert"><?php esc_html_e( 'Mínimo 2 caracteres', 'flacso-flacso-formulario-consultas' ); ?></small>
                    </div>
                </div>

                <!-- Email -->
                <div class="fc-field">
                    <label for="fc_email"><?php esc_html_e( 'Correo electrónico', 'flacso-flacso-formulario-consultas' ); ?> <span class="fc-req" aria-hidden="true">*</span></label>
                    <input type="email" id="fc_email" name="fc_email" class="form-control" autocomplete="email" autocorrect="off" autocapitalize="none" spellcheck="false" value="<?php echo esc_attr( $email ); ?>" required aria-describedby="fc_email_error">
                    <small id="fc_email_error" class="invalid-feedback" role="alert"><?php esc_html_e( 'Correo inválido', 'flacso-flacso-formulario-consultas' ); ?></small>
                </div>

                <!-- Teléfono -->
                <div class="fc-field">
                    <label for="fc_telefono"><?php esc_html_e( 'Teléfono', 'flacso-flacso-formulario-consultas' ); ?> <span class="fc-req" aria-hidden="true">*</span></label>
                    <input type="tel" id="fc_telefono" name="fc_telefono" class="form-control" autocomplete="tel" value="<?php echo esc_attr( $telefono ); ?>" pattern="[+0-9\s\-\(\)]{2,}" inputmode="tel" required aria-describedby="fc_telefono_hint fc_telefono_error">
                    <input type="hidden" id="fc_telefono_full" name="fc_telefono_full" value="" />
                    <small id="fc_telefono_hint" class="fc-hint"><?php esc_html_e( 'Ej: +598 99 123 456', 'flacso-flacso-formulario-consultas' ); ?></small>
                    <small id="fc_telefono_error" class="invalid-feedback" role="alert"><?php esc_html_e( 'Ingresá un teléfono válido', 'flacso-uruguay' ); ?></small>
                </div>

                <!-- Asunto -->
                <div class="fc-field">
                    <label for="fc_asunto"><?php esc_html_e( 'Asunto', 'flacso-flacso-formulario-consultas' ); ?> <span class="fc-req" aria-hidden="true">*</span></label>
                    <input type="text" id="fc_asunto" name="fc_asunto" class="form-control" value="<?php echo esc_attr( $asunto ); ?>" required minlength="2" aria-describedby="fc_asunto_error">
                    <small id="fc_asunto_error" class="invalid-feedback" role="alert"><?php esc_html_e( 'Mínimo 2 caracteres', 'flacso-flacso-formulario-consultas' ); ?></small>
                </div>

                <!-- Mensaje -->
                <div class="fc-field">
                    <label for="fc_mensaje"><?php esc_html_e( 'Tu consulta', 'flacso-flacso-formulario-consultas' ); ?> <span class="fc-req" aria-hidden="true">*</span></label>
                    <textarea id="fc_mensaje" name="fc_mensaje" class="form-control" rows="5" required minlength="2" aria-describedby="fc_mensaje_error"><?php echo function_exists( 'esc_textarea' ) ? esc_textarea( $mensaje ) : esc_html( $mensaje ); ?></textarea>
                    <small id="fc_mensaje_error" class="invalid-feedback" role="alert"><?php esc_html_e( 'Mínimo 2 caracteres', 'flacso-flacso-formulario-consultas' ); ?></small>
                </div>

                <div id="fc-client-error" class="fc-client-error d-none" role="alert"></div>
                <p id="fc-client-contact" class="fc-client-contact d-none">
                    <a href="mailto:<?php echo esc_attr( $reception_email ); ?>"><?php echo esc_html( $reception_email ); ?></a>
                </p>

                <div class="fc-submit-row">
                    <button class="btn btn-primary" type="submit"<?php if ( ! $form_available ) : ?> disabled aria-disabled="true"<?php endif; ?>>
                        <span class="fc-btn-text"><?php esc_html_e( 'Enviar consulta', 'flacso-flacso-formulario-consultas' ); ?></span>
                        <span class="fc-btn-spinner spinner-border spinner-border-sm d-none ms-2" role="status" aria-hidden="true"></span>
                    </button>
                </div>
                </fieldset>
            </form>
        </div>
    </div>
    </div>
    <?php
    return ob_get_clean();
}

/**
 * Registro del bloque dinámico (Gutenberg) para el formulario
 */
function fc_register_block() {
    if ( function_exists( 'register_block_type' ) ) {
        register_block_type( FC_PLUGIN_DIR . 'blocks/formulario-consulta' );
    }
}
add_action( 'init', 'fc_register_block' );

/**
 * Agrega categoría personalizada para el bloque en el editor
 */
function fc_register_block_category( $categories, $post ) {
    $custom = [
        [
            'slug'  => 'flacso-uruguay',
            'title' => __( 'FLACSO Uruguay', 'flacso-flacso-formulario-consultas' ),
        ],
    ];
    // Evitar duplicados
    $existing = wp_list_pluck( $categories, 'slug' );
    if ( ! in_array( 'flacso-uruguay', $existing, true ) ) {
        return array_merge( $custom, $categories );
    }
    return $categories;
}
add_filter( 'block_categories_all', 'fc_register_block_category', 10, 2 );
