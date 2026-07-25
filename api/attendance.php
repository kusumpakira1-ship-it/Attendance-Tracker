<?php
// =============================================
// Attendance AJAX API
// =============================================
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

header('Content-Type: application/json');

if (!isLoggedIn()) {
    jsonResponse(false, 'Not authenticated.');
}

$user   = currentUser();
$action = trim($_POST['action'] ?? '');
$today  = date('Y-m-d');
$now    = date('Y-m-d H:i:s');

// Validate allowed actions
$allowed = ['do_login','start_lunch','skip_lunch','back_from_lunch',
            'start_tea','skip_tea','back_from_tea',
            'start_break2','skip_break2','back_from_break2','do_logout'];

if (!in_array($action, $allowed, true)) {
    jsonResponse(false, 'Invalid action.');
}

try {
    $db         = getDB();
    $employee   = getEmployee($user['id']);
    $attendance = getTodayAttendance($user['id']);
    $step       = getCurrentStep($attendance);

    switch ($action) {

        // ── Login ──────────────────────────────
        case 'do_login':
            if ($step !== 'login') jsonResponse(false, 'Already logged in.');

            // Check if extra working day is approved today
            $stmtExtra = $db->prepare("SELECT id FROM leaves WHERE employee_id = ? AND leave_date = ? AND leave_type = 'extra_day' AND status = 'approved'");
            $stmtExtra->execute([$user['id'], $today]);
            $isExtraDayApproved = (bool)$stmtExtra->fetch();

            if (isHoliday($today) && !$isExtraDayApproved) {
                jsonResponse(false, 'Today is a holiday.');
            }
            
            $activeLeave = isOnLeave($user['id'], $today);
            if ($activeLeave && $activeLeave['day_type'] === 'full') {
                jsonResponse(false, 'You are on leave today.');
            }

            // Determine if late (with a 15-minute grace period)
            $officeStart = $employee['office_start'] ?? OFFICE_START . ':00';
            $graceTime   = date('H:i:s', strtotime($officeStart) + 15 * 60);
            $isLate      = (date('H:i:s') > $graceTime) ? 1 : 0;

            $stmt = $db->prepare("
                INSERT INTO attendance (employee_id, attendance_date, login_time, status, is_late)
                VALUES (?, ?, ?, 'present', ?)
                ON DUPLICATE KEY UPDATE login_time = ?, is_late = ?
            ");
            $stmt->execute([$user['id'], $today, $now, $isLate, $now, $isLate]);
            jsonResponse(true, 'Login recorded successfully! ✅' . ($isLate ? ' (Late login noted)' : ''));

        // ── Start Lunch ────────────────────────
        case 'start_lunch':
            if ($step !== 'lunch_pending') jsonResponse(false, 'Cannot start lunch at this stage.');
            $db->prepare("UPDATE attendance SET lunch_start = ? WHERE employee_id = ? AND attendance_date = ?")
               ->execute([$now, $user['id'], $today]);
            jsonResponse(true, 'Lunch started! 🍽 Enjoy your meal.');

        // ── Skip Lunch ─────────────────────────
        case 'skip_lunch':
            if ($step !== 'lunch_pending') jsonResponse(false, 'Cannot skip lunch at this stage.');
            $db->prepare("UPDATE attendance SET lunch_skipped = 1 WHERE employee_id = ? AND attendance_date = ?")
               ->execute([$user['id'], $today]);
            jsonResponse(true, 'Lunch skipped. ⏭');

        // ── Back From Lunch ────────────────────
        case 'back_from_lunch':
            if ($step !== 'in_lunch') jsonResponse(false, 'Lunch not started.');
            $db->prepare("UPDATE attendance SET lunch_end = ? WHERE employee_id = ? AND attendance_date = ?")
               ->execute([$now, $user['id'], $today]);
            jsonResponse(true, 'Welcome back! Lunch marked complete. ✅');

        // ── Start Tea ──────────────────────────
        case 'start_tea':
            if ($step !== 'tea_pending') jsonResponse(false, 'Cannot start tea break at this stage.');
            $db->prepare("UPDATE attendance SET tea_start = ? WHERE employee_id = ? AND attendance_date = ?")
               ->execute([$now, $user['id'], $today]);
            jsonResponse(true, 'Tea break started! ☕ Enjoy!');

        // ── Skip Tea ───────────────────────────
        case 'skip_tea':
            if ($step !== 'tea_pending') jsonResponse(false, 'Cannot skip tea break at this stage.');
            $db->prepare("UPDATE attendance SET tea_skipped = 1 WHERE employee_id = ? AND attendance_date = ?")
               ->execute([$user['id'], $today]);
            jsonResponse(true, 'Tea break skipped. ⏭');

        // ── Back From Tea ──────────────────────
        case 'back_from_tea':
            if ($step !== 'in_tea') jsonResponse(false, 'Tea break not started.');
            $db->prepare("UPDATE attendance SET tea_end = ? WHERE employee_id = ? AND attendance_date = ?")
               ->execute([$now, $user['id'], $today]);
            jsonResponse(true, 'Welcome back from tea! ✅');

        // ── Start Short Break (Break 2) ────────
        case 'start_break2':
            if ($step !== 'break2_pending') jsonResponse(false, 'Cannot start short break at this stage.');
            if (time() > strtotime($attendance['login_time']) + 3600) {
                jsonResponse(false, 'Short break option has expired (1 hour limit from login).');
            }
            $db->prepare("UPDATE attendance SET break2_start = ? WHERE employee_id = ? AND attendance_date = ?")
               ->execute([$now, $user['id'], $today]);
            jsonResponse(true, 'Short break started! ☕ Enjoy!');

        // ── Skip Short Break ────────────────────
        case 'skip_break2':
            if ($step !== 'break2_pending') jsonResponse(false, 'Cannot skip short break at this stage.');
            if (time() > strtotime($attendance['login_time']) + 3600) {
                jsonResponse(false, 'Short break option has expired (1 hour limit from login).');
            }
            $db->prepare("UPDATE attendance SET break2_skipped = 1 WHERE employee_id = ? AND attendance_date = ?")
               ->execute([$user['id'], $today]);
            jsonResponse(true, 'Short break skipped. ⏭');

        // ── Back From Short Break ───────────────
        case 'back_from_break2':
            if ($step !== 'in_break2') jsonResponse(false, 'Short break not started.');
            $db->prepare("UPDATE attendance SET break2_end = ? WHERE employee_id = ? AND attendance_date = ?")
               ->execute([$now, $user['id'], $today]);
            jsonResponse(true, 'Welcome back from short break! ✅');

        // ── Logout ─────────────────────────────
        case 'do_logout':
            if ($step !== 'logout_pending') jsonResponse(false, 'Cannot logout at this stage.');

            // Load fresh attendance for calculation
            $a = getTodayAttendance($user['id']);
            $a['logout_time'] = $now;

            // Working hours
            $wh = calculateWorkingHours($a);

            // Overtime (after 7 PM)
            $officeEnd = $employee['office_end'] ?? OFFICE_END . ':00';
            $ot = 0.0;
            if (date('H:i:s') > $officeEnd) {
                $ot = round((strtotime($now) - strtotime(date('Y-m-d ') . $officeEnd)) / 3600, 2);
            }

            // Early logout?
            $earlyLogout = (date('H:i:s') < $officeEnd) ? 1 : 0;

            // Status check: Net working hour rules (Based on 9-hour shift / 8-hour net shift)
            $stmtLeave = $db->prepare("SELECT id FROM leaves WHERE employee_id = ? AND leave_date = ? AND day_type = 'half'");
            $stmtLeave->execute([$user['id'], $today]);
            $hasHalfDayLeave = (bool)$stmtLeave->fetch();

            if ($hasHalfDayLeave) {
                // For a half-day leave day, the employee must complete at least 4.5 hours to be marked present (or late)
                $status = ($wh < 4.5) ? 'absent' : (($a['is_late'] == 1) ? 'late' : 'present');
            } else {
                // Normal day rules:
                // - Less than 4.5 hours = absent
                // - 4.5 to 8.0 hours = half_day
                // - 8.0 hours or more = present / late
                $status = ($wh < 4.5) ? 'absent' : (($wh < 8.0) ? 'half_day' : (($a['is_late'] == 1) ? 'late' : 'present'));
            }

            $db->prepare("
                UPDATE attendance SET
                    logout_time = ?,
                    working_hours = ?,
                    overtime = ?,
                    early_logout = ?,
                    status = ?
                WHERE employee_id = ? AND attendance_date = ?
            ")->execute([$now, $wh, $ot, $earlyLogout, $status, $user['id'], $today]);

            // Check if today was an approved extra working day shift to grant Comp Off credit
            $stmtExtra = $db->prepare("SELECT id FROM leaves WHERE employee_id = ? AND leave_date = ? AND leave_type = 'extra_day' AND status = 'approved'");
            $stmtExtra->execute([$user['id'], $today]);
            $isExtraDayShift = (bool)$stmtExtra->fetch();

            $earnedCompOff = 0.0;
            if ($isExtraDayShift) {
                if ($wh >= 8.0) {
                    $earnedCompOff = 1.0;
                } elseif ($wh >= 4.5) {
                    $earnedCompOff = 0.5;
                }
                if ($earnedCompOff > 0) {
                    $db->prepare("UPDATE employees SET comp_off_balance = comp_off_balance + ? WHERE id = ?")
                       ->execute([$earnedCompOff, $user['id']]);
                }
            }

            $whStr = sprintf('%dh %02dm', floor($wh), round(($wh - floor($wh)) * 60));
            $msgCompOff = ($earnedCompOff > 0) ? " 🎉 Earned +{$earnedCompOff} Comp Off Credit!" : "";
            jsonResponse(true, "Logged out! 🚪 Working hours: {$whStr}" . ($ot > 0 ? " (+{$ot}h OT)" : '') . $msgCompOff);
    }

} catch (PDOException $e) {
    jsonResponse(false, 'Database error. Please try again.');
}
