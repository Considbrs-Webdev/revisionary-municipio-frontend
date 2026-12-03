<?php

namespace WpmuRevisorFrontend\Revisions;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Remembers which front-end page a revision was started from (e.g. the page a module was edited on),
 * so notification e-mails can tell where the change belongs.
 */
final class SourcePage
{
    public const QUERY_ARG = 'rvy_from';
    public const META_KEY = '_rvy_source_post';

    public function register(): void
    {
        add_action('revisionary_new_revision', [$this, 'saveSource'], 10, 1);
        add_filter('revisionary_list_table_columns', [$this, 'addColumn']);
        add_action('revisionary_list_table_custom_col', [$this, 'renderColumn'], 10, 2);
    }

    /**
     * Revisions queue: a column showing the page the revision was started from.
     *
     * @param array<string, string> $columns
     * @return array<string, string>
     */
    public function addColumn($columns)
    {
        $columns = is_array($columns) ? $columns : [];
        $new = [];

        foreach ($columns as $key => $label) {
            $new[$key] = $label;

            if ($key === 'published_post') {
                $new['rvy_source_page'] = __('Made on page', 'revisionary-municipio-frontend');
            }
        }

        return isset($new['rvy_source_page']) ? $new : $columns + ['rvy_source_page' => __('Made on page', 'revisionary-municipio-frontend')];
    }

    public function renderColumn($column, $post): void
    {
        if ($column !== 'rvy_source_page' || !($post instanceof \WP_Post)) {
            return;
        }

        $source = self::forRevision((int) $post->ID);

        if (!$source) {
            echo '<span aria-hidden="true">—</span>';
            return;
        }

        $title = get_the_title($source) ?: __('(no title)', 'revisionary-municipio-frontend');

        printf(
            '<a href="%s">%s</a>',
            esc_url((string) get_permalink($source)),
            esc_html($title)
        );
    }

    /**
     * Revisionary creates the revision in the request made by the pencil link, so the argument is still in the URL.
     */
    public function saveSource($revisionId): void
    {
        $sourceId = isset($_GET[self::QUERY_ARG]) ? absint(wp_unslash($_GET[self::QUERY_ARG])) : 0;
        $revisionId = (int) $revisionId;

        if (!$sourceId || !$revisionId || !($source = get_post($sourceId)) || !current_user_can('read_post', $sourceId)) {
            return;
        }

        if ($source->post_status !== 'publish' || str_starts_with($source->post_type, 'mod-')) {
            return;
        }

        update_post_meta($revisionId, self::META_KEY, $sourceId);
    }

    /**
     * The page the revision was started from, or null if unknown.
     */
    public static function forRevision(int $revisionId): ?\WP_Post
    {
        $sourceId = $revisionId ? (int) get_post_meta($revisionId, self::META_KEY, true) : 0;
        $source = $sourceId ? get_post($sourceId) : null;

        return $source instanceof \WP_Post ? $source : null;
    }
}
