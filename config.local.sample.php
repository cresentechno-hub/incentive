<?php
// Copy to config.local.php on the cPanel server and fill in the values.
// cPanel prefixes database and user names with your account name (e.g. cpuser_incentive).

define('APP_ENV', 'production');
define('APP_URL', 'https://incentive.example.com');   // no trailing slash; add /subfolder if installed in one

define('DB_HOST', 'localhost');
define('DB_NAME', 'cpuser_incentive');
define('DB_USER', 'cpuser_incentive');
define('DB_PASS', 'CHANGE_ME');

// Duplicate quotation alerts go to andyyoon@cresentech.com.my. To change the address or the sender:
// define('ALERT_EMAIL', 'someone@example.com');          // '' = no alerts
// define('MAIL_FROM', 'no-reply@example.com');           // a mailbox or domain on this server

// Optional: pick quotations from the Job Order system on the "Log Deal" form (read-only).
// One line per Job Order company you want to choose from. Make the key with:  php database/make_api_key.php  (in the
// Job Order system) and put the same key in that system's config/api_keys.php. Use https:// addresses.
// define('JOBORDER_SOURCES', [
//     ['name' => 'CST-Tom',   'url' => 'https://cstjo.example.com', 'key' => 'PASTE_THE_KEY_FOR_CST_TOM'],
//     ['name' => 'CST-Chong', 'url' => 'https://cstjo.example.com', 'key' => 'PASTE_THE_KEY_FOR_CST_CHONG'],
//     ['name' => 'Amarad',    'url' => 'https://cstjo.example.com', 'key' => 'PASTE_THE_KEY_FOR_AMARAD'],
//     ['name' => 'Partner',   'url' => 'https://cstjo.example.com', 'key' => 'PASTE_THE_KEY_FOR_PARTNER'],
// ]);