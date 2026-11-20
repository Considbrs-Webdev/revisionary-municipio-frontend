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
    /**
     * Revisionary msgid => plain wording (only for revisors).
     */
    private const LABELS = [
        'Unsubmitted Revision' => 'Utkast – ännu inte skickat',
        'Not Submitted' => 'Ej skickat',
        'Submit Revision' => 'Skicka för granskning',
    ];

    public function register(): void
    {
        add_filter('gettext', [$this, 'plainLabels'], 10, 3);
        add_action('admin_notices', [$this, 'printNotice']);
    }

    public function plainLabels($translation, $text, $domain)
    {
        if ($domain !== 'revisionary' || !isset(self::LABELS[$text]) || !Revisor::isRevisor()) {
            return $translation;
        }

        return __(self::LABELS[$text], 'wpmu-revisor-frontend');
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
                    <strong><?php echo esc_html__('Ditt förslag är skickat och väntar på granskning.', 'wpmu-revisor-frontend'); ?></strong>
                    <?php echo esc_html__('Inget publiceras förrän en redaktör har godkänt det.', 'wpmu-revisor-frontend'); ?>
                <?php else : ?>
                    <strong><?php echo esc_html__('Du föreslår ändringar.', 'wpmu-revisor-frontend'); ?></strong>
                    <?php echo esc_html__('Inget publiceras förrän en redaktör har godkänt det. Att spara räcker inte: klicka på Skicka för granskning när du är klar.', 'wpmu-revisor-frontend'); ?>
                <?php endif; ?>
            </p>
            <?php if ($previewUrl !== '') : ?>
                <a href="<?php echo esc_url($previewUrl); ?>" target="_blank" rel="noopener" class="button">
                    <?php echo esc_html__('Förhandsgranska ditt förslag', 'wpmu-revisor-frontend'); ?>
                </a>
            <?php endif; ?>
        </div>
        <?php
    }
}
