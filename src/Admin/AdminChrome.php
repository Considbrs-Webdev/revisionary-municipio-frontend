<?php

namespace WpmuRevisorFrontend\Admin;

use WpmuRevisorFrontend\Navigation\SubmitReturn;
use WpmuRevisorFrontend\Support\Revisor;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Simplified wp-admin for revisors.
 */
final class AdminChrome
{
    /**
     * Metabox element IDs that are hidden in wp-admin for revisors.
     * ACF field groups have stable keys (acf-group_<key>).
     */
    private const HIDDEN_METABOXES = [
        'acf-group_64227d79a7f57',  // Quick links
        'acf-group_646c5d26e3359',  // Exclude page title from Google Translate
        'acf-group_6784bb5c51d70',  // Post icon
        'acf-group_56c33cf1470dc',  // Display settings
        'acf-group_56d83cff12bb3',  // Navigation settings
        'acf-group_591c10ab88d77',  // Feedback forwarding
        'customer-feedback-exclude', // Customer feedback (exclude form)
        'customer-feedback-summary-meta', // Feedback summary
        'typesense-search',         // Search settings
        'tsf-inpost-box',           // SEO Settings (The SEO Framework)
        'acf-group_636e424039120',  // Language for screen readers
        'postimagediv',             // Featured image
        'pageparentdiv',            // Page attributes
        'modularity-shortcode',     // Modularity Shortcode
        'modularity-usage',         // Module usage
    ];

    public function register(): void
    {
        add_filter('show_admin_bar', [$this, 'hideAdminBar'], 999);
        // Also inside admin (the filter above covers the front end; this one runs last).
        add_filter('show_admin_bar', [$this, 'hideAdminBar'], 1000);
        add_action('admin_init', [$this, 'blockModulesEditor']);
        add_action('admin_head', [$this, 'printStyles']);
        add_action('in_admin_header', [$this, 'printBackBar']);
    }

    /**
     * Hide the admin bar for revisors.
     */
    public function hideAdminBar($show)
    {
        return Revisor::isRevisor() ? false : $show;
    }

    /**
     * Block Modularity's modules editor (options.php?page=modularity-editor) for revisors.
     * Revisors change modules via the front end pencils, never via this view.
     */
    public function blockModulesEditor(): void
    {
        if (!Revisor::isRevisor() || ($_GET['page'] ?? '') !== 'modularity-editor') {
            return;
        }

        wp_die(
            esc_html__('You do not have access to the modules editor.', 'revisionary-municipio-frontend'),
            '',
            ['response' => 403, 'back_link' => true]
        );
    }

    /**
     * Hide the top bar and the side menu in wp-admin for revisors.
     *
     * This simplifies the interface; it is not a security measure: pages can still be reached
     * via direct URLs and capabilities decide what is actually allowed.
     */
    public function printStyles(): void
    {
        if (!Revisor::isRevisor()) {
            return;
        }

        ?>
        <style>
            #wpadminbar,
            #adminmenumain,
            /* Modularity's "Content / Modules" tab bar (the modules editor is blocked for revisors) */
            #modularity-tabs { display: none !important; }
            html.wp-toolbar { padding-top: 0 !important; }

            /* Metaboxes revisors do not need to see (hidden with CSS, values are still submitted unchanged) */
            <?php echo implode(",\n        ", array_map(static fn(string $id): string => '#' . $id, self::hiddenMetaboxes())); ?> { display: none !important; }
            #wpcontent,
            #wpfooter,
            .auto-fold #wpcontent,
            .auto-fold #wpfooter,
            .folded #wpcontent,
            .folded #wpfooter { margin-left: 0 !important; }
        </style>
        <?php
    }

    /**
     * "Back to the page" bar at the top of every admin screen for revisors.
     */
    public function printBackBar(): void
    {
        if (!Revisor::isRevisor()) {
            return;
        }

        $postId = isset($_GET['post']) ? absint($_GET['post']) : 0;
        $url = $postId ? SubmitReturn::returnUrlForRevision($postId) : (SubmitReturn::returnUrlFromCookie() ?: home_url('/'));

        ?>
        <div style="background:#fff;border-bottom:1px solid #c3c4c7;padding:10px 20px;margin:0 0 10px -20px;">
            <a href="<?php echo esc_url($url); ?>" class="button button-secondary">&larr; <?php echo esc_html__('Back to the page', 'revisionary-municipio-frontend'); ?></a>
        </div>
        <?php
    }

    /**
     * Metaboxes to hide in wp-admin for revisors (filterable).
     *
     * @return string[] Element IDs without a leading #.
     */
    private static function hiddenMetaboxes(): array
    {
        /**
         * Filters which metaboxes (element IDs) are hidden for revisors in wp-admin.
         *
         * @param string[] $ids The default list, e.g. 'acf-group_64227d79a7f57' or 'modularity-usage'.
         */
        $ids = apply_filters('revisionary_modularity_hidden_metaboxes', self::HIDDEN_METABOXES);

        // Only allow valid ID characters into the CSS.
        return array_values(array_filter(
            array_map('strval', (array) $ids),
            static fn(string $id): bool => (bool) preg_match('/^[A-Za-z0-9_-]+$/', $id)
        ));
    }
}
