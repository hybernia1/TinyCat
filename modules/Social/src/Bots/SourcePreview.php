<?php
declare(strict_types=1);

namespace TinyCat\Social\Bots;

use TinyCat\Core\Feeds\FeedParser;
use TinyCat\Http\Client;
use TinyCat\Http\Request;
use TinyCat\Http\Response;
use TinyCat\Http\Session;
use TinyCat\Http\Validator;
use TinyCat\Social\Posts\ImageStorage;
use TinyCat\Social\Posts\Policy;
use TinyCat\Support\Localization;

/** Administrator-only inspection without posts, GUID claims, media files or schedule changes. */
final class SourcePreview
{
    /** @return array<string, mixed> */
    public static function payload(): array
    {
        $request = Request::current();
        $request->validated(['feed_url' => 'string', 'document' => 'string', 'post_template' => 'string', 'name' => 'string']);
        $url = trim((string) $request->input('feed_url', ''));
        $body = (string) $request->input('document', '');
        $template = (string) $request->input('post_template', FeedPublication::defaultSourceTemplate());
        $rules = array_intersect_key(Administration::sourceRules(), array_flip(['feed_url', 'post_template']));
        $rules = array_map(static fn (string $rule): string => str_replace('required|', '', $rule), $rules);
        if (Validator::validate(['feed_url' => $url, 'post_template' => $template], $rules) !== [] || strlen($body) > 2097152
            || ($url !== '' && !Client::isSafeUrl($url)) || ($body === '' && $url === '')) {
            self::invalid();
        }
        try {
            $document = Session::withoutLock(static fn (): array => $body !== '' ? FeedParser::document($body, $url) : FeedParser::inspect($url));
        } catch (\RuntimeException) {
            self::invalid();
        }
        if ($document['format'] === 'unknown' || ($document['items'] === [] && $document['sources'] === [])) {
            self::invalid();
        }
        $source = ['name' => (string) $request->input('name', '') ?: $document['title'], 'post_template' => $template];
        $items = Session::withoutLock(static function () use ($document, $source, $template): array {
            $items = [];
            $sample = array_slice(array_reverse($document['items']), 0, 3);
            $sample = (new FeedPublication())->enrich($source, $sample);
            foreach ($sample as $item) {
                $entry = (new FeedPublication())->prepare($source, $item);
                $attachment = str_contains($template, '{{image}}') && ImageStorage::current()->policy->enabled && $item['image_urls'] !== [];
                $rejection = $entry->rejection['code'] ?? (($entry->body === '' && !$attachment) ? 'status_required' : null);
                $image = '';
                if ($attachment && $rejection === null) {
                    foreach ($item['image_urls'] as $candidate) {
                        if (Client::isSafeUrl($candidate) && Policy::blockedHost($candidate) === '') {
                            $image = $candidate;
                            break;
                        }
                    }
                }
                $items[] = ['title' => $item['title'], 'body' => $entry->body, 'url' => $item['url'], 'image_url' => $image,
                    'has_image' => $attachment, 'rejection' => $rejection];
            }
            return $items;
        });
        return ['format' => $document['format'], 'title' => $document['title'], 'feed_url' => $document['url'],
            'item_count' => count($document['items']), 'items' => $items, 'sources' => $document['sources']];
    }

    private static function invalid(): never
    {
        Response::validation(['feed_url' => [Response::issue('bot_feed_preview', Localization::t('bots.preview_invalid'))]]);
    }
}
