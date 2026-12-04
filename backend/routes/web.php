<?php

use Illuminate\Support\Facades\Route;

Route::get('/assets/{asset}', function (string $asset) {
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
})->where('asset', '[A-Za-z0-9._-]+');

Route::get('/{path?}', function (?string $path = null) {
    $indexPath = public_path('marketplace/index.html');
    abort_unless(is_file($indexPath), 503, 'Frontend belum tersedia. Build frontend sebelum menjalankan aplikasi.');
    $html = file_get_contents($indexPath);
    abort_if($html === false, 503, 'Frontend gagal dibaca.');

    return response($html, 200, [
        'Content-Type' => 'text/html; charset=UTF-8',
        'Cache-Control' => 'no-cache, no-store, must-revalidate',
    ]);
})->where('path', '(?!api(?:/|$)).*');
