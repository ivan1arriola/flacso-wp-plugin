<?php
/**
 * Shortcode [flacso_autoridades] para el frontend
 */

if (!defined('ABSPATH')) {
    exit;
}

add_shortcode('flacso_autoridades', function () {
    $data = function_exists('flacso_autoridades_get_data') ? flacso_autoridades_get_data() : [];

    if (empty($data['direccion']) && empty($data['secciones'])) {
        return '';
    }

    ob_start();

    // Función auxiliar DRY para renderizar tarjetas de autoridad
    $render_autoridad_card = function ($persona) {
        $doc_id   = intval($persona['docente_id'] ?? 0);
        $cargo    = esc_html($persona['cargo'] ?? '');
        $programa = esc_html($persona['programa'] ?? '');
        $enlace   = esc_url($persona['enlace'] ?? '');

        // Datos para ingreso manual
        $prefijo_manual = trim($persona['prefijo'] ?? '');
        $nombre_manual  = trim($persona['nombre_manual'] ?? '');
        $titulo_manual  = trim($persona['titulo_academico'] ?? '');
        $cv_manual      = trim($persona['cv'] ?? '');

        $nombre_completo  = '';
        $titulo_academico = '';
        $cv_raw           = '';
        $avatar_html      = '';
        $correos          = [];
        $redes            = [];
        $has_docente      = ($doc_id > 0 && get_post_status($doc_id) === 'publish');

        if ($has_docente) {
            $nombre_base = function_exists('dp_nombre_completo') ? dp_nombre_completo($doc_id, false) : get_the_title($doc_id);
            if (!$nombre_base || $nombre_base === (string)$doc_id) {
                $nombre_base = get_the_title($doc_id);
            }
            
            // Tomar siempre los datos oficiales del perfil oficial del docente
            $prefijo = trim((string) get_post_meta($doc_id, 'prefijo_abrev', true));
            
            if ($prefijo !== '' && mb_strpos($nombre_base, $prefijo) === false) {
                $nombre_completo = trim($prefijo . ' ' . trim($nombre_base));
            } else {
                $nombre_completo = trim($nombre_base);
            }

            $titulo_academico = (string) get_post_meta($doc_id, 'titulo_academico', true);
            $cv_raw           = (string) get_post_meta($doc_id, 'cv', true);
            
            if (function_exists('dp_avatar_markup')) {
                $avatar_html = dp_avatar_markup($doc_id, $nombre_completo, 112);
            } else {
                $thumb_url = get_the_post_thumbnail_url($doc_id, 'medium');
                if ($thumb_url) {
                    $avatar_html = '<img src="' . esc_url($thumb_url) . '" alt="">';
                }
            }

            if (function_exists('dp_get_docente_socials')) {
                $redes = dp_get_docente_socials($doc_id);
            }
        } else {
            // Ingreso Manual
            $nombre_completo  = trim(($prefijo_manual !== '' ? $prefijo_manual . ' ' : '') . trim($nombre_manual));
            $titulo_academico = $titulo_manual;
            $cv_raw           = $cv_manual;

            $iniciales = function_exists('dp_iniciales') ? dp_iniciales($nombre_manual ?: 'Autoridad', '') : mb_substr($nombre_manual ?: 'FL', 0, 2);
            $avatar_html = esc_html($iniciales);
        }

        $out = '<article class="flacso-person">';
        if ($cargo) {
            $out .= '<p class="flacso-badges"><span class="flacso-badge">' . $cargo . '</span></p>';
        }

        if ($programa) {
            if ($enlace) {
                $out .= '<a href="' . $enlace . '" target="_blank" rel="noopener noreferrer" class="flacso-autoridad__programa">' . $programa . '</a>';
            } else {
                $out .= '<div class="flacso-autoridad__programa">' . $programa . '</div>';
            }
        }

        $out .= '<div class="flacso-person__avatar">' . $avatar_html . '</div>';
        $out .= '<h2 class="flacso-person__name">' . esc_html($nombre_completo) . '</h2>';

        if ($titulo_academico) {
            $out .= '<p class="flacso-person__meta">' . esc_html($titulo_academico) . '</p>';
        }

        if ($cv_raw !== '') {
            $clean_cv = function_exists('dp_safe_cv_html') ? dp_safe_cv_html(wpautop($cv_raw)) : wpautop(wp_kses_post($cv_raw));
            $out .= '<div class="flacso-autoridad__cv">' . $clean_cv . '</div>';
        }

        if (!empty($redes)) {
            $out .= '<div class="flacso-autoridad__contact-bar">';
            foreach ($redes as $r) {
                if (!empty($r['url'])) {
                    $out .= '<a href="' . esc_url($r['url']) . '" target="_blank" rel="noopener noreferrer" class="flacso-btn flacso-btn--outline">' . esc_html($r['label'] ?: 'Perfil') . '</a>';
                }
            }
            $out .= '</div>';
        }

        $out .= '</article>';
        return $out;
    };
    ?>

    <?php // Filtro, tarjeta, insignia y botón: assets/css/components/controls.css del tema. ?>
    <style>
        .flacso-autoridades-wrapper { margin: 2rem 0 4rem; }
        .flacso-tab-panel { display: none; }
        .flacso-tab-panel.active { display: block; }
        .flacso-autoridades-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(min(100%, 320px), 1fr));
            gap: clamp(1rem, 3vw, 1.75rem);
        }
        .flacso-direccion-hero-grid { max-width: 600px; margin-inline: auto; }
        .flacso-autoridad__programa { display: block; margin-bottom: 1.25rem; color: var(--global-palette1); font-weight: 600; }
        .flacso-autoridad__cv {
            width: 100%;
            margin-top: .5rem;
            padding-top: 1.5rem;
            border-top: 1px solid var(--global-palette6);
            text-align: left;
            line-height: 1.7;
        }
        .flacso-autoridad__cv p { margin-bottom: 1rem; }
        .flacso-autoridad__cv p:last-child { margin-bottom: 0; }
        .flacso-autoridad__contact-bar { display: flex; flex-wrap: wrap; justify-content: center; gap: .5rem; margin-top: 1.5rem; }
    </style>

    <div class="flacso-autoridades-wrapper">
        <div class="flacso-filter" role="tablist" aria-label="<?php esc_attr_e('Navegación de Secciones', 'flacso-uruguay'); ?>">
            <button
                type="button"
                class="flacso-filter__item"
                role="tab"
                aria-selected="true"
                aria-controls="flacso-tabpanel-direccion"
                id="flacso-tab-direccion"
                data-tab-target="flacso-tabpanel-direccion"
            >
                <?php esc_html_e('Dirección', 'flacso-uruguay'); ?>
            </button>
            <?php foreach ($data['secciones'] as $i => $seccion): ?>
                <button
                    type="button"
                    class="flacso-filter__item"
                    role="tab"
                    aria-selected="false"
                    tabindex="-1"
                    aria-controls="flacso-tabpanel-<?php echo esc_attr($i); ?>"
                    id="flacso-tab-<?php echo esc_attr($i); ?>"
                    data-tab-target="flacso-tabpanel-<?php echo esc_attr($i); ?>"
                >
                    <?php echo esc_html($seccion['titulo']); ?>
                </button>
            <?php endforeach; ?>
        </div>

        <div class="flacso-autoridades-panels">
            <div id="flacso-tabpanel-direccion" class="flacso-tab-panel active" role="tabpanel" aria-labelledby="flacso-tab-direccion">
                <div class="flacso-direccion-hero-grid">
                    <?php echo $render_autoridad_card($data['direccion']); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML ya escapado al armarlo. ?>
                </div>
            </div>

            <?php foreach ($data['secciones'] as $i => $seccion): ?>
                <div
                    id="flacso-tabpanel-<?php echo esc_attr($i); ?>"
                    class="flacso-tab-panel"
                    role="tabpanel"
                    aria-labelledby="flacso-tab-<?php echo esc_attr($i); ?>"
                >
                    <div class="flacso-autoridades-grid">
                        <?php 
                        if (!empty($seccion['incluir_direccion'])) {
                            echo $render_autoridad_card($data['direccion']); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML ya escapado al armarlo.
                        }

                        foreach ($seccion['personas'] as $persona) {
                            echo $render_autoridad_card($persona); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML ya escapado al armarlo.
                        }
                        ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>

    <script>
    (function () {
        const wrapper = document.querySelector('.flacso-autoridades-wrapper');
        if (!wrapper) return;

        const tabBtns = Array.from(wrapper.querySelectorAll('[role="tab"]'));
        const tabPanels = wrapper.querySelectorAll('.flacso-tab-panel');

        function activate(btn) {
            const targetId = btn.getAttribute('data-tab-target');
            tabBtns.forEach(candidate => {
                const selected = candidate === btn;
                candidate.setAttribute('aria-selected', String(selected));
                candidate.tabIndex = selected ? 0 : -1;
            });
            tabPanels.forEach(panel => panel.classList.toggle('active', panel.id === targetId));
        }

        tabBtns.forEach((btn, index) => {
            btn.addEventListener('click', () => activate(btn));
            btn.addEventListener('keydown', event => {
                const last = tabBtns.length - 1;
                const destinations = {
                    ArrowLeft: (index + last) % tabBtns.length,
                    ArrowRight: (index + 1) % tabBtns.length,
                    Home: 0,
                    End: last,
                };
                if (!Object.hasOwn(destinations, event.key)) return;
                event.preventDefault();
                const target = tabBtns[destinations[event.key]];
                activate(target);
                target.focus();
            });
        });
    })();
    </script>

    <?php
    return ob_get_clean();
});
