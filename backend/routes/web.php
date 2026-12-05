<?php

use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

$serveBundleAsset = function (string $asset) {
    $assetPath = public_path("marketplace/assets/{$asset}");
    $isCurrentAsset = is_file($assetPath);

    if (! $isCurrentAsset) {
        $extension = pathinfo($asset, PATHINFO_EXTENSION);
        abort_unless(
            str_starts_with($asset, 'index-') && in_array($extension, ['js', 'css'], true),
            404
        );

        $currentAssets = glob(public_path("marketplace/assets/index-*.{$extension}")) ?: [];
        abort_unless(count($currentAssets) === 1, 404);
        $assetPath = $currentAssets[0];
    }

    return response()->file($assetPath, [
        'Cache-Control' => $isCurrentAsset
            ? 'public, max-age=31536000, immutable'
            : 'no-cache, no-store, must-revalidate',
    ]);
};

$serveMarketplaceAsset = function (string $asset) {
    $assetPath = public_path("marketplace/{$asset}");
    abort_unless(is_file($assetPath), 404);

    return response()->file($assetPath, [
        'Cache-Control' => 'public, max-age=3600',
    ]);
};

Route::withoutMiddleware([
    EncryptCookies::class,
    AddQueuedCookiesToResponse::class,
    StartSession::class,
    ShareErrorsFromSession::class,
    PreventRequestForgery::class,
])->group(function () use ($serveBundleAsset, $serveMarketplaceAsset) {
    Route::get('/marketplace/assets/{asset}', $serveBundleAsset)
        ->where('asset', '[A-Za-z0-9._-]+');

    Route::get('/assets/{asset}', $serveBundleAsset)
        ->where('asset', '[A-Za-z0-9._-]+');

    Route::get('/storage/{path}', function (string $path) {
        $publicRoot = realpath(storage_path('app/public'));
        $candidate = $publicRoot !== false
            ? realpath($publicRoot.DIRECTORY_SEPARATOR.str_replace(['/', '\\'], DIRECTORY_SEPARATOR, ltrim($path, '/\\')))
            : false;

        abort_unless(
            $publicRoot !== false
                && $candidate !== false
                && str_starts_with($candidate, $publicRoot.DIRECTORY_SEPARATOR)
                && is_file($candidate),
            404
        );

        return response()->file($candidate, [
            'Cache-Control' => 'public, max-age=31536000',
        ]);
    })->where('path', '.*');

    Route::get('/marketplace/{asset}', $serveMarketplaceAsset)
        ->where('asset', 'favicon\.svg|icons\.svg');

    Route::get('/{asset}', $serveMarketplaceAsset)
        ->where('asset', 'favicon\.svg|icons\.svg');

    Route::get('/{path?}', function (?string $path = null) {
        $indexPath = public_path('marketplace/index.html');
        abort_unless(is_file($indexPath), 503, 'Frontend belum tersedia. Build frontend sebelum menjalankan aplikasi.');
        $html = file_get_contents($indexPath);
        abort_if($html === false, 503, 'Frontend gagal dibaca.');

        return response($html, 200, [
            'Content-Type' => 'text/html; charset=UTF-8',
            'Cache-Control' => 'no-cache, no-store, must-revalidate',
        ]);
    })->where('path', '(?!api(?:/|$)|storage(?:/|$)|assets(?:/|$)|marketplace/assets(?:/|$)).*');
});
