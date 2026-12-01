<?php
declare(strict_types=1);
/** @var string $appName */
/** @var array<string, mixed> $document */
/** @var string $privacyUrl */
/** @var string $siteFaviconUrl */
/** @var array<mixed> $siteIdentity */
/** @var string $theme */
?>
    <?php if ($theme === 'light'): ?>
        <meta name="theme-color" content="<?= \TinyCat\Core\Ui\Html::e((string) $siteIdentity['light_theme_color']) ?>">
    <?php elseif ($theme === 'dark'): ?>
        <meta name="theme-color" content="<?= \TinyCat\Core\Ui\Html::e((string) $siteIdentity['dark_theme_color']) ?>">
    <?php else: ?>
        <meta name="theme-color" content="<?= \TinyCat\Core\Ui\Html::e((string) $siteIdentity['light_theme_color']) ?>" media="(prefers-color-scheme: light)">
        <meta name="theme-color" content="<?= \TinyCat\Core\Ui\Html::e((string) $siteIdentity['dark_theme_color']) ?>" media="(prefers-color-scheme: dark)">
    <?php endif; ?>
    <link rel="manifest" href="<?= \TinyCat\Core\Ui\Html::e((string) $siteIdentity['manifest_url']) ?>">
    <?php if ($document['description'] !== ''): ?>
        <meta name="description" content="<?= \TinyCat\Core\Ui\Html::e($document['description']) ?>">
    <?php endif; ?>
    <?php if ($document['robots'] !== ''): ?>
        <meta name="robots" content="<?= \TinyCat\Core\Ui\Html::e($document['robots']) ?>">
    <?php endif; ?>
    <link rel="canonical" href="<?= \TinyCat\Core\Ui\Html::e($document['url']) ?>">
    <?php foreach ($document['alternatives'] as $alternative): ?>
        <link rel="alternate" hreflang="<?= \TinyCat\Core\Ui\Html::e($alternative['language']) ?>" href="<?= \TinyCat\Core\Ui\Html::e($alternative['url']) ?>">
    <?php endforeach; ?>
    <?php foreach (['oembed' => 'application/json+oembed', 'oembed_xml' => 'text/xml+oembed'] as $key => $type): ?>
        <?php if (!empty($document[$key])): ?><link rel="alternate" type="<?= \TinyCat\Core\Ui\Html::e($type) ?>" href="<?= \TinyCat\Core\Ui\Html::e($document[$key]) ?>" title="<?= \TinyCat\Core\Ui\Html::e($document['title']) ?>"><?php endif; ?>
    <?php endforeach; ?>
    <link rel="privacy-policy" href="<?= \TinyCat\Core\Ui\Html::e($privacyUrl) ?>">
    <?php if ($document['rss'] !== ''): ?>
        <link rel="alternate" type="application/rss+xml" title="<?= \TinyCat\Core\Ui\Html::e($document['title']) ?>" href="<?= \TinyCat\Core\Ui\Html::e($document['rss']) ?>">
    <?php endif; ?>
    <?php if ($document['prev'] !== ''): ?>
        <link rel="prev" href="<?= \TinyCat\Core\Ui\Html::e($document['prev']) ?>">
    <?php endif; ?>
    <?php if ($document['next'] !== ''): ?>
        <link rel="next" href="<?= \TinyCat\Core\Ui\Html::e($document['next']) ?>">
    <?php endif; ?>
    <meta property="og:site_name" content="<?= \TinyCat\Core\Ui\Html::e($appName) ?>">
    <meta property="og:title" content="<?= \TinyCat\Core\Ui\Html::e($document['meta_title']) ?>">
    <?php if ($document['description'] !== ''): ?>
        <meta property="og:description" content="<?= \TinyCat\Core\Ui\Html::e($document['description']) ?>">
    <?php endif; ?>
    <meta property="og:type" content="<?= \TinyCat\Core\Ui\Html::e($document['type']) ?>">
    <meta property="og:url" content="<?= \TinyCat\Core\Ui\Html::e($document['url']) ?>">
    <meta property="og:locale" content="<?= \TinyCat\Core\Ui\Html::e($document['locale']) ?>">
    <?php if ($document['type'] === 'article' && !empty($document['published_time'])): ?>
        <meta property="article:published_time" content="<?= \TinyCat\Core\Ui\Html::e($document['published_time']) ?>">
    <?php endif; ?>
    <?php if ($document['type'] === 'article' && !empty($document['author'])): ?>
        <meta property="article:author" content="<?= \TinyCat\Core\Ui\Html::e((string) $document['author']) ?>">
    <?php endif; ?>
    <?php if ($document['type'] === 'article'): ?>
        <?php foreach ((array) ($document['tags'] ?? []) as $tag): ?>
            <meta property="article:tag" content="<?= \TinyCat\Core\Ui\Html::e((string) $tag) ?>">
        <?php endforeach; ?>
    <?php endif; ?>
    <?php if ($document['image'] !== ''): ?>
        <meta property="og:image" content="<?= \TinyCat\Core\Ui\Html::e($document['image']) ?>">
        <?php if ($document['image_type'] !== ''): ?><meta property="og:image:type" content="<?= \TinyCat\Core\Ui\Html::e($document['image_type']) ?>"><?php endif; ?>
        <?php if ($document['image_width'] > 0): ?><meta property="og:image:width" content="<?= \TinyCat\Core\Ui\Html::e($document['image_width']) ?>"><?php endif; ?>
        <?php if ($document['image_height'] > 0): ?><meta property="og:image:height" content="<?= \TinyCat\Core\Ui\Html::e($document['image_height']) ?>"><?php endif; ?>
        <meta property="og:image:alt" content="<?= \TinyCat\Core\Ui\Html::e($document['image_alt']) ?>">
    <?php endif; ?>
    <meta name="twitter:card" content="<?= $document['image'] !== '' ? 'summary_large_image' : 'summary' ?>">
    <meta name="twitter:title" content="<?= \TinyCat\Core\Ui\Html::e($document['meta_title']) ?>">
    <?php if ($document['description'] !== ''): ?>
        <meta name="twitter:description" content="<?= \TinyCat\Core\Ui\Html::e($document['description']) ?>">
    <?php endif; ?>
    <?php if ($document['image'] !== ''): ?>
        <meta name="twitter:image" content="<?= \TinyCat\Core\Ui\Html::e($document['image']) ?>">
        <meta name="twitter:image:alt" content="<?= \TinyCat\Core\Ui\Html::e($document['image_alt']) ?>">
    <?php endif; ?>
    <?php if ($siteFaviconUrl !== ''): ?>
        <link rel="icon" type="image/webp" href="<?= \TinyCat\Core\Ui\Html::e($siteFaviconUrl) ?>">
    <?php endif; ?>
    <?php if ((string) $siteIdentity['favicon_url'] !== ''): ?>
        <link rel="icon" type="image/png" sizes="32x32" href="<?= \TinyCat\Core\Ui\Html::e((string) $siteIdentity['favicon_url']) ?>">
    <?php endif; ?>
    <?php if ((string) $siteIdentity['apple_touch_icon_url'] !== ''): ?>
        <link rel="apple-touch-icon" sizes="180x180" href="<?= \TinyCat\Core\Ui\Html::e((string) $siteIdentity['apple_touch_icon_url']) ?>">
    <?php endif; ?>
    <?php if (is_array($document['jsonld'])): ?>
        <script type="application/ld+json"><?= json_encode($document['jsonld'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR) ?></script>
    <?php endif; ?>
