<?php
// =============================================
// Employee Attendance Dashboard
// =============================================
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

requireRole('employee');

$user       = currentUser();
$employee   = getEmployee($user['id']);
$today      = date('Y-m-d');
$todayLabel = date('l, d M Y');
$dayOfWeek  = date('N'); // 1=Mon, 7=Sun

// ── Day Type Checks ──────────────────────────
$holiday    = isHoliday($today);
$leave      = isOnLeave($user['id'], $today);
$isWeekend  = (int)$dayOfWeek > (int)($employee['working_days'] ?? 5);

// ── Today's Attendance ───────────────────────
$attendance = getTodayAttendance($user['id']);
$step       = getCurrentStep($attendance);

// Initials for avatar
$initials = implode('', array_map(fn($w) => strtoupper($w[0] ?? ''), explode(' ', $user['name'])));
$initials = substr($initials, 0, 2);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>My Attendance — SUNFRA</title>
  <link rel="stylesheet" href="<?= BASE_URL ?>/index.css">
  <style>
    .time-live { font-size: 1.5rem; font-weight: 800; font-variant-numeric: tabular-nums; }
    .conn-line {
      width: 2px; height: 20px;
      background: var(--border);
      margin: 0 auto 0 31px;
    }
  </style>
</head>
<body>

<!-- ── Navbar ─────────────────────────────── -->
<nav class="navbar">
  <a href="<?= BASE_URL ?>/employee/dashboard.php" class="nav-brand">
    <div class="brand-icon">S</div>
    <div class="brand-text">
      <span class="brand-name">SUNFRA</span>
      <span class="brand-sub">Attendance</span>
    </div>
  </a>

  <div class="nav-links" id="navLinks">
    <a href="<?= BASE_URL ?>/employee/dashboard.php" class="nav-link active">📋 My Attendance</a>
    <a href="<?= BASE_URL ?>/employee/history.php"   class="nav-link">📅 History</a>
    <a href="<?= BASE_URL ?>/employee/leaves.php"    class="nav-link">🟡 Leaves</a>
    <a href="<?= BASE_URL ?>/employee/extra_work.php" class="nav-link">🔵 Comp Off</a>
  </div>

  <div class="nav-right">
    <div class="nav-user">
      <div class="nav-avatar"><?= htmlspecialchars($initials) ?></div>
      <span class="text-small font-bold"><?= htmlspecialchars($user['name']) ?></span>
    </div>
    <a href="<?= BASE_URL ?>/logout.php" class="btn btn-ghost btn-sm">Logout</a>
    <button class="hamburger" onclick="toggleNav()">☰</button>
  </div>
</nav>

<!-- ── Toast Container ────────────────────── -->
<div class="toast-container" id="toastContainer"></div>

<!-- ── Page ───────────────────────────────── -->
<div class="page-wrap narrow">

  <!-- Employee Profile Banner -->
  <div class="emp-banner">
    <div class="emp-avatar"><?= htmlspecialchars($initials) ?></div>
    <div class="emp-info">
      <div class="emp-name">👤 <?= htmlspecialchars($user['name']) ?></div>
      <div class="emp-dept"><?= htmlspecialchars($user['dept'] ?: 'Department') ?></div>
      <div class="emp-desig"><?= htmlspecialchars($user['desig'] ?: 'Designation') ?></div>
    </div>
    <div class="emp-date">
      <span class="date-big" id="liveClock">--:--</span>
      <span class="date-sub"><?= htmlspecialchars($todayLabel) ?></span>
    </div>
  </div>

  <?php if ($leave && $leave['day_type'] === 'half'): ?>
  <div class="alert alert-info mb-4" style="display:flex;align-items:center;gap:12px;background:#eff6ff;color:#1e40af;border:1px solid #bfdbfe;border-radius:10px;padding:12px 16px;">
    <span style="font-size:1.4rem">ℹ️</span>
    <div>
      <div class="font-bold text-small">Half-Day Leave Active Today</div>
      <div class="text-xs">You are expected to complete at least <strong>4.5 hours</strong> of work today.</div>
    </div>
  </div>
  <?php endif; ?>

  <!-- ── Day Status Cards ──────────────────── -->

  <?php if ($holiday): ?>
  <!-- HOLIDAY -->
  <div class="card">
    <div class="day-off-card">
      <div class="day-icon">🎉</div>
      <h2>Today is a Holiday!</h2>
      <p style="font-size:1.05rem;font-weight:600;color:var(--text);margin:8px 0 4px">
        <?= htmlspecialchars($holiday['name']) ?>
      </p>
      <p>No attendance required. Enjoy your day!</p>
    </div>
  </div>

  <?php elseif ($leave && $leave['day_type'] === 'full'): ?>
  <!-- ON LEAVE (FULL DAY) -->
  <div class="card">
    <div class="day-off-card">
      <div class="day-icon">🟡</div>
      <h2>You're on Leave Today</h2>
      <p style="font-size:1rem;font-weight:600;color:var(--text);margin:8px 0 4px">
        <?= ucfirst(htmlspecialchars($leave['leave_type'])) ?> Leave
        (Full day)
      </p>
      <p>No attendance required. Rest well!</p>
    </div>
  </div>

  <?php elseif ($isWeekend): ?>
  <!-- WEEKEND / NON-WORKING DAY -->
  <div class="card">
    <div class="day-off-card">
      <div class="day-icon">☀️</div>
      <h2>It's a Day Off!</h2>
      <p>Today is not a working day for you. Relax!</p>
    </div>
  </div>

  <?php else: ?>
  <!-- ATTENDANCE STEPS -->
  <div class="card" id="attendanceCard">
    <div class="card-header">
      <div class="card-title">📋 Today's Attendance</div>
      <?php if ($attendance): ?>
        <span class="badge badge-success">✅ In Progress</span>
      <?php else: ?>
        <span class="badge badge-warning">⭕ Not Started</span>
      <?php endif; ?>
    </div>

    <div class="attendance-steps" id="attendanceSteps">
      <?= renderSteps($attendance, $step, $employee) ?>
    </div>

    <?php if ($step === 'completed'): ?>
    <div class="completed-card">
      <div class="comp-icon">🎉</div>
      <h3>Attendance Completed!</h3>
      <p>Have a Nice Day!</p>
    </div>
    <?php endif; ?>
  </div>

  <?php if ($attendance && $step !== 'login'): ?>
  <!-- Today's Summary -->
  <div class="card mt-4">
    <div class="card-header">
      <div class="card-title">📊 Today's Summary</div>
    </div>
    <div class="card-body">
      <table class="data-table">
        <tbody>
          <tr><td class="text-muted">Login</td><td class="font-bold"><?= formatTime($attendance['login_time']) ?> <?= $attendance['is_late'] ? '<span class="badge badge-warning">Late</span>' : '' ?></td></tr>
          <tr><td class="text-muted">Lunch</td><td class="font-bold">
            <?php if ($attendance['lunch_skipped']): ?>
              <span class="badge badge-primary">⏭ Skipped</span>
            <?php elseif ($attendance['lunch_start'] && $attendance['lunch_end']): ?>
              <?= formatTime($attendance['lunch_start']) ?> → <?= formatTime($attendance['lunch_end']) ?>
            <?php elseif ($attendance['lunch_start']): ?>
              <span class="status-lunch status-dot">🍽 In Lunch</span>
            <?php else: ?>—<?php endif; ?>
          </td></tr>
          <tr><td class="text-muted">Tea Break</td><td class="font-bold">
            <?php if ($attendance['tea_skipped']): ?>
              <span class="badge badge-primary">⏭ Skipped</span>
            <?php elseif ($attendance['tea_start'] && $attendance['tea_end']): ?>
              <?= formatTime($attendance['tea_start']) ?> → <?= formatTime($attendance['tea_end']) ?>
            <?php elseif ($attendance['tea_start']): ?>
              <span class="status-tea status-dot">☕ On Break</span>
            <?php else: ?>—<?php endif; ?>
          </td></tr>
          <tr><td class="text-muted">Short Break</td><td class="font-bold">
            <?php 
              $loginUnix = !empty($attendance['login_time']) ? strtotime($attendance['login_time']) : 0;
              $isPastOneHour = ($loginUnix && (time() > $loginUnix + 3600));
            ?>
            <?php if ($attendance['break2_skipped']): ?>
              <span class="badge badge-primary">⏭ Skipped</span>
            <?php elseif ($attendance['break2_start'] && $attendance['break2_end']): ?>
              <?= formatTime($attendance['break2_start']) ?> → <?= formatTime($attendance['break2_end']) ?>
            <?php elseif ($attendance['break2_start']): ?>
              <span class="status-tea status-dot">☕ On Break</span>
            <?php elseif ($isPastOneHour): ?>
              <span class="badge badge-orange">Taken (+20 mins)</span>
            <?php else: ?>—<?php endif; ?>
          </td></tr>
          <tr><td class="text-muted">Logout</td><td class="font-bold"><?= formatTime($attendance['logout_time']) ?></td></tr>
          <?php if ($attendance && $attendance['login_time']): ?>
          <tr><td class="text-muted">Working Hours</td><td class="font-bold text-success">
            <?php 
              $calcAttendance = $attendance;
              if (empty($calcAttendance['logout_time'])) {
                  $calcAttendance['logout_time'] = date('Y-m-d H:i:s');
                  if ($calcAttendance['lunch_start'] && !$calcAttendance['lunch_end']) {
                      $calcAttendance['lunch_end'] = date('Y-m-d H:i:s');
                  }
                  if ($calcAttendance['tea_start'] && !$calcAttendance['tea_end']) {
                      $calcAttendance['tea_end'] = date('Y-m-d H:i:s');
                  }
                  if ($calcAttendance['break2_start'] && !$calcAttendance['break2_end']) {
                      $calcAttendance['break2_end'] = date('Y-m-d H:i:s');
                  }
              }
              $wh = calculateWorkingHours($calcAttendance); 
              printf('%dh %02dm', floor($wh), round(($wh - floor($wh)) * 60)); 
              if (empty($attendance['logout_time'])) {
                  echo ' <span class="text-muted text-xs font-normal">(running)</span>';
              }
            ?>
          </td></tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
  <?php endif; ?>

  <?php endif; // end attendance steps ?>

</div><!-- /page-wrap -->

<script>
// ── Live Clock ──────────────────────────────
function updateClock() {
  const now = new Date();
  const h   = String(now.getHours()).padStart(2, '0');
  const m   = String(now.getMinutes()).padStart(2, '0');
  const s   = String(now.getSeconds()).padStart(2, '0');
  const el  = document.getElementById('liveClock');
  if (el) el.textContent = `${h}:${m}:${s}`;
}
updateClock();
setInterval(updateClock, 1000);

// ── Nav Toggle ──────────────────────────────
function toggleNav() {
  document.getElementById('navLinks').classList.toggle('open');
}

// ── Toast ───────────────────────────────────
function showToast(msg, type = 'success') {
  const container = document.getElementById('toastContainer');
  const toast     = document.createElement('div');
  const icons     = { success: '✅', error: '❌', info: 'ℹ️' };
  toast.className = `toast ${type}`;
  toast.innerHTML = `<span>${icons[type] || ''}</span><span>${msg}</span>`;
  container.appendChild(toast);
  requestAnimationFrame(() => toast.classList.add('show'));
  setTimeout(() => {
    toast.classList.remove('show');
    setTimeout(() => toast.remove(), 300);
  }, 3500);
}

// ── Attendance Action ───────────────────────
function doAction(action) {
  const btn = event.currentTarget;
  btn.disabled = true;
  btn.style.opacity = '.6';

  fetch('<?= BASE_URL ?>/api/attendance.php', {
    method : 'POST',
    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
    body   : 'action=' + encodeURIComponent(action)
  })
  .then(r => r.json())
  .then(data => {
    if (data.success) {
      showToast(data.message, 'success');
      setTimeout(() => location.reload(), 1000);
    } else {
      showToast(data.message || 'Something went wrong.', 'error');
      btn.disabled = false;
      btn.style.opacity = '1';
    }
  })
  .catch(() => {
    showToast('Network error. Please try again.', 'error');
    btn.disabled = false;
    btn.style.opacity = '1';
  });
}
</script>
</body>
</html>

<?php
// ── Step Renderer ────────────────────────────
function renderSteps(?array $a, string $step, array $emp): string {
    ob_start();
    $lunchDur  = (int)($emp['lunch_duration'] ?? LUNCH_DURATION);
    $teaDur    = (int)($emp['tea_duration'] ?? TEA_DURATION);
    $break2Dur = (int)($emp['break2_duration'] ?? 15);

    // ──── LOGIN ────
    $loginDone = !empty($a['login_time']);
    $loginClass = $loginDone ? 'step-completed' : 'step-active';
    $loginIcon  = $loginDone ? '✅' : '⭕';
    echo "<div class='step-card $loginClass'>";
    echo "<div class='step-header'>";
    echo "<div class='step-icon-wrap'>$loginIcon</div>";
    echo "<div class='step-info'><div class='step-title'>Login</div>";
    if ($loginDone) {
        $isEarly = false;
        if ($a['login_time'] && $emp['office_start']) {
            $loginTimeStr = date('H:i:s', strtotime($a['login_time']));
            if ($loginTimeStr < $emp['office_start']) {
                $isEarly = true;
            }
        }
        echo "<div class='step-desc'>Recorded at " . htmlspecialchars(formatTime($a['login_time'])) . ($a['is_late'] ? ' &nbsp;<span class="badge badge-warning">Late</span>' : ($isEarly ? ' &nbsp;<span class="badge badge-success">Early</span>' : '')) . "</div>";
    }
    else echo "<div class='step-desc'>Start your workday</div>";
    echo "</div>";
    if ($loginDone) echo "<span class='badge badge-success'>✅ Completed</span>";
    else echo "<span class='badge badge-warning'>⭕ Pending</span>";
    echo "</div>";
    if (!$loginDone) {
        echo "<div class='step-actions'><button class='btn btn-success btn-lg' onclick='doAction(\"do_login\")'>🟢 Login</button></div>";
    }
    echo "</div>";

    // ──── SHORT BREAK (BREAK 2) ────
    $loginUnix = !empty($a['login_time']) ? strtotime($a['login_time']) : 0;
    $isPastOneHour = ($loginUnix && (time() > $loginUnix + 3600));

    $break2Done    = !empty($a['break2_end']) || !empty($a['break2_skipped']) || $isPastOneHour;
    $break2Started = !empty($a['break2_start']) && empty($a['break2_end']) && empty($a['break2_skipped']);
    $break2Locked  = !$loginDone;
    if ($break2Done)    $break2Class = 'step-completed';
    elseif ($break2Started) $break2Class = 'step-in-break';
    elseif ($break2Locked)  $break2Class = 'step-locked';
    else                 $break2Class = 'step-pending';

    if (!empty($a['break2_skipped'])) { $break2Icon = '⏭'; }
    elseif (!empty($a['break2_end'])) { $break2Icon = '✅'; }
    elseif ($isPastOneHour && empty($a['break2_start'])) { $break2Icon = '✅'; }
    elseif ($break2Started){ $break2Icon = '☕'; }
    elseif ($break2Locked) { $break2Icon = '🔒'; }
    else                   { $break2Icon = '⭕'; }

    echo "<div class='step-card $break2Class'>";
    echo "<div class='step-header'>";
    echo "<div class='step-icon-wrap'>$break2Icon</div>";
    echo "<div class='step-info'><div class='step-title'>Short Break</div>";
    if (!empty($a['break2_skipped']))
        echo "<div class='step-desc'>Skipped</div>";
    elseif (!empty($a['break2_end']))
        echo "<div class='step-desc'>" . htmlspecialchars(formatTime($a['break2_start'])) . " → " . htmlspecialchars(formatTime($a['break2_end'])) . "</div>";
    elseif ($isPastOneHour && empty($a['break2_start']))
        echo "<div class='step-desc'>Taken (+20 mins added to target)</div>";
    elseif ($break2Started)
        echo "<div class='step-desc'>Started at " . htmlspecialchars(formatTime($a['break2_start'])) . "</div>";
    else
        echo "<div class='step-desc'>Short Break (optional)</div>";
    echo "</div>";
    if (!empty($a['break2_skipped']))   echo "<span class='badge badge-primary'>⏭ Skipped</span>";
    elseif (!empty($a['break2_end']))    echo "<span class='badge badge-success'>✅ Completed</span>";
    elseif ($isPastOneHour && empty($a['break2_start'])) echo "<span class='badge badge-orange'>⚠️ Taken (+20m)</span>";
    elseif ($break2Started)             echo "<span class='badge badge-orange'>☕ On Break</span>";
    elseif ($break2Locked)              echo "<span class='badge badge-locked'>🔒 Locked</span>";
    else                                echo "<span class='badge badge-warning'>⭕ Pending</span>";
    echo "</div>";
    if (!$break2Locked && !$break2Done && !$break2Started && !$isPastOneHour) {
        echo "<div class='step-actions'>
            <button class='btn btn-warning' onclick='doAction(\"start_break2\")'>☕ Start Short Break</button>
            <button class='btn btn-ghost'  onclick='doAction(\"skip_break2\")'>⏭ Skip Short Break</button>
        </div>";
    }
    if ($break2Started) {
        echo "<div class='step-actions'><button class='btn btn-success' onclick='doAction(\"back_from_break2\")'>✅ Back From Short Break</button></div>";
    }
    echo "</div>";

    // ──── LUNCH ────
    $lunchDone    = !empty($a['lunch_end']) || !empty($a['lunch_skipped']);
    $lunchStarted = !empty($a['lunch_start']) && empty($a['lunch_end']) && empty($a['lunch_skipped']);
    $lunchLocked  = !$break2Done;
    if ($lunchDone) $lunchClass = 'step-completed';
    elseif ($lunchStarted) $lunchClass = 'step-in-break';
    elseif ($lunchLocked) $lunchClass = 'step-locked';
    else $lunchClass = 'step-pending';

    if (!empty($a['lunch_skipped'])) { $lunchIcon = '⏭'; }
    elseif ($lunchDone)   { $lunchIcon = '✅'; }
    elseif ($lunchStarted){ $lunchIcon = '🍽'; }
    elseif ($lunchLocked) { $lunchIcon = '🔒'; }
    else                  { $lunchIcon = '⭕'; }

    echo "<div class='step-card $lunchClass'>";
    echo "<div class='step-header'>";
    echo "<div class='step-icon-wrap'>$lunchIcon</div>";
    echo "<div class='step-info'><div class='step-title'>Lunch Break</div>";
    if (!empty($a['lunch_skipped']))
        echo "<div class='step-desc'>Skipped</div>";
    elseif ($lunchDone)
        echo "<div class='step-desc'>" . htmlspecialchars(formatTime($a['lunch_start'])) . " → " . htmlspecialchars(formatTime($a['lunch_end'])) . "</div>";
    elseif ($lunchStarted)
        echo "<div class='step-desc'>Started at " . htmlspecialchars(formatTime($a['lunch_start'])) . " ({$lunchDur} min allowed)</div>";
    else
        echo "<div class='step-desc'>{$lunchDur} min allowed</div>";
    echo "</div>";
    if (!empty($a['lunch_skipped']))   echo "<span class='badge badge-primary'>⏭ Skipped</span>";
    elseif ($lunchDone)                echo "<span class='badge badge-success'>✅ Completed</span>";
    elseif ($lunchStarted)             echo "<span class='badge badge-orange'>🍽 In Lunch</span>";
    elseif ($lunchLocked)              echo "<span class='badge badge-locked'>🔒 Locked</span>";
    else                               echo "<span class='badge badge-warning'>⭕ Pending</span>";
    echo "</div>";
    if (!$lunchLocked && !$lunchDone && !$lunchStarted) {
        echo "<div class='step-actions'>
            <button class='btn btn-warning' onclick='doAction(\"start_lunch\")'>🍽 Start Lunch</button>
            <button class='btn btn-ghost'  onclick='doAction(\"skip_lunch\")'>⏭ Skip Lunch</button>
        </div>";
    }
    if ($lunchStarted) {
        echo "<div class='step-actions'><button class='btn btn-success' onclick='doAction(\"back_from_lunch\")'>✅ Back From Lunch</button></div>";
    }
    echo "</div>";

    // ──── TEA ────
    $teaDone    = !empty($a['tea_end']) || !empty($a['tea_skipped']);
    $teaStarted = !empty($a['tea_start']) && empty($a['tea_end']) && empty($a['tea_skipped']);
    $teaLocked  = !$lunchDone;
    if ($teaDone)    $teaClass = 'step-completed';
    elseif ($teaStarted) $teaClass = 'step-in-break';
    elseif ($teaLocked)  $teaClass = 'step-locked';
    else             $teaClass = 'step-pending';

    if (!empty($a['tea_skipped'])) { $teaIcon = '⏭'; }
    elseif ($teaDone)   { $teaIcon = '✅'; }
    elseif ($teaStarted){ $teaIcon = '☕'; }
    elseif ($teaLocked) { $teaIcon = '🔒'; }
    else                { $teaIcon = '⭕'; }

    echo "<div class='step-card $teaClass'>";
    echo "<div class='step-header'>";
    echo "<div class='step-icon-wrap'>$teaIcon</div>";
    echo "<div class='step-info'><div class='step-title'>Tea Break</div>";
    if (!empty($a['tea_skipped']))
        echo "<div class='step-desc'>Skipped</div>";
    elseif ($teaDone)
        echo "<div class='step-desc'>" . htmlspecialchars(formatTime($a['tea_start'])) . " → " . htmlspecialchars(formatTime($a['tea_end'])) . "</div>";
    elseif ($teaStarted)
        echo "<div class='step-desc'>Started at " . htmlspecialchars(formatTime($a['tea_start'])) . " ({$teaDur} min allowed)</div>";
    else
        echo "<div class='step-desc'>{$teaDur} min allowed</div>";
    echo "</div>";
    if (!empty($a['tea_skipped']))   echo "<span class='badge badge-primary'>⏭ Skipped</span>";
    elseif ($teaDone)                echo "<span class='badge badge-success'>✅ Completed</span>";
    elseif ($teaStarted)             echo "<span class='badge badge-orange'>☕ On Break</span>";
    elseif ($teaLocked)              echo "<span class='badge badge-locked'>🔒 Locked</span>";
    else                             echo "<span class='badge badge-warning'>⭕ Pending</span>";
    echo "</div>";
    if (!$teaLocked && !$teaDone && !$teaStarted) {
        echo "<div class='step-actions'>
            <button class='btn btn-warning' onclick='doAction(\"start_tea\")'>☕ Start Tea Break</button>
            <button class='btn btn-ghost'  onclick='doAction(\"skip_tea\")'>⏭ Skip Tea Break</button>
        </div>";
    }
    if ($teaStarted) {
        echo "<div class='step-actions'><button class='btn btn-success' onclick='doAction(\"back_from_tea\")'>✅ Back From Tea Break</button></div>";
    }
    echo "</div>";



    // ──── LOGOUT ────
    $logoutDone   = !empty($a['logout_time']);
    $logoutLocked = !$teaDone;
    if ($logoutDone)   $logoutClass = 'step-completed';
    elseif ($logoutLocked) $logoutClass = 'step-locked';
    else               $logoutClass = 'step-pending';
    $logoutIcon = $logoutDone ? '✅' : ($logoutLocked ? '🔒' : '⭕');

    echo "<div class='step-card $logoutClass'>";
    echo "<div class='step-header'>";
    echo "<div class='step-icon-wrap'>$logoutIcon</div>";
    echo "<div class='step-info'><div class='step-title'>Logout</div>";
    if ($logoutDone)
        echo "<div class='step-desc'>Recorded at " . htmlspecialchars(formatTime($a['logout_time'])) . (!empty($a['early_logout']) ? " &nbsp;<span class='badge badge-warning'>Early</span>" : "") . "</div>";
    else
        echo "<div class='step-desc'>End your workday</div>";
    echo "</div>";
    if ($logoutDone)   echo "<span class='badge badge-success'>✅ Completed</span>";
    elseif ($logoutLocked) echo "<span class='badge badge-locked'>🔒 Locked</span>";
    else               echo "<span class='badge badge-warning'>⭕ Pending</span>";
    echo "</div>";
    if (!$logoutLocked && !$logoutDone) {
        echo "<div class='step-actions'><button class='btn btn-danger btn-lg' onclick='doAction(\"do_logout\")'>🚪 Logout</button></div>";
    }
    echo "</div>";

    return ob_get_clean();
}
