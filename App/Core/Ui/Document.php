<?php
declare(strict_types=1);
namespace TinyCat\Core\Ui;

use TinyCat\Core\Ui\View;

/** Shared document structure; each surface supplies explicit data and its shell. */
final class Document
{
    /** @param array<string, mixed> $page
     * @param array<string, mixed>|null $document */
    public static function render(array $page, string $content, ?array $document = null): void
    {
        $prepared = DocumentData::prepare($page, $document);
        $prepared['content'] = $content;
        $prepared['public'] = (bool) ($page['public'] ?? false);
        self::renderPrepared($prepared, View::render('public-shell', $prepared, __DIR__ . '/templates'));
    }

    /** @param array<string, mixed> $prepared */
    public static function renderPrepared(array $prepared, string $shell): void
    {
        $frame = $prepared['frame'];
        $frame['title'] = $prepared['document']['title'];
        $frame['metadata'] = new Markup(View::render('head', $prepared, __DIR__ . '/templates'));
        $frame['analyticsMeasurementId'] = $prepared['analyticsConfigured'] && $prepared['analyticsConsent'] === 'granted' ? $prepared['googleMeasurementId'] : '';
        self::respond($frame, new Markup($shell));
    }

    /** The only final HTML response, shared by every surface.
     * @param array<string, mixed> $data */
    public static function respond(array $data, Markup $content): void
    {
        $html = self::frame($data, $content);
        echo ($data['minifyHtml'] ?? false) ? \TinyCat\Support\Minifier::minifyHtml($html) : $html;
    }

    /** Render prepared data only: no settings, authentication, session or database access.
     * @param array<string, mixed> $data */
    public static function frame(array $data, \TinyCat\Core\Ui\Markup $content): string
    {
        $data += ['title' => '', 'csrfToken' => '', 'htmlAttributes' => [], 'bodyAttributes' => [], 'metadata' => new \TinyCat\Core\Ui\Markup(''),
            'styles' => [], 'scripts' => [], 'flashToasts' => [], 'analyticsMeasurementId' => '', 'skipLink' => true, 'colorScheme' => true, 'robots' => ''];
        foreach (['htmlAttributes', 'bodyAttributes'] as $group) {
            foreach (array_keys($data[$group]) as $name) {
                if (!is_string($name) || preg_match('/^(?:lang|class|data-[a-z0-9-]+)$/D', $name) !== 1) { throw new \InvalidArgumentException('Unsupported document attribute.'); }
            }
        }
        $data['content'] = $content;
        return View::render('document', $data, __DIR__ . '/templates');
    }
}
