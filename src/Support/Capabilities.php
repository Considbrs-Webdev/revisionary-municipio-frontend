<?php

namespace WpmuRevisorFrontend\Support;

use WpmuRevisorFrontend\Support\Revisor;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * In-memory capability grants for revisors.
 */
final class Capabilities
{
    public function register(): void
    {
        add_filter('user_has_cap', [$this, 'grantModuleCaps'], 10, 4);
        add_action('rvy_init', [$this, 'reuseUnsubmittedRevision']);
    }

    /**
     * Module capabilities.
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
    public function grantModuleCaps(array $allcaps, array $caps, array $args, \WP_User $user): array
    {
        if (!Revisor::isRevisor($user)) {
            return $allcaps;
        }

        $needsModuleCaps = !is_admin() || self::isRevisionCreationRequest();

        // In admin: only to edit/save the user's own unpublished revision.
        if (!$needsModuleCaps && in_array($args[0] ?? '', ['edit_post', 'edit_module'], true)) {
            $needsModuleCaps = self::isOwnRevision((int) ($args[2] ?? 0), $user);
        }

        if ($needsModuleCaps) {
            $allcaps['edit_modules'] = true;
            $allcaps['edit_other_modules'] = true;
        }

        return $allcaps;
    }

    /**
     * Make "Create Revision" reuse the user's existing unsubmitted revision
     * (same behaviour as the plugin's own route), even if the setting is not enabled.
     */
    public function reuseUnsubmittedRevision(): void
    {
        if (!Revisor::isRevisor() || !function_exists('rvy_retrieve_options')) {
            return;
        }

        global $rvy_blog_options;

        if (!isset($rvy_blog_options)) {
            $rvy_blog_options = rvy_retrieve_options(false);
        }

        $rvy_blog_options['rvy_create_revision_reuse_unsubmitted'] = 1;
    }

    private static function isRevisionCreationRequest(): bool
    {
        return is_admin()
            && ($_GET['page'] ?? '') === 'rvy-revisions'
            && ($_GET['action'] ?? '') === 'revise';
    }

    /**
     * Is $postId a revision (Revisionary workflow) created by the given user?
     */
    private static function isOwnRevision(int $postId, \WP_User $user): bool
    {
        $post = $postId > 0 ? get_post($postId) : null;

        return $post
            && (int) $post->post_author === (int) $user->ID
            && function_exists('rvy_in_revision_workflow')
            && rvy_in_revision_workflow($post)
            && in_array($post->post_mime_type, ['draft-revision', 'pending-revision'], true);
    }
}
