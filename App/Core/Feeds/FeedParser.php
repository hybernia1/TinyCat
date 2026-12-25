<?php
declare(strict_types=1);

namespace TinyCat\Core\Feeds;

use Dom\HTMLDocument;
use SimpleXMLElement;
use TinyCat\Core\Links\Audio;
use TinyCat\Core\Text\Text;
use TinyCat\Http\Client;

/** Syndication normalization, independent of import history and post storage. */
final class FeedParser
{
    private const MAX_BYTES = 2097152;
    private const MAX_ITEMS = 100;
    private const MAX_ATTACHMENTS = 8;
    private const ATOM = 'http://www.w3.org/2005/Atom';
    private const MEDIA = 'http://search.yahoo.com/mrss/';
    private const CONTENT = 'http://purl.org/rss/1.0/modules/content/';
    private const ITUNES = 'http://www.itunes.com/dtds/podcast-1.0.dtd';
    private const SEZNAM = 'https://www.seznam.cz';

    /** @return list<array<string, mixed>> */
    public static function fetch(string $url): array
    {
        $document = self::inspect($url);
        return $document['items'];
    }

    /** @return array{empty: bool, format: string, url: string, title: string, items: list<array<string, mixed>>, sources: list<array<string, string>>} */
    public static function inspect(string $url): array
    {
        $response = Client::get($url, self::MAX_BYTES, [
            'accept' => 'application/feed+json,application/rss+xml,application/atom+xml,application/xml,text/xml,text/html;q=0.5', 'timeout' => 10,
        ]);
        if ($response === null) {
            throw new \RuntimeException('Feed could not be downloaded.');
        }
        return self::document($response['body'], $response['url']);
    }

    /** @return array{empty: bool, format: string, url: string, title: string, items: list<array<string, mixed>>, sources: list<array<string, string>>} */
    public static function document(string $body, string $url = ''): array
    {
        return Client::withHostChecks(static function () use ($body, $url): array {
            $format = 'unknown';
            $title = '';
            $sources = [];
            $feed = self::decode($body);
            if (is_array($feed) && in_array($feed['version'] ?? '', ['https://jsonfeed.org/version/1', 'https://jsonfeed.org/version/1.1'], true)) {
                $format = $feed['version'] === 'https://jsonfeed.org/version/1.1' ? 'json_feed_1_1' : 'json_feed_1';
                $title = Text::htmlText(self::string($feed['title'] ?? ''), 120);
            } elseif ($feed instanceof SimpleXMLElement) {
                $format = match ($feed->getName()) {
                    'rss' => 'rss', 'feed' => 'atom', 'RDF' => 'rss_1', default => 'unknown'
                };
                $title = Text::htmlText((string) ($feed->channel->title ?? $feed->title ?? $feed->head->title), 120);
            }
            if ($format === 'unknown') {
                $sources = self::discovery($body, $url);
                if ($sources !== []) {
                    $format = 'discovery';
                }
            }
            // An empty collection is distinct from a malformed document or discarded entries.
            $empty = false;
            $items = is_array($feed) ? self::jsonItems($feed, $url, $empty) : ($feed instanceof SimpleXMLElement ? self::items($feed, $url, $empty) : []);
            return ['empty' => $empty, 'format' => $format, 'url' => $url, 'title' => $title, 'items' => $items, 'sources' => $sources];
        });
    }

    /** @return list<array<string, mixed>> */
    public static function parse(string $xml, string $baseUrl = ''): array
    {
        return Client::withHostChecks(static function () use ($xml, $baseUrl): array {
            $feed = self::decode($xml);
            return is_array($feed) ? self::jsonItems($feed, $baseUrl) : ($feed instanceof SimpleXMLElement ? self::items($feed, $baseUrl) : []);
        });
    }

    public static function audioEnclosure(SimpleXMLElement $node, string $base): string
    {
        foreach ($node->enclosure as $entry) {
            if (str_starts_with(strtolower((string) $entry['type']), 'audio/')) {
                $url = Audio::remote(Client::absoluteUrl(self::base($base, $entry), (string) $entry['url']));
                if ($url !== '') {
                    return $url;
                }
            }
        }
        foreach ($node->children('http://www.w3.org/2005/Atom')->link as $entry) {
            $attributes = $entry->attributes();
            if ((string) $attributes['rel'] === 'enclosure' && str_starts_with(strtolower((string) $attributes['type']), 'audio/')) {
                $url = Audio::remote(Client::absoluteUrl(self::base($base, $entry), (string) $attributes['href']));
                if ($url !== '') {
                    return $url;
                }
            }
        }
        return '';
    }

    /** @return array<mixed>|SimpleXMLElement|null */
    private static function decode(string $body): array|SimpleXMLElement|null
    {
        if ($body === '' || strlen($body) > self::MAX_BYTES) {
            return null;
        }
        if (str_starts_with(ltrim($body, "\xEF\xBB\xBF \r\n\t"), '{')) {
            $feed = json_decode(ltrim($body, "\xEF\xBB\xBF"), true, 32);
            return is_array($feed) ? $feed : null;
        }
        if (stripos($body, '<!DOCTYPE') !== false || !function_exists('simplexml_load_string')) {
            return null;
        }
        $previous = libxml_use_internal_errors(true);
        try {
            $feed = simplexml_load_string($body, SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOCDATA);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
        return $feed instanceof SimpleXMLElement ? $feed : null;
    }

    /** @return list<array<string, mixed>> */
    private static function items(SimpleXMLElement $feed, string $baseUrl, bool &$empty = false): array
    {
        $atom = $feed->getName() === 'feed';
        $rdf = $feed->getName() === 'RDF' && isset($feed->children('http://purl.org/rss/1.0/')->channel);
        if (!$atom && !$rdf && ($feed->getName() !== 'rss' || !isset($feed->channel))) {
            return [];
        }
        $channel = $atom ? $feed : ($rdf ? $feed->children('http://purl.org/rss/1.0/')->channel : $feed->channel);
        $baseUrl = self::base($baseUrl, $feed);
        if (!$atom) {
            $baseUrl = self::base($baseUrl, $channel);
        }
        $generator = $atom ? (string) ($channel->children(self::ATOM)->generator->attributes()['uri'] ?? '') : (string) $channel->generator;
        $home = $atom ? '' : Client::absoluteUrl($baseUrl, (string) $channel->link);
        if ($atom) {
            foreach ($channel->children(self::ATOM)->link as $siteLink) {
                if ((string) ($siteLink['rel'] ?? 'alternate') === 'alternate') {
                    $home = Client::absoluteUrl($baseUrl, (string) $siteLink['href']);
                    break;
                }
            }
        }
        $nodes = $atom ? $feed->children(self::ATOM)->entry : ($rdf ? $feed->children('http://purl.org/rss/1.0/')->item : $channel->item);
        $empty = count($nodes) === 0 && (!$atom || in_array(self::ATOM, $feed->getDocNamespaces() ?: [], true));
        $items = [];
        $seen = 0;
        foreach ($nodes as $node) {
            if (++$seen > self::MAX_ITEMS) {
                break;
            }
            $entry = $atom ? $node->children(self::ATOM) : ($rdf ? $node->children('http://purl.org/rss/1.0/') : $node);
            $base = self::base($baseUrl, $node);
            $audio = self::audioEnclosure($node, $base);
            $link = '';
            if ($atom) {
                foreach ($entry->link as $linkNode) {
                    $rel = strtolower((string) ($linkNode->attributes()['rel'] ?? 'alternate'));
                    if ($rel === '' || $rel === 'alternate') {
                        $link = Client::absoluteUrl(self::base($base, $linkNode), (string) $linkNode->attributes()['href']);
                        break;
                    }
                }
            } else {
                $link = Client::absoluteUrl($base, trim((string) $entry->link));
            }
            if ($link === '') {
                $link = $audio;
            }
            $seznam = $node->children(self::SEZNAM);
            $creator = trim((string) $node->children('http://purl.org/dc/elements/1.1/')->creator);
            if ($creator === '') {
                $creator = trim((string) ($entry->author->name ?? $entry->author));
            }
            if ($creator === '') {
                $authors = [];
                foreach (($seznam->authors->children('')->value ?? []) as $value) {
                    $authors[] = (string) $value;
                }
                $creator = implode(', ', $authors);
            }
            $categories = [];
            foreach ($entry->category as $category) {
                $value = Text::htmlText((string) ($category->attributes()['term'] ?? $category), 200);
                if ($value !== '') {
                    $categories[] = $value;
                }
            }
            foreach (($seznam->sections->children('')->value ?? []) as $value) {
                $value = Text::htmlText((string) $value, 200);
                if ($value !== '') {
                    $categories[] = $value;
                }
            }
            $title = Text::htmlText((string) $entry->title, 500);
            $encoded = (string) $node->children(self::CONTENT)->encoded;
            $description = (string) ($entry->description ?: $entry->summary);
            $content = isset($entry->content) ? (string) $entry->content : '';
            if ($atom && (string) ($entry->content->attributes()['type'] ?? '') === 'xhtml') {
                $content = $entry->content->asXML() ?: '';
            }
            if ($atom && (string) ($entry->summary->attributes()['type'] ?? '') === 'xhtml') {
                $description = $entry->summary->asXML() ?: '';
            }
            $descriptionSource = $description !== '' ? $description : ($encoded !== '' ? $encoded : $content);
            if (trim($descriptionSource) === '') {
                $podcast = $node->children(self::ITUNES);
                $descriptionSource = trim((string) $podcast->summary) !== '' ? (string) $podcast->summary : (string) $podcast->subtitle;
            }
            $guid = trim((string) ($entry->guid ?: $entry->id));
            if ($rdf) {
                $guid = trim((string) $node->attributes('http://www.w3.org/1999/02/22-rdf-syntax-ns#')['about']);
            }
            $images = self::images($node, $base, [$description, $encoded, $content]);
            if ($images === [] && isset($channel->children(self::ITUNES)->image)) {
                $images = self::images($channel, $baseUrl, []);
            }
            if ($guid === '') {
                $guid = $link;
            }
            if ($guid === '') {
                $guid = $images[0] ?? '';
            }
            if ($guid === '' || ($title === '' && $link === '' && $images === [])) {
                continue;
            }
            $published = trim((string) ($entry->pubDate ?: $entry->published ?: $entry->updated ?: $node->children('http://purl.org/dc/elements/1.1/')->date));
            $timestamp = self::timestamp($published);
            $items[] = [
                'guid' => $guid, 'title' => $title, 'description' => Text::htmlText($descriptionSource, self::MAX_BYTES), 'description_html' => $descriptionSource,
                'content' => Text::htmlText(trim($encoded) !== '' ? $encoded : (trim($content) !== '' ? $content : $descriptionSource), self::MAX_BYTES),
                'content_html' => trim($encoded) !== '' ? $encoded : (trim($content) !== '' ? $content : $descriptionSource),
                'url' => Client::isSafeUrl($link) ? $link : '',
                'image_url' => $images[0] ?? '', 'image_urls' => $images,
                'audio_url' => $audio,
                'author' => Text::htmlText($creator, 200), 'categories' => array_values(array_unique($categories)),
                'published_at' => $timestamp !== false ? date('Y-m-d H:i:s', $timestamp) : null,
                '_timestamp' => $timestamp !== false ? $timestamp : 0,
                'generator' => $generator, 'home_url' => $home, 'feed_url' => $baseUrl,
            ];
        }
        usort($items, static fn (array $a, array $b): int => $a['_timestamp'] <=> $b['_timestamp']);
        return $items;
    }

    private static function string(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }

    private static function timestamp(string $value): int|false
    {
        return $value !== '' && strlen($value) <= 100 && !str_contains($value, "\0") ? strtotime($value) : false;
    }

    /** @param array<mixed> $feed
     * @return list<array<string, mixed>> */
    private static function jsonItems(array $feed, string $base, bool &$empty = false): array
    {
        if (!in_array($feed['version'] ?? '', ['https://jsonfeed.org/version/1', 'https://jsonfeed.org/version/1.1'], true)
            || !is_string($feed['title'] ?? null) || !is_array($feed['items'] ?? null) || !array_is_list($feed['items'])) {
            return [];
        }
        $empty = $feed['items'] === [];
        $items = [];
        foreach (array_slice($feed['items'], 0, self::MAX_ITEMS) as $item) {
            if (!is_array($item) || !is_string($item['id'] ?? null) || $item['id'] === '' || strlen($item['id']) > 8192
                || (!is_string($item['content_text'] ?? null) && !is_string($item['content_html'] ?? null))) {
                continue;
            }
            $html = self::string($item['content_html'] ?? '');
            $audio = '';
            $urls = [self::string($item['image'] ?? ''), self::string($item['banner_image'] ?? '')];
            foreach (array_slice(is_array($item['attachments'] ?? null) ? $item['attachments'] : [], 0, self::MAX_ATTACHMENTS) as $attachment) {
                if (is_array($attachment) && $audio === '' && str_starts_with(self::string($attachment['mime_type'] ?? ''), 'audio/')) {
                    $audio = Audio::remote(Client::absoluteUrl($base, self::string($attachment['url'] ?? '')));
                }
                if (is_array($attachment) && str_starts_with(self::string($attachment['mime_type'] ?? ''), 'image/')) {
                    $urls[] = self::string($attachment['url'] ?? '');
                }
            }
            $images = [];
            $embeddedImages = class_exists(SimpleXMLElement::class) ? self::htmlImages([$html], $base, []) : [];
            foreach (array_merge($urls, $embeddedImages) as $url) {
                // JSON URL strings are already data; do not decode HTML entities.
                $url = Client::absoluteUrl($base, $url);
                if ($url !== '' && strlen($url) <= 2048 && count($images) < self::MAX_ATTACHMENTS && Client::isSafeUrl($url) && !in_array($url, $images, true)) {
                    $images[] = $url;
                }
            }
            $url = Client::absoluteUrl($base, self::string($item['url'] ?? $item['external_url'] ?? ''));
            if ($url === '') {
                $url = $audio;
            }
            $authors = $item['authors'] ?? (isset($item['author']) ? [$item['author']] : ($feed['authors'] ?? [$feed['author'] ?? []]));
            $names = [];
            foreach (array_slice(is_array($authors) ? $authors : [], 0, 10) as $author) {
                if (is_array($author)) {
                    $names[] = Text::htmlText(self::string($author['name'] ?? ''), 200);
                }
            }
            $tags = array_slice(is_array($item['tags'] ?? null) ? $item['tags'] : [], 0, 50);
            $tags = array_values(array_unique(array_filter(array_map(static fn (mixed $tag): string => Text::htmlText(self::string($tag), 200), $tags))));
            $date = self::string($item['date_published'] ?? $item['date_modified'] ?? '');
            $timestamp = self::timestamp($date);
            $description = self::string($item['summary'] ?? $item['content_text'] ?? $html);
            $fullText = self::string($item['content_text'] ?? '');
            $items[] = ['guid' => $item['id'], 'title' => Text::htmlText(self::string($item['title'] ?? ''), 500),
                'description' => isset($item['summary']) || isset($item['content_text']) ? $description : Text::htmlText($html, self::MAX_BYTES),
                'description_html' => !isset($item['summary']) && !isset($item['content_text']) ? $html : '',
                'content' => $fullText !== '' ? $fullText : Text::htmlText($html, self::MAX_BYTES), 'content_html' => $html,
                'url' => Client::isSafeUrl($url) ? $url : '',
                'author' => Text::htmlText(implode(', ', array_filter($names)), 200), 'categories' => $tags,
                'image_url' => $images[0] ?? '', 'image_urls' => $images,
                'audio_url' => $audio,
                'published_at' => $timestamp !== false ? date('Y-m-d H:i:s', $timestamp) : null, '_timestamp' => $timestamp !== false ? $timestamp : 0];
        }
        usort($items, static fn (array $a, array $b): int => $a['_timestamp'] <=> $b['_timestamp']);
        return $items;
    }

    /** @return list<array<string, string>> */
    private static function discovery(string $body, string $base): array
    {
        if ($base === '' || strlen($body) > self::MAX_BYTES || !class_exists(HTMLDocument::class)) {
            return [];
        }
        $previous = libxml_use_internal_errors(true);
        try {
            $dom = HTMLDocument::createFromString($body, LIBXML_NOERROR | LIBXML_COMPACT);
            $baseNode = $dom->getElementsByTagName('base')->item(0);
            if ($baseNode !== null) {
                $declaredBase = Client::absoluteUrl($base, $baseNode->getAttribute('href') ?? '');
                if (Client::isSafeUrl($declaredBase)) {
                    $base = $declaredBase;
                }
            }
            $sources = [];
            foreach ($dom->getElementsByTagName('link') as $link) {
                $rels = preg_split('/\s+/', strtolower($link->getAttribute('rel') ?? '')) ?: [];
                $type = strtolower(trim(explode(';', $link->getAttribute('type') ?? '')[0]));
                if (!in_array('alternate', $rels, true) || !in_array($type, ['application/rss+xml', 'application/atom+xml', 'application/feed+json'], true)) {
                    continue;
                }
                $url = Client::absoluteUrl($base, $link->getAttribute('href') ?? '');
                if ($url === '' || strlen($url) > 2048 || !Client::isSafeUrl($url)) {
                    continue;
                }
                $sources[$url] = ['name' => Text::htmlText($link->getAttribute('title') ?? '', 120) ?: $url, 'feed_url' => $url];
                if (count($sources) >= 8) {
                    break;
                }
            }
            return array_values($sources);
        } catch (\ValueError) {
            return [];
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }

    private static function base(string $base, SimpleXMLElement $node): string
    {
        $value = (string) $node->attributes('http://www.w3.org/XML/1998/namespace')['base'];
        return $value !== '' ? Client::absoluteUrl($base, $value) : $base;
    }

    /** @param list<string> $html
     * @return list<string> */
    private static function images(SimpleXMLElement $node, string $base, array $html): array
    {
        $candidates = [];
        $media = $node->children(self::MEDIA);
        $containers = [[$media, $base]];
        foreach ($media->group as $group) {
            $containers[] = [$group->children(self::MEDIA), self::base($base, $group)];
        }
        foreach ($containers as [$container, $containerBase]) {
            foreach (['content', 'thumbnail'] as $element) {
                foreach ($container->{$element} as $image) {
                    $type = strtolower((string) $image->attributes()['type']);
                    $medium = strtolower((string) $image->attributes()['medium']);
                    if (($type !== '' && !str_starts_with($type, 'image/')) || ($medium !== '' && $medium !== 'image')) {
                        continue;
                    }
                    self::addImage($candidates, (string) $image->attributes()['url'], self::base($containerBase, $image));
                }
            }
        }
        foreach ($node->children(self::SEZNAM)->image as $image) {
            self::addImage($candidates, (string) $image->children(self::SEZNAM)->url, self::base($base, $image));
        }
        foreach ($node->children(self::ITUNES)->image as $image) {
            self::addImage($candidates, (string) $image->attributes()['href'], self::base($base, $image));
        }
        foreach ($node->enclosure as $image) {
            $type = strtolower((string) $image->attributes()['type']);
            if ($type === '' || str_starts_with($type, 'image/')) {
                self::addImage($candidates, (string) $image->attributes()['url'], self::base($base, $image));
            }
        }
        foreach ($node->children(self::ATOM)->link as $image) {
            if ((string) $image->attributes()['rel'] === 'enclosure' && str_starts_with(strtolower((string) $image->attributes()['type']), 'image/')) {
                self::addImage($candidates, (string) $image->attributes()['href'], self::base($base, $image));
            }
        }
        return self::htmlImages($html, $base, $candidates);
    }

    /** @param list<string> $html
     * @param list<string> $candidates
     * @return list<string> */
    private static function htmlImages(array $html, string $base, array $candidates): array
    {
        foreach (array_unique($html) as $source) {
            if (trim($source) === '' || !class_exists(HTMLDocument::class)) {
                continue;
            }
            $previous = libxml_use_internal_errors(true);
            try {
                $dom = HTMLDocument::createFromString($source, LIBXML_NOERROR | LIBXML_COMPACT);
                foreach ($dom->getElementsByTagName('img') as $image) {
                    self::addImage($candidates, $image->getAttribute('src') ?? '', $base);
                    self::addImage($candidates, $image->getAttribute('data-src') ?? '', $base);
                }
            } catch (\ValueError) {
                continue;
            } finally {
                libxml_clear_errors();
                libxml_use_internal_errors($previous);
            }
        }
        return $candidates;
    }

    /** @param list<string> $candidates */
    private static function addImage(array &$candidates, string $url, string $base): void
    {
        $url = Client::absoluteUrl($base, html_entity_decode(trim($url), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        if ($url !== '' && strlen($url) <= 2048 && count($candidates) < self::MAX_ATTACHMENTS && !in_array($url, $candidates, true) && Client::isSafeUrl($url)) {
            $candidates[] = $url;
        }
    }
}
