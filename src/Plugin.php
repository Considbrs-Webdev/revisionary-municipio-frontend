<?php

namespace WpmuRevisorFrontend;

use WpmuRevisorFrontend\Admin\AdminChrome;
use WpmuRevisorFrontend\Auth\LoginRedirect;
use WpmuRevisorFrontend\Frontend\FloatingButtons;
use WpmuRevisorFrontend\Frontend\ModulePencils;
use WpmuRevisorFrontend\Navigation\SubmitReturn;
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

    public static function boot(): void
    {
        if (self::$booted) {
            return;
        }

        self::$booted = true;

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
            new Capabilities(),
            new LoginRedirect(),
            new FloatingButtons(),
            new ModulePencils(),
            new SubmitReturn(),
        ];
    }
}
