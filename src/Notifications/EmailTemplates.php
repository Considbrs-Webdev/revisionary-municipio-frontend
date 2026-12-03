<?php

namespace WpmuRevisorFrontend\Notifications;

use WpmuRevisorFrontend\Plugin;
use WpmuRevisorFrontend\Revisions\SourcePage;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Editable e-mail templates for Revisionary's notifications.
 *
 * Hooks Revisionary's `revisionary_mail` filter and, for the notification classes below, replaces
 * subject and body with the template saved on the settings page ({tags} are replaced with real values).
 * Empty fields fall back to the default texts below.
 */
final class EmailTemplates
{
    public const OPTION = 'wpmu_revisor_email_templates';

    /** Revisionary notification_class => template key. */
    private const CLASS_MAP = [
        'rev_submission_notify_admin' => 'submission_admin',
        'rev_approval_notify_revisor' => 'approval_revisor',
    ];

    public function register(): void
    {
        add_filter('revisionary_mail', [$this, 'filterMail'], 10, 2);
    }

    /**
     * Template definitions: label, description and default subject/body (translatable).
     *
     * @return array<string, array{label: string, description: string, subject: string, body: string}>
     */
    public static function definitions(): array
    {
        $domain = Plugin::TEXT_DOMAIN;

        return [
            'submission_admin' => [
                'label' => __('Revision submitted – to editors', $domain),
                'description' => __('Sent to editors when a revisor has submitted a suggestion for review.', $domain),
                'subject' => __('[{site_name}] New suggestion for "{page_title}"', $domain),
                'body' => __("{submitter} has submitted a suggestion for the {post_type} \"{page_title}\".\n\nThe suggestion was made on the page: <a href=\"{source_url}\">{source_title}</a>\n\n<a href=\"{preview_url}\">Preview and approve</a>\n<a href=\"{edit_url}\">Edit the suggestion</a>\n<a href=\"{queue_url}\">All pending revisions for the page</a>", $domain),
            ],
            'approval_revisor' => [
                'label' => __('Revision approved – to the submitter', $domain),
                'description' => __('Sent to the revisor who submitted the suggestion when it has been approved.', $domain),
                'subject' => __('[{site_name}] Your suggestion for "{page_title}" has been approved', $domain),
                'body' => __("Hi {recipient},\n\nYour suggestion for the {post_type} \"{page_title}\" has been approved.\n\n<a href=\"{published_url}\">View the page</a>", $domain),
            ],
        ];
    }

    /**
     * Available tags and their descriptions.
     *
     * @return array<string, string>
     */
    public static function tags(): array
    {
        $domain = Plugin::TEXT_DOMAIN;

        return [
            '{site_name}' => __('Name of the website', $domain),
            '{page_title}' => __('Title of the page', $domain),
            '{post_type}' => __('Content type, e.g. "page"', $domain),
            '{submitter}' => __('Name of the revisor who submitted the suggestion', $domain),
            '{recipient}' => __('Name of the person receiving the e-mail', $domain),
            '{source_title}' => __('Title of the page the suggestion was made from (e.g. where a module was edited)', $domain),
            '{source_url}' => __('Link to the page the suggestion was made from', $domain),
            '{published_url}' => __('Link to the published page', $domain),
            '{preview_url}' => __('Link to a preview of the suggestion', $domain),
            '{edit_url}' => __('Link to edit the suggestion', $domain),
            '{queue_url}' => __('Link to the page\'s pending revisions', $domain),
        ];
    }

    /**
     * Saved template for a key, falling back to the default for empty fields.
     *
     * @return array{subject: string, body: string}
     */
    public static function get(string $key): array
    {
        $defs = self::definitions();
        $saved = (array) get_option(self::OPTION, []);
        $saved = is_array($saved[$key] ?? null) ? $saved[$key] : [];

        $subject = trim((string) ($saved['subject'] ?? ''));
        $body = trim((string) ($saved['body'] ?? ''));

        return [
            'subject' => $subject !== '' ? $subject : ($defs[$key]['subject'] ?? ''),
            'body' => $body !== '' ? $body : ($defs[$key]['body'] ?? ''),
        ];
    }

    /**
     * @param array{address?: string, title?: string, message?: string, headers?: mixed} $mail
     * @param array<string, mixed> $args
     */
    public function filterMail($mail, $args)
    {
        $class = (string) ($args['notification_class'] ?? '');
        $key = self::CLASS_MAP[$class] ?? '';

        if ($key === '' || !is_array($mail) || empty($mail['address'])) {
            return $mail;
        }

        $template = self::get($key);

        $post = get_post((int) ($args['post_id'] ?? 0));

        if (!$post) {
            return $mail;
        }

        $values = $this->values($post, (int) ($args['revision_id'] ?? 0), (string) $mail['address'], $class);

        $mail['title'] = $this->replace($template['subject'], $values, false);
        $mail['message'] = wpautop($this->replace($template['body'], $values, true));
        $mail['headers'] = ['Content-Type: text/html; charset=UTF-8'];

        return $mail;
    }

    /**
     * @return array{text: array<string, string>, url: array<string, string>}
     */
    private function values(\WP_Post $post, int $revisionId, string $address, string $class): array
    {
        $recipient = get_user_by('email', $address);
        $revision = $revisionId ? get_post($revisionId) : null;

        // After approval the revision may be gone: the submitter is then the recipient.
        $submitter = $revision ? get_userdata((int) $revision->post_author) : null;

        if (!$submitter && $class === 'rev_approval_notify_revisor') {
            $submitter = $recipient;
        }

        $typeObj = get_post_type_object($post->post_type);

        // The page the revision was started from; falls back to the revised post itself (e.g. a page edited directly).
        $source = SourcePage::forRevision($revisionId) ?? $post;

        $text = [
            '{site_name}' => wp_specialchars_decode(get_option('blogname'), ENT_QUOTES),
            '{page_title}' => wp_specialchars_decode(get_the_title($post), ENT_QUOTES),
            '{post_type}' => $typeObj ? mb_strtolower($typeObj->labels->singular_name) : $post->post_type,
            '{submitter}' => $submitter ? $submitter->display_name : '',
            '{recipient}' => $recipient ? $recipient->display_name : '',
            '{source_title}' => wp_specialchars_decode(get_the_title($source), ENT_QUOTES),
        ];

        $adminUrl = static fn (string $path): string => function_exists('rvy_admin_url') ? rvy_admin_url($path) : admin_url($path);

        $url = [
            '{source_url}' => (string) get_permalink($source),
            '{published_url}' => (string) get_permalink($post),
            '{preview_url}' => $revision && function_exists('rvy_preview_url') ? (string) rvy_preview_url($revision) : '',
            '{edit_url}' => $revision ? $adminUrl("post.php?action=edit&post={$revision->ID}") : '',
            '{queue_url}' => $adminUrl("admin.php?page=revisionary-q&published_post={$post->ID}&all=1"),
        ];

        return ['text' => $text, 'url' => $url];
    }

    /**
     * Replace {tags}. In HTML mode values are escaped and loose link tags become clickable links.
     *
     * @param array{text: array<string, string>, url: array<string, string>} $values
     */
    private function replace(string $template, array $values, bool $html): string
    {
        if (!$html) {
            return strtr($template, $values['text']);
        }

        // Tags inside href="..." get the bare URL.
        $template = preg_replace_callback(
            '/href=(["\'])(\{[a-z_]+\})\1/i',
            static fn (array $m): string => 'href=' . $m[1] . esc_url($values['url'][$m[2]] ?? '') . $m[1],
            $template
        ) ?? $template;

        $escapedText = array_map('esc_html', $values['text']);
        $links = [];

        foreach ($values['url'] as $tag => $url) {
            $links[$tag] = $url !== '' ? '<a href="' . esc_url($url) . '">' . esc_html($url) . '</a>' : '';
        }

        return strtr($template, $escapedText + $links);
    }
}
