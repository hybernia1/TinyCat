<?php
declare(strict_types=1);

namespace TinyCat\Social\Posts;

use TinyCat\Http\LocaleRouting;
use TinyCat\Support\Dates;
use TinyCat\Social\Profiles\Profiles;
use TinyCat\Social\Profiles\Roles;

final class StructuredData
{
    /** @param array<string, mixed> $item
     * @return array<string, mixed> */
    public static function post(array $item): array
    {
        $url = \TinyCat\Http\LocalUrls::absolute(\TinyCat\Social\Posts\Repository::url((int) $item['id']));
        return array_filter([
            '@type' => 'DiscussionForumPosting', '@id' => $url, 'url' => $url,
            'headline' => ViewData::status_meta_title($item),
            'text' => trim((string) ($item['body'] ?? '')) !== '' ? (string) $item['body'] : null,
            'keywords' => Tags::extractTags((string) ($item['body'] ?? '')),
            'image' => \TinyCat\Social\Posts\StructuredData::image($item) ?? (ViewData::status_meta_link_image($item) ?: null),
            'datePublished' => !empty($item['published_at']) ? Dates::dateTime((string) $item['published_at'], DATE_ATOM) : null,
            'author' => self::author($item),
        ], static fn (mixed $value): bool => $value !== null);
    }

    /** @param array<string, mixed> $item
     * @return array<string, string> */
    public static function author(array $item): array
    {
        $url = \TinyCat\Http\LocalUrls::absolute(LocaleRouting::canonical(Profiles::author_url((int) $item['author_id'])));
        return [
            '@type' => Roles::profileSchemaType((string) ($item['author_role'] ?? '')),
            '@id' => $url . '#author', 'url' => $url,
            'name' => (string) ($item['author_name'] ?? $item['author_username'] ?? ''),
        ];
    }

    /** @param list<array<string, mixed>> $items
     * @return array<string, mixed> */
    public static function itemList(array $items): array
    {
        return ['@type' => 'ItemList', 'numberOfItems' => count($items),
            'itemListElement' => array_map(static fn (array $item, int $index): array => [
                '@type' => 'ListItem', 'position' => $index + 1,
                'url' => \TinyCat\Http\LocalUrls::absolute(\TinyCat\Social\Posts\Repository::url((int) $item['id'])),
                'item' => self::post($item),
            ], $items, array_keys($items))];
    }
    /** @param array<mixed> $item
     * @return array<mixed>|null */
    public static function image(array $item): ?array
    {
        $url = ImageStorage::url($item);

        if ($url === '') {
            return null;
        }

        return array_filter([
            '@type' => 'ImageObject',
            'contentUrl' => \TinyCat\Http\LocalUrls::absolute($url),
            'url' => \TinyCat\Http\LocalUrls::absolute($url),
            'width' => max(0, (int) ($item['image_width'] ?? $item['width'] ?? 0)) ?: null,
            'height' => max(0, (int) ($item['image_height'] ?? $item['height'] ?? 0)) ?: null,
            'encodingFormat' => 'image/webp',
            'caption' => ViewData::imageAlt($item),
        ], static fn (mixed $value): bool => $value !== null && $value !== '');
    }
}
