<?php
// =============================================
// Employee — Extra Working Day Portal
// =============================================
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

requireRole('employee');

$user = currentUser();
$db = getDB();
$msg = $error = '';
$today = date('Y-m-d');

// Handle Extra Working Day POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $targetDate = trim($_POST['work_date'] ?? $today);
    $notes      = trim($_POST['notes'] ?? 'Working on Holiday / Weekend for Comp Off');

    if (!$targetDate) {
        $error = 'Please select a date.';
    } else {
        try {
            // Check if already registered
            $stmt = $db->prepare("SELECT id FROM leaves WHERE employee_id = ? AND leave_date = ?");
            $stmt->execute([$user['id'], $targetDate]);
            $existing = $stmt->fetch();

            if ($existing) {
                // Update to extra_day approved
                $stmt = $db->prepare("UPDATE leaves SET leave_type = 'extra_day', status = 'approved', notes = ? WHERE id = ?");
                $stmt->execute([$notes, $existing['id']]);
            } else {
                // Insert approved extra_day record
                $stmt = $db->prepare("
                    INSERT INTO leaves (employee_id, leave_date, leave_type, day_type, notes, status, created_by)
                    VALUES (?, ?, 'extra_day', 'full', ?, 'approved', ?)
                ");
                $stmt->execute([$user['id'], $targetDate, $notes, $user['id']]);
            }

            if ($targetDate === $today) {
                header('Location: ' . BASE_URL . '/employee/dashboard.php?extra_work=1');
                exit;
            } else {
                $msg = 'Extra Working Day registered for ' . date('d M Y', strtotime($targetDate)) . '. You can check in on that day.';
            }
        } catch (PDOException $e) {
            $error = 'Error registering extra working day.';
        }
    }
}

// Fetch past extra working day logs
$stmt = $db->prepare("
    SELECT l.*, a.login_time, a.logout_time, a.working_hours
    FROM leaves l
    LEFT JOIN attendance a ON a.employee_id = l.employee_id AND a.attendance_date = l.leave_date
    WHERE l.employee_id = ? AND l.leave_type = 'extra_day'
    ORDER BY l.leave_date DESC
");
$stmt->execute([$user['id']]);
$extraLogs = $stmt->fetchAll();

$initials = substr(implode('', array_map(fn($w) => strtoupper($w[0] ?? ''), explode(' ', $user['name']))), 0, 2);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
  <title>Extra Working Day — SUNFRA</title>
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
    <a href="<?= BASE_URL ?>/employee/history.php"   class="nav-link">📅 History</a>
    <a href="<?= BASE_URL ?>/employee/leaves.php"    class="nav-link">🟡 Leaves</a>
    <a href="<?= BASE_URL ?>/employee/extra_work.php" class="nav-link active">🔵 Comp Off</a>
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
  <div class="page-title mb-2">⚡ Extra Working Day (Comp Off Accrual)</div>
  <div class="text-muted mb-4">Register shifts worked on holidays or non-working days to earn Comp Off credit.</div>

  <?php if ($msg): ?><div class="alert alert-success mb-4">✅ <?= $msg ?></div><?php endif; ?>
  <?php if ($error): ?><div class="alert alert-error mb-4">⚠️ <?= htmlspecialchars($error) ?></div><?php endif; ?>

  <div style="display:grid;grid-template-columns:360px 1fr;gap:24px;align-items:start">
    
    <!-- Activation Form -->
    <div class="card" style="position:sticky;top:80px">
      <div class="card-header"><div class="card-title">⚡ Activate Holiday / Weekend Shift</div></div>
      <div class="card-body">
        <form method="POST">
          <div class="form-group mb-3">
            <label class="form-label">Work Date <span class="req">*</span></label>
            <input type="date" name="work_date" class="form-control" required value="<?= $today ?>">
          </div>
          <div class="form-group mb-4">
            <label class="form-label">Note / Work Purpose</label>
            <textarea name="notes" class="form-control" rows="3" placeholder="Working on holiday for urgent project release..." required>Working on Holiday / Weekend for Comp Off</textarea>
          </div>
          <button type="submit" class="btn btn-primary btn-block">⚡ Activate & Go to Check-In</button>
        </form>
      </div>
    </div>

    <!-- History of Extra Work Days -->
    <div>
      <div class="card-title mb-3">My Extra Work Logs</div>
      <div class="card">
        <div class="table-wrap">
          <table class="data-table">
            <thead>
              <tr>
                <th>Date</th>
                <th>Work Hours</th>
                <th>Comp Off Earned</th>
                <th>Note</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($extraLogs as $el): ?>
              <?php 
                $wh = (float)($el['working_hours'] ?? 0);
                if ($wh >= 8.0) {
                    $earnedBadge = '<span class="badge badge-success">+1.0 Full Day Comp Off</span>';
                } elseif ($wh >= 4.5) {
                    $earnedBadge = '<span class="badge badge-info">+0.5 Half Day Comp Off</span>';
                } else {
                    $earnedBadge = '<span class="badge badge-warning">0.0 (Below 4.5h)</span>';
                }
              ?>
              <tr>
                <td class="font-bold"><?= date('d M Y', strtotime($el['leave_date'])) ?><br>
                  <span class="text-xs text-muted"><?= date('D', strtotime($el['leave_date'])) ?></span></td>
                <td><?= $wh > 0 ? sprintf('%.1fh', $wh) : '—' ?></td>
                <td><?= $earnedBadge ?></td>
                <td class="text-small text-muted"><?= htmlspecialchars($el['notes'] ?: '—') ?></td>
              </tr>
              <?php endforeach; ?>
              <?php if (empty($extraLogs)): ?>
              <tr><td colspan="4" class="text-center text-muted" style="padding:28px">No extra working day shifts logged yet.</td></tr>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>

  </div>
</div>
</body>
</html>
