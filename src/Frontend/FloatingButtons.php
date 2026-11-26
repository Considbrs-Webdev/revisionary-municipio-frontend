<?php

namespace WpmuRevisorFrontend\Frontend;

use WpmuRevisorFrontend\Revisions\RevisionFinder;
use WpmuRevisorFrontend\Support\Revisor;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Floating "suggest changes" / status / log out buttons.
 */
final class FloatingButtons
{
    public function register(): void
    {
        add_action('wp_footer', [$this, 'render']);
    }

    /**
     * Floating button group: "Lämna förslag på ändringar" (where revisions are enabled)
     * and "Logga ut" (always, with a confirmation prompt).
     * The suggest button uses the same URL as Revisionary's admin bar button (rvy_creation_action_url).
     */
    public function render(): void
    {
        if (!Revisor::isRevisor()) {
            return;
        }

        $suggestUrl = '';
        $suggestLabel = __('Suggest changes', 'revisionary-municipio-frontend');
        $post = is_singular() ? get_post() : null;
        $pending = null;

        // A revision of this page is already submitted: show a status instead of the (missing) suggest button.
        if (
            $post
            && $post->post_type !== 'revision'
            && !(function_exists('rvy_is_supported_post_type') && !rvy_is_supported_post_type($post->post_type))
        ) {
            $pending = RevisionFinder::findPendingRevision($post);
        }

        if (
            $post
            && !$pending
            && $post->post_type !== 'revision'
            && !(function_exists('rvy_in_revision_workflow') && rvy_in_revision_workflow($post))
            && !(function_exists('rvy_is_supported_post_type') && !rvy_is_supported_post_type($post->post_type))
            && ($target = RevisionFinder::revisionTarget($post))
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
                $suggestLabel = __('Continue your suggestion', 'revisionary-municipio-frontend');
            }
        }

        $logoutUrl = wp_logout_url(home_url('/'));
        $confirmText = __('Are you sure you want to log out?', 'revisionary-municipio-frontend');

        ?>
        <?php if ($pending) :
            $pendingText = $pending['own']
                ? __('Your suggestion is waiting for review', 'revisionary-municipio-frontend')
                : __('A suggestion is waiting for review', 'revisionary-municipio-frontend');
            $pendingHint = __('You can submit a new suggestion once it has been reviewed.', 'revisionary-municipio-frontend');
            ?>
            <div class="revisor-pending-border" aria-hidden="true"></div>
        <?php endif; ?>
        <div class="revisor-buttons">
            <?php if ($pending) : ?>
                <span class="revisor-buttons__btn revisor-buttons__btn--pending" role="status" title="<?php echo esc_attr($pendingHint); ?>">
                    &#9203; <?php echo esc_html($pendingText); ?>
                </span>
            <?php elseif ($suggestUrl !== '') : ?>
                <a class="revisor-buttons__btn revisor-buttons__btn--primary" href="<?php echo esc_url($suggestUrl); ?>">
                    <?php echo esc_html($suggestLabel); ?>
                </a>
            <?php endif; ?>
            <a class="revisor-buttons__btn revisor-buttons__btn--secondary"
               href="<?php echo esc_url($logoutUrl); ?>"
               onclick="return confirm(<?php echo esc_attr(wp_json_encode($confirmText)); ?>);">
                <?php echo esc_html__('Log out', 'revisionary-municipio-frontend'); ?>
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
            .revisor-buttons .revisor-buttons__btn--pending {
                background: #fff3b0 !important;
                color: #3d3200 !important;
                border-color: #e6c200 !important;
                cursor: default;
            }
            .revisor-buttons .revisor-buttons__btn--pending:hover { transform: none; }
            .revisor-pending-border {
                position: fixed;
                top: 0;
                left: 0;
                right: 0;
                height: 6px;
                background: #e6c200;
                z-index: 99999;
                pointer-events: none;
            }
            @media print { .revisor-buttons, .revisor-pending-border { display: none !important; } }
        </style>
        <?php
    }
}
