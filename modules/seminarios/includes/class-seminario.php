<?php

if (!defined('ABSPATH')) {
    exit;
}

/** Definicion academica estable de un seminario. */
final class FLACSO_Seminario {
    public const POST_TYPE = 'seminario';
    public const META_PROGRAM_ID = 'programa_academico_id';
    public const META_OFERTA_ID = 'oferta_academica_id';

    /** Correos que reciben las notificaciones de preinscripciones del seminario (no son públicos). */
    public static function get_notification_emails(int $post_id): array {
        return FLACSO_Notification_Emails::from_meta($post_id, 'correo_seminario');
    }

    /** Contacto público: el propio o, si no tiene, el del posgrado publicado que integra. */
    public static function contact_email(int $post_id): string {
        $email = (string) get_post_meta($post_id, 'correo', true);
        $offer_id = $email === '' ? FLACSO_Oferta_Academica::offer_of_seminar($post_id) : 0;
        return $offer_id && get_post_status($offer_id) === 'publish' ? (string) get_post_meta($offer_id, 'correo', true) : $email;
    }

    public static function register_meta(): void {
        $definitions = [
            self::META_PROGRAM_ID => ['type' => 'integer', 'sanitize_callback' => 'absint'],
            self::META_OFERTA_ID => ['type' => 'integer', 'sanitize_callback' => 'absint'],
            'correo' => ['type' => 'string', 'sanitize_callback' => 'sanitize_email'],
            'etiqueta_encabezado' => ['type' => 'string', 'sanitize_callback' => 'sanitize_text_field'],
            'correo_seminario' => ['type' => 'array', 'sanitize_callback' => [FLACSO_Notification_Emails::class, 'sanitize']],
            'presentacion' => ['type' => 'string', 'sanitize_callback' => 'wp_kses_post'],
            'objetivo_general' => ['type' => 'string', 'sanitize_callback' => 'wp_kses_post'],
            'objetivos_especificos' => ['type' => 'array', 'sanitize_callback' => [self::class, 'sanitize_html_list']],
            'composicion_academica' => ['type' => 'array', 'sanitize_callback' => [self::class, 'sanitize_sections']],
            'forma_aprobacion' => ['type' => 'string', 'sanitize_callback' => 'wp_kses_post'],
            'carga_horaria' => ['type' => 'number', 'sanitize_callback' => [self::class, 'sanitize_number']],
            'carga_horaria_descripcion' => ['type' => 'string', 'sanitize_callback' => 'sanitize_text_field'],
            'creditos' => ['type' => 'number', 'sanitize_callback' => [self::class, 'sanitize_number']],
            'acredita_maestria' => ['type' => 'boolean', 'sanitize_callback' => [self::class, 'sanitize_boolean']],
            'acredita_doctorado' => ['type' => 'boolean', 'sanitize_callback' => [self::class, 'sanitize_boolean']],
        ];
        foreach ($definitions as $key => $definition) {
            register_post_meta(self::POST_TYPE, $key, array_merge([
                'single' => true,
                'show_in_rest' => false,
                'auth_callback' => static function (): bool { return current_user_can('edit_posts'); },
            ], $definition));
        }
    }

    public static function sanitize_number($value): float {
        return max(0, (float) str_replace(',', '.', (string) $value));
    }

    public static function sanitize_boolean($value): bool {
        return filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }

    public static function sanitize_ids($value): array {
        return is_array($value) ? array_values(array_unique(array_filter(array_map('absint', $value)))) : [];
    }

    public static function sanitize_html_list($value): array {
        if (!is_array($value)) {
            return [];
        }
        return array_values(array_filter(array_map('wp_kses_post', $value), static function ($item): bool {
            return trim(wp_strip_all_tags((string) $item)) !== '';
        }));
    }

    public static function sanitize_sections($value): array {
        if (!is_array($value)) {
            return [];
        }
        $result = [];
        foreach ($value as $item) {
            if (!is_array($item)) {
                continue;
            }
            $section = [
                'titulo' => sanitize_text_field((string) ($item['titulo'] ?? '')),
                'contenido' => wp_kses_post((string) ($item['contenido'] ?? '')),
            ];
            if ($section['titulo'] !== '' || trim(wp_strip_all_tags($section['contenido'])) !== '') {
                $result[] = $section;
            }
        }
        return $result;
    }
}
