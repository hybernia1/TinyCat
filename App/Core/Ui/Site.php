<?php
declare(strict_types=1);

namespace TinyCat\Core\Ui;

final class Site
{
    public static function site_name(): string
    {
        return (string) \TinyCat\Core\Runtime\Startup::option('site.name', 'TinyCat');
    }

    public static function analyticsId(): string
    {
        $id = trim((string) \TinyCat\Core\Runtime\Startup::option('analytics.google_measurement_id', ''));
        return preg_match('/^G-[A-Z0-9]+$/i', $id) === 1 ? $id : '';
    }

    public static function site_home_title(): string
    {
        $title = trim((string) \TinyCat\Core\Runtime\Startup::option('site.home_title', ''));
        return $title !== '' ? $title : self::site_name();
    }

    public static function site_meta_description(): string
    {
        $description = trim((string) \TinyCat\Core\Runtime\Startup::option('site.meta_description', ''));

        return $description !== ''
            ? \TinyCat\Core\Text\Text::excerpt($description, 180)
            : '';
    }

    public static function site_logo_url(): string
    {
        return trim((string) \TinyCat\Core\Runtime\Startup::option('site.logo_url', ''));
    }

    public static function site_favicon_url(): string
    {
        return trim((string) \TinyCat\Core\Runtime\Startup::option('site.favicon_url', ''));
    }

    public static function site_meta_image_url(): string
    {
        return \TinyCat\Core\Ui\Site::site_logo_url() ?: \TinyCat\Core\Ui\Site::site_favicon_url();
    }



}
