<?php

namespace WpmuRevisorFrontend\Navigation;

use WpmuRevisorFrontend\Support\Revisor;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Getting back to the site after submitting a suggestion.
 */
final class SubmitReturn
{
    public const RETURN_COOKIE = 'rvy_return';
    public const SUBMITTED_ARG = 'rvy_submitted';

    public function register(): void
    {
        add_action('wp_footer', [$this, 'rememberReturnPage'], 20);
        add_action('revisionary_submitted', [$this, 'redirectAfterSubmit'], 10, 2);
        add_action('wp_footer', [$this, 'printSubmittedNotice'], 30);
    }

    /**
     * The front-end URL the revisor started from, if known and on this site.
     */
    public static function returnUrlFromCookie(): string
    {
        $url = isset($_COOKIE[self::RETURN_COOKIE]) ? esc_url_raw(wp_unslash((string) $_COOKIE[self::RETURN_COOKIE])) : '';

        return $url !== '' && wp_validate_redirect($url, '') !== '' ? remove_query_arg(self::SUBMITTED_ARG, $url) : '';
    }

    /**
     * Where to send the revisor for a given revision: the page it belongs to for public post types,
     * otherwise (e.g. modules) the page the revisor came from, falling back to the front page.
     */
    public static function returnUrlForRevision(int $revisionId): string
    {
        $parentId = function_exists('rvy_post_id') ? (int) rvy_post_id($revisionId) : 0;
        $parent = $parentId ? get_post($parentId) : null;
        $url = '';

        if ($parent && is_post_type_viewable($parent->post_type)) {
            $url = (string) get_permalink($parent);
        }

        if ($url === '') {
            $url = self::returnUrlFromCookie();
        }

        $url = $url !== '' ? $url : home_url('/');

        /**
         * Filters where a revisor is sent after submitting a revision.
         *
         * @param string $url         URL the revisor is sent to.
         * @param int    $revisionId  The submitted revision.
         */
        $filtered = apply_filters('revisionary_modularity_after_submit_url', $url, $revisionId);

        return is_string($filtered) && $filtered !== '' ? $filtered : $url;
    }

    /**
     * Front end: remember the current page (cookie readable by wp-admin, same host).
     */
    public function rememberReturnPage(): void
    {
        if (!Revisor::isRevisor()) {
            return;
        }

        ?>
        <script>
            (function () {
                var url = location.href.replace(/([?&])<?php echo self::SUBMITTED_ARG; ?>=1&?/, '$1').replace(/[?&]$/, '');
                document.cookie = '<?php echo self::RETURN_COOKIE; ?>=' + encodeURIComponent(url) + '; path=/; SameSite=Lax';
            })();
        </script>
        <?php
    }

    /**
     * After a revision is submitted: replace Revisionary's redirect.
     */
    public function redirectAfterSubmit($publishedId, $revision): void
    {
        if (!Revisor::isRevisor() || !($revision instanceof \WP_Post)) {
            return;
        }

        $url = add_query_arg(self::SUBMITTED_ARG, 1, self::returnUrlForRevision((int) $revision->ID));

        add_filter('wp_redirect', static fn() => $url, PHP_INT_MAX);
    }

    /**
     * Confirmation banner on the front end after submitting.
     */
    public function printSubmittedNotice(): void
    {
        if (!Revisor::isRevisor() || empty($_GET[self::SUBMITTED_ARG])) {
            return;
        }

        ?>
        <div id="rvy-submitted-notice" role="status" style="position:fixed;top:0;left:0;right:0;z-index:100000;background:#e6f4ea;color:#14532d;border-bottom:2px solid #2e7d32;padding:14px 48px 14px 20px;font:600 16px/1.4 system-ui,sans-serif;text-align:center;">
            <?php echo esc_html__('Thank you! Your suggestion has been submitted for review. Nothing is published until an editor has approved it.', 'revisionary-municipio-frontend'); ?>
            <button type="button" aria-label="<?php echo esc_attr__('Close', 'revisionary-municipio-frontend'); ?>" onclick="this.parentNode.remove()" style="position:absolute;right:14px;top:8px;background:none;border:0;font-size:24px;cursor:pointer;color:inherit;">&times;</button>
        </div>
        <script>
            (function () {
                var url = location.href.replace(/([?&])<?php echo self::SUBMITTED_ARG; ?>=1&?/, '$1').replace(/[?&]$/, '');
                history.replaceState(null, '', url);
            })();
        </script>
        <?php
    }
}
