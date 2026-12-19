<?php

if (!defined('ABSPATH')) {
    exit;
}

final class FLACSO_Preinscriptions_Config {
    public static function sanitize_text_list($value): array {
        if (!is_array($value)) {
            return [];
        }

        $result = [];
        $seen = [];

        foreach ($value as $item) {
            if (!is_scalar($item)) {
                continue;
            }

            $text = trim(strip_tags((string) $item));
            if ($text === '') {
                continue;
            }

            $normalized = function_exists('mb_strtolower') ? mb_strtolower($text, 'UTF-8') : strtolower($text);
            if (isset($seen[$normalized])) {
                continue;
            }

            $seen[$normalized] = true;
            $result[] = $text;
        }

        return $result;
    }

    public static function revision(array $canonical): string {
        $stable = self::stable_value($canonical);
        $json = json_encode($stable, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        return 'sha256:' . hash('sha256', $json === false ? 'null' : $json);
    }

    private static function stable_value($value) {
        if (!is_array($value) || $value === []) {
            return $value;
        }

        $keys = array_keys($value);
        $is_list = $keys === range(0, count($value) - 1);
        if ($is_list) {
            return array_map([self::class, 'stable_value'], $value);
        }

        ksort($value, SORT_STRING);
        foreach ($value as $key => $nested_value) {
            $value[$key] = self::stable_value($nested_value);
        }

        return $value;
    }
}
