<?php
/**
 * Declaraciones solo para PHPStan: constantes que se definen al arrancar WordPress
 * o en wp-config.php, y clases de otros programas. El plugin no carga este archivo.
 */

namespace {
    define('FLACSO_URUGUAY_PATH', dirname(__DIR__) . '/');
    define('FLACSO_URUGUAY_URL', 'https://example.test/plugin/');
    define('FLACSO_OFERTA_ACADEMICA_URL', 'https://example.test/plugin/modules/oferta-academica/');
    define('FLACSO_MAIN_PAGE_MODULE_URL', 'https://example.test/plugin/modules/main-page/');

    define('FLACSO_PG_HOST', '');
    define('FLACSO_PG_PORT', '');
    define('FLACSO_PG_DATABASE', '');
    define('FLACSO_PG_USER', '');
    define('FLACSO_PG_PASSWORD', '');
    define('WP_WEBHOOK_HMAC_SECRET', '');

    class WP_CLI {
        /** @param callable|object|class-string $callable */
        public static function add_command(string $name, $callable, array $args = []): bool { return true; }
        public static function colorize(string $text): string { return $text; }
        public static function confirm(string $question, array $assoc_args = []): void {}
        /** @param string|\WP_Error $message */
        public static function error($message, bool $exit = true): void {}
        public static function line(string $message = ''): void {}
        public static function log(string $message): void {}
        public static function success(string $message): void {}
        public static function warning(string $message): void {}
    }

    class WPTELEGRAM_Core_Simple {
        public static function is_configured(): bool { return true; }
        public static function get_settings(): array { return []; }
    }

    class WPTELEGRAM_API {
        /**
         * @param string|array|null $chat_id
         * @return array|\WP_Error
         */
        public static function send_message(string $message, string $parse_mode = 'HTML', $chat_id = null) { return []; }
        /**
         * @param string|null $chat_id
         * @return array|\WP_Error
         */
        public static function send_test_message($chat_id = null) { return []; }
        /** @return array|\WP_Error */
        public static function get_bot_info() { return []; }
    }
}

namespace WP_CLI\Utils {
    /** @param array|string $fields */
    function format_items(string $format, iterable $items, $fields): void {}
}
