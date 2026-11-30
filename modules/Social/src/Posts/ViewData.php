<?php
declare(strict_types=1);

namespace TinyCat\Social\Posts;

use TinyCat\Social\Discussion\Reactions;

final class ViewData
{
    /**
     * @param array<mixed> $item
     */
    public static function status_meta_title(array $item, int $limit = 110): string
    {
        $author = trim((string) ($item['author_name'] ?? $item['author_username'] ?? $item['username'] ?? ''));
        $body = \TinyCat\Social\Posts\Links::status_strip_external_urls((string) ($item['body'] ?? ''));
        $body = \TinyCat\Core\Text\Text::excerpt($body, 90);

        if ($body !== '') {
            $title = $author !== '' ? $author . ': ' . $body : $body;

            return \TinyCat\Core\Text\Text::excerpt($title, $limit);
        }

        $linkTitle = \TinyCat\Social\Posts\ViewData::status_meta_link_title($item, 90);

        if ($linkTitle !== '') {
            $title = $author !== '' ? $author . ': ' . $linkTitle : $linkTitle;

            return \TinyCat\Core\Text\Text::excerpt($title, $limit);
        }

        if ($author !== '') {
            return \TinyCat\Social\Posts\ImageStorage::url($item) !== ''
                ? \TinyCat\Support\Localization::t('public.status_title_image_by', ['author' => $author])
                : \TinyCat\Support\Localization::t('public.status_title_by', ['author' => $author]);
        }

        return \TinyCat\Support\Localization::t('public.status_title');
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

        foreach (\TinyCat\Social\Posts\Links::status_links_for_content($contentId) as $link) {
            $link = (array) $link;

            if (\TinyCat\Social\Posts\Links::status_link_is_internal($link)) {
                continue;
            }

            $title = \TinyCat\Core\Text\Text::excerpt((string) ($link['title'] ?? ''), $limit);

            if ($title !== '' && !\TinyCat\Social\Posts\Providers::titleIsPlaceholder($title)) {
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

        foreach (\TinyCat\Social\Posts\Links::status_links_for_content($contentId) as $link) {
            $link = (array) $link;

            if (\TinyCat\Social\Posts\Links::status_link_is_internal($link)) {
                continue;
            }

            $thumbnail = \TinyCat\Social\Posts\Links::status_video_thumbnail_sources($link);
            $imageUrl = trim((string) ($thumbnail['fallback'] ?? ''));

            if ($imageUrl !== '') {
                return \TinyCat\Http\LocalUrls::absolute($imageUrl);
            }
        }

        return '';
    }

    /**
     * @param array<mixed> $item
     */
    public static function status_meta_description(array $item): string
    {
        $body = \TinyCat\Social\Posts\Links::status_strip_external_urls((string) ($item['body'] ?? ''));
        $body = \TinyCat\Core\Text\Text::excerpt($body, 180);

        if ($body !== '') {
            return $body;
        }

        $imageAlt = \TinyCat\Social\Posts\ViewData::imageAlt($item);

        if (\TinyCat\Social\Posts\ImageStorage::url($item) !== '' && $imageAlt !== '') {
            return $imageAlt;
        }

        return \TinyCat\Support\Localization::t('public.status_meta_description', [
            'author' => (string) ($item['author_name'] ?? \TinyCat\Core\Ui\Site::site_name()),
        ]);
    }

    /**
     * @param array<mixed> $item
     */
    public static function status_meta_image(array $item): string
    {
        return \TinyCat\Social\Posts\ImageStorage::url($item) ?: \TinyCat\Social\Posts\ViewData::status_meta_link_image($item) ?: \TinyCat\Social\Profiles\Profiles::avatarUrl($item) ?: \TinyCat\Core\Ui\Site::site_meta_image_url();
    }

    /** @param array<mixed> $item */
    public static function imageAlt(array $item): string
    {
        $author = trim((string) ($item['author_name'] ?? $item['author_username'] ?? $item['username'] ?? ''));
        $author = $author !== '' ? $author : \TinyCat\Core\Ui\Site::site_name();
        $body = \TinyCat\Core\Text\Text::excerpt(\TinyCat\Social\Posts\Links::status_strip_external_urls((string) ($item['body'] ?? '')), 120);

        return $body !== ''
            ? \TinyCat\Support\Localization::t('public.status_image_alt', ['author' => $author, 'text' => $body])
            : \TinyCat\Support\Localization::t('public.status_image_alt_empty', ['author' => $author]);
    }
}
