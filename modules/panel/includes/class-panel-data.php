<?php

if (!defined('ABSPATH')) {
    exit;
}

/** Lecturas del panel sobre el repositorio académico. */
final class FLACSO_Panel_Data {
    /** Entidad con fechas => entidad a la que pertenece. */
    public const PARENTS = ['cohortes' => 'ofertas', 'ediciones' => 'seminarios'];

    /** Todo lo que la persona puede editar: Gestión web tiene asignadas solo algunas ofertas y seminarios. */
    private static function all(string $entity, int $parent_id = 0): array {
        $items = [];
        $page = 1;
        do {
            $result = FLACSO_Academic_Repository::list_paged($entity, ['per_page' => 200, 'page' => $page, 'parent_id' => $parent_id]);
            foreach ($result['items'] as $item) {
                if (!current_user_can('edit_post', $item['id'])) {
                    continue;
                }
                // El portal solo recibe preinscripciones de lo publicado.
                if ($item['estado_publicacion'] !== 'publish') {
                    $item['preinscripcion']['abierta'] = false;
                }
                $items[] = $item;
            }
        } while ($page++ < $result['pages']);
        return $items;
    }

    /** null si no existe, es de otro tipo, está en la papelera o la persona no puede editarlo. */
    public static function record(string $entity, int $id): ?array {
        $record = $id > 0 && current_user_can('edit_post', $id) ? FLACSO_Academic_Repository::to_array($entity, $id) : [];
        return $record && in_array($record['estado_publicacion'], FLACSO_Academic_Repository::POST_STATUSES, true) ? $record : null;
    }

    /** Seminario con los textos que solo están en el formato anterior; `heredados` dice cuáles son. */
    public static function seminar(int $id): ?array {
        $record = self::record('seminarios', $id);
        if (!$record) {
            return null;
        }
        $record['heredados'] = [];
        foreach (FLACSO_Academic_Repository::definition('seminarios')['fields'] as $field) {
            $legacy = false;
            $value = FLACSO_Seminario_Admin_Fields::value($id, $field, $legacy);
            if ($legacy && $value) {
                $record[$field] = $value;
                $record['heredados'][] = $field;
            }
        }
        return $record;
    }

    /** Cohortes de una oferta o ediciones de un seminario, la más reciente primero. */
    public static function children(string $entity, int $parent_id): array {
        return $parent_id > 0 ? self::newest_first(self::all($entity, $parent_id)) : [];
    }

    /** Ofertas o seminarios por nombre, cada uno con `ultima`, su cohorte o edición más reciente, y si tiene alguna `abierta`. */
    public static function parents(string $entity): array {
        $child = (string) array_search($entity, self::PARENTS, true);
        $key = FLACSO_Academic_Repository::parent_key($child);
        $latest = [];
        $open = [];
        foreach (self::newest_first(self::all($child)) as $item) {
            $latest[(int) $item[$key]] ??= $item;
            $open[(int) $item[$key]] = !empty($open[(int) $item[$key]]) || $item['preinscripcion']['abierta'];
        }
        $parents = array_map(static fn(array $parent): array => $parent + ['ultima' => $latest[$parent['id']] ?? null, 'abierta' => $open[$parent['id']] ?? false], self::all($entity));
        usort($parents, static fn(array $a, array $b): int => self::compare_names($a['nombre'], $b['nombre']));
        return $parents;
    }

    /** @return array<int,string> Nombre por id, en orden alfabético. De ofertas y seminarios, solo los que la persona puede editar. */
    public static function names(string $entity): array {
        $names = array_column(get_posts([
            'post_type' => FLACSO_Academic_Repository::definition($entity)['post_type'],
            'post_status' => FLACSO_Academic_Repository::POST_STATUSES,
            'posts_per_page' => -1,
        ]), 'post_title', 'ID');
        if (in_array($entity, self::PARENTS, true)) {
            $names = array_filter($names, static fn(int $id): bool => current_user_can('edit_post', $id), ARRAY_FILTER_USE_KEY);
        }
        uasort($names, [self::class, 'compare_names']);
        return $names;
    }

    /** @return array<int,array{nombre:string,programa:int,color:string}> Ofertas que la persona puede editar, más la actual. */
    public static function offers_with_color(int $current = 0): array {
        $names = self::names('ofertas');
        if ($current && !isset($names[$current])) {
            $names = [$current => get_the_title($current)] + $names;
        }
        $offers = [];
        foreach ($names as $id => $name) {
            $offer = FLACSO_Academic_Repository::to_array('ofertas', $id);
            $color = strtolower((string) ($offer['color_principal'] ?? ''));
            $offers[$id] = ['nombre' => $name, 'programa' => absint($offer['programa_academico_id'] ?? 0), 'color' => preg_match('/^#[0-9a-f]{6}$/D', $color) ? $color : ''];
        }
        return $offers;
    }

    private static function compare_names(string $a, string $b): int {
        return strcasecmp(remove_accents($a), remove_accents($b));
    }

    /** @return array{proximos:array,abiertas:array<string,int>,incompletos:array} */
    public static function home(): array {
        $today = current_time('Y-m-d');
        $home = ['proximos' => [], 'abiertas' => [], 'incompletos' => []];
        foreach (self::PARENTS as $entity => $parent_entity) {
            $names = self::names($parent_entity);
            $key = FLACSO_Academic_Repository::parent_key($entity);
            $open = [];
            foreach (self::all($entity) as $item) {
                $parent_id = (int) $item[$key];
                $item += ['entidad' => $entity, 'padre' => $names[$parent_id] ?? ''];
                if ($item['preinscripcion']['abierta']) {
                    $open[$parent_id] = true;
                }
                $start = (string) $item['fecha_inicio'];
                if (in_array($item['estado'], ['finalizada', 'cancelada'], true) || ($start !== '' && $start < $today)) {
                    continue;
                }
                if ($start !== '') {
                    $home['proximos'][] = $item;
                }
                $item['faltan'] = self::missing($entity, $item);
                if ($item['faltan']) {
                    $home['incompletos'][] = $item;
                }
            }
            $home['abiertas'][$parent_entity] = count($open);
        }
        $by_start = static fn(array $a, array $b): int => [$a['fecha_inicio'], $a['padre']] <=> [$b['fecha_inicio'], $b['padre']];
        usort($home['proximos'], $by_start);
        usort($home['incompletos'], $by_start);
        return $home;
    }

    /** @return string[] Datos que faltan para publicar una cohorte o edición por comenzar. */
    private static function missing(string $entity, array $item): array {
        return array_keys(array_filter([
            __('fecha de inicio', 'flacso-uruguay') => (string) $item['fecha_inicio'] === '',
            __('tabla de precios', 'flacso-uruguay') => !(int) $item['tabla_precio_id'] && empty($item['es_gratuito']),
            __('docentes', 'flacso-uruguay') => $entity === 'ediciones' && empty($item['docentes']),
        ]));
    }

    /** Por qué abrir la preinscripción no serviría, o '' si sirve. */
    public static function registration_block(string $entity, array $item): string {
        $states = ['finalizada' => __('finalizada', 'flacso-uruguay'), 'cancelada' => __('cancelada', 'flacso-uruguay')];
        $blocked = $entity === 'cohortes' ? ['finalizada', 'cancelada'] : ['cancelada'];
        if (in_array($item['estado'], $blocked, true)) {
            /* translators: %s: finalizada o cancelada. */
            return sprintf(__('No se puede abrir porque está %s.', 'flacso-uruguay'), $states[$item['estado']]);
        }
        // Abrir cierra a las hermanas: un borrador dejaría a la oferta sin ninguna abierta en el sitio.
        if ($item['estado_publicacion'] !== 'publish') {
            return __('No aparece en el portal hasta que la publiques y guardes.', 'flacso-uruguay');
        }
        if ($entity === 'cohortes') {
            foreach (self::children($entity, (int) $item['oferta_academica_id']) as $sibling) {
                if ($sibling['estado_publicacion'] === 'publish' && (int) $sibling['numero'] > (int) $item['numero']) {
                    /* translators: %s: nombre de la cohorte. */
                    return sprintf(__('No aparece en el portal porque ya está publicada %s, que es más nueva.', 'flacso-uruguay'), $sibling['nombre']);
                }
            }
        }
        if ($entity === 'ediciones') {
            $until = FLACSO_Edicion::registration_availability($item['id'])['until'];
            if (!$until) {
                return __('No se puede abrir sin fecha de inicio.', 'flacso-uruguay');
            }
            // Abrir una edición vencida cierra a sus hermanas antes de rechazarla.
            if (strtotime($until) < time()) {
                /* translators: %s: fecha. */
                return sprintf(__('El plazo venció el %s.', 'flacso-uruguay'), self::short_date(substr($until, 0, 10)));
            }
        }
        return '';
    }

    public static function short_date(string $date): string {
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        return $parsed ? $parsed->format('j/n/Y') : '';
    }

    /** Comienzo de una cohorte o edición con la precisión que se publica. */
    public static function start(array $item): string {
        $date = (string) $item['fecha_inicio'];
        $precision = $item['precision_fecha_inicio'] ?? 'dia';
        if ($date === '' || $precision === 'anio') {
            return (string) (($item['anio_inicio'] ?? '') ?: substr($date, 0, 4));
        }
        return $precision === 'mes' ? substr(self::short_date($date), strpos(self::short_date($date), '/') + 1) : self::short_date($date);
    }

    private static function newest_first(array $items): array {
        $key = static fn(array $item): array => [(string) ($item['fecha_inicio'] ?: ($item['anio_inicio'] ?? '')), (int) ($item['numero'] ?? 0), $item['id']];
        usort($items, static fn(array $a, array $b): int => $key($b) <=> $key($a));
        return $items;
    }
}
