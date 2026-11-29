<?php

/**
 * Plugin Name: Revisionary Municipio Frontend
 * Description: Simplified front-end experience for the "revisor" role (Revisionary) on Municipio/Modularity sites: no admin bar, floating "suggest changes" button, per-module pencils and login redirect to the front page or previous page.
 * Version:     1.4.1
 * Requires Plugins: revisionary
 * Requires PHP: 8.0
 * Text Domain: revisionary-municipio-frontend
 * Domain Path: /languages
 */

if (!defined('ABSPATH')) {
    exit;
}

// Composer's autoloader if the package has been installed, otherwise a minimal PSR-4 fallback for src/.
if (file_exists(__DIR__ . '/vendor/autoload.php')) {
    require_once __DIR__ . '/vendor/autoload.php';
} else {
    spl_autoload_register(static function (string $class): void {
        $prefix = 'WpmuRevisorFrontend\\';

        if (strncmp($class, $prefix, strlen($prefix)) !== 0) {
            return;
        }

        $file = __DIR__ . '/src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';

        if (is_file($file)) {
            require_once $file;
        }
    });
}

WpmuRevisorFrontend\Plugin::boot(__FILE__);
