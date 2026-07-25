<?php
// =============================================
// Manager Mark API — WFH / Site Visit / Absent
// =============================================
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

requireRole(['super_admin','manager']);

$db     = getDB();
$user   = currentUser();
$empId  = (int)($_POST['emp_id'] ?? 0);
$date   = $_POST['date'] ?? date('Y-m-d');
$status = $_POST['mark_status'] ?? '';

$allowed = ['wfh','site_visit','absent'];
if ($empId && $date && in_array($status, $allowed, true)) {
    try {
        $db->prepare("
            INSERT INTO attendance (employee_id, attendance_date, status, marked_by)
            VALUES (?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE status = ?, marked_by = ?
        ")->execute([$empId, $date, $status, $user['id'], $status, $user['id']]);
    } catch (PDOException $e) {
        // Silent fail — redirect anyway
    }
}

header('Location: ' . BASE_URL . '/manager/dashboard.php');
exit;
