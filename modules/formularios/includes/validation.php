<?php
/**
 * Validación y detección de spam
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Detecta contenido spam en las consultas.
 *
 * @param string|null $reason Motivo del descarte ('palabra', 'dominio' o 'escritura_no_latina'); no lleva datos personales.
 */
function fc_is_spam_content( $nombre, $apellido, $email, $asunto, $mensaje, &$reason = null ) {
    // Lista de palabras/frases spam comunes
    $spam_keywords = [
        'guest post', 'guest posts', 'guest posting', 'backlink', 'backlinks', 'seo service', 'seo services', 'link building',
        'crypto', 'bitcoin', 'ethereum', 'usdt', 'nft', 'trading',
        'casino', 'casinos', 'poker', 'slot', 'slots', 'betting',
        'viagra', 'cialis', 'pharmacy',
        'loan', 'loans', 'insurance', 'mortgage',
        'pricing', 'what\'s your pricing', 'how much do you charge',
        'xin chào', 'hola amigo', 'dear webmaster',
        'increase traffic', 'rank higher', 'google ranking',
    ];

    // Dominios de correo sospechosos
    $spam_domains = [
        'reachout2me.pro',
        'gmail.com.', // con punto extra
        '.ru', '.xyz', '.top', '.club',
    ];

    $combined_text = $nombre . ' ' . $apellido . ' ' . $asunto . ' ' . $mensaje;

    // Palabra completa, no subcadena: "Sloane" no es "loan" ni "hola amigos" es "hola amigo". Los plurales de spam van en la lista.
    $keywords_pattern = '/\b(?:' . implode( '|', array_map( function ( $keyword ) {
        return preg_quote( $keyword, '/' );
    }, $spam_keywords ) ) . ')\b/iu';
    if ( preg_match( $keywords_pattern, $combined_text ) ) {
        $reason = 'palabra';
        return true;
    }

    // Dominio sospechoso: solo como terminación del dominio del correo ("ana.ruiz@gmail.com" no es ".ru").
    $email  = (string) $email;
    $at     = strrpos( $email, '@' );
    $domain = strtolower( false === $at ? $email : substr( $email, $at + 1 ) );
    foreach ( $spam_domains as $suspicious ) {
        if ( '' !== $domain && substr( $domain, -strlen( $suspicious ) ) === $suspicious ) {
            $reason = 'dominio';
            return true;
        }
    }

    // Escrituras no latinas habituales en spam. Signos como ¿ ¡ € « » o las comillas tipográficas son texto normal.
    // shortcut: el griego y las tildes vietnamitas no se bloquean por escritura; el vietnamita queda cubierto por "xin chào".
    if ( preg_match( '/[\p{Cyrillic}\p{Han}\p{Hiragana}\p{Katakana}\p{Hangul}\p{Arabic}\p{Hebrew}\p{Thai}\p{Devanagari}]/u', $combined_text ) ) {
        $reason = 'escritura_no_latina';
        return true;
    }

    return false;
}

/**
 * Indica si reCAPTCHA está activado como obligatorio para el formulario general.
 */
function fc_is_recaptcha_required(): bool {
    return function_exists( 'get_option' ) && get_option( 'fc_use_recaptcha', '0' ) === '1';
}

/**
 * Indica si ambas claves de reCAPTCHA (pública y privada) están configuradas.
 */
function fc_is_recaptcha_configured(): bool {
    if ( ! function_exists( 'get_option' ) ) {
        return true;
    }

    return '' !== trim( (string) get_option( 'fc_recaptcha_site_key', '' ) )
        && '' !== trim( (string) get_option( 'fc_recaptcha_secret_key', '' ) );
}

/**
 * Indica si el formulario general está operativo (reCAPTCHA desactivado o ambas claves presentes).
 */
function fc_is_general_form_available(): bool {
    return ! fc_is_recaptcha_required() || fc_is_recaptcha_configured();
}

/**
 * Verifica el token de reCAPTCHA v3 con Google devolviendo el diagnóstico detallado.
 *
 * @return array{ok:bool,reason:string,score:?float,error_codes:array<int,string>}
 */
function fc_verify_recaptcha_detailed( $token ): array {
    $secret_key = function_exists( 'get_option' ) ? trim( (string) get_option( 'fc_recaptcha_secret_key', '' ) ) : '';
    if ( '' === $secret_key ) {
        return [ 'ok' => false, 'reason' => 'missing_secret', 'score' => null, 'error_codes' => [] ];
    }

    $token = trim( (string) $token );
    if ( '' === $token ) {
        return [ 'ok' => false, 'reason' => 'token_missing', 'score' => null, 'error_codes' => [] ];
    }

    $remote_ip = '';
    if ( isset( $_SERVER['REMOTE_ADDR'] ) ) {
        $raw_ip    = function_exists( 'wp_unslash' ) ? wp_unslash( $_SERVER['REMOTE_ADDR'] ) : $_SERVER['REMOTE_ADDR'];
        $remote_ip = function_exists( 'sanitize_text_field' ) ? sanitize_text_field( (string) $raw_ip ) : trim( (string) $raw_ip );
    }

    $response = wp_remote_post( 'https://www.google.com/recaptcha/api/siteverify', [
        'body' => [
            'secret'   => $secret_key,
            'response' => $token,
            'remoteip' => $remote_ip,
        ],
        'timeout' => 10,
    ] );

    if ( is_wp_error( $response ) ) {
        return [ 'ok' => false, 'reason' => 'google_unreachable', 'score' => null, 'error_codes' => [] ];
    }

    $http_code = function_exists( 'wp_remote_retrieve_response_code' )
        ? (int) wp_remote_retrieve_response_code( $response )
        : (int) ( $response['response']['code'] ?? 200 );
    if ( $http_code !== 200 ) {
        return [ 'ok' => false, 'reason' => 'google_unreachable', 'score' => null, 'error_codes' => [] ];
    }

    $raw_body = function_exists( 'wp_remote_retrieve_body' )
        ? wp_remote_retrieve_body( $response )
        : (string) ( $response['body'] ?? '' );
    $body = json_decode( (string) $raw_body, true );
    if ( ! is_array( $body ) ) {
        return [ 'ok' => false, 'reason' => 'google_unreachable', 'score' => null, 'error_codes' => [] ];
    }

    $error_codes = isset( $body['error-codes'] ) && is_array( $body['error-codes'] )
        ? array_values( array_map( 'strval', $body['error-codes'] ) )
        : [];

    if ( in_array( 'invalid-input-secret', $error_codes, true ) || in_array( 'missing-input-secret', $error_codes, true ) ) {
        return [ 'ok' => false, 'reason' => 'invalid_secret', 'score' => null, 'error_codes' => $error_codes ];
    }

    if ( in_array( 'timeout-or-duplicate', $error_codes, true ) ) {
        return [ 'ok' => false, 'reason' => 'token_expired', 'score' => null, 'error_codes' => $error_codes ];
    }

    // Verificar éxito, acción esperada y score (mínimo 0.5 para v3)
    if ( isset( $body['success'] ) && $body['success'] === true ) {
        if ( isset( $body['action'] ) && '' !== (string) $body['action'] && 'fc_submit' !== (string) $body['action'] ) {
            return [ 'ok' => false, 'reason' => 'bad_action', 'score' => null, 'error_codes' => $error_codes ];
        }
        $score = isset( $body['score'] ) ? (float) $body['score'] : 0.0;
        if ( $score >= 0.5 ) {
            return [ 'ok' => true, 'reason' => 'ok', 'score' => $score, 'error_codes' => [] ];
        }
        return [ 'ok' => false, 'reason' => 'low_score', 'score' => $score, 'error_codes' => $error_codes ];
    }

    return [ 'ok' => false, 'reason' => 'invalid_token', 'score' => null, 'error_codes' => $error_codes ];
}

/**
 * Verifica el token de reCAPTCHA v3 con Google
 */
function fc_verify_recaptcha( $token ) {
    $result = fc_verify_recaptcha_detailed( $token );
    return ! empty( $result['ok'] );
}
