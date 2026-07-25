<?php
// =============================================
// Authentication Helpers
// =============================================
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// ── Mobile / Tablet Device Blocking ─────────────────────
function isMobileOrTabletDevice(): bool {
    $ua = strtolower($_SERVER['HTTP_USER_AGENT'] ?? '');
    if (empty($ua)) return false;
    
    $keywords = [
        'mobile', 'android', 'iphone', 'ipad', 'ipod', 'blackberry',
        'iemobile', 'opera mini', 'opera mobi', 'tablet', 'webos',
        'kindle', 'silk', 'symbian'
    ];
    
    foreach ($keywords as $kw) {
        if (str_contains($ua, $kw)) return true;
    }
    return false;
}

if (isMobileOrTabletDevice()) {
    http_response_code(403);
    $baseUrl = defined('BASE_URL') ? BASE_URL : '';
    echo "<!DOCTYPE html>
<html lang='en'>
<head>
  <meta charset='UTF-8'><meta name='viewport' content='width=device-width,initial-scale=1'>
  <title>Desktop Access Required — SUNFRA</title>
  <link rel='stylesheet' href='{$baseUrl}/index.css'>
  <style>
    body { display:flex; align-items:center; justify-content:center; min-height:100vh; background:#f8fafc; padding:20px; text-align:center; font-family:sans-serif; }
    .block-card { background:#ffffff; border-radius:16px; box-shadow:0 10px 25px rgba(0,0,0,0.08); padding:40px 24px; max-width:420px; width:100%; border:1px solid #e2e8f0; }
    .block-icon { font-size:3.5rem; margin-bottom:16px; }
    .block-title { font-size:1.3rem; font-weight:700; color:#0f172a; margin-bottom:8px; }
    .block-text { font-size:0.92rem; color:#64748b; line-height:1.5; margin-bottom:20px; }
    .block-badge { display:inline-block; background:#fee2e2; color:#dc2626; font-weight:600; padding:6px 14px; border-radius:20px; font-size:0.85rem; }
  </style>
</head>
<body>
  <div class='block-card'>
    <div class='block-icon'>💻</div>
    <div class='block-title'>Desktop Access Only</div>
    <div class='block-text'>SUNFRA Attendance Tracker is strictly restricted to Desktop PCs and Laptops. Mobile phones and tablets are not allowed.</div>
    <div class='block-badge'>📱 Mobile / Tablet Access Restricted</div>
  </div>
</body>
</html>";
    exit;
}

function isLoggedIn(): bool {
    return !empty($_SESSION['user_id']);
}

function requireLogin(): void {
    if (!isLoggedIn()) {
        header('Location: ' . BASE_URL . '/index.php');
        exit;
    }
}

function requireRole(array|string $roles): void {
    requireLogin();
    if (!is_array($roles)) $roles = [$roles];
    if (!in_array($_SESSION['role'] ?? '', $roles, true)) {
        header('Location: ' . BASE_URL . '/index.php?error=access_denied');
        exit;
    }
}

function isManager(): bool {
    return in_array($_SESSION['role'] ?? '', ['super_admin', 'manager'], true);
}

function isSuperAdmin(): bool {
    return ($_SESSION['role'] ?? '') === 'super_admin';
}

function currentUser(): array {
    return [
        'id'    => (int)($_SESSION['user_id'] ?? 0),
        'name'  => $_SESSION['name']  ?? '',
        'role'  => $_SESSION['role']  ?? '',
        'email' => $_SESSION['email'] ?? '',
        'dept'  => $_SESSION['dept']  ?? '',
        'desig' => $_SESSION['desig'] ?? '',
    ];
}

function setUserSession(array $user): void {
    session_regenerate_id(true);
    $_SESSION['user_id'] = $user['id'];
    $_SESSION['name']    = $user['name'];
    $_SESSION['role']    = $user['role'];
    $_SESSION['email']   = $user['email'];
    $_SESSION['dept']    = $user['department_name'] ?? '';
    $_SESSION['desig']   = $user['designation_name'] ?? '';
}

function clearSession(): void {
    $_SESSION = [];
    session_destroy();
}
