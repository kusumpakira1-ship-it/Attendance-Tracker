<?php
// =============================================
// Shared Utility Functions
// =============================================
require_once __DIR__ . '/db.php';

// ── Attendance ──────────────────────────────

function getTodayAttendance(int $employee_id): array|false {
    $db = getDB();
    $stmt = $db->prepare("SELECT * FROM attendance WHERE employee_id = ? AND attendance_date = CURDATE()");
    $stmt->execute([$employee_id]);
    return $stmt->fetch();
}

/**
 * Returns the current step of the attendance workflow.
 * Steps: login → lunch_pending → in_lunch → tea_pending → in_tea → logout_pending → completed
 */
function getCurrentStep(array|false $a): string {
    if (!$a || !$a['login_time'])                                                                    return 'login';
    
    $loginUnix = strtotime($a['login_time']);
    $isPastOneHour = (time() > $loginUnix + 3600);
    
    if (!$a['break2_start'] && !$a['break2_skipped'] && !$isPastOneHour)                            return 'break2_pending';
    if ($a['break2_start']  && !$a['break2_end'] && !$a['break2_skipped'])                            return 'in_break2';
    if (($a['break2_end'] || $a['break2_skipped'] || $isPastOneHour) && !$a['lunch_start'] && !$a['lunch_skipped']) return 'lunch_pending';
    if ($a['lunch_start']  && !$a['lunch_end'] && !$a['lunch_skipped'])                              return 'in_lunch';
    if (($a['lunch_end'] || $a['lunch_skipped']) && !$a['tea_start'] && !$a['tea_skipped'])          return 'tea_pending';
    if ($a['tea_start']   && !$a['tea_end'] && !$a['tea_skipped'])                                   return 'in_tea';
    if (($a['tea_end'] || $a['tea_skipped']) && !$a['logout_time'])                                  return 'logout_pending';
    if ($a['logout_time'])                                                                           return 'completed';
    return 'login';
}

function getManagerStatusLabel(string $step): string {
    return match($step) {
        'login'           => 'Not In',
        'lunch_pending'   => 'Working',
        'in_lunch'        => 'Lunch',
        'tea_pending'     => 'Working',
        'in_tea'          => 'Tea Break',
        'break2_pending'  => 'Working',
        'in_break2'       => 'Short Break',
        'logout_pending'  => 'Working',
        'completed'       => 'Left',
        default           => '—',
    };
}

function getManagerStatusClass(string $step): string {
    return match($step) {
        'login'          => 'status-notin',
        'lunch_pending'  => 'status-working',
        'in_lunch'       => 'status-lunch',
        'tea_pending'    => 'status-working',
        'in_tea'         => 'status-tea',
        'break2_pending' => 'status-working',
        'in_break2'      => 'status-tea',
        'logout_pending' => 'status-working',
        'completed'      => 'status-left',
        default          => '',
    };
}

function stripSeconds(?string $timeStr): int {
    if (!$timeStr) return 0;
    return strtotime(date('Y-m-d H:i:00', strtotime($timeStr)));
}

function calculateWorkingHours(array $a): float {
    if (!$a['login_time'] || !$a['logout_time']) return 0.0;
    
    $login  = stripSeconds($a['login_time']);
    $logout = stripSeconds($a['logout_time']);
    $total  = $logout - $login;
    
    if ($a['lunch_start'] && $a['lunch_end'] && !$a['lunch_skipped']) {
        $total -= stripSeconds($a['lunch_end']) - stripSeconds($a['lunch_start']);
    }
    if ($a['tea_start'] && $a['tea_end'] && !$a['tea_skipped']) {
        $total -= stripSeconds($a['tea_end']) - stripSeconds($a['tea_start']);
    }
    
    if (isset($a['break2_start']) && $a['break2_start'] && isset($a['break2_end']) && $a['break2_end'] && !$a['break2_skipped']) {
        $total -= stripSeconds($a['break2_end']) - stripSeconds($a['break2_start']);
    } elseif (empty($a['break2_skipped'])) {
        $loginUnix = strtotime($a['login_time']);
        if ($a['logout_time'] || (time() > $loginUnix + 3600)) {
            $total -= 1200; // Deduct 20 minutes
        }
    }
    
    return max(0.0, round($total / 3600, 2));
}

// ── Holidays / Leaves ───────────────────────

function isHoliday(string $date = null): array|false {
    $stmt = getDB()->prepare("SELECT * FROM holidays WHERE holiday_date = ?");
    $stmt->execute([$date ?? date('Y-m-d')]);
    return $stmt->fetch();
}

function isOnLeave(int $employee_id, string $date = null): array|false {
    $stmt = getDB()->prepare("SELECT * FROM leaves WHERE employee_id = ? AND leave_date = ? AND status = 'approved' AND leave_type != 'extra_day'");
    $stmt->execute([$employee_id, $date ?? date('Y-m-d')]);
    return $stmt->fetch();
}

// ── Employees ───────────────────────────────

function getEmployee(int $id): array|false {
    $stmt = getDB()->prepare("
        SELECT e.*, d.name AS department_name, des.name AS designation_name
        FROM employees e
        LEFT JOIN departments d   ON e.department_id  = d.id
        LEFT JOIN designations des ON e.designation_id = des.id
        WHERE e.id = ?
    ");
    $stmt->execute([$id]);
    return $stmt->fetch();
}

function getAllEmployees(bool $activeOnly = true, bool $employeesOnly = false): array {
    $db  = getDB();
    $sql = "SELECT e.*, d.name AS department_name, des.name AS designation_name
            FROM employees e
            LEFT JOIN departments d   ON e.department_id  = d.id
            LEFT JOIN designations des ON e.designation_id = des.id
            WHERE 1";
    if ($activeOnly)    $sql .= " AND e.is_active = 1";
    if ($employeesOnly) $sql .= " AND e.role = 'employee'";
    $sql .= " ORDER BY e.name";
    return $db->query($sql)->fetchAll();
}

function getDepartments(): array {
    return getDB()->query("SELECT * FROM departments ORDER BY name")->fetchAll();
}

function getDesignations(): array {
    return getDB()->query("SELECT * FROM designations ORDER BY name")->fetchAll();
}

// ── Formatting ──────────────────────────────

function formatTime(?string $dt): string {
    return $dt ? date('h:i A', strtotime($dt)) : '—';
}

function formatDuration(int $seconds): string {
    $h = (int)floor($seconds / 3600);
    $m = (int)floor(($seconds % 3600) / 60);
    return $h > 0 ? "{$h}h {$m}m" : "{$m}m";
}

function h(string $s): string {
    return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
}

// ── Response ────────────────────────────────

function jsonResponse(bool $ok, string $msg, array $data = []): never {
    header('Content-Type: application/json');
    echo json_encode(array_merge(['success' => $ok, 'message' => $msg], $data));
    exit;
}

// ── Leave Quotas & Balances ──────────────────

function getPendingLeavesCount(): int {
    $stmt = getDB()->query("SELECT COUNT(*) FROM leaves WHERE status = 'pending'");
    return (int)$stmt->fetchColumn();
}

function getEmployeeLeaveBalances(int $employee_id): array {
    $emp = getEmployee($employee_id);
    if (!$emp) return ['cl_total'=>12, 'cl_used'=>0.0, 'cl_rem'=>12.0, 'sl_total'=>12, 'sl_used'=>0.0, 'sl_rem'=>12.0, 'co_balance'=>0.0];

    $db = getDB();
    $stmt = $db->prepare("
        SELECT leave_type, day_type
        FROM leaves
        WHERE employee_id = ? AND status = 'approved'
    ");
    $stmt->execute([$employee_id]);
    $approvedLeaves = $stmt->fetchAll();

    $clUsed = 0.0;
    $slUsed = 0.0;
    $coUsed = 0.0;

    foreach ($approvedLeaves as $l) {
        $weight = ($l['day_type'] === 'half') ? 0.5 : 1.0;
        if ($l['leave_type'] === 'casual')       $clUsed += $weight;
        elseif ($l['leave_type'] === 'sick')     $slUsed += $weight;
        elseif ($l['leave_type'] === 'comp_off') $coUsed += $weight;
    }

    $clQuota = (int)($emp['casual_leave_quota'] ?? 12);
    $slQuota = (int)($emp['sick_leave_quota'] ?? 12);
    $coQuota = (float)($emp['comp_off_balance'] ?? 0.0);

    return [
        'cl_total'   => $clQuota,
        'cl_used'    => $clUsed,
        'cl_rem'     => (float)($clQuota - $clUsed),
        'sl_total'   => $slQuota,
        'sl_used'    => $slUsed,
        'sl_rem'     => (float)($slQuota - $slUsed),
        'co_balance' => (float)($coQuota - $coUsed)
    ];
}

// ── Manager Navbar Helper ────────────────────

function managerNav(): string {
    $pendingCount = getPendingLeavesCount();
    $badge = $pendingCount > 0 ? " <span class='badge badge-danger' style='margin-left:4px'>$pendingCount</span>" : "";
    
    $links = [
        'dashboard.php'   => '🏠 Dashboard',
        'employees.php'   => '👥 Employees',
        'holidays.php'    => '🎉 Holidays',
        'leaves.php'      => '🟡 Leaves' . $badge,
        'corrections.php' => '✏️ Corrections',
        'reports.php'     => '📊 Reports',
    ];
    $html = '';
    foreach ($links as $href => $label) {
        $cls = (str_contains($_SERVER['PHP_SELF'], $href)) ? 'active' : '';
        $html .= "<a href='" . BASE_URL . "/manager/$href' class='nav-link $cls'>$label</a>";
    }
    return $html;
}
