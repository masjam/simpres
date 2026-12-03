<?php

test('kiosk pwa manifest and service worker files exist and manifest is valid json', function () {
    $manifestPath = public_path('manifest.webmanifest');
    $swPath = public_path('sw.js');

    expect(file_exists($manifestPath))->toBeTrue()
        ->and(file_exists($swPath))->toBeTrue();

    $manifest = json_decode((string) file_get_contents($manifestPath), true);

    expect($manifest)->toBeArray()
        ->and($manifest['start_url'] ?? null)->toBe('/kiosk')
        ->and($manifest['display'] ?? null)->toBe('standalone');

    $swContent = (string) file_get_contents($swPath);
    expect($swContent)->toContain("'/kiosk'")
        ->and($swContent)->toContain("url.pathname.startsWith('/api/')");
});
