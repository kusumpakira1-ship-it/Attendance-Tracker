<?php
// =============================================
// SUNFRA Attendance System - Configuration
// =============================================

// Database
define('DB_HOST', '145.223.17.70');
define('DB_NAME', 'u632391467_yaswanth');
define('DB_USER', 'u632391467_yaswanth');
define('DB_PASS', 'Yaswanth@2026Cc!');

// App
define('APP_NAME', 'SUNFRA Attendance');
define('ADMIN_PHONE', '7259510983');
define('ADMIN_EMAIL', 'kusumpakira1@gmail.com');

// Office Timing (24hr format)
define('OFFICE_START', '10:00');
define('OFFICE_END',   '19:00');   // 7:00 PM

// Break Durations (minutes)
define('LUNCH_DURATION', 40);
define('TEA_DURATION',   20);

// Base URL (dynamically detected relative to server document root)
$docRoot = rtrim(str_replace('\\', '/', $_SERVER['DOCUMENT_ROOT'] ?? ''), '/');
$appRoot = rtrim(str_replace('\\', '/', __DIR__), '/');
$baseUrl = '';
if ($docRoot !== '' && stripos($appRoot, $docRoot) === 0) {
    $baseUrl = substr($appRoot, strlen($docRoot));
}
$baseUrl = str_replace('\\', '/', $baseUrl);
if ($baseUrl !== '' && $baseUrl[0] !== '/') {
    $baseUrl = '/' . $baseUrl;
}
define('BASE_URL', rtrim($baseUrl, '/'));

// Timezone
date_default_timezone_set('Asia/Kolkata');
