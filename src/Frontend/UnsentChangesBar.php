<?php

namespace WpmuRevisorFrontend\Frontend;

use WpmuRevisorFrontend\Revisions\RevisionFinder;
use WpmuRevisorFrontend\Support\Revisor;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Yellow bar at the top of a page where the revisor has an unsent draft of their own,
 * with links to continue editing and to preview the draft.
 */
final class UnsentChangesBar
{
    public function register(): void
    {
        add_action('wp_footer', [$this, 'render'], 15);
    }

    public function render(): void
    {
        $post = is_singular() ? get_post() : null;

        if (
            !Revisor::isRevisor()
            || !$post
            || $post->post_type === 'revision'
            || (function_exists('rvy_in_revision_workflow') && rvy_in_revision_workflow($post))
            || (function_exists('rvy_is_supported_post_type') && !rvy_is_supported_post_type($post->post_type))
            || !($draftId = RevisionFinder::findOwnDraftRevisionId($post))
            || !($target = RevisionFinder::revisionTarget($post))
            || !$target['existing']
        ) {
            return;
        }

        $previewUrl = RevisionFinder::previewUrl($draftId);

        ?>
        <div class="revisor-unsent-bar" role="status">
            <span><strong><?php echo esc_html__('You have unsent changes on this page.', 'revisionary-municipio-frontend'); ?></strong>
                <?php echo esc_html__('Others cannot see them until you have submitted them for review.', 'revisionary-municipio-frontend'); ?></span>
            <a href="<?php echo esc_url($target['url']); ?>"><?php echo esc_html__('Continue your suggestion', 'revisionary-municipio-frontend'); ?></a>
            <?php if ($previewUrl !== '') : ?>
                <a href="<?php echo esc_url($previewUrl); ?>"><?php echo esc_html__('Preview', 'revisionary-municipio-frontend'); ?></a>
            <?php endif; ?>
        </div>
        <style>
            html { margin-top: 48px !important; }
            .revisor-unsent-bar {
                position: fixed;
                top: 0;
                left: 0;
                right: 0;
                z-index: 99999;
                display: flex;
                flex-wrap: wrap;
                gap: 8px 20px;
                align-items: center;
                justify-content: center;
                min-height: 48px;
                padding: 6px 16px;
                box-sizing: border-box;
                background: #fff3b0;
                color: #3d3200;
                border-bottom: 2px solid #e6c200;
                font: 500 15px/1.3 system-ui, -apple-system, "Segoe UI", sans-serif;
            }
            .revisor-unsent-bar a {
                color: #3d3200 !important;
                font-weight: 600;
                text-decoration: underline !important;
            }
            @media print { .revisor-unsent-bar { display: none !important; } html { margin-top: 0 !important; } }
        </style>
        <?php
    }
}
