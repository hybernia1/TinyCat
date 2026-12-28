<?php
declare(strict_types=1);

namespace TinyCat\Support;

use TinyCat\Core\Modules\DeploymentIdentity;
use TinyCat\Http\HttpException;

/** Owned source paths are resolved exclusively through the installed build. */
final class Assets
{
    public static function asset(string $path): string
    {
        DeploymentIdentity::validateAssetSource($path);
        $minify = match (pathinfo($path, PATHINFO_EXTENSION)) {
            'css' => CompiledAssets::option('performance.minify_css'),
            'js' => CompiledAssets::option('performance.minify_js'),
            default => false,
        };
        return CompiledAssets::asset($path, $minify)
            ?? throw new HttpException('Asset build is unavailable. Run php App/Console.php assets.', 503, 'asset_inventory_unavailable');
    }
}
