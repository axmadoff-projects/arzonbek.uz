<?php
declare(strict_types=1);

return [
    'site_name'  => 'Arzonbek',
    'base_url'   => 'https://arzonbek.uz',
    'langs'      => ['uz', 'ru'],
    'default'    => 'uz',
    'storage'    => ROOT . '/storage',
    'bot'        => 'arzonbek_bot',
    // Honest, identifiable agent: stores can see who we are and contact us.
    'user_agent' => 'ArzonbekBot/1.0 (+https://arzonbek.uz/bot/)',
    // Pause between two requests to the same store, seconds. Keeps the load negligible.
    'fetch_delay' => 4,
    // Cached store pages are reused for this long, seconds.
    'fetch_cache_ttl' => 3 * 3600,
];
