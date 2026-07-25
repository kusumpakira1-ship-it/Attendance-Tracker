<?php
// =============================================
// Manager — Attendance Corrections
// =============================================
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

requireRole(['super_admin','manager']);

$db      = getDB();
$user    = currentUser();
$initials = substr(implode('', array_map(fn($w) => strtoupper($w[0] ?? ''), explode(' ', $user['name']))), 0, 2);
$msg = $error = '';

// ── Filter ───────────────────────────────────
$empId = (int)($_GET['emp'] ?? 0);
$date  = $_GET['date'] ?? date('Y-m-d');
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) $date = date('Y-m-d');

// ── Save Correction ───────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aId      = (int)($_POST['attendance_id'] ?? 0);
    $empIdP   = (int)($_POST['employee_id'] ?? 0);
    $dateP    = $_POST['att_date'] ?? '';
    $fields   = ['login_time','lunch_start','lunch_end','tea_start','tea_end','logout_time'];
    $updates  = []; $params = [];

    foreach ($fields as $f) {
        if (isset($_POST[$f]) && $_POST[$f] !== '') {
            $updates[] = "$f = ?";
            $params[]  = date('Y-m-d H:i:s', strtotime("$dateP " . $_POST[$f]));
        } elseif (isset($_POST[$f . '_clear'])) {
            $updates[] = "$f = NULL";
        }
    }
    // Skips
    $updates[] = "lunch_skipped = ?"; $params[] = isset($_POST['lunch_skipped']) ? 1 : 0;
    $updates[] = "tea_skipped   = ?"; $params[] = isset($_POST['tea_skipped']) ? 1 : 0;
    // Status
    if (isset($_POST['status'])) { $updates[] = "status = ?"; $params[] = $_POST['status']; }

    if (!empty($updates) && $aId) {
        $params[] = $aId;
        try {
            $db->prepare("UPDATE attendance SET " . implode(', ', $updates) . " WHERE id=?")
               ->execute($params);
            // Recalculate working hours
            $a = $db->prepare("SELECT * FROM attendance WHERE id=?");
            $a->execute([$aId]);
            $aRow = $a->fetch();
            if ($aRow) {
                $wh = calculateWorkingHours($aRow);
                $db->prepare("UPDATE attendance SET working_hours=? WHERE id=?")->execute([$wh,$aId]);
            }
            // Audit log
            $db->prepare("INSERT INTO audit_log (attendance_id,employee_id,action,changed_by) VALUES (?,?,'correction',?)")
               ->execute([$aId,$empIdP,$user['id']]);
            $msg = 'Attendance corrected successfully. Audit log saved.';
        } catch (PDOException $e) {
            $error = 'Error saving correction.';
        }
    }
}

// ── Load attendance record ────────────────────
$record = null;
$empName = '';
if ($empId && $date) {
    $stmt = $db->prepare("
        SELECT a.*, e.name AS emp_name, e.office_start, e.office_end
        FROM attendance a
        JOIN employees e ON e.id = a.employee_id
        WHERE a.employee_id = ? AND a.attendance_date = ?
    ");
    $stmt->execute([$empId, $date]);
    $record = $stmt->fetch();
    if (!$record) {
        $emp = getEmployee($empId);
        $empName = $emp['name'] ?? '';
    } else {
        $empName = $record['emp_name'];
    }
}

// ── Recent audit log ─────────────────────────
$auditLog = $db->query("
    SELECT al.*, e.name AS emp_name, m.name AS manager_name
    FROM audit_log al
    JOIN employees e ON e.id = al.employee_id
    JOIN employees m ON m.id = al.changed_by
    ORDER BY al.changed_at DESC LIMIT 20
")->fetchAll();

$employees = getAllEmployees(true, true);

function timePart(?string $dt): string {
    return $dt ? date('H:i', strtotime($dt)) : '';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
  <title>Corrections — SUNFRA</title>
  <link rel="stylesheet" href="<?= BASE_URL ?>/index.css">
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
    <div class="nav-user"><div class="nav-avatar"><?= htmlspecialchars($initials) ?></div><span class="text-small font-bold"><?= htmlspecialchars($user['name']) ?></span></div>
    <a href="<?= BASE_URL ?>/logout.php" class="btn btn-ghost btn-sm">Logout</a>
    <button class="hamburger" onclick="document.getElementById('navLinks').classList.toggle('open')">☰</button>
  </div>
</nav>

<div class="page-wrap">
  <div class="page-title mb-4">✏️ Attendance Corrections</div>

  <?php if ($msg): ?><div class="alert alert-success mb-4">✅ <?= $msg ?></div><?php endif; ?>
  <?php if ($error): ?><div class="alert alert-error mb-4">⚠️ <?= htmlspecialchars($error) ?></div><?php endif; ?>

  <!-- Search Filter -->
  <div class="card mb-4">
    <div class="card-body">
      <form method="GET" class="flex flex-gap-3 flex-wrap">
        <div class="form-group" style="flex:1;min-width:200px">
          <label class="form-label">Employee</label>
          <select name="emp" class="form-control">
            <option value="">— Select Employee —</option>
            <?php foreach ($employees as $e): ?>
            <option value="<?= $e['id'] ?>" <?= $empId == $e['id'] ? 'selected' : '' ?>><?= htmlspecialchars($e['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-group" style="width:180px">
          <label class="form-label">Date</label>
          <input type="date" name="date" class="form-control" value="<?= htmlspecialchars($date) ?>" max="<?= date('Y-m-d') ?>">
        </div>
        <div class="form-group" style="align-self:flex-end">
          <button type="submit" class="btn btn-primary">🔍 Load Record</button>
        </div>
      </form>
    </div>
  </div>

  <?php if ($empId && $date): ?>
  <!-- Correction Form -->
  <div class="card mb-4">
    <div class="card-header">
      <div class="card-title">📝 Correct: <?= htmlspecialchars($empName) ?> — <?= date('d M Y', strtotime($date)) ?></div>
    </div>
    <div class="card-body">
      <?php if (!$record): ?>
      <div class="alert alert-warning mb-4">⚠️ No attendance record found for this date. Create one below:</div>
      <?php
        // Create blank attendance record
        try {
          $db->prepare("INSERT IGNORE INTO attendance (employee_id,attendance_date) VALUES (?,?)")
             ->execute([$empId,$date]);
          $stmt = $db->prepare("SELECT * FROM attendance WHERE employee_id=? AND attendance_date=?");
          $stmt->execute([$empId,$date]);
          $record = $stmt->fetch();
        } catch(PDOException $e) {}
      ?>
      <?php endif; ?>
      <?php if ($record): ?>
      <form method="POST">
        <input type="hidden" name="attendance_id" value="<?= $record['id'] ?>">
        <input type="hidden" name="employee_id"   value="<?= $empId ?>">
        <input type="hidden" name="att_date"      value="<?= htmlspecialchars($date) ?>">

        <div class="form-grid">
          <div class="form-group">
            <label class="form-label">Login Time</label>
            <input type="time" name="login_time" class="form-control" value="<?= timePart($record['login_time']) ?>">
          </div>
          <div class="form-group">
            <label class="form-label">Lunch Start</label>
            <input type="time" name="lunch_start" class="form-control" value="<?= timePart($record['lunch_start']) ?>">
          </div>
          <div class="form-group">
            <label class="form-label">Lunch End</label>
            <input type="time" name="lunch_end" class="form-control" value="<?= timePart($record['lunch_end']) ?>">
          </div>
          <div class="form-group">
            <label class="form-label">Tea Start</label>
            <input type="time" name="tea_start" class="form-control" value="<?= timePart($record['tea_start']) ?>">
          </div>
          <div class="form-group">
            <label class="form-label">Tea End</label>
            <input type="time" name="tea_end" class="form-control" value="<?= timePart($record['tea_end']) ?>">
          </div>
          <div class="form-group">
            <label class="form-label">Logout Time</label>
            <input type="time" name="logout_time" class="form-control" value="<?= timePart($record['logout_time']) ?>">
          </div>
          <div class="form-group">
            <label class="form-label">Status</label>
            <select name="status" class="form-control">
              <?php foreach(['present','late','absent','half_day','holiday','leave','site_visit','wfh'] as $s): ?>
              <option value="<?= $s ?>" <?= $record['status'] === $s ? 'selected' : '' ?>><?= ucfirst(str_replace('_',' ',$s)) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="form-group" style="justify-content:center;align-self:center;gap:16px;flex-direction:row;flex-wrap:wrap">
            <label style="display:flex;align-items:center;gap:6px;cursor:pointer">
              <input type="checkbox" name="lunch_skipped" <?= $record['lunch_skipped'] ? 'checked' : '' ?>>
              <span>Lunch Skipped</span>
            </label>
            <label style="display:flex;align-items:center;gap:6px;cursor:pointer">
              <input type="checkbox" name="tea_skipped" <?= $record['tea_skipped'] ? 'checked' : '' ?>>
              <span>Tea Skipped</span>
            </label>
          </div>
        </div>

        <div class="alert alert-info mt-4">
          ℹ️ All changes are recorded in the audit log with your name and timestamp.
        </div>

        <div class="flex flex-gap-2 mt-4">
          <button type="submit" class="btn btn-warning">💾 Save Correction</button>
          <a href="?emp=<?= $empId ?>&date=<?= $date ?>" class="btn btn-ghost">Reset</a>
        </div>
      </form>
      <?php endif; ?>
    </div>
  </div>
  <?php endif; ?>

  <!-- Audit Log -->
  <div class="card">
    <div class="card-header">
      <div class="card-title">📋 Recent Audit Log</div>
      <span class="badge badge-info">Last 20 corrections</span>
    </div>
    <div class="table-wrap">
      <table class="data-table">
        <thead><tr><th>Employee</th><th>Action</th><th>Corrected By</th><th>Date/Time</th></tr></thead>
        <tbody>
          <?php foreach ($auditLog as $log): ?>
          <tr>
            <td class="font-bold"><?= htmlspecialchars($log['emp_name']) ?></td>
            <td><span class="badge badge-warning"><?= htmlspecialchars(ucfirst($log['action'])) ?></span></td>
            <td><?= htmlspecialchars($log['manager_name']) ?></td>
            <td class="text-small text-muted"><?= date('d M Y h:i A', strtotime($log['changed_at'])) ?></td>
          </tr>
          <?php endforeach; ?>
          <?php if (empty($auditLog)): ?>
          <tr><td colspan="4" class="text-center text-muted" style="padding:24px">No corrections made yet.</td></tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>

</div>
</body>
</html>
