<?php

namespace WpmuRevisorFrontend\Support;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * The "revisor" role (Revisionary).
 */
final class Revisor
{
    public const ROLE = 'revisor';

    /**
     * Is the current (or given) user a revisor?
     */
    public static function isRevisor(?\WP_User $user = null): bool
    {
        $user = $user ?: wp_get_current_user();

        return $user instanceof \WP_User && $user->exists() && in_array(self::ROLE, (array) $user->roles, true);
    }
}
