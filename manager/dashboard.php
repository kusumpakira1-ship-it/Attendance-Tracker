<?php
// =============================================
// Manager — Live Employee Attendance Dashboard
// =============================================
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

requireRole(['super_admin','manager']);

$user    = currentUser();
$today = $_GET['date'] ?? date('Y-m-d');
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $today)) {
    $today = date('Y-m-d');
}
$todayFmt = date('l, d M Y', strtotime($today));

$selectedEmpId = (int)($_GET['emp_id'] ?? 0);

// ── Fetch active employees for dropdown filter ──
$allActiveEmployees = getAllEmployees(true, true);

// ── Fetch employees with attendance for target date ──
$db   = getDB();
$sql = "
    SELECT e.id, e.name, e.role, e.office_start,
           d.name  AS dept,
           des.name AS desig,
           a.login_time, a.lunch_start, a.lunch_end, a.lunch_skipped,
           a.tea_start, a.tea_end, a.tea_skipped,
           a.break2_start, a.break2_end, a.break2_skipped,
           a.logout_time, a.status, a.is_late, a.working_hours, a.overtime,
           a.attendance_date,
           h.name AS holiday_name,
           l.leave_type
    FROM employees e
    LEFT JOIN departments  d   ON e.department_id  = d.id
    LEFT JOIN designations des ON e.designation_id = des.id
    LEFT JOIN attendance   a   ON a.employee_id = e.id AND a.attendance_date = :date1
    LEFT JOIN holidays     h   ON h.holiday_date = :date2
    LEFT JOIN leaves       l   ON l.employee_id = e.id AND l.leave_date = :date3
    WHERE e.is_active = 1 AND e.role = 'employee'
";

$params = [
    ':date1' => $today,
    ':date2' => $today,
    ':date3' => $today
];
if ($selectedEmpId > 0) {
    $sql .= " AND e.id = :empId";
    $params[':empId'] = $selectedEmpId;
}

$sql .= " ORDER BY e.name";

$rows = $db->prepare($sql);
$rows->execute($params);
$employees = $rows->fetchAll();

// ── Stats ──────────────────────────────────────
$stat = ['total'=>0,'present'=>0,'leave'=>0,'absent'=>0,'holiday'=>0,'wfh'=>0,'site'=>0];
foreach ($employees as $e) {
    $stat['total']++;
    $step = getCurrentStep($e);
    if ($e['holiday_name'] && !$e['login_time']) {
        $stat['holiday']++;
    } elseif ($e['leave_type'] && !$e['login_time']) {
        $stat['leave']++;
    } elseif ($e['status'] === 'wfh') {
        $stat['wfh']++;
        $stat['present']++;
    } elseif ($e['status'] === 'site_visit') {
        $stat['site']++;
        $stat['present']++;
    } elseif ($e['login_time']) {
        $stat['present']++;
    } else {
        $stat['absent']++;
    }
}

$initials = substr(implode('', array_map(fn($w) => strtoupper($w[0] ?? ''), explode(' ', $user['name']))), 0, 2);

// ── Nav helper ─────────────────────────────────
function navLink(string $href, string $label, string $current = ''): string {
    $active = str_contains($_SERVER['PHP_SELF'], $href) ? 'active' : '';
    return "<a href='/manager/$href' class='nav-link $active'>$label</a>";
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>Manager Dashboard — SUNFRA</title>
  <link rel="stylesheet" href="<?= BASE_URL ?>/index.css">
  <style>
    .refresh-bar { font-size:.78rem; color:var(--text-muted); display:flex; align-items:center; gap:6px; }
    .refresh-dot { width:8px;height:8px;border-radius:50%;background:var(--success);animation:pulse 2s infinite; }
    @keyframes pulse { 0%,100%{opacity:1} 50%{opacity:.4} }
    .emp-row-name { font-weight:600; }
    .emp-row-sub  { font-size:.75rem; color:var(--text-muted); }
    .time-col     { font-size:.8rem; font-variant-numeric:tabular-nums; }
  </style>
</head>
<body>

<nav class="navbar">
  <a href="<?= BASE_URL ?>/manager/dashboard.php" class="nav-brand">
    <div class="brand-icon">S</div>
    <div class="brand-text"><span class="brand-name">SUNFRA</span><span class="brand-sub">Manager</span></div>
  </a>
  <div class="nav-links" id="navLinks">
    <?= managerNav() ?>
  </div>
  <div class="nav-right">
    <div class="nav-user">
      <div class="nav-avatar"><?= htmlspecialchars($initials) ?></div>
      <span class="text-small font-bold"><?= htmlspecialchars($user['name']) ?></span>
    </div>
    <a href="<?= BASE_URL ?>/logout.php" class="btn btn-ghost btn-sm">Logout</a>
    <button class="hamburger" onclick="document.getElementById('navLinks').classList.toggle('open')">☰</button>
  </div>
</nav>

<div class="page-wrap">

  <div class="flex-between mb-4 flex-wrap" style="gap:12px">
    <div>
      <div class="page-title">🏠 Live Dashboard</div>
      <div class="page-subtitle"><?= $todayFmt ?></div>
    </div>
    <div class="flex flex-gap-2 flex-wrap">
      <div class="refresh-bar">
        <div class="refresh-dot"></div>
        <span id="lastRefresh">Live</span>
      </div>
      <a href="<?= BASE_URL ?>/manager/reports.php" class="btn btn-primary btn-sm">📊 Reports</a>
    </div>
  </div>

  <!-- Filters -->
  <div class="card filters-card mb-4 no-print">
    <div class="card-body">
      <form method="GET" class="flex flex-gap-3 flex-wrap">
        <div class="form-group" style="width:180px">
          <label class="form-label">Date</label>
          <input type="date" name="date" class="form-control" value="<?= htmlspecialchars($today) ?>">
        </div>
        <div class="form-group" style="flex:1;min-width:180px">
          <label class="form-label">Employee</label>
          <select name="emp_id" class="form-control">
            <option value="">All Employees</option>
            <?php foreach ($allActiveEmployees as $e): ?>
            <option value="<?= $e['id'] ?>" <?= $selectedEmpId==$e['id']?'selected':'' ?>><?= htmlspecialchars($e['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-group" style="align-self:flex-end">
          <button type="submit" class="btn btn-primary">🔍 Filter</button>
          <a href="<?= BASE_URL ?>/manager/dashboard.php" class="btn btn-ghost" style="margin-left:6px">Reset</a>
        </div>
      </form>
    </div>
  </div>

  <!-- Stats -->
  <div class="stats-grid">
    <div class="stat-card">
      <div class="stat-icon purple">👥</div>
      <div><div class="stat-value"><?= $stat['total'] ?></div><div class="stat-label">Total Employees</div></div>
    </div>
    <div class="stat-card">
      <div class="stat-icon green">✅</div>
      <div><div class="stat-value"><?= $stat['present'] ?></div><div class="stat-label">Present</div></div>
    </div>
    <div class="stat-card">
      <div class="stat-icon amber">🟡</div>
      <div><div class="stat-value"><?= $stat['leave'] ?></div><div class="stat-label">On Leave</div></div>
    </div>
    <div class="stat-card">
      <div class="stat-icon red">❌</div>
      <div><div class="stat-value"><?= $stat['absent'] ?></div><div class="stat-label">Absent</div></div>
    </div>
    <div class="stat-card">
      <div class="stat-icon blue">🏠</div>
      <div><div class="stat-value"><?= $stat['wfh'] ?></div><div class="stat-label">WFH</div></div>
    </div>
    <div class="stat-card">
      <div class="stat-icon orange">🚗</div>
      <div><div class="stat-value"><?= $stat['site'] ?></div><div class="stat-label">Site Visit</div></div>
    </div>
  </div>

  <!-- Live Table -->
  <div class="card">
    <div class="card-header">
      <div class="card-title">👥 Employee Status</div>
      <span class="badge badge-success">🟢 Auto updates every 60s</span>
    </div>
    <div class="table-wrap">
      <table class="data-table" id="liveTable">
        <thead>
          <tr>
            <th>#</th>
            <th>Employee</th>
            <th>Department</th>
            <th>Status</th>
            <th>Login</th>
            <th>Lunch</th>
            <th>Tea</th>
            <th>Short Break</th>
            <th>Logout</th>
            <th>Hours</th>
            <th>Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($employees as $i => $e):
            $step = getCurrentStep($e);

            // Determine display status
            if ($e['holiday_name'] && !$e['login_time']) {
                $statusLabel = '🎉 Holiday';
                $statusClass = 'status-holiday';
            } elseif ($e['leave_type'] && !$e['login_time']) {
                $statusLabel = '🟡 ' . ucfirst($e['leave_type']) . ' Leave';
                $statusClass = 'status-leave';
            } elseif ($e['status'] === 'wfh') {
                $statusLabel = '🏠 WFH';
                $statusClass = 'status-wfh';
            } elseif ($e['status'] === 'site_visit') {
                $statusLabel = '🚗 Site Visit';
                $statusClass = 'status-site';
            } else {
                $statusLabel = getManagerStatusLabel($step);
                $statusClass = getManagerStatusClass($step);
            }

            // Calculate live working hours for active shift
            $whStr = '—';
            if (!empty($e['login_time'])) {
                $calcRec = $e;
                if (empty($calcRec['logout_time'])) {
                    $calcRec['logout_time'] = date('Y-m-d H:i:s');
                    if (!empty($calcRec['lunch_start']) && empty($calcRec['lunch_end']))   $calcRec['lunch_end'] = date('Y-m-d H:i:s');
                    if (!empty($calcRec['tea_start']) && empty($calcRec['tea_end']))       $calcRec['tea_end'] = date('Y-m-d H:i:s');
                    if (!empty($calcRec['break2_start']) && empty($calcRec['break2_end'])) $calcRec['break2_end'] = date('Y-m-d H:i:s');
                }
                $liveWH = calculateWorkingHours($calcRec);
                if ($liveWH > 0) {
                    $whStr = sprintf('%dh %02dm', floor($liveWH), round(($liveWH - floor($liveWH)) * 60));
                    if (empty($e['logout_time'])) {
                        $whStr .= ' <span class="badge badge-success text-xs" style="font-size:0.7rem;padding:2px 5px">Live</span>';
                    }
                }
            }

            $isEarly = false;
            if ($e['login_time'] && $e['office_start']) {
                $loginTimeStr = date('H:i:s', strtotime($e['login_time']));
                if ($loginTimeStr < $e['office_start']) {
                    $isEarly = true;
                }
            }
          ?>
          <tr>
            <td class="text-muted text-xs"><?= $i + 1 ?></td>
            <td>
              <div class="emp-row-name"><?= htmlspecialchars($e['name']) ?></div>
              <div class="emp-row-sub"><?= htmlspecialchars($e['desig'] ?? '—') ?></div>
            </td>
            <td class="text-small"><?= htmlspecialchars($e['dept'] ?? '—') ?></td>
            <td><span class="status-dot <?= $statusClass ?>"><?= $statusLabel ?></span></td>
            <td class="time-col"><?= formatTime($e['login_time']) ?><?= $e['is_late'] ? ' <span class="badge badge-warning text-xs">Late</span>' : ($isEarly ? ' <span class="badge badge-success text-xs">Early</span>' : '') ?></td>
            <td class="time-col text-small">
              <?php if ($e['lunch_skipped']): ?>⏭
              <?php elseif ($e['lunch_end']): ?><?= formatTime($e['lunch_start']) ?>→<?= formatTime($e['lunch_end']) ?>
              <?php elseif ($e['lunch_start']): ?><span class="status-lunch status-dot">🍽 Lunch</span>
              <?php else: ?>—<?php endif; ?>
            </td>
            <td class="time-col text-small">
              <?php if ($e['tea_skipped']): ?>⏭
              <?php elseif ($e['tea_end']): ?><?= formatTime($e['tea_start']) ?>→<?= formatTime($e['tea_end']) ?>
              <?php elseif ($e['tea_start']): ?><span class="status-tea status-dot">☕ Tea</span>
              <?php else: ?>—<?php endif; ?>
            </td>
            <td class="time-col text-small">
              <?php if (isset($e['break2_skipped']) && $e['break2_skipped']): ?>⏭
              <?php elseif (isset($e['break2_end']) && $e['break2_end']): ?><?= formatTime($e['break2_start']) ?>→<?= formatTime($e['break2_end']) ?>
              <?php elseif (isset($e['break2_start']) && $e['break2_start']): ?><span class="status-tea status-dot">☕ Short Break</span>
              <?php else: ?>—<?php endif; ?>
            </td>
            <td class="time-col"><?= formatTime($e['logout_time']) ?></td>
            <td class="font-bold text-success"><?= $whStr ?></td>
            <td>
              <div class="flex flex-gap-2">
                <a href="<?= BASE_URL ?>/manager/corrections.php?emp=<?= $e['id'] ?>&date=<?= $today ?>" class="btn btn-ghost btn-sm" title="Edit attendance">✏️</a>
                <?php if (!$e['login_time'] && !$e['leave_type']): ?>
                <form method="POST" action="<?= BASE_URL ?>/api/manager_mark.php" style="display:inline">
                  <input type="hidden" name="emp_id" value="<?= $e['id'] ?>">
                  <input type="hidden" name="date"   value="<?= $today ?>">
                  <select name="mark_status" class="form-control" style="width:auto;padding:4px 8px;font-size:.78rem" onchange="this.form.submit()">
                    <option value="">Mark…</option>
                    <option value="wfh">🏠 WFH</option>
                    <option value="site_visit">🚗 Site Visit</option>
                    <option value="absent">❌ Absent</option>
                  </select>
                </form>
                <?php endif; ?>
              </div>
            </td>
          </tr>
          <?php endforeach; ?>
          <?php if (empty($employees)): ?>
          <tr><td colspan="10" class="text-center text-muted" style="padding:32px">No employees found.</td></tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>

</div>

<script>
// Auto-refresh every 60 seconds (only if viewing today's live data)
<?php if ($today === date('Y-m-d')): ?>
let countdown = 60;
setInterval(() => {
  countdown--;
  if (countdown <= 0) { location.reload(); }
  document.getElementById('lastRefresh').textContent = `Refreshes in ${countdown}s`;
}, 1000);
<?php else: ?>
document.getElementById('lastRefresh').style.display = 'none';
<?php endif; ?>
</script>
</body>
</html>
