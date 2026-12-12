<?php
// Copy to config.php (not tracked by git) and fill in a random key of at least 32 characters:
//   php -r 'echo bin2hex(random_bytes(32)), PHP_EOL;'
// Alternatively set the environment variable SHOPPINGLIST_API_KEY, which takes precedence.
return [
    'api_key' => '',
    // Optional: keep the data outside the web root, e.g. '/var/lib/shoppinglist/shoppingitems.json'
    // 'data_file' => __DIR__ . '/data/shoppingitems.json',
];
