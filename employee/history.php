<?php
// =============================================
// Employee — Attendance History
// =============================================
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

requireRole('employee');

$user = currentUser();

// Date filter (default: current month)
$month = $_GET['month'] ?? date('Y-m');
if (!preg_match('/^\d{4}-\d{2}$/', $month)) $month = date('Y-m');
[$yr, $mo] = explode('-', $month);

$db = getDB();

// 1. Get all attendance records for this employee in the selected month
$stmt = $db->prepare("SELECT a.*, e.office_start FROM attendance a JOIN employees e ON e.id = a.employee_id WHERE a.employee_id = ? AND DATE_FORMAT(a.attendance_date, '%Y-%m') = ?");
$stmt->execute([$user['id'], $month]);
$attRecords = [];
foreach ($stmt->fetchAll() as $r) {
    $attRecords[$r['attendance_date']] = $r;
}

// 2. Get all holidays in this month
$stmt = $db->prepare("SELECT * FROM holidays WHERE DATE_FORMAT(holiday_date, '%Y-%m') = ?");
$stmt->execute([$month]);
$holidays = [];
foreach ($stmt->fetchAll() as $h) {
    $holidays[$h['holiday_date']] = $h['name'];
}

// 3. Get all approved leaves for this employee in this month
$stmt = $db->prepare("SELECT * FROM leaves WHERE employee_id = ? AND DATE_FORMAT(leave_date, '%Y-%m') = ? AND status = 'approved'");
$stmt->execute([$user['id'], $month]);
$leaves = [];
foreach ($stmt->fetchAll() as $l) {
    $leaves[$l['leave_date']] = $l['leave_type'];
}

// 4. Generate all dates of the month up to today (or the end of the month if it's a past month)
$numDays = cal_days_in_month(CAL_GREGORIAN, (int)$mo, (int)$yr);
$endDay = ($month === date('Y-m')) ? (int)date('d') : $numDays;

$records = [];
for ($d = $endDay; $d >= 1; $d--) {
    $dateStr = sprintf('%04d-%02d-%02d', $yr, $mo, $d);
    
    // Skip future dates
    if ($dateStr > date('Y-m-d')) continue;
    
    if (isset($attRecords[$dateStr])) {
        $rec = $attRecords[$dateStr];
    } else {
        // No attendance record, determine status
        $status = 'absent';
        if (isset($holidays[$dateStr])) {
            $status = 'holiday';
        } elseif (isset($leaves[$dateStr])) {
            $status = 'leave';
        }
        
        $rec = [
            'attendance_date' => $dateStr,
            'status' => $status,
            'holiday_name' => $holidays[$dateStr] ?? null,
            'leave_type' => $leaves[$dateStr] ?? null,
            'login_time' => null,
            'lunch_start' => null,
            'lunch_end' => null,
            'lunch_skipped' => null,
            'tea_start' => null,
            'tea_end' => null,
            'tea_skipped' => null,
            'break2_start' => null,
            'break2_end' => null,
            'break2_skipped' => null,
            'logout_time' => null,
            'working_hours' => 0,
            'overtime' => 0,
            'is_late' => 0,
            'office_start' => $user['office_start'] ?? '10:00:00'
        ];
    }
    $records[] = $rec;
}

// Totals
$totPresent = 0; $totLate = 0; $totWH = 0; $totOT = 0;
foreach ($records as $r) {
    if (in_array($r['status'], ['present','late','wfh','site_visit','half_day'], true)) $totPresent++;
    if ($r['is_late']) $totLate++;
    $totWH += (float)$r['working_hours'];
    $totOT += (float)$r['overtime'];
}

$initials = substr(implode('', array_map(fn($w) => strtoupper($w[0] ?? ''), explode(' ', $user['name']))), 0, 2);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>My History — SUNFRA</title>
  <link rel="stylesheet" href="<?= BASE_URL ?>/index.css">
</head>
<body>

<nav class="navbar">
  <a href="<?= BASE_URL ?>/employee/dashboard.php" class="nav-brand">
    <div class="brand-icon">S</div>
    <div class="brand-text"><span class="brand-name">SUNFRA</span><span class="brand-sub">Attendance</span></div>
  </a>
  <div class="nav-links" id="navLinks">
    <a href="<?= BASE_URL ?>/employee/dashboard.php" class="nav-link">📋 My Attendance</a>
    <a href="<?= BASE_URL ?>/employee/history.php"   class="nav-link active">📅 History</a>
    <a href="<?= BASE_URL ?>/employee/leaves.php"    class="nav-link">🟡 Leaves</a>
    <a href="<?= BASE_URL ?>/employee/extra_work.php" class="nav-link">🔵 Comp Off</a>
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
      <div class="page-title">📅 Attendance History</div>
      <div class="page-subtitle"><?= date('F Y', mktime(0,0,0,(int)$mo,1,(int)$yr)) ?></div>
    </div>
    <form method="GET" class="flex flex-gap-2">
      <input type="month" name="month" value="<?= htmlspecialchars($month) ?>"
             class="form-control" style="width:180px" max="<?= date('Y-m') ?>">
      <button type="submit" class="btn btn-primary btn-sm">View</button>
    </form>
  </div>

  <!-- Summary Stats -->
  <div class="stats-grid" style="grid-template-columns:repeat(auto-fit,minmax(140px,1fr));margin-bottom:20px">
    <div class="stat-card">
      <div class="stat-icon green">✅</div>
      <div><div class="stat-value"><?= $totPresent ?></div><div class="stat-label">Days Present</div></div>
    </div>
    <div class="stat-card">
      <div class="stat-icon amber">⏰</div>
      <div><div class="stat-value"><?= $totLate ?></div><div class="stat-label">Late Logins</div></div>
    </div>
    <div class="stat-card">
      <div class="stat-icon purple">🕐</div>
      <div><div class="stat-value"><?= sprintf('%.1f', $totWH) ?>h</div><div class="stat-label">Total Hours</div></div>
    </div>
    <div class="stat-card">
      <div class="stat-icon orange">⚡</div>
      <div><div class="stat-value"><?= sprintf('%.1f', $totOT) ?>h</div><div class="stat-label">Overtime</div></div>
    </div>
  </div>

  <!-- Records Table -->
  <div class="card">
    <div class="card-header">
      <div class="card-title">Monthly Records</div>
      <span class="badge badge-primary"><?= count($records) ?> entries</span>
    </div>
    <div class="table-wrap">
      <table class="data-table">
        <thead>
          <tr>
            <th>Date</th>
            <th>Status</th>
            <th>Login</th>
            <th>Lunch</th>
            <th>Tea</th>
            <th>Short Break</th>
            <th>Logout</th>
            <th>Hours</th>
            <th>OT</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($records)): ?>
          <tr><td colspan="8" class="text-center text-muted" style="padding:32px">No records for this month.</td></tr>
          <?php else: ?>
          <?php foreach ($records as $r):
            $wh   = (float)$r['working_hours'];
            $whStr = $wh > 0 ? sprintf('%dh %02dm', floor($wh), round(($wh - floor($wh))*60)) : '—';
            $otStr = (float)$r['overtime'] > 0 ? sprintf('+%.1fh', $r['overtime']) : '—';
          ?>
          <tr>
            <td class="font-bold"><?= date('d M, D', strtotime($r['attendance_date'])) ?></td>
            <td>
              <?php
              $s = $r['status'];
              $cls = match($s) {
                'present'    => 'badge-success',
                'late'       => 'badge-warning',
                'absent'     => 'badge-danger',
                'holiday'    => 'badge-success',
                'leave'      => 'badge-warning',
                'site_visit' => 'badge-orange',
                'wfh'        => 'badge-primary',
                'half_day'   => 'badge-info',
                default      => 'badge-locked'
              };
              $labels = ['present'=>'Present','late'=>'Late','absent'=>'Absent','holiday'=>'Holiday',
                         'leave'=>'Leave','site_visit'=>'Site Visit','wfh'=>'WFH','half_day'=>'Half Day'];

              $isEarly = false;
              if ($r['login_time'] && $r['office_start']) {
                  $loginTimeStr = date('H:i:s', strtotime($r['login_time']));
                  if ($loginTimeStr < $r['office_start']) {
                      $isEarly = true;
                  }
              }
              ?>
              <span class="badge <?= $cls ?>"><?= $labels[$s] ?? ucfirst($s) ?></span>
              <?php if ($r['is_late']): ?><span class="badge badge-warning" style="margin-left:4px">Late</span><?php endif; ?>
              <?php if ($isEarly): ?><span class="badge badge-success" style="margin-left:4px">Early</span><?php endif; ?>
            </td>
            <td><?= formatTime($r['login_time']) ?></td>
            <td class="text-small">
              <?php if ($r['lunch_skipped']): ?>⏭ Skip
              <?php elseif ($r['lunch_start'] && $r['lunch_end']): ?>
                <?= formatTime($r['lunch_start']) ?><br>→<?= formatTime($r['lunch_end']) ?>
              <?php else: ?>—<?php endif; ?>
            </td>
            <td class="text-small">
              <?php if ($r['tea_skipped']): ?>⏭ Skip
              <?php elseif ($r['tea_start'] && $r['tea_end']): ?>
                <?= formatTime($r['tea_start']) ?><br>→<?= formatTime($r['tea_end']) ?>
              <?php else: ?>—<?php endif; ?>
            </td>
            <td class="text-small">
              <?php if (isset($r['break2_skipped']) && $r['break2_skipped']): ?>⏭ Skip
              <?php elseif (isset($r['break2_start']) && $r['break2_start'] && isset($r['break2_end']) && $r['break2_end']): ?>
                <?= formatTime($r['break2_start']) ?><br>→<?= formatTime($r['break2_end']) ?>
              <?php else: ?>—<?php endif; ?>
            </td>
            <td><?= formatTime($r['logout_time']) ?></td>
            <td class="font-bold text-success"><?= $whStr ?></td>
            <td class="text-warning font-bold"><?= $otStr ?></td>
          </tr>
          <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>
</body>
</html>
