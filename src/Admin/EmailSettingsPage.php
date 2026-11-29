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
            <p><?php echo esc_html__('Change the subject and text of the e-mails Revisionary sends. Use the available tags to insert page title, links and so on. Leave a field empty to use the default text.', $domain); ?></p>

            <style>
                .wpmu-email-layout { display: grid; grid-template-columns: minmax(0, 1fr) 300px; gap: 24px; align-items: start; max-width: 1300px; }
                .wpmu-email-tags { position: sticky; top: 48px; background: #fff; border: 1px solid #c3c4c7; border-radius: 4px; padding: 14px 16px; box-shadow: 0 1px 1px rgba(0, 0, 0, .04); }
                .wpmu-email-tags h2 { margin: 0 0 4px; padding: 0; font-size: 14px; }
                .wpmu-email-tags p { margin: 0 0 10px; color: #50575e; }
                .wpmu-email-tags ul { margin: 0 0 12px; padding: 0; list-style: none; max-height: calc(100vh - 330px); overflow-y: auto; }
                .wpmu-email-tag { display: block; width: 100%; margin: 0 0 6px; padding: 6px 10px; text-align: left; line-height: 1.35; cursor: pointer; background: #f6f7f7; border: 1px solid #dcdcde; border-radius: 3px; }
                .wpmu-email-tag:hover, .wpmu-email-tag:focus { background: #f0f6fc; border-color: #2271b1; }
                .wpmu-email-tag code { display: block; padding: 0; background: none; color: #2271b1; font-size: 13px; font-weight: 600; }
                .wpmu-email-tag span { display: block; font-size: 12px; color: #50575e; }
                .wpmu-email-tags .description { margin: 0; font-size: 12px; }
                @media (max-width: 1100px) {
                    .wpmu-email-layout { grid-template-columns: minmax(0, 1fr); }
                    .wpmu-email-tags { position: static; order: -1; }
                    .wpmu-email-tags ul { max-height: none; }
                }
            </style>

            <form method="post" action="options.php">
                <?php settings_fields(self::GROUP); ?>

                <div class="wpmu-email-layout">
                <div class="wpmu-email-templates">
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
                </div>

                <aside class="wpmu-email-tags">
                    <h2><?php echo esc_html__('Available tags', $domain); ?></h2>
                    <p><?php echo esc_html__('Click a tag to insert it where the cursor is.', $domain); ?></p>
                    <ul>
                        <?php foreach (EmailTemplates::tags() as $tag => $description) : ?>
                            <li>
                                <button type="button" class="wpmu-email-tag" data-tag="<?php echo esc_attr($tag); ?>">
                                    <code><?php echo esc_html($tag); ?></code>
                                    <span><?php echo esc_html($description); ?></span>
                                </button>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                    <p class="description">
                        <?php echo esc_html__('Links: write for example <a href="{published_url}">View the page</a> to get a clickable link with your own text. A bare tag such as {published_url} shows the full address.', $domain); ?>
                    </p>
                </aside>
                </div>
            </form>
        </div>
        <script>
            (function () {
                var last = null;
                document.querySelectorAll('.wpmu-email-field').forEach(function (el) {
                    el.addEventListener('focus', function () { last = el; });
                });
                document.querySelectorAll('.wpmu-email-tag').forEach(function (btn) {
                    btn.addEventListener('mousedown', function (ev) { ev.preventDefault(); });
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
