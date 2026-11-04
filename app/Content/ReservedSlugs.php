<?php

namespace App\Content;

/** Top-level paths a service slug may never take (existing or planned pages). */
final class ReservedSlugs
{
    public const ALL = [
        'admin', 'login', 'logout', 'register', 'dashboard', 'settings', 'forgot-password', 'reset-password',
        'verify-email', 'email', 'confirm-password', 'quote', 'up', 'storage', 'build',
        'services', 'prices', 'about', 'careers', 'contact', 'blog', 'privacy-policy', 'sitemap', 'robots',
        'book', 'bookings', 'crew', 'welcome',
    ];
}
