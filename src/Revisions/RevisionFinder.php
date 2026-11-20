<?php

namespace WpmuRevisorFrontend\Revisions;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Looks up and links to Revisionary revisions.
 */
final class RevisionFinder
{
    /**
     * Find the user's own unsent (not submitted/locked) revision of a post, if one exists.
     * Same selection Revisionary uses for "reuse unsubmitted revision".
     */
    public static function findOwnDraftRevisionId(\WP_Post $post): int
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
     * A submitted revision (waiting for review) of $post, if any.
     *
     * @return array{id: int, own: bool}|null
     */
    public static function findPendingRevision(\WP_Post $post): ?array
    {
        global $wpdb;

        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT ID, post_author FROM {$wpdb->posts}
             WHERE comment_count = %d AND post_type = %s AND post_mime_type = 'pending-revision'
               AND post_status NOT IN ('trash', 'auto-draft')
             ORDER BY (post_author = %d) DESC, post_modified_gmt DESC, ID DESC LIMIT 1",
            $post->ID,
            $post->post_type,
            get_current_user_id()
        ));

        return $row ? ['id' => (int) $row->ID, 'own' => (int) $row->post_author === get_current_user_id()] : null;
    }

    /**
     * Where should the revisor be sent to suggest changes to $post?
     *  - If an own unsent revision exists: straight to it (Revisionary allows only one revision in progress per post).
     *  - Otherwise, if a revision may be created: Revisionary's own create route.
     *  - Otherwise null (e.g. someone else has a revision in progress, or the revision is submitted/locked).
     *
     * @return array{url: string, existing: bool}|null
     */
    public static function revisionTarget(\WP_Post $post): ?array
    {
        if (!function_exists('rvy_creation_action_url')) {
            return null;
        }

        $existingId = RevisionFinder::findOwnDraftRevisionId($post);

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
     * Front-end preview URL of a revision (Revisionary's own preview), or '' if unavailable.
     */
    public static function previewUrl(int $revisionId): string
    {
        if (!function_exists('rvy_preview_url') || !get_post($revisionId)) {
            return '';
        }

        return (string) rvy_preview_url($revisionId);
    }
}
