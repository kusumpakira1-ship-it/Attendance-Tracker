<?php
// =============================================
// Manager — Reports
// =============================================
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

requireRole(['super_admin','manager']);

$db      = getDB();
$user    = currentUser();
$initials = substr(implode('', array_map(fn($w) => strtoupper($w[0] ?? ''), explode(' ', $user['name']))), 0, 2);

// ── Filters ──────────────────────────────────
$date  = $_GET['date'] ?? date('Y-m-d');
$empId  = (int)($_GET['emp_id'] ?? 0);
$deptId = (int)($_GET['dept_id'] ?? 0);
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) $date = date('Y-m-d');
$dateLabel = date('d F Y', strtotime($date));

// ── Query ─────────────────────────────────────
$sql = "
    SELECT
        e.id, e.name, e.working_days, e.office_start,
        d.name  AS dept,
        des.name AS desig,
        a.attendance_date,
        a.login_time, a.lunch_start, a.lunch_end, a.lunch_skipped,
        a.tea_start, a.tea_end, a.tea_skipped,
        a.break2_start, a.break2_end, a.break2_skipped, a.logout_time,
        a.status, a.is_late, a.early_logout, a.working_hours, a.overtime,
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
    ':date1' => $date,
    ':date2' => $date,
    ':date3' => $date
];
if ($empId)  { $sql .= " AND e.id = :empId";  $params[':empId']  = $empId; }
if ($deptId) { $sql .= " AND e.department_id = :deptId"; $params[':deptId'] = $deptId; }
$sql .= " ORDER BY e.name";

$stmt = $db->prepare($sql);
$stmt->execute($params);
$records = $stmt->fetchAll();

// ── Group by employee ─────────────────────────
$byEmp = [];
foreach ($records as $r) {
    $eid = $r['id'];
    if (!isset($byEmp[$eid])) {
        $byEmp[$eid] = [
            'name'=>$r['name'], 'dept'=>$r['dept'], 'desig'=>$r['desig'],
            'days'=>[], 'totPresent'=>0,'totLate'=>0,'totAbsent'=>0,
            'totWH'=>0.0,'totOT'=>0.0,
        ];
    }
    
    // Mock the date row so it always shows the row for the selected date
    $dayRecord = $r;
    $dayRecord['attendance_date'] = $date;
    
    // Determine status if they didn't log in
    if (!$dayRecord['login_time']) {
        if (!empty($dayRecord['status']) && in_array($dayRecord['status'], ['wfh', 'site_visit', 'present', 'late'])) {
            // Keep manager-assigned WFH, Site Visit, or Present status even without explicit login_time
        } elseif (!empty($dayRecord['holiday_name'])) {
            $dayRecord['status'] = 'holiday';
        } elseif (!empty($dayRecord['leave_type'])) {
            $dayRecord['status'] = 'leave';
        } else {
            $dayRecord['status'] = 'absent';
        }
    }
    
    $byEmp[$eid]['days'][] = $dayRecord;
    
    $s = $dayRecord['status'] ?? '';
    if (in_array($s, ['present', 'late', 'wfh', 'site_visit'])) {
        $byEmp[$eid]['totPresent']++;
    } elseif ($s === 'absent') {
        $byEmp[$eid]['totAbsent']++;
    }
    if ($dayRecord['is_late']) $byEmp[$eid]['totLate']++;
    $byEmp[$eid]['totWH'] += (float)$dayRecord['working_hours'];
    $byEmp[$eid]['totOT'] += (float)$dayRecord['overtime'];
}

$employees  = getAllEmployees(true, true);
$depts      = getDepartments();
$isPrint    = isset($_GET['print']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
  <title>Reports <?= htmlspecialchars($monthLabel) ?> — SUNFRA</title>
  <link rel="stylesheet" href="<?= BASE_URL ?>/index.css">
  <style>
    @media print {
      .navbar, .filters-card, .no-print, form { display:none!important; }
      .page-wrap { padding:0; }
      .emp-report { page-break-inside:avoid; margin-bottom:20px; }
    }
    .emp-report { margin-bottom:24px; }
    .emp-report-header { background:var(--primary-light); border-radius:var(--radius) var(--radius) 0 0; padding:12px 18px; display:flex; justify-content:space-between; align-items:center; border:1px solid var(--border); border-bottom:none; }
    .report-summary { display:grid; grid-template-columns:repeat(4,1fr); gap:2px; }
    .summary-cell { background:var(--bg); padding:10px 14px; text-align:center; }
    .summary-cell .val { font-size:1.1rem; font-weight:800; color:var(--text); }
    .summary-cell .lbl { font-size:.72rem; color:var(--text-muted); }
  </style>
</head>
<body>
<?php if (!$isPrint): ?>
<nav class="navbar">
  <a href="<?= BASE_URL ?>/manager/dashboard.php" class="nav-brand">
    <div class="brand-icon">S</div>
    <div class="brand-text"><span class="brand-name">SUNFRA</span><span class="brand-sub">Manager</span></div>
  </a>
  <div class="nav-links" id="navLinks">
    <?= managerNav() ?>
  </div>
  <div class="nav-right">
    <div class="nav-user"><div class="nav-avatar"><?= htmlspecialchars($initials) ?></div><span class="text-small font-bold"><?= htmlspecialchars($user['name']) ?></span></div>
    <a href="<?= BASE_URL ?>/logout.php" class="btn btn-ghost btn-sm">Logout</a>
    <button class="hamburger" onclick="document.getElementById('navLinks').classList.toggle('open')">☰</button>
  </div>
</nav>
<?php endif; ?>

<div class="page-wrap">

  <?php if ($isPrint): ?>
  <div style="text-align:center;margin-bottom:24px">
    <h1 style="font-size:1.4rem">SUNFRA — Attendance Report</h1>
    <p style="color:#64748b"><?= htmlspecialchars($dateLabel) ?> | Generated: <?= date('d M Y h:i A') ?></p>
    <hr style="margin:12px 0">
  </div>
  <?php else: ?>

  <div class="flex-between mb-4 flex-wrap" style="gap:12px">
    <div>
      <div class="page-title">📊 Reports</div>
      <div class="page-subtitle"><?= htmlspecialchars($dateLabel) ?></div>
    </div>
    <div class="flex flex-gap-2 no-print">
      <a href="?date=<?= $date ?>&emp_id=<?= $empId ?>&dept_id=<?= $deptId ?>&print=1"
         target="_blank" class="btn btn-warning">🖨️ Print / PDF</a>
    </div>
  </div>

  <!-- Filters -->
  <div class="card filters-card mb-4">
    <div class="card-body">
      <form method="GET" class="flex flex-gap-3 flex-wrap">
        <div class="form-group" style="width:180px">
          <label class="form-label">Date</label>
          <input type="date" name="date" class="form-control" value="<?= htmlspecialchars($date) ?>">
        </div>
        <div class="form-group" style="flex:1;min-width:180px">
          <label class="form-label">Employee</label>
          <select name="emp_id" class="form-control">
            <option value="">All Employees</option>
            <?php foreach ($employees as $e): ?>
            <option value="<?= $e['id'] ?>" <?= $empId==$e['id']?'selected':'' ?>><?= htmlspecialchars($e['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-group" style="flex:1;min-width:160px">
          <label class="form-label">Department</label>
          <select name="dept_id" class="form-control">
            <option value="">All Departments</option>
            <?php foreach ($depts as $d): ?>
            <option value="<?= $d['id'] ?>" <?= $deptId==$d['id']?'selected':'' ?>><?= htmlspecialchars($d['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-group" style="align-self:flex-end">
          <button type="submit" class="btn btn-primary">🔍 Filter</button>
          <a href="<?= BASE_URL ?>/manager/reports.php" class="btn btn-ghost" style="margin-left:6px">Reset</a>
        </div>
      </form>
    </div>
  </div>
  <?php endif; ?>

  <!-- Daily Reports Table -->
  <?php if (empty($byEmp)): ?>
  <div class="card"><div class="card-body text-center text-muted" style="padding:48px">No data found for selected filters.</div></div>
  <?php else: ?>
  <div class="card">
    <div class="table-wrap">
      <table class="data-table">
        <thead>
          <tr>
            <th>#</th>
            <th>Employee</th>
            <th>Department & Designation</th>
            <th>Status</th>
            <th>Login</th>
            <th>Lunch Break</th>
            <th>Tea Break</th>
            <th>Short Break</th>
            <th>Logout</th>
            <th>Working Hours</th>
            <th>Overtime</th>
          </tr>
        </thead>
        <tbody>
          <?php 
          $index = 1;
          foreach ($byEmp as $eid => $emp):
            $r = $emp['days'][0] ?? null;
            if (!$r) continue;
            
            $wh    = (float)$r['working_hours'];
            $whStr = $wh > 0 ? sprintf('%dh %02dm', floor($wh), round(($wh-floor($wh))*60)) : '—';
            $otStr = (float)$r['overtime'] > 0 ? sprintf('+%.1fh', $r['overtime']) : '—';
            $s     = $r['status'] ?? 'present';
            $cls   = match($s) {
              'late' => 'badge-warning', 'absent' => 'badge-danger',
              'holiday' => 'badge-success', 'leave' => 'badge-warning',
              'site_visit' => 'badge-orange', 'wfh' => 'badge-primary',
              'half_day' => 'badge-info', default => 'badge-success'
            };

            $isEarly = false;
            if ($r['login_time'] && $r['office_start']) {
                $loginTimeStr = date('H:i:s', strtotime($r['login_time']));
                if ($loginTimeStr < $r['office_start']) {
                    $isEarly = true;
                }
            }
          ?>
          <tr>
            <td class="text-muted text-xs"><?= $index++ ?></td>
            <td class="font-bold"><?= htmlspecialchars($emp['name']) ?></td>
            <td class="text-small">
              <span style="font-weight: 600;"><?= htmlspecialchars($emp['dept'] ?? '—') ?></span>
              <br>
              <span class="text-muted text-xs"><?= htmlspecialchars($emp['desig'] ?? '—') ?></span>
            </td>
            <td>
              <span class="badge <?= $cls ?>"><?= ucfirst(str_replace('_',' ',$s)) ?></span>
              <?php if ($r['is_late']): ?><span class="badge badge-warning">Late</span><?php endif; ?>
              <?php if ($isEarly): ?><span class="badge badge-success">Early</span><?php endif; ?>
            </td>
            <td class="time-col"><?= formatTime($r['login_time']) ?></td>
            <td class="text-xs">
              <?php if ($r['lunch_skipped']): ?>Skip
              <?php elseif ($r['lunch_start'] && $r['lunch_end']): ?><?= formatTime($r['lunch_start']) ?>–<?= formatTime($r['lunch_end']) ?>
              <?php else: ?>—<?php endif; ?>
            </td>
            <td class="text-xs">
              <?php if ($r['tea_skipped']): ?>Skip
              <?php elseif ($r['tea_start'] && $r['tea_end']): ?><?= formatTime($r['tea_start']) ?>–<?= formatTime($r['tea_end']) ?>
              <?php else: ?>—<?php endif; ?>
            </td>
            <td class="text-xs">
              <?php if (isset($r['break2_skipped']) && $r['break2_skipped']): ?>Skip
              <?php elseif (isset($r['break2_start']) && $r['break2_start'] && isset($r['break2_end']) && $r['break2_end']): ?><?= formatTime($r['break2_start']) ?>–<?= formatTime($r['break2_end']) ?>
              <?php else: ?>—<?php endif; ?>
            </td>
            <td class="time-col"><?= formatTime($r['logout_time']) ?></td>
            <td class="font-bold text-success"><?= $whStr ?></td>
            <td class="text-warning font-bold"><?= $otStr ?></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
  <?php endif; ?>

</div>
</body>
</html>
