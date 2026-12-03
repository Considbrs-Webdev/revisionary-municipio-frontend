<?php

namespace WpmuRevisorFrontend;

use WpmuRevisorFrontend\Admin\AdminChrome;
use WpmuRevisorFrontend\Admin\EditorGuidance;
use WpmuRevisorFrontend\Admin\EmailSettingsPage;
use WpmuRevisorFrontend\Auth\LoginRedirect;
use WpmuRevisorFrontend\Frontend\FloatingButtons;
use WpmuRevisorFrontend\Frontend\ModulePencils;
use WpmuRevisorFrontend\Frontend\UnsentChangesBar;
use WpmuRevisorFrontend\Navigation\SubmitReturn;
use WpmuRevisorFrontend\Revisions\SourcePage;
use WpmuRevisorFrontend\Notifications\EmailTemplates;
use WpmuRevisorFrontend\Support\Capabilities;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Registers all features. Every feature is a class with a register() method that adds its hooks.
 */
final class Plugin
{
    private static bool $booted = false;

    public const TEXT_DOMAIN = 'revisionary-municipio-frontend';

    public static function boot(string $pluginFile): void
    {
        if (self::$booted) {
            return;
        }

        self::$booted = true;

        add_action('init', static function () use ($pluginFile): void {
            load_plugin_textdomain(self::TEXT_DOMAIN, false, dirname(plugin_basename($pluginFile)) . '/languages');
        });

        foreach (self::features() as $feature) {
            $feature->register();
        }
    }

    /**
     * @return object[] Objects with a register(): void method.
     */
    private static function features(): array
    {
        return [
            new AdminChrome(),
            new EditorGuidance(),
            new Capabilities(),
            new LoginRedirect(),
            new FloatingButtons(),
            new ModulePencils(),
            new UnsentChangesBar(),
            new SubmitReturn(),
            new SourcePage(),
            new EmailTemplates(),
            new EmailSettingsPage(),
        ];
    }
}
