<?php

namespace WpmuRevisorFrontend\Frontend;

use WpmuRevisorFrontend\Revisions\RevisionFinder;
use WpmuRevisorFrontend\Revisions\SourcePage;
use WpmuRevisorFrontend\Support\Revisor;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Per-module pencils for suggesting changes.
 */
final class ModulePencils
{
    /**
     * Module types that add nothing for an editor (pencils would only create noise). Filterable per module
     * with revisionary_modularity_show_module_pencil.
     */
    private const NO_PENCIL_TYPES = ['mod-spacer'];

    public function register(): void
    {
        add_action('template_redirect', [$this, 'handleUrlEndpoint'], 1);
        add_action('wp_footer', [$this, 'printScript'], 5);
        add_action('wp_head', [$this, 'printStyles']);
    }

    /**
     * Modules: a pencil in the module's top-right corner (with tooltip + outlined area on hover)
     * that leads to "suggest changes" for that specific module.
     *
     * Modularity fragment-caches module HTML (7 days by default, shared between users with the
     * same roles). The pencil URL also contains a user-bound nonce. The pencils are therefore
     * injected client-side: JS finds module IDs in the class names (modularity-mod-xxx-123),
     * asks a front-end endpoint for URLs for the current user and adds the pencils.
     *
     * The endpoint runs in front-end context (not admin-ajax): Revisionary's capabilities for
     * custom post types are not applied in admin-ajax, so copy_post would fail there.
     * The request is never cached.
     */
    public function handleUrlEndpoint(): void
    {
        if (!isset($_GET['revisionary_modularity_module_urls'])) {
            return;
        }

        nocache_headers();

        if (!Revisor::isRevisor() || !function_exists('rvy_creation_action_url')) {
            wp_send_json_error(null, 403);
        }

        $ids = array_slice(array_unique(array_map('intval', explode(',', (string) ($_GET['ids'] ?? '')))), 0, 200);
        $urls = [];

        // Only modules attached to the current page/post (post meta 'modularity-modules').
        // Global modules (e.g. footer scripts stored in templates/options) must not be revisable from here.
        $postId = (int) ($_GET['post'] ?? 0);
        $attached = [];

        if ($postId > 0 && get_post($postId) && current_user_can('read_post', $postId)) {
            $sidebars = get_post_meta($postId, 'modularity-modules', true);

            foreach (is_array($sidebars) ? $sidebars : [] as $sidebar) {
                foreach (is_array($sidebar) ? $sidebar : [] as $moduleData) {
                    if (is_array($moduleData) && isset($moduleData['postid'])) {
                        $attached[(int) $moduleData['postid']] = true;
                    }
                }
            }
        }

        $ids = array_values(array_filter($ids, static fn(int $id): bool => isset($attached[$id])));

        foreach ($ids as $id) {
            $module = $id > 0 ? get_post($id) : null;

            if (
                !$module
                || !str_starts_with($module->post_type, 'mod-')
                || $module->post_status !== 'publish'
                || (function_exists('rvy_is_supported_post_type') && !rvy_is_supported_post_type($module->post_type))
            ) {
                continue;
            }

            $typeObj = get_post_type_object($module->post_type);
            $pending = RevisionFinder::findPendingRevision($module);

            // A revision is already submitted: show a struck-through, inactive pencil instead of an active one.
            if ($pending) {
                $urls[$id] = [
                    'url' => '',
                    'existing' => false,
                    'pending' => $pending['own'] ? 'own' : 'other',
                    'type' => $typeObj->labels->singular_name ?? $module->post_type,
                    'title' => get_the_title($module) ?: '',
                ];
                continue;
            }

            if (!($target = RevisionFinder::revisionTarget($module))) {
                continue;
            }

            /**
             * Controls whether a module gets a pencil ("suggest changes").
             *
             * @param bool     $show   Default true, false for module types without a pencil (e.g. mod-spacer).
             * @param \WP_Post $module The module post (e.g. post_type 'mod-spacer').
             * @param array    $target ['url' => string, 'existing' => bool]
             * @param int      $postId The page/post the module is displayed on.
             */
            if (!apply_filters('revisionary_modularity_show_module_pencil', !in_array($module->post_type, self::NO_PENCIL_TYPES, true), $module, $target, $postId)) {
                continue;
            }

            $urls[$id] = [
                'url' => $target['existing'] ? $target['url'] : add_query_arg(SourcePage::QUERY_ARG, $postId, $target['url']),
                'existing' => $target['existing'],
                'type' => $typeObj->labels->singular_name ?? $module->post_type,
                'title' => get_the_title($module) ?: '',
            ];
        }

        wp_send_json_success((object) $urls);
    }

    public function printScript(): void
    {
        if (!Revisor::isRevisor() || !function_exists('rvy_creation_action_url')) {
            return;
        }

        $config = [
            'endpoint' => home_url('/'),
            'postId' => is_singular() ? (int) get_queried_object_id() : 0,
            'label' => __('Suggest changes', 'revisionary-municipio-frontend'),
            'labelContinue' => __('Continue your suggestion', 'revisionary-municipio-frontend'),
            'labelPendingOwn' => __('Your suggestion is waiting for review', 'revisionary-municipio-frontend'),
            'labelPendingOther' => __('A suggestion is waiting for review', 'revisionary-municipio-frontend'),
            'hintPending' => __('You can submit a new suggestion once it has been reviewed.', 'revisionary-municipio-frontend'),
            'notice' => __('This page has modules whose content is edited separately from the page. Hover over a module and click the pencil to suggest changes to it.', 'revisionary-municipio-frontend'),
        ];

        ?>
        <script>
            (function (cfg) {
                if (!cfg.postId) { return; }
                var re = /(?:^|\s)modularity-(mod-[a-z0-9_-]+?)-(\d+)(?:\s|$)/;
                var byId = {};

                document.querySelectorAll('[class*="modularity-mod-"]').forEach(function (el) {
                    var m = re.exec(el.className);
                    if (m && !el.querySelector(':scope > .revisor-module-edit') && !byId[m[2]]) {
                        byId[m[2]] = el;
                    }
                });

                var ids = Object.keys(byId);
                if (!ids.length) { return; }

                var url = cfg.endpoint + (cfg.endpoint.indexOf('?') === -1 ? '?' : '&') + 'revisionary_modularity_module_urls=1&post=' + cfg.postId + '&ids=' + ids.join(',');

                fetch(url, { credentials: 'same-origin', cache: 'no-store' })
                    .then(function (r) { return r.json(); })
                    .then(function (res) {
                        if (!res || !res.success) { return; }
                        var added = 0;

                        Object.keys(res.data).forEach(function (id) {
                            var el = byId[id];
                            if (!el) { return; }

                            var info = res.data[id];
                            var what = info.title ? info.type + ': ' + info.title : info.type;
                            var a = document.createElement('a');
                            a.className = 'revisor-module-edit';
                            var svg = '<svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true" focusable="false"><path fill="currentColor" d="M3 17.25V21h3.75L17.81 9.94l-3.75-3.75L3 17.25zm17.71-10.21a1 1 0 0 0 0-1.41l-2.34-2.34a1 1 0 0 0-1.41 0l-1.83 1.83 3.75 3.75 1.83-1.83z"/></svg>';

                            if (info.pending) {
                                var pendingLabel = info.pending === 'own' ? cfg.labelPendingOwn : cfg.labelPendingOther;
                                a.classList.add('is-pending');
                                a.setAttribute('role', 'img');
                                a.setAttribute('aria-label', pendingLabel + ' (' + what + '). ' + cfg.hintPending);
                                a.setAttribute('data-revisor-tip', pendingLabel + '\n' + cfg.hintPending + '\n' + what);
                                a.innerHTML = svg + '<span class="revisor-module-edit-strike" aria-hidden="true"></span>';
                            } else {
                                a.href = info.url;
                                var label = info.existing ? cfg.labelContinue : cfg.label;
                                a.setAttribute('aria-label', label + ' (' + what + ')');
                                a.setAttribute('data-revisor-tip', label + '\n' + what);
                                a.innerHTML = svg;
                            }
                            el.insertBefore(a, el.firstChild);
                            added++;
                        });

                        if (added && !document.querySelector('.revisor-module-notice')) {
                            var n = document.createElement('div');
                            n.className = 'revisor-module-notice';
                            n.setAttribute('role', 'status');
                            n.textContent = cfg.notice;
                            document.body.insertBefore(n, document.body.firstChild);
                        }
                    });
            })(<?php echo wp_json_encode($config); ?>);
        </script>
        <style>
            .revisor-module-notice {
                position: relative;
                z-index: 99998;
                padding: 12px 24px;
                background: #fff3b0 !important;
                color: #3d3200 !important;
                border-bottom: 2px solid #e6c200;
                font: 500 15px/1.4 system-ui, -apple-system, "Segoe UI", sans-serif;
                text-align: center;
            }
            @media print { .revisor-module-notice { display: none !important; } }
        </style>
        <?php
    }

    /**
     * CSS for the module pencil (loaded on all front-end pages for revisors).
     */
    public function printStyles(): void
    {
        if (!Revisor::isRevisor()) {
            return;
        }

        ?>
        <style>
            /* The module wrapper must be a positioning context for the pencil */
            :has(> .revisor-module-edit) { position: relative; }

            .revisor-module-edit {
                position: absolute !important;
                top: 8px;
                right: 8px;
                z-index: 1000;
                display: inline-flex !important;
                align-items: center;
                justify-content: center;
                width: 36px;
                height: 36px;
                border-radius: 50%;
                background: #1d1d1b !important;
                color: #fff !important;
                text-decoration: none !important;
                box-shadow: 0 2px 8px rgba(0, 0, 0, .3);
                opacity: .85;
                transition: opacity .15s ease, transform .15s ease;
            }
            .revisor-module-edit:hover,
            .revisor-module-edit:focus-visible {
                opacity: 1;
                transform: scale(1.08);
                color: #fff !important;
            }

            /* Submitted revision: struck-through, inactive pencil */
            .revisor-module-edit.is-pending {
                background: #6b6b66 !important;
                cursor: default;
            }
            .revisor-module-edit.is-pending:hover,
            .revisor-module-edit.is-pending:focus-visible { transform: none; }
            .revisor-module-edit.is-pending svg { opacity: .55; }
            .revisor-module-edit-strike {
                position: absolute;
                left: 4px;
                right: 4px;
                top: 50%;
                height: 2px;
                margin-top: -1px;
                border-radius: 1px;
                background: #fff;
                box-shadow: 0 0 0 1px #6b6b66;
                transform: rotate(45deg);
            }

            /* Hide all other pencils while hovering/focusing one */
            body:has(.revisor-module-edit:hover) .revisor-module-edit:not(:hover),
            body:has(.revisor-module-edit:focus-visible) .revisor-module-edit:not(:focus-visible) {
                opacity: 0 !important;
                pointer-events: none !important;
            }

            /* Tooltip */
            .revisor-module-edit::after {
                content: attr(data-revisor-tip);
                position: absolute;
                top: calc(100% + 8px);
                right: 0;
                white-space: pre-line;
                width: max-content;
                max-width: 280px;
                text-align: left;
                padding: 6px 10px;
                border-radius: 4px;
                background: #1d1d1b;
                color: #fff;
                font: 500 13px/1.2 system-ui, -apple-system, "Segoe UI", sans-serif;
                opacity: 0;
                pointer-events: none;
                transition: opacity .15s ease;
            }
            .revisor-module-edit:hover::after,
            .revisor-module-edit:focus-visible::after { opacity: 1; }

            /* Outline the whole module area when hovering/focusing the pencil */
            :has(> .revisor-module-edit:hover),
            :has(> .revisor-module-edit:focus-visible) {
                outline: 3px dashed #e6c200;
                outline-offset: 2px;
            }

            @media print { .revisor-module-edit { display: none !important; } }
        </style>
        <?php
    }
}
