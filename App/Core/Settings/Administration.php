<?php
declare(strict_types=1);

namespace TinyCat\Core\Settings;

use InvalidArgumentException;
use TinyCat\Core\Files\InvalidFile;
use TinyCat\Core\Identity\Authentication;
use TinyCat\Core\Runtime\Failure;
use TinyCat\Core\Security\RequestLimits;
use TinyCat\Core\Ui\Branding;
use TinyCat\Core\Ui\BrandingUpload;
use TinyCat\Database\AfterCommitFailed;
use TinyCat\Database\Transactions;
use TinyCat\Http\HttpException;
use TinyCat\Http\Request;
use TinyCat\Http\Response;
use TinyCat\Support\Localization;

final class Administration
{
    public static function save(): void
    {
        $posted = Request::current()->input('settings', []);
        if (!is_array($posted)) {
            throw new HttpException('Validation failed.', 422, 'validation_error', ['errors' => ['settings' => [Response::issue('common_request_failed', Localization::t('common.request_failed'))]]]);
        }

        $updates = [];
        $images = [];
        foreach (Sections::current(false) as $group => $section) {
            foreach ((array) $section['fields'] as $field) {
                if (!array_key_exists($field['key'], $posted)) {
                    continue;
                }
                $raw = $posted[$field['key']];
                if (($field['type'] ?? '') === 'password' && is_string($raw) && trim($raw) === '') {
                    continue;
                }
                try {
                    if ($field['type'] === 'site_image') {
                        $images[] = [$field, (string) $group, Sections::normalize($field, $raw)[0]];
                        continue;
                    }
                    [$value, $type] = Sections::normalize($field, $raw, Store::config($field['key'], $field['default'] ?? null));
                } catch (InvalidArgumentException $exception) {
                    throw new HttpException('Validation failed.', 422, 'validation_error', ['errors' => ['settings[' . $field['key'] . ']' => [Response::issue('settings_save_failed', $exception->getMessage())]]], $exception);
                }
                $updates[] = [(string) $field['key'], $value, $type, (string) $group, Sections::sensitive($field)];
            }
        }
        $preparedPaths = [];
        try {
            foreach ($images as [$field, $group, $currentUrl]) {
                try {
                    [$value, $type, $path] = self::siteImageValue($field, $currentUrl);
                } catch (InvalidArgumentException|InvalidFile $error) {
                    throw new HttpException($error->getMessage(), 422, 'settings_save_failed', [], $error);
                }
                $updates[] = [(string) $field['key'], $value, $type, $group, false];
                $pathKey = (string) ($field['path_key'] ?? '');
                if ($path !== null && $pathKey !== '') {
                    $updates[] = [$pathKey, $path, 'string', $group, false];
                }
                if ($path !== null && $path !== '') {
                    $preparedPaths[] = $path;
                }
            }
            Transactions::run(static function () use ($updates): void {
                foreach ($updates as [$key, $value, $type, $group, $sensitive]) {
                    Store::setSetting($key, $value, $type, $group, $sensitive);
                }
            });
        } catch (AfterCommitFailed $error) {
            // Data is committed; retaining a freshly published reference is mandatory.
            Failure::report($error);
            throw new HttpException('Settings were saved, but follow-up processing failed.', 503, 'settings_post_commit_failed', ['committed' => true], $error);
        } catch (\Throwable $error) {
            try {
                Branding::deleteUnused($preparedPaths);
            } catch (\Throwable $cleanup) {
                Failure::report($cleanup);
            }
            throw $error;
        }
    }

    /**
     * @return array<mixed>
     */
    private static function uploadedFile(string $key): ?array
    {
        $files = Request::current()->files()['settings_files'] ?? null;

        if (!is_array($files) || !isset($files['name'][$key])) {
            return null;
        }

        return [
            'name' => $files['name'][$key] ?? '',
            'type' => $files['type'][$key] ?? '',
            'tmp_name' => $files['tmp_name'][$key] ?? '',
            'error' => $files['error'][$key] ?? UPLOAD_ERR_NO_FILE,
            'size' => $files['size'][$key] ?? 0,
        ];
    }

    /**
     * @param array<mixed> $field
     * @return array<mixed>
     */
    private static function siteImageValue(array $field, string $currentUrl): array
    {
        $key = (string) $field['key'];
        $variant = (string) ($field['variant'] ?? 'logo');
        $uploadedFile = self::uploadedFile($key);
        $remove = Request::current()->input('settings_remove', []);

        if (is_array($remove) && isset($remove[$key])) {
            return ['', 'string', ''];
        }

        if (is_array($uploadedFile) && (int) ($uploadedFile['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            RequestLimits::requireAllowed('upload', (int) (Authentication::auth()['id'] ?? 0));
            $uploaded = BrandingUpload::upload($uploadedFile, $variant, $variant);

            return [(string) ($uploaded['url'] ?? ''), 'string', (string) ($uploaded['path'] ?? '')];
        }

        return [trim($currentUrl), 'string', null];
    }
}
