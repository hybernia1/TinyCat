<?php
declare(strict_types=1);

require_once __DIR__ . '/../../support/cache-isolation.php';

define('TINYCAT', true);
require_once __DIR__ . '/../../../App/Core/Runtime/autoload.php'; \TinyCat\Core\Runtime\Application::start();


$checks = 0;
$assert = static function (bool $condition, string $message) use (&$checks): void {
    $checks++;
    if (!$condition) {
        throw new RuntimeException($message);
    }
};

$assert(!class_exists('TinyCat\\Extension\\Loader'), 'The extension loader must be removed.');
$assert(!class_exists('TinyCat\\Extension\\Registry'), 'Extension registration must be removed.');
$assert(!class_exists('TinyCat\\Extension\\Store'), 'The extension store must be removed.');
$assert(!method_exists(\TinyCat\Social\Profiles\Roles::class, 'register'), 'Roles must belong to core.');
$assert(!\TinyCat\Core\Identity\Roles::allowsLogin('bot'), 'Bot accounts cannot log in.');
$assert(!\TinyCat\Social\Profiles\Roles::receivesNotifications('bot'), 'Bot accounts cannot receive notifications.');
$assert(!\TinyCat\Core\Identity\Roles::managedByCoreAdmin('bot'), 'Bot accounts use their dedicated administration.');
$assert(\TinyCat\Social\Profiles\Roles::profileSchemaType('bot') === 'Organization', 'Bot profiles retain their schema type.');
$assert(array_diff(\TinyCat\Social\Module::schemas()['tinycat.bots']->tables, \TinyCat\Database\Schema::app_required_tables()) === [], 'Selected Social declares bot storage through the shared schema inventory.');
$assert(\TinyCat\Social\Bots\Importer::scheduledTask()->id === 'feeds', 'Feeds are always available to the scheduler.');
$assert(!is_file(\TinyCat\Support\Paths::publicPath('admin/extensions.php')), 'Extension administration must be removed.');
$assert(!method_exists(\TinyCat\Core\Discovery\Sitemap::class, 'registerExtension'), 'Sitemaps cannot register extension sections.');

$assert(\TinyCat\Social\Bots\Importer::feedSourceHash('https://EXAMPLE.com:443/feed/') === \TinyCat\Social\Bots\Importer::feedSourceHash('https://example.com/feed'), 'Equivalent feed URLs must share a duplicate key.');
$assert(\TinyCat\Social\Bots\Importer::feedSourceHash('file:///private/feed.xml') === '', 'Feed sources require HTTP or HTTPS.');
$tags = \TinyCat\Social\Bots\FeedPublication::renderPost(['post_template' => '#{categories}'], ['categories' => array_map(static fn (int $n): string => 'Category ' . $n, range(1, 12))]);
$assert(substr_count($tags, '#category-') === 12, 'All feed category tags must survive.');
$assert(\TinyCat\Core\Feeds\FeedParser::parse( '<invalid') === [], 'Invalid XML must not produce posts.');

// Public literal IPs avoid DNS and external network requests in these parser tests.
$podcast = '<rss xmlns:p="http://www.itunes.com/dtds/podcast-1.0.dtd"><channel><p:image href="https://93.184.216.34/cover.jpg"/><item><guid>episode</guid><title>Episode</title><p:summary>Podcast summary</p:summary><enclosure type="audio/mpeg" url="https://93.184.216.34/audio.mp3"/></item><item><guid>own</guid><title>Own image</title><description>RSS description</description><p:summary>Other summary</p:summary><p:image href="https://93.184.216.34/episode.jpg"/></item></channel></rss>';
$podcastItems = \TinyCat\Core\Feeds\FeedParser::parse($podcast);
$assert($podcastItems[0]['description'] === 'Podcast summary' && $podcastItems[0]['image_urls'] === ['https://93.184.216.34/cover.jpg'], 'Podcast episodes use iTunes summaries and channel artwork without treating audio as an image.');
$assert($podcastItems[1]['description'] === 'RSS description' && $podcastItems[1]['image_urls'] === ['https://93.184.216.34/episode.jpg'], 'Episode artwork and RSS descriptions take precedence over podcast fallbacks.');
$duplicateHtml = '<p>one</p><p>two</p><img src="/same.jpg"><img src="/last.jpg">';
$duplicateItems = \TinyCat\Core\Feeds\FeedParser::parse('<rss xmlns:c="http://purl.org/rss/1.0/modules/content/"><channel><item><guid>duplicate</guid><title>Test</title><enclosure type="image/jpeg" url="/first.jpg"/><description><![CDATA[' . $duplicateHtml . ']]></description><c:encoded><![CDATA[' . $duplicateHtml . ']]></c:encoded></item></channel></rss>', 'https://93.184.216.34/feed');
$assert($duplicateItems[0]['image_urls'] === ['https://93.184.216.34/first.jpg', 'https://93.184.216.34/same.jpg', 'https://93.184.216.34/last.jpg'], 'Repeated HTML fields retain ordered unique attachments.');
$assert($duplicateItems[0]['description'] === 'one two', 'HTML block boundaries survive parsing.');
$audioBase = \TinyCat\Core\Feeds\FeedParser::parse('<feed xmlns="http://www.w3.org/2005/Atom" xml:base="https://93.184.216.34/root/"><entry xml:base="episodes/"><id>base</id><title>Audio</title><link rel="enclosure" type="audio/mpeg" xml:base="media/" href="episode.mp3"/></entry></feed>');
$assert($audioBase[0]['audio_url'] === 'https://93.184.216.34/root/episodes/media/episode.mp3', 'Audio enclosure resolves all xml:base levels.');
$preparedHtml = (new \TinyCat\Social\Bots\FeedPublication())->prepare(['post_template' => '{{description}}'], $duplicateItems[0]);
$assert($preparedHtml->body === 'one two', 'Publication preparation returns final prose, never source HTML.');
$sourceOnly = \TinyCat\Social\Posts\Links::status_link_prepare_metadata(
    ['normalized_url' => 'https://93.184.216.34/episode'], null, false,
    ['url_hash' => '', 'title' => 'Episode', 'description' => 'RSS description', 'image_urls' => []]
);
$assert($sourceOnly['description'] === 'RSS description' && $sourceOnly['title'] === 'Episode', 'Feed metadata survives even when the feed provides no artwork.');
$rss = '<rss version="2.0"><channel><item><guid>second</guid><title>Second</title><link>https://93.184.216.34/second</link><pubDate>Tue, 02 Jun 2026 10:00:00 GMT</pubDate></item><item><guid>first</guid><title>First</title><link>https://93.184.216.34/first</link><pubDate>Mon, 01 Jun 2026 10:00:00 GMT</pubDate><category>World News</category></item></channel></rss>';
$items = \TinyCat\Core\Feeds\FeedParser::parse( $rss);
$assert(array_column($items, 'guid') === ['first', 'second'], 'RSS posts must be ordered oldest first.');
$assert($items[0]['categories'] === ['World News'], 'RSS categories must survive parsing.');
$atom = '<feed xmlns="http://www.w3.org/2005/Atom"><entry><id>atom-first</id><title>Atom title</title><link rel="alternate" href="https://93.184.216.34/atom"/><updated>2026-06-01T10:00:00Z</updated><author><name>Writer</name></author></entry></feed>';
$items = \TinyCat\Core\Feeds\FeedParser::parse( $atom);
$assert(count($items) === 1 && $items[0]['author'] === 'Writer', 'Atom posts must preserve their author.');
$assert($items[0]['url'] === 'https://93.184.216.34/atom', 'Atom alternate links must survive.');

$seznam = \TinyCat\Core\Feeds\FeedParser::parse((string) file_get_contents(__DIR__ . '/fixtures/seznam.xml'), 'https://93.184.216.34/feed');
$assert(count($seznam) === 1 && str_contains($seznam[0]['image_url'], 'photo.jpeg?fl=cro,0,0,1920,1080|res,1200,,3|jpg,80&size=large'), 'Publisher image URLs preserve crop parameters and decode XML entities.');
$assert($seznam[0]['author'] === 'Jana Nová, Petr Malý', 'Publisher authors use the namespace URI, independent of its prefix.');
$assert($seznam[0]['categories'] === ['Krimi', 'Stalo se'], 'Publisher sections become categories.');
$assert($seznam[0]['description'] === 'Krátký popis.' && $seznam[0]['image_urls'][1] === 'https://93.184.216.34/backup.jpg', 'Encoded content supplies fallback images without replacing the summary.');
$prefixed = \TinyCat\Core\Feeds\FeedParser::parse((string) file_get_contents(__DIR__ . '/fixtures/atom.xml'));
$assert($prefixed[0]['url'] === 'https://93.184.216.34/news/article?x=1&y=2', 'Prefixed Atom links respect nested xml:base and parent segments.');
$assert($prefixed[0]['author'] === 'Writer' && $prefixed[0]['categories'] === ['World'], 'Prefixed Atom author and category attributes survive.');
$assert($prefixed[0]['description'] === 'Full body', 'Atom XHTML content becomes plain text.');
$assert($prefixed[0]['image_urls'] === [
    'https://93.184.216.34/news/media/lead.jpg', 'https://93.184.216.34/news/media/small.jpg',
    'https://93.184.216.34/news/enclosed.jpg', 'https://93.184.216.34/news/body.jpg',
], 'Grouped media, Atom enclosures and XHTML images are ordered without video files.');
$unsafe = '<rss><channel><item><guid>x</guid><title>x</title><enclosure type="image/jpeg" url="http://127.0.0.1/secret"/><description><![CDATA[<img src="data:image/png,x"><img src="https://93.184.216.34/safe.jpg">]]></description></item></channel></rss>';
$assert(\TinyCat\Core\Feeds\FeedParser::parse($unsafe)[0]['image_urls'] === ['https://93.184.216.34/safe.jpg'], 'Unsafe image candidates do not hide later safe images.');
$assert(\TinyCat\Core\Feeds\FeedParser::parse('<!DOCTYPE rss [<!ENTITY x SYSTEM "file:///etc/passwd">]><rss/>') === [], 'Feed parsing rejects document type declarations.');
$assert(\TinyCat\Core\Feeds\FeedParser::parse('<other/>') === [], 'Unrecognized XML documents have no feed items.');
$assert(count(\TinyCat\Core\Feeds\FeedParser::parse('<rss><channel>' . str_repeat('<item><guid>x</guid><title>x</title></item>', 105) . '</channel></rss>')) === 100, 'Feed work is bounded to one hundred entries.');

$videoDescription = \TinyCat\Social\Bots\FeedPublication::descriptionText( '<a href="https://youtu.be/abc123?si=share">Watch</a> https://example.com/remove', 2000);
$assert(str_contains($videoDescription, 'https://www.youtube.com/watch?v=abc123') && !str_contains($videoDescription, 'example.com'), 'Bot descriptions retain canonical video URLs and remove article links.');

$rawDescription = '<p>Story. <a href="https://93.184.216.34/story">Read more</a> https://93.184.216.34/reference</p>';
$neutralItem = \TinyCat\Core\Feeds\FeedParser::parse('<rss><channel><item><guid>neutral</guid><title>Story</title><description><![CDATA[' . $rawDescription . ']]></description><category>World News</category></item></channel></rss>')[0];
$assert($neutralItem['description_html'] === $rawDescription && str_contains($neutralItem['description'], 'Read more') && str_contains($neutralItem['description'], '/reference'), 'Core parsing preserves editorial text, original HTML and ordinary URLs.');
$assert($neutralItem['categories'] === ['World News'], 'Core categories remain data without hashtag normalization.');
$assert(\TinyCat\Social\Bots\FeedPublication::renderPost(['post_template' => '{{description}}'], $neutralItem) === 'Story.', 'Only the Social publication applies editorial and link rules to the parsed item.');
$longItem = \TinyCat\Core\Feeds\FeedParser::parse('<rss><channel><item><guid>long</guid><title>Story</title><description>' . str_repeat('word ', 400) . '</description></item></channel></rss>')[0];
$assert(strlen($longItem['description']) > 1200, 'The parser does not apply the Social annotation length limit.');

foreach (['en', 'cs'] as $code) {
    $assert(\TinyCat\Support\Localization::t('bots.title', [], $code) !== 'bots.title', 'Bot translations must ship in core: ' . $code);
    $assert(\TinyCat\Support\Localization::t('cron.tasks.feeds', [], $code) !== 'cron.tasks.feeds', 'Feed scheduler translations must ship in core: ' . $code);
}

$assert(!str_contains(\TinyCat\Social\Bots\FeedPublication::defaultSourceTemplate(), '{{image}}'), 'Image uploads remain opt-in.');
$assert(\TinyCat\Social\Bots\FeedPublication::prepareImage(['post_template' => '{{image}}'], ['url' => 'https://youtu.be/abc123', 'image_urls' => ['https://example.com/thumbnail.jpg']]) === null, 'YouTube feeds do not download thumbnails as post attachments, even with an image placeholder.');
$imageOnly = \TinyCat\Core\Feeds\FeedParser::parse('<rss><channel><item><enclosure type="image/png" url="https://93.184.216.34/photo.png"/></item></channel></rss>');
$assert(count($imageOnly) === 1 && $imageOnly[0]['guid'] === $imageOnly[0]['image_url'], 'Image-only RSS entries receive stable image identity without a title or article URL.');
$assert(\TinyCat\Social\Bots\FeedPublication::renderPost(['post_template' => "{{title}}\n{{image}}"], ['title' => 'Photo']) === 'Photo', 'Image placeholders do not appear in post text.');

require __DIR__ . '/formats.php';
echo "PASS built-in Bots ({$checks} checks)\n";
