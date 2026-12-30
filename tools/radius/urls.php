<?php
// Radius listing pages the PC has to read, from the config: php tools/radius/urls.php (tests keep urls.json current).
function radius_urls(array $config): array
{
    $s0 = $config['stores']['radius'];
    $out = [];
    foreach ($config['kinds'] as $kind => $_) {
        $s = $kind === 'phones' ? $s0 : ($s0[$kind] ?? null);
        foreach ((array) ($s['list'] ?? []) as $u) $out[$u] = max($out[$u] ?? 0, $s['max_pages']);
    }
    return $out;
}
if (realpath($argv[0] ?? '') === __FILE__) {
    file_put_contents(__DIR__ . '/urls.json', json_encode(radius_urls(require __DIR__ . '/../../app/config.php'), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
}
