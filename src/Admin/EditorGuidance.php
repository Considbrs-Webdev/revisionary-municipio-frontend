<?php

namespace WpmuRevisorFrontend\Admin;

use WpmuRevisorFrontend\Revisions\RevisionFinder;
use WpmuRevisorFrontend\Support\Revisor;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Plain-language guidance on the revision edit screen: what happens when saving, how to submit,
 * and a preview link. Replaces Revisionary jargon for revisors.
 */
final class EditorGuidance
{
    public function register(): void
    {
        add_filter('gettext', [$this, 'plainLabels'], 10, 3);
        add_action('admin_notices', [$this, 'printNotice']);
    }

    /**
     * Replace Revisionary's jargon with plain wording (only for revisors). Matches on Revisionary's original msgid.
     */
    public function plainLabels($translation, $text, $domain)
    {
        if ($domain !== 'revisionary' || !Revisor::isRevisor()) {
            return $translation;
        }

        return match ($text) {
            'Unsubmitted Revision' => __('Draft – not yet sent', 'revisionary-municipio-frontend'),
            'Not Submitted' => __('Not sent', 'revisionary-municipio-frontend'),
            'Submit Revision' => __('Submit for review', 'revisionary-municipio-frontend'),
            default => $translation,
        };
    }

    public function printNotice(): void
    {
        if (!Revisor::isRevisor() || (get_current_screen()->base ?? '') !== 'post') {
            return;
        }

        $revision = get_post(absint($_GET['post'] ?? 0));

        if (
            !$revision
            || (int) $revision->post_author !== get_current_user_id()
            || !in_array($revision->post_mime_type, ['draft-revision', 'pending-revision'], true)
        ) {
            return;
        }

        $submitted = $revision->post_mime_type === 'pending-revision';
        $previewUrl = RevisionFinder::previewUrl((int) $revision->ID);

        ?>
        <div class="notice <?php echo $submitted ? 'notice-success' : 'notice-warning'; ?>" style="padding:12px 14px;">
            <p style="font-size:14px;margin:0 0 6px;">
                <?php if ($submitted) : ?>
                    <strong><?php echo esc_html__('Your suggestion has been submitted and is waiting for review.', 'revisionary-municipio-frontend'); ?></strong>
                    <?php echo esc_html__('Nothing is published until an editor has approved it.', 'revisionary-municipio-frontend'); ?>
                <?php else : ?>
                    <strong><?php echo esc_html__('You are suggesting changes.', 'revisionary-municipio-frontend'); ?></strong>
                    <?php echo esc_html__('Nothing is published until an editor has approved it. Saving is not enough: click Submit for review when you are done.', 'revisionary-municipio-frontend'); ?>
                <?php endif; ?>
            </p>
            <?php if ($previewUrl !== '') : ?>
                <a href="<?php echo esc_url($previewUrl); ?>" target="_blank" rel="noopener" class="button">
                    <?php echo esc_html__('Preview your suggestion', 'revisionary-municipio-frontend'); ?>
                </a>
            <?php endif; ?>
        </div>
        <?php
    }
}
