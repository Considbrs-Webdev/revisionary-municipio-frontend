<?php

/**
 * Plugin Name: Revisor frontend
 * Description: Simplified front-end experience for the "revisor" role (Revisionary) on Municipio/Modularity sites: no admin bar, floating "suggest changes" button, per-module pencils and login redirect to the front page or previous page.
 * Version:     0.1.0
 */

namespace WpmuRevisorFrontend;

if (!defined('ABSPATH')) {
    exit;
}

const ROLE = 'revisor';

/**
 * Metabox element IDs that are hidden in wp-admin for revisors.
 * ACF field groups have stable keys (acf-group_<key>).
 */
const HIDDEN_METABOXES = [
    'acf-group_64227d79a7f57',  // Quick links
    'acf-group_646c5d26e3359',  // Exclude page title from Google Translate
    'acf-group_6784bb5c51d70',  // Post icon
    'modularity-shortcode',     // Modularity Shortcode
    'modularity-usage',         // Module usage
];

/**
 * Metaboxes to hide in wp-admin for revisors (filterable).
 *
 * @return string[] Element IDs without a leading #.
 */
function hiddenMetaboxes(): array
{
    /**
     * Filters which metaboxes (element IDs) are hidden for revisors in wp-admin.
     *
     * @param string[] $ids The default list, e.g. 'acf-group_64227d79a7f57' or 'modularity-usage'.
     */
    $ids = apply_filters('revisionary_modularity_hidden_metaboxes', HIDDEN_METABOXES);

    // Only allow valid ID characters into the CSS.
    return array_values(array_filter(
        array_map('strval', (array) $ids),
        static fn(string $id): bool => (bool) preg_match('/^[A-Za-z0-9_-]+$/', $id)
    ));
}

/**
 * Is the current (or given) user a revisor?
 */
function isRevisor(?\WP_User $user = null): bool
{
    $user = $user ?: wp_get_current_user();

    return $user instanceof \WP_User && $user->exists() && in_array(ROLE, (array) $user->roles, true);
}

/**
 * 1. Hide the admin bar on the front end for revisors.
 */
add_filter('show_admin_bar', static function ($show) {
    return isRevisor() ? false : $show;
}, 999);

/**
 * 2. Module capabilities.
 *
 * Revisionary tries to give the revisor role edit_modules / edit_other_modules itself (via
 * rvy_add_revisor_custom_caps at init priority 99), but in a real request the module post
 * types / Revisionary configuration are not ready by then, so the capabilities are missing
 * and copy_post is false for modules.
 *
 * We therefore grant only these two, in memory (nothing is written to the database), and ONLY:
 *  - on the front end (to be able to show pencils), and
 *  - in the create-revision request itself in admin (admin.php?page=rvy-revisions&action=revise), and
 *  - in admin when the check concerns the revisor's OWN unpublished revision
 *    (draft-/pending-revision), so that the revision can be edited and saved.
 * Never in the rest of admin, and never edit_published_*, so a revisor cannot approve
 * their own revisions.
 */
function isRevisionCreationRequest(): bool
{
    return is_admin()
        && ($_GET['page'] ?? '') === 'rvy-revisions'
        && ($_GET['action'] ?? '') === 'revise';
}

/**
 * Is $postId a revision (Revisionary workflow) created by the given user?
 */
function isOwnRevision(int $postId, \WP_User $user): bool
{
    $post = $postId > 0 ? get_post($postId) : null;

    return $post
        && (int) $post->post_author === (int) $user->ID
        && function_exists('rvy_in_revision_workflow')
        && rvy_in_revision_workflow($post)
        && in_array($post->post_mime_type, ['draft-revision', 'pending-revision'], true);
}

add_filter('user_has_cap', static function (array $allcaps, array $caps, array $args, \WP_User $user): array {
    if (!isRevisor($user)) {
        return $allcaps;
    }

    $needsModuleCaps = !is_admin() || isRevisionCreationRequest();

    // In admin: only to edit/save the user's own unpublished revision.
    if (!$needsModuleCaps && in_array($args[0] ?? '', ['edit_post', 'edit_module'], true)) {
        $needsModuleCaps = isOwnRevision((int) ($args[2] ?? 0), $user);
    }

    if ($needsModuleCaps) {
        $allcaps['edit_modules'] = true;
        $allcaps['edit_other_modules'] = true;
    }

    return $allcaps;
}, 10, 4);

/**
 * Make "Create Revision" reuse the user's existing unsubmitted revision
 * (same behaviour as the plugin's own route), even if the setting is not enabled.
 */
add_action('rvy_init', static function () {
    if (!isRevisor() || !function_exists('rvy_retrieve_options')) {
        return;
    }

    global $rvy_blog_options;

    if (!isset($rvy_blog_options)) {
        $rvy_blog_options = rvy_retrieve_options(false);
    }

    $rvy_blog_options['rvy_create_revision_reuse_unsubmitted'] = 1;
});

/**
 * 3. After login: go to the front page or the page the user came from – never wp-admin.
 *    Priority 1000 so we run after e.g. Municipio's "group url" redirect (999).
 */
add_filter('login_redirect', static function ($redirectTo, $requestedRedirectTo, $user) {
    if (!($user instanceof \WP_User) || !isRevisor($user)) {
        return $redirectTo;
    }

    $target = is_string($requestedRedirectTo) ? $requestedRedirectTo : '';

    // No explicit redirect, or it points to admin => front page.
    if ($target === '' || str_starts_with($target, admin_url()) || str_contains($target, 'wp-login.php')) {
        $target = home_url('/');
    }

    /**
     * Filters where a revisor is sent after login.
     *
     * @param string   $target               URL (the front page, or the page the user came from).
     * @param \WP_User $user                 The logged-in revisor.
     * @param string   $requestedRedirectTo  The originally requested redirect_to URL.
     */
    $filtered = apply_filters('revisionary_modularity_login_redirect', $target, $user, (string) $requestedRedirectTo);

    return is_string($filtered) && $filtered !== '' ? $filtered : $target;
}, 1000, 3);

/**
 * Find the user's own unsent (not submitted/locked) revision of a post, if one exists.
 * Same selection Revisionary uses for "reuse unsubmitted revision".
 */
function findOwnDraftRevisionId(\WP_Post $post): int
{
    global $wpdb;

    $id = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT ID FROM {$wpdb->posts}
         WHERE comment_count = %d AND post_author = %d AND post_type = %s
           AND post_mime_type = 'draft-revision' AND post_status IN ('draft', 'draft-revision')
         ORDER BY post_modified_gmt DESC, ID DESC LIMIT 1",
        $post->ID,
        get_current_user_id(),
        $post->post_type
    ));

    return $id;
}

/**
 * Where should the revisor be sent to suggest changes to $post?
 *  - If an own unsent revision exists: straight to it (Revisionary allows only one revision in progress per post).
 *  - Otherwise, if a revision may be created: Revisionary's own create route.
 *  - Otherwise null (e.g. someone else has a revision in progress, or the revision is submitted/locked).
 *
 * @return array{url: string, existing: bool}|null
 */
function revisionTarget(\WP_Post $post): ?array
{
    if (!function_exists('rvy_creation_action_url')) {
        return null;
    }

    $existingId = findOwnDraftRevisionId($post);

    if ($existingId && current_user_can('edit_post', $existingId)) {
        $url = function_exists('rvy_admin_url')
            ? rvy_admin_url("post.php?post={$existingId}&action=edit")
            : admin_url("post.php?post={$existingId}&action=edit");

        return ['url' => $url, 'existing' => true];
    }

    if (
        (function_exists('rvy_post_revision_supported') && !rvy_post_revision_supported($post))
        || !current_user_can('copy_post', $post->ID)
    ) {
        return null;
    }

    return ['url' => rvy_creation_action_url($post->ID, 'revise', ['front' => 1]), 'existing' => false];
}

/**
 * 4. Floating button group: "Lämna förslag på ändringar" (where revisions are enabled)
 *    and "Logga ut" (always, with a confirmation prompt).
 *    The suggest button uses the same URL as Revisionary's admin bar button (rvy_creation_action_url).
 */
add_action('wp_footer', static function () {
    if (!isRevisor()) {
        return;
    }

    $suggestUrl = '';
    $suggestLabel = __('Lämna förslag på ändringar', 'wpmu-revisor-frontend');
    $post = is_singular() ? get_post() : null;

    if (
        $post
        && $post->post_type !== 'revision'
        && !(function_exists('rvy_in_revision_workflow') && rvy_in_revision_workflow($post))
        && !(function_exists('rvy_is_supported_post_type') && !rvy_is_supported_post_type($post->post_type))
        && ($target = revisionTarget($post))
        /**
         * Controls whether the "suggest changes" button is shown for a post.
         *
         * @param bool     $show   Default true.
         * @param \WP_Post $post   The page/post being viewed.
         * @param array    $target ['url' => string, 'existing' => bool]
         */
        && apply_filters('revisionary_modularity_show_suggest_button', true, $post, $target)
    ) {
        $suggestUrl = $target['url'];

        if ($target['existing']) {
            $suggestLabel = __('Fortsätt på ditt förslag', 'wpmu-revisor-frontend');
        }
    }

    $logoutUrl = wp_logout_url(home_url('/'));
    $confirmText = __('Är du säker på att du vill logga ut?', 'wpmu-revisor-frontend');

    ?>
    <div class="revisor-buttons">
        <?php if ($suggestUrl !== '') : ?>
            <a class="revisor-buttons__btn revisor-buttons__btn--primary" href="<?php echo esc_url($suggestUrl); ?>">
                <?php echo esc_html($suggestLabel); ?>
            </a>
        <?php endif; ?>
        <a class="revisor-buttons__btn revisor-buttons__btn--secondary"
           href="<?php echo esc_url($logoutUrl); ?>"
           onclick="return confirm(<?php echo esc_attr(wp_json_encode($confirmText)); ?>);">
            <?php echo esc_html__('Logga ut', 'wpmu-revisor-frontend'); ?>
        </a>
    </div>
    <style>
        .revisor-buttons {
            position: fixed;
            right: 24px;
            bottom: 24px;
            z-index: 99999;
            display: flex;
            gap: 10px;
            align-items: center;
        }
        /* !important: the theme's link styles must not be able to make the buttons transparent */
        .revisor-buttons .revisor-buttons__btn {
            display: inline-block !important;
            padding: 14px 22px !important;
            border-radius: 999px !important;
            font: 600 16px/1.2 system-ui, -apple-system, "Segoe UI", sans-serif !important;
            text-decoration: none !important;
            box-shadow: 0 4px 14px rgba(0, 0, 0, .3) !important;
            transition: transform .15s ease, box-shadow .15s ease !important;
            border: 2px solid #1d1d1b !important;
        }
        .revisor-buttons .revisor-buttons__btn--primary {
            background: #1d1d1b !important;
            color: #fff !important;
        }
        .revisor-buttons .revisor-buttons__btn--secondary {
            background: #fff !important;
            color: #1d1d1b !important;
        }
        .revisor-buttons .revisor-buttons__btn:hover,
        .revisor-buttons .revisor-buttons__btn:focus {
            transform: translateY(-2px);
            box-shadow: 0 8px 20px rgba(0, 0, 0, .35) !important;
        }
        .revisor-buttons .revisor-buttons__btn--primary:hover,
        .revisor-buttons .revisor-buttons__btn--primary:focus {
            background: #1d1d1b !important;
            color: #fff !important;
        }
        .revisor-buttons .revisor-buttons__btn--secondary:hover,
        .revisor-buttons .revisor-buttons__btn--secondary:focus {
            background: #fff !important;
            color: #1d1d1b !important;
        }
        @media print { .revisor-buttons { display: none !important; } }
    </style>
    <?php
});

/**
 * 5. Modules: a pencil in the module's top-right corner (with tooltip + outlined area on hover)
 *    that leads to "suggest changes" for that specific module.
 *
 *    Modularity fragment-caches module HTML (7 days by default, shared between users with the
 *    same roles). The pencil URL also contains a user-bound nonce. The pencils are therefore
 *    injected client-side: JS finds module IDs in the class names (modularity-mod-xxx-123),
 *    asks a front-end endpoint for URLs for the current user and adds the pencils.
 *
 *    The endpoint runs in front-end context (not admin-ajax): Revisionary's capabilities for
 *    custom post types are not applied in admin-ajax, so copy_post would fail there.
 *    The request is never cached.
 */
add_action('template_redirect', static function () {
    if (!isset($_GET['revisionary_modularity_module_urls'])) {
        return;
    }

    nocache_headers();

    if (!isRevisor() || !function_exists('rvy_creation_action_url')) {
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
            || !($target = revisionTarget($module))
        ) {
            continue;
        }

        /**
         * Controls whether a module gets a pencil ("suggest changes").
         *
         * @param bool     $show   Default true.
         * @param \WP_Post $module The module post (e.g. post_type 'mod-spacer').
         * @param array    $target ['url' => string, 'existing' => bool]
         * @param int      $postId The page/post the module is displayed on.
         */
        if (!apply_filters('revisionary_modularity_show_module_pencil', true, $module, $target, $postId)) {
            continue;
        }

        $typeObj = get_post_type_object($module->post_type);

        $urls[$id] = [
            'url' => $target['url'],
            'existing' => $target['existing'],
            'type' => $typeObj->labels->singular_name ?? $module->post_type,
            'title' => get_the_title($module) ?: '',
        ];
    }

    wp_send_json_success((object) $urls);
}, 1);

add_action('wp_footer', static function () {
    if (!isRevisor() || !function_exists('rvy_creation_action_url')) {
        return;
    }

    $config = [
        'endpoint' => home_url('/'),
        'postId' => is_singular() ? (int) get_queried_object_id() : 0,
        'label' => __('Lämna förslag på ändringar', 'wpmu-revisor-frontend'),
        'labelContinue' => __('Fortsätt på ditt förslag', 'wpmu-revisor-frontend'),
        'notice' => __('Den här sidan har moduler vars innehåll redigeras separat från sidan. Håll över en modul och klicka på pennan för att lämna förslag på ändringar i den.', 'wpmu-revisor-frontend'),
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
                        a.href = info.url;
                        var label = info.existing ? cfg.labelContinue : cfg.label;
                        a.setAttribute('aria-label', label + ' (' + what + ')');
                        a.setAttribute('data-revisor-tip', label + '\n' + what);
                        a.innerHTML = '<svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true" focusable="false"><path fill="currentColor" d="M3 17.25V21h3.75L17.81 9.94l-3.75-3.75L3 17.25zm17.71-10.21a1 1 0 0 0 0-1.41l-2.34-2.34a1 1 0 0 0-1.41 0l-1.83 1.83 3.75 3.75 1.83-1.83z"/></svg>';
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
}, 5);

/**
 * CSS for the module pencil (loaded on all front-end pages for revisors).
 */
add_action('wp_head', static function () {
    if (!isRevisor()) {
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
});

/**
 * 7. Hide the top bar and the side menu in wp-admin for revisors.
 *
 *    This simplifies the interface; it is not a security measure: pages can still be reached
 *    via direct URLs and capabilities decide what is actually allowed.
 */
add_action('admin_head', static function () {
    if (!isRevisor()) {
        return;
    }

    ?>
    <style>
        #wpadminbar,
        #adminmenumain { display: none !important; }
        html.wp-toolbar { padding-top: 0 !important; }

        /* Metaboxes revisors do not need to see (hidden with CSS, values are still submitted unchanged) */
        <?php echo implode(",\n        ", array_map(static fn(string $id): string => '#' . $id, hiddenMetaboxes())); ?> { display: none !important; }
        #wpcontent,
        #wpfooter,
        .auto-fold #wpcontent,
        .auto-fold #wpfooter,
        .folded #wpcontent,
        .folded #wpfooter { margin-left: 0 !important; }
    </style>
    <?php
});

// Also hide the admin bar inside admin (the filter above covers the front end; this one runs last).
add_filter('show_admin_bar', static function ($show) {
    return isRevisor() ? false : $show;
}, 1000);
