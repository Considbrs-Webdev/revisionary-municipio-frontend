<?php

namespace WpmuRevisorFrontend\Auth;

use WpmuRevisorFrontend\Support\Revisor;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Sends revisors to the front end after login.
 */
final class LoginRedirect
{
    public function register(): void
    {
        // Priority 1000 so we run after e.g. Municipio's "group url" redirect (999).
        add_filter('login_redirect', [$this, 'redirect'], 1000, 3);
    }

    /**
     * After login: go to the front page or the page the user came from, never wp-admin.
     */
    public function redirect($redirectTo, $requestedRedirectTo, $user)
    {
        if (!($user instanceof \WP_User) || !Revisor::isRevisor($user)) {
            return $redirectTo;
        }

        $target = is_string($requestedRedirectTo) ? $requestedRedirectTo : '';

        // No explicit redirect, or it points to admin => front page.
        if ($target === '' || str_starts_with($target, admin_url()) || str_contains($target, 'wp-login.php')) {
            $target = home_url('/');
        }

        /**
         * Filters where a revisor is sent after login.
         *
         * @param string   $target               URL (the front page, or the page the user came from).
         * @param \WP_User $user                 The logged-in revisor.
         * @param string   $requestedRedirectTo  The originally requested redirect_to URL.
         */
        $filtered = apply_filters('revisionary_modularity_login_redirect', $target, $user, (string) $requestedRedirectTo);

        return is_string($filtered) && $filtered !== '' ? $filtered : $target;
    }
}
