<?php

namespace WpmuRevisorFrontend\Admin;

use WpmuRevisorFrontend\Notifications\EmailTemplates;
use WpmuRevisorFrontend\Plugin;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Settings page "E-mail notifications" under Revisions: edit subject and text of the notification e-mails.
 */
final class EmailSettingsPage
{
    private const PAGE = 'revisionary-municipio-email';
    private const GROUP = 'wpmu_revisor_email';

    public function register(): void
    {
        // Fires just before Revisionary's "Upgrade to Pro" item, so ours is listed above it.
        add_action('revisionary_menu', [$this, 'addMenu']);
        add_action('admin_init', [$this, 'registerSetting']);
    }

    public function addMenu(): void
    {
        add_submenu_page(
            'revisionary-q',
            __('E-mail notifications', Plugin::TEXT_DOMAIN),
            __('E-mail notifications', Plugin::TEXT_DOMAIN),
            'manage_options',
            self::PAGE,
            [$this, 'render']
        );
    }

    public function registerSetting(): void
    {
        register_setting(self::GROUP, EmailTemplates::OPTION, [
            'type' => 'array',
            'sanitize_callback' => [$this, 'sanitize'],
            'default' => [],
        ]);
    }

    /**
     * @param mixed $input
     * @return array<string, array{subject: string, body: string}>
     */
    public function sanitize($input): array
    {
        $clean = [];

        foreach (array_keys(EmailTemplates::definitions()) as $key) {
            $row = is_array($input) && is_array($input[$key] ?? null) ? $input[$key] : [];
            $subject = sanitize_text_field(wp_unslash((string) ($row['subject'] ?? '')));
            $body = wp_kses_post(wp_unslash((string) ($row['body'] ?? '')));

            // Values identical to the default are not stored, so later default changes still apply.
            $default = EmailTemplates::definitions()[$key];
            $clean[$key] = [
                'subject' => $subject === $default['subject'] ? '' : $subject,
                'body' => str_replace("\r\n", "\n", $body) === $default['body'] ? '' : $body,
            ];
        }

        return $clean;
    }

    public function render(): void
    {
        $domain = Plugin::TEXT_DOMAIN;

        ?>
        <div class="wrap">
            <h1><?php echo esc_html__('E-mail notifications', $domain); ?></h1>
            <?php settings_errors(); ?>
            <p><?php echo esc_html__('Change the subject and text of the e-mails Revisionary sends. Use the tags below to insert page title, links and so on. Leave a field empty to use the default text.', $domain); ?></p>

            <form method="post" action="options.php">
                <?php settings_fields(self::GROUP); ?>

                <div class="postbox" style="padding:12px 16px;max-width:900px;">
                    <h2 style="padding-left:0;"><?php echo esc_html__('Available tags', $domain); ?></h2>
                    <p><?php echo esc_html__('Click a tag to insert it where the cursor is.', $domain); ?></p>
                    <p>
                        <?php foreach (EmailTemplates::tags() as $tag => $description) : ?>
                            <button type="button" class="button wpmu-email-tag" data-tag="<?php echo esc_attr($tag); ?>" title="<?php echo esc_attr($description); ?>">
                                <code><?php echo esc_html($tag); ?></code>
                            </button>
                        <?php endforeach; ?>
                    </p>
                    <p class="description">
                        <?php echo esc_html__('Links: write for example <a href="{published_url}">View the page</a> to get a clickable link with your own text. A bare tag such as {published_url} shows the full address.', $domain); ?>
                    </p>
                </div>

                <?php foreach (EmailTemplates::definitions() as $key => $definition) :
                    $template = EmailTemplates::get($key);
                    $name = EmailTemplates::OPTION . '[' . $key . ']';
                    ?>
                    <h2><?php echo esc_html($definition['label']); ?></h2>
                    <p class="description"><?php echo esc_html($definition['description']); ?></p>
                    <table class="form-table" role="presentation">
                        <tr>
                            <th scope="row"><label for="<?php echo esc_attr($key); ?>-subject"><?php echo esc_html__('Subject', $domain); ?></label></th>
                            <td>
                                <input type="text" class="large-text wpmu-email-field" id="<?php echo esc_attr($key); ?>-subject"
                                    name="<?php echo esc_attr($name); ?>[subject]" value="<?php echo esc_attr($template['subject']); ?>">
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="<?php echo esc_attr($key); ?>-body"><?php echo esc_html__('Message', $domain); ?></label></th>
                            <td>
                                <textarea class="large-text code wpmu-email-field" rows="10" id="<?php echo esc_attr($key); ?>-body"
                                    name="<?php echo esc_attr($name); ?>[body]"><?php echo esc_textarea($template['body']); ?></textarea>
                            </td>
                        </tr>
                    </table>
                <?php endforeach; ?>

                <?php submit_button(); ?>
            </form>
        </div>
        <script>
            (function () {
                var last = null;
                document.querySelectorAll('.wpmu-email-field').forEach(function (el) {
                    el.addEventListener('focus', function () { last = el; });
                });
                document.querySelectorAll('.wpmu-email-tag').forEach(function (btn) {
                    btn.addEventListener('click', function () {
                        if (!last) { return; }
                        var s = last.selectionStart, e = last.selectionEnd, tag = btn.dataset.tag;
                        last.value = last.value.slice(0, s) + tag + last.value.slice(e);
                        last.focus();
                        last.setSelectionRange(s + tag.length, s + tag.length);
                    });
                });
            })();
        </script>
        <?php
    }
}
