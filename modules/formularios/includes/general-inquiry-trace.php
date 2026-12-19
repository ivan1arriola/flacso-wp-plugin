<?php
/**
 * Trazabilidad técnica sin PII para el formulario general de Contactos.
 */

if (!defined('ABSPATH')) {
    exit;
}

final class FLACSO_General_Inquiry_Trace {
    public const SCHEMA_VERSION = '1';
    public const OPTION_SCHEMA = 'flacso_general_inquiry_trace_schema';
    public const CRON_HOOK = 'flacso_general_inquiry_trace_purge';
    public const RETENTION_DAYS = 30;
    public const MAX_ROWS = 10000;

    public static function init(): void {
        if (!function_exists('add_action')) {
            return;
        }
        add_action('init', [self::class, 'ensure_initialized'], 20);
        add_action(self::CRON_HOOK, static function (): void {
            self::purge_expired();
        });
    }

    public static function table(): string {
        global $wpdb;
        $prefix = isset($wpdb) && is_object($wpdb) && isset($wpdb->prefix) ? (string) $wpdb->prefix : 'wp_';
        return $prefix . 'flacso_general_inquiry_trace';
    }

    public static function ensure_initialized(bool $force = false): void {
        if (!$force && (!function_exists('flacso_is_maintenance_request') || !flacso_is_maintenance_request())) {
            return;
        }

        $installed = function_exists('get_option') ? get_option(self::OPTION_SCHEMA, '') : '';
        if ($installed !== self::SCHEMA_VERSION) {
            global $wpdb;
            if (isset($wpdb) && is_object($wpdb) && defined('ABSPATH') && is_readable(ABSPATH . 'wp-admin/includes/upgrade.php')) {
                require_once ABSPATH . 'wp-admin/includes/upgrade.php';
                $table = self::table();
                $charset = method_exists($wpdb, 'get_charset_collate') ? $wpdb->get_charset_collate() : '';
                dbDelta("CREATE TABLE {$table} (
                    id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                    event_id varchar(64) NOT NULL,
                    created_at datetime NOT NULL,
                    validation_result varchar(32) NOT NULL,
                    reception_status varchar(32) NOT NULL DEFAULT 'not_sent',
                    ack_status varchar(32) NOT NULL DEFAULT 'not_sent',
                    telegram_status varchar(32) NOT NULL DEFAULT 'not_sent',
                    reception_email_id bigint(20) unsigned NOT NULL DEFAULT 0,
                    ack_email_id bigint(20) unsigned NOT NULL DEFAULT 0,
                    error_category varchar(64) NOT NULL DEFAULT '',
                    PRIMARY KEY  (id),
                    KEY created_at (created_at),
                    KEY event_id (event_id),
                    KEY reception_status (reception_status)
                ) {$charset};");
                if (method_exists($wpdb, 'get_var') && method_exists($wpdb, 'prepare')) {
                    if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) === $table && function_exists('update_option')) {
                        update_option(self::OPTION_SCHEMA, self::SCHEMA_VERSION, false);
                    }
                }
            }
        }

        if (function_exists('wp_next_scheduled') && function_exists('wp_schedule_event')) {
            if (!wp_next_scheduled(self::CRON_HOOK)) {
                wp_schedule_event(time() + 3600, 'daily', self::CRON_HOOK);
            }
        }
    }

    private static function clean_token(string $value, string $pattern, int $max): string {
        $cleaned = preg_replace($pattern, '', trim($value));
        return substr((string) $cleaned, 0, $max);
    }

    public static function record(array $entry): bool {
        $event_id = self::clean_token((string) ($entry['event_id'] ?? ''), '/[^a-zA-Z0-9\-]/', 64);
        if ($event_id === '') {
            $event_id = function_exists('wp_generate_uuid4') ? wp_generate_uuid4() : uniqid('evt-', true);
            $event_id = substr($event_id, 0, 64);
        }

        $row = [
            'event_id'           => $event_id,
            'created_at'         => self::clean_token((string) ($entry['created_at'] ?? gmdate('Y-m-d H:i:s')), '/[^0-9\-: ]/', 19) ?: gmdate('Y-m-d H:i:s'),
            'validation_result'  => self::clean_token((string) ($entry['validation_result'] ?? 'unknown'), '/[^a-zA-Z0-9_\-]/', 32) ?: 'unknown',
            'reception_status'   => self::clean_token((string) ($entry['reception_status'] ?? 'not_sent'), '/[^a-zA-Z0-9_\-]/', 32) ?: 'not_sent',
            'ack_status'         => self::clean_token((string) ($entry['ack_status'] ?? 'not_sent'), '/[^a-zA-Z0-9_\-]/', 32) ?: 'not_sent',
            'telegram_status'    => self::clean_token((string) ($entry['telegram_status'] ?? 'not_sent'), '/[^a-zA-Z0-9_\-]/', 32) ?: 'not_sent',
            'reception_email_id' => max(0, (int) ($entry['reception_email_id'] ?? 0)),
            'ack_email_id'       => max(0, (int) ($entry['ack_email_id'] ?? 0)),
            'error_category'     => self::clean_token((string) ($entry['error_category'] ?? ''), '/[^a-zA-Z0-9_\-]/', 64),
        ];

        $sink_recorded = false;
        if (isset($GLOBALS['fc_trace_sink']) && is_array($GLOBALS['fc_trace_sink'])) {
            $GLOBALS['fc_trace_sink'][] = $row;
            $sink_recorded = true;
        }

        global $wpdb;
        if (!isset($wpdb) || !is_object($wpdb) || !method_exists($wpdb, 'insert')) {
            return $sink_recorded;
        }

        try {
            if (!function_exists('get_option') || get_option(self::OPTION_SCHEMA, '') !== self::SCHEMA_VERSION) {
                self::ensure_initialized(true);
            }

            $table = self::table();
            if (method_exists($wpdb, 'get_var') && method_exists($wpdb, 'query')) {
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Nombre de tabla fijo del plugin.
                $size = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$table}");
                if ($size >= self::MAX_ROWS) {
                    self::purge_expired();
                    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Nombre de tabla fijo del plugin.
                    $size = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$table}");
                    if ($size >= self::MAX_ROWS) {
                        $excess = ($size - self::MAX_ROWS) + 1;
                        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Nombre de tabla fijo del plugin y límite entero.
                        $wpdb->query("DELETE FROM {$table} ORDER BY id ASC LIMIT " . (int) $excess);
                    }
                }
            }

            $inserted = $wpdb->insert(
                $table,
                $row,
                ['%s', '%s', '%s', '%s', '%s', '%s', '%d', '%d', '%s']
            );
            return $inserted !== false;
        } catch (\Throwable $e) {
            return false;
        }
    }

    public static function purge_expired(): int {
        global $wpdb;
        if (!isset($wpdb) || !is_object($wpdb) || !method_exists($wpdb, 'query') || !method_exists($wpdb, 'prepare')) {
            return 0;
        }
        $cutoff = gmdate('Y-m-d H:i:s', time() - (self::RETENTION_DAYS * 86400));
        try {
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Nombre de tabla fijo del plugin.
            $deleted = $wpdb->query($wpdb->prepare('DELETE FROM ' . self::table() . ' WHERE created_at < %s', $cutoff));
            return is_int($deleted) ? $deleted : 0;
        } catch (\Throwable $e) {
            return 0;
        }
    }
}

FLACSO_General_Inquiry_Trace::init();
