<?php

/**
 * Plugin Name: Revisor frontend
 * Description: Förenklad frontend-upplevelse för rollen "revisor" (Revisionary): ingen adminbar, flytande knapp för att lämna förslag på ändringar och inloggning direkt till startsidan/föregående sida.
 * Version:     0.1.0
 */

namespace WpmuRevisorFrontend;

if (!defined('ABSPATH')) {
    exit;
}

const ROLE = 'revisor';

/**
 * Metaboxar (element-ID:n) som döljs i wp-admin för revisorer.
 * ACF-grupperna har stabila nycklar (acf-group_<key>).
 */
const HIDDEN_METABOXES = [
    'acf-group_64227d79a7f57',  // Snabblänkar
    'acf-group_646c5d26e3359',  // Uteslut sidans titel från Google Translate
    'acf-group_6784bb5c51d70',  // Inläggsikon
    'modularity-shortcode',     // Modularity Shortcode
    'modularity-usage',         // Module usage
];

/**
 * Metaboxar som ska döljas i wp-admin för revisorer (filtrerbart).
 *
 * @return string[] Element-ID:n utan inledande #.
 */
function hiddenMetaboxes(): array
{
    /**
     * Filtrerar vilka metaboxar (element-ID:n) som döljs för revisorer i wp-admin.
     *
     * @param string[] $ids Standardlistan, t.ex. 'acf-group_64227d79a7f57' eller 'modularity-usage'.
     */
    $ids = apply_filters('revisionary_modularity_hidden_metaboxes', HIDDEN_METABOXES);

    // Bara giltiga ID-tecken in i CSS:en.
    return array_values(array_filter(
        array_map('strval', (array) $ids),
        static fn(string $id): bool => (bool) preg_match('/^[A-Za-z0-9_-]+$/', $id)
    ));
}

/**
 * Är nuvarande (eller angiven) användare en revisor?
 */
function isRevisor(?\WP_User $user = null): bool
{
    $user = $user ?: wp_get_current_user();

    return $user instanceof \WP_User && $user->exists() && in_array(ROLE, (array) $user->roles, true);
}

/**
 * 1. Dölj adminbaren i frontend för revisorer.
 */
add_filter('show_admin_bar', static function ($show) {
    return isRevisor() ? false : $show;
}, 999);

/**
 * 2. Rättigheter för moduler.
 *
 * Revisionary försöker själv ge revisorrollen edit_modules / edit_other_modules (via
 * rvy_add_revisor_custom_caps vid init prio 99), men i en riktig request är modulernas
 * posttyper/Revisionarys konfiguration inte klara då, så rättigheterna uteblir och
 * copy_post blir false för moduler.
 *
 * Vi ger därför bara dessa två – i minnet, inget skrivs till databasen – och ENDAST:
 *  - i frontend (för att kunna visa pennor), och
 *  - i själva skapa-revision-anropet i admin (admin.php?page=rvy-revisions&action=revise).
 * Aldrig i övriga admin, och aldrig edit_published_*, så revisorn kan inte godkänna
 * sina egna revisioner. I admin ges de dessutom när kontrollen gäller revisorns EGEN
 * ej publicerade revision (draft-/pending-revision), så att revisionen går att redigera och spara.
 */
function isRevisionCreationRequest(): bool
{
    return is_admin()
        && ($_GET['page'] ?? '') === 'rvy-revisions'
        && ($_GET['action'] ?? '') === 'revise';
}

/**
 * Är $postId en revision (Revisionary-arbetsflöde) som den givna användaren själv skapat?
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

    // I admin: bara för att redigera/spara en egen, ej publicerad revision.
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
 * Se till att "Create Revision" återanvänder användarens befintliga ej inskickade revision
 * (samma beteende som i pluginets egen route), även om inställningen inte är påslagen.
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
 * 3. Efter inloggning: gå till startsidan eller sidan man kom från – aldrig wp-admin.
 *    Prioritet 1000 så att vi går före t.ex. Municipios "group url"-redirect (999).
 */
add_filter('login_redirect', static function ($redirectTo, $requestedRedirectTo, $user) {
    if (!($user instanceof \WP_User) || !isRevisor($user)) {
        return $redirectTo;
    }

    $target = is_string($requestedRedirectTo) ? $requestedRedirectTo : '';

    // Ingen explicit redirect, eller den pekar på admin => startsidan.
    if ($target === '' || str_starts_with($target, admin_url()) || str_contains($target, 'wp-login.php')) {
        $target = home_url('/');
    }

    /**
     * Filtrerar vart en revisor skickas efter inloggning.
     *
     * @param string   $target               URL (startsidan, eller sidan man kom från).
     * @param \WP_User $user                 Den inloggade revisorn.
     * @param string   $requestedRedirectTo  Den ursprungligen begärda redirect_to-URL:en.
     */
    $filtered = apply_filters('revisionary_modularity_login_redirect', $target, $user, (string) $requestedRedirectTo);

    return is_string($filtered) && $filtered !== '' ? $filtered : $target;
}, 1000, 3);

/**
 * Hitta användarens egen osända (ej inskickade/låsta) revision av en post, om den finns.
 * Samma urval som Revisionary använder för "återanvänd ej inskickad revision".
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
 * Vart ska revisorn skickas för att lämna förslag på ändringar i $post?
 *  - Finns en egen osänd revision: direkt till den (Revisionary tillåter bara en pågående revision per post).
 *  - Annars, om revision får skapas: Revisionarys egen skapa-route.
 *  - Annars null (t.ex. någon annan har en pågående revision, eller revisionen är inskickad/låst).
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
 * 4. Flytande knappgrupp: "Lämna förslag på ändringar" (där revisioner är aktiverade)
 *    och "Logga ut" (alltid, med bekräftelsefråga).
 *    Förslagsknappen använder samma URL som Revisionarys adminbar-knapp (rvy_creation_action_url).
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
         * Styr om knappen "Lämna förslag på ändringar" visas för en post.
         *
         * @param bool     $show   Standard true.
         * @param \WP_Post $post   Sidan/posten som visas.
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
        /* !important: temats länkstilar ska inte kunna göra knapparna genomskinliga */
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
 * 5. Moduler: penna i modulens övre högra hörn (med tooltip + inringad yta vid hover)
 *    som leder till "Lämna förslag på ändringar" för just den modulen.
 *
 *    Modularity fragment-cachar modulernas HTML (standard 7 dagar, delad mellan användare med
 *    samma roller). Pennans URL innehåller dessutom en användarbunden nonce. Därför injiceras
 *    pennorna på klientsidan: JS letar upp modul-ID:n i klassnamnen (modularity-mod-xxx-123),
 *    frågar ett frontend-endpoint efter URL:er för just den här användaren och lägger in pennorna.
 */
/*
 * Endpoint i frontend-kontext (inte admin-ajax): Revisionary lägger revisorrollens
 * rättigheter för custom post types (edit_modules m.fl.) så att copy_post fungerar i
 * frontend, men inte i admin-ajax. Anropet är aldrig cachat.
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

    // Bara moduler som är knutna till den aktuella sidan/posten (post-meta 'modularity-modules').
    // Globala moduler (t.ex. sidfotsscript som ligger i mallar/optioner) ska inte kunna revideras härifrån.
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
         * Styr om en modul får en penna ("Lämna förslag på ändringar").
         *
         * @param bool     $show   Standard true.
         * @param \WP_Post $module Modulposten (t.ex. post_type 'mod-spacer').
         * @param array    $target ['url' => string, 'existing' => bool]
         * @param int      $postId Sidan/posten modulen visas på.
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
 * CSS för modulpennan (laddas på alla frontend-sidor för revisorer).
 */
add_action('wp_head', static function () {
    if (!isRevisor()) {
        return;
    }

    ?>
    <style>
        /* Modulens wrapper måste vara positioneringskontext för pennan */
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

        /* Dölj alla andra pennor medan man hovrar/fokuserar en */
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

        /* Ringa in hela modulens yta när man hovrar/fokuserar pennan */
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
 * 7. Dölj toppbaren och sidomenyn i wp-admin för revisorer.
 *
 *    Detta är en förenkling av gränssnittet, inte en säkerhetsåtgärd: sidorna går fortfarande
 *    att nå med direkta URL:er och rättigheterna styr vad som faktiskt är tillåtet.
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

        /* Metaboxar som revisorer inte behöver se (dolda med CSS, värdena skickas fortfarande med oförändrade) */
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

// Visa inte heller adminbaren i admin (filtret ovan gäller redan frontend; här även admin).
add_filter('show_admin_bar', static function ($show) {
    return isRevisor() ? false : $show;
}, 1000);
