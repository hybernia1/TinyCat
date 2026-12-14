<?php
declare(strict_types=1);

namespace TinyCat\Social\Posts;

use TinyCat\Core\Discovery\Search;
use TinyCat\Core\Ui\Components;
use TinyCat\Core\Ui\Rss;
use TinyCat\Core\Ui\Site;
use TinyCat\Http\Document;
use TinyCat\Http\HttpException;
use TinyCat\Http\LocaleRouting;
use TinyCat\Http\LocalUrls;
use TinyCat\Http\Request;
use TinyCat\Http\Response;
use TinyCat\Social\Profiles\Profiles;
use TinyCat\Social\Profiles\Repository;
use TinyCat\Social\Search\Queries;
use TinyCat\Support\Dates;
use TinyCat\Support\Localization;

final class Syndication
{
    public static function respond(string $rssType, string $tag = '', int $authorId = 0): void
    {
        $request = Request::current();
        $request->validated(['media' => 'string']);
        $media = Archive::type((string) $request->input('media', ''));
        $rssTitle = '';
        $rssDescription = '';
        $rssLink = '/';
        $rssItems = [];
        $rssImage = Site::site_meta_image_url();

        if ($rssType === 'search') {
            $request = Request::current();
            $request->validated(['q' => 'string|max:80', 'media' => 'string']);
            $query = Search::normalize((string) $request->input('q', ''));
            if (!Search::valid($query, 3)) {
                Document::notFound('Feed not found.');
                return;
            }
            $media = Archive::type((string) $request->input('media', ''));
            $params = http_build_query(['q' => $query, ...($media !== '' ? ['media' => $media] : [])]);
            $rssTitle = Localization::t('public.search_title_query', ['query' => $query]);
            $rssDescription = $rssTitle;
            $rssLink = '/search/all?' . http_build_query(['q' => $query, 'collection' => 'content']);
            $rssSelfLink = '/search/feed?' . $params;
            // Feed readers share the server budget without interactive CAPTCHA/session state.
            try {
                Search::guard(stateless: true);
            } catch (HttpException $error) {
                Response::exception($error);
            }
            $rows = Queries::public_search_content_rows($query, 50, '', 0, $media);
            $rssItems = Export::byIds(array_map('intval', array_column($rows, 'id')));
        } elseif ($rssType === 'tag') {
            $tag = Tags::normalizeTag($tag);

            $termId = $tag !== '' ? Tags::status_term_id_exact($tag) : 0;
            if ($termId < 1) {
                Document::notFound('Feed not found.');
                return;
            }

            $rssTitle = '#' . $tag;
            $rssDescription = 'Public posts tagged #' . $tag;
            $rssLink = Tags::tag_url($tag);
            $rssSelfLink = Tags::tag_feed_url($tag, $media);
            $rssItems = Export::posts(50, null, $termId, $media);
        } elseif ($rssType === 'author') {
            $author = Repository::public_author_find($authorId);

            if ($author === null) {
                Document::notFound('Feed not found.');
                return;
            }

            $authorName = trim((string) ($author['username'] ?? ''));
            $rssImage = Profiles::avatarUrl($author) ?: $rssImage;
            $rssTitle = $authorName;
            $rssDescription = 'Public posts by ' . $authorName;
            $rssLink = Profiles::author_url((int) $author['id']);
            $rssSelfLink = Profiles::author_feed_url((int) $author['id'], $media);
            $rssItems = Export::posts(50, (int) $author['id'], null, $media);
        } else {
            Document::notFound('Feed not found.');
            return;
        }

        if ($rssType !== 'search' && $media !== '') {
            $rssLink .= '?media=' . $media;
        }

        $siteName = Site::site_name();
        $selfUrl = LocalUrls::absolute($rssSelfLink);
        $locale = Localization::defaultLocale();
        $items = [];
        // Load all preview candidates once; exporting a feed must not fetch remote metadata.
        Links::status_links_cache(array_column($rssItems, 'id'));
        foreach ($rssItems as $item) {
            $body = trim((string) ($item['body'] ?? ''));
            $itemTitle = ViewData::status_meta_title($item, 100);
            $itemUrl = LocalUrls::absolute(\TinyCat\Social\Posts\Repository::url((int) ($item['id'] ?? 0)));
            $publishedAt = (string) ($item['published_at'] ?? '');
            $publishedDate = $publishedAt !== '' ? Dates::dateTime($publishedAt, DATE_RSS) : '';
            $attachedImage = ImageStorage::url($item);
            $imageUrl = $attachedImage !== '' ? $attachedImage : ViewData::status_meta_link_image($item);
            $imageUrl = $imageUrl !== '' ? LocalUrls::absolute($imageUrl) : '';
            $imageType = $attachedImage !== '' ? 'image/webp' : '';
            $imageAlt = $attachedImage !== '' ? ViewData::imageAlt($item) : $itemTitle;
            $imageBytes = max(0, (int) ($item['image_bytes'] ?? 0));
            $rssBody = Rss::html($body);
            if ($imageUrl !== '') {
                $rssBody .= Components::render('status/rss-image', ['url' => LocalUrls::absolute($imageUrl), 'alt' => $imageAlt]);
            }
            $categories = array_map(static fn (string $tag): array => ['name' => $tag, 'url' => LocalUrls::absolute(Tags::tag_url($tag))], Tags::extractTags($body));
            $creator = (string) ($item['author_name'] ?? '');
            $creatorUrl = LocalUrls::absolute(LocaleRouting::canonical(Profiles::author_url((int) $item['author_id'])));

            $enclosure = $attachedImage !== '' ? ['url' => $imageUrl, 'length' => $imageBytes, 'type' => $imageType] : null;
            $items[] = ['title' => $itemTitle, 'url' => $itemUrl, 'published_date' => $publishedDate, 'image_url' => $imageUrl, 'image_type' => $imageType, 'html' => $rssBody, 'categories' => $categories, 'creator' => $creator, 'creator_url' => $creatorUrl, 'enclosure' => $enclosure];
        }
        Rss::respond($rssTitle . ' | ' . $siteName, $rssDescription, LocalUrls::absolute($rssLink), $selfUrl, $items, $rssImage !== '' ? LocalUrls::absolute($rssImage) : '', $locale);
    }
}
