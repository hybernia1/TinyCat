<?php
declare(strict_types=1);

namespace TinyCat\Social\Posts;

use TinyCat\Core\Text\Text;
use TinyCat\Core\Ui\Site;
use TinyCat\Http\LocalUrls;
use TinyCat\Social\Profiles\Profiles;
use TinyCat\Support\Localization;

final class ViewData
{
    /**
     * @param array<mixed> $item
     */
    public static function status_meta_title(array $item, int $limit = 110): string
    {
        $author = trim((string) ($item['author_name'] ?? $item['author_username'] ?? $item['username'] ?? ''));
        $body = Links::status_strip_external_urls((string) ($item['body'] ?? ''));
        $body = Text::excerpt($body, 90);

        if ($body !== '') {
            $title = $author !== '' ? $author . ': ' . $body : $body;

            return Text::excerpt($title, $limit);
        }

        $linkTitle = ViewData::status_meta_link_title($item, 90);

        if ($linkTitle !== '') {
            $title = $author !== '' ? $author . ': ' . $linkTitle : $linkTitle;

            return Text::excerpt($title, $limit);
        }

        if ($author !== '') {
            return ImageStorage::url($item) !== ''
                ? Localization::t('public.status_title_image_by', ['author' => $author])
                : Localization::t('public.status_title_by', ['author' => $author]);
        }

        return Localization::t('public.status_title');
    }

    /**
     * @param array<mixed> $item
     */
    public static function status_meta_link_title(array $item, int $limit = 90): string
    {
        $contentId = (int) ($item['id'] ?? $item['content_id'] ?? 0);

        if ($contentId < 1) {
            return '';
        }

        foreach (Links::status_links_for_content($contentId) as $link) {
            $link = (array) $link;

            if (Links::status_link_is_internal($link)) {
                continue;
            }

            $title = Text::excerpt((string) ($link['title'] ?? ''), $limit);

            if ($title !== '' && !Providers::titleIsPlaceholder($title)) {
                return $title;
            }
        }

        return '';
    }

    /**
     * @param array<mixed> $item
     */
    public static function status_meta_link_image(array $item): string
    {
        $contentId = (int) ($item['id'] ?? $item['content_id'] ?? 0);

        if ($contentId < 1) {
            return '';
        }

        foreach (Links::status_links_for_content($contentId) as $link) {
            $link = (array) $link;

            if (Links::status_link_is_internal($link)) {
                continue;
            }

            $thumbnail = Links::status_video_thumbnail_sources($link);
            $imageUrl = trim((string) ($thumbnail['fallback'] ?? ''));

            if ($imageUrl !== '') {
                return LocalUrls::absolute($imageUrl);
            }
        }

        return '';
    }

    /**
     * @param array<mixed> $item
     */
    public static function status_meta_description(array $item): string
    {
        $body = Links::status_strip_external_urls((string) ($item['body'] ?? ''));
        $body = Text::excerpt($body, 180);

        if ($body !== '') {
            return $body;
        }

        $imageAlt = ViewData::imageAlt($item);

        if (ImageStorage::url($item) !== '' && $imageAlt !== '') {
            return $imageAlt;
        }

        return Localization::t('public.status_meta_description', [
            'author' => (string) ($item['author_name'] ?? Site::site_name()),
        ]);
    }

    /**
     * @param array<mixed> $item
     */
    public static function status_meta_image(array $item): string
    {
        return ImageStorage::url($item) ?: ViewData::status_meta_link_image($item) ?: Profiles::avatarUrl($item) ?: Site::site_meta_image_url();
    }

    /** @param array<mixed> $item */
    public static function imageAlt(array $item): string
    {
        $author = trim((string) ($item['author_name'] ?? $item['author_username'] ?? $item['username'] ?? ''));
        $author = $author !== '' ? $author : Site::site_name();
        $body = Text::excerpt(Links::status_strip_external_urls((string) ($item['body'] ?? '')), 120);

        return $body !== ''
            ? Localization::t('public.status_image_alt', ['author' => $author, 'text' => $body])
            : Localization::t('public.status_image_alt_empty', ['author' => $author]);
    }
}
