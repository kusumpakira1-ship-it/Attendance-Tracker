<?php
// =============================================
// Employee — Leaves Request Portal
// =============================================
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

requireRole('employee');

$user = currentUser();
$db = getDB();
$msg = $error = '';

// Handle Leave Request POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $leaveDate = trim($_POST['leave_date'] ?? '');
    $leaveType = $_POST['leave_type'] ?? 'casual';
    $dayType   = $_POST['day_type'] ?? 'full';
    $notes     = trim($_POST['notes'] ?? '');

    if (!$leaveDate) {
        $error = 'Please select a leave date.';
    } else {
        try {
            // Check if there is already a leave record for this day (regardless of status)
            $stmt = $db->prepare("SELECT id FROM leaves WHERE employee_id = ? AND leave_date = ?");
            $stmt->execute([$user['id'], $leaveDate]);
            if ($stmt->fetch()) {
                $error = 'You have already applied/recorded a leave request for this date.';
            } else {
                $stmt = $db->prepare("
                    INSERT INTO leaves (employee_id, leave_date, leave_type, day_type, notes, status, created_by)
                    VALUES (?, ?, ?, ?, ?, 'pending', ?)
                ");
                $stmt->execute([$user['id'], $leaveDate, $leaveType, $dayType, $notes, $user['id']]);
                $msg = 'Leave request submitted successfully. Waiting for manager approval.';
            }
        } catch (PDOException $e) {
            $error = 'Database error submitting leave request.';
        }
    }
}

// Fetch all leave history for this employee
$stmt = $db->prepare("
    SELECT * FROM leaves
    WHERE employee_id = ?
    ORDER BY leave_date DESC
");
$stmt->execute([$user['id']]);
$leaves = $stmt->fetchAll();

$initials = substr(implode('', array_map(fn($w) => strtoupper($w[0] ?? ''), explode(' ', $user['name']))), 0, 2);
$balances = getEmployeeLeaveBalances($user['id']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
  <title>My Leaves — SUNFRA</title>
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
    <a href="<?= BASE_URL ?>/employee/leaves.php"    class="nav-link active">🟡 Leaves</a>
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
  <div class="page-title mb-4">🟡 My Leaves</div>
  
  <?php if ($msg): ?><div class="alert alert-success mb-4">✅ <?= $msg ?></div><?php endif; ?>
  <?php if ($error): ?><div class="alert alert-error mb-4">⚠️ <?= htmlspecialchars($error) ?></div><?php endif; ?>

  <!-- Leave Balances -->
  <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:16px;margin-bottom:24px">
    <div class="card" style="padding:16px;border-left:4px solid var(--warning)">
      <div class="text-small text-muted font-bold mb-1">🟡 Casual Leave (CL)</div>
      <div style="font-size:1.6rem;font-weight:700" class="<?= $balances['cl_rem'] < 0 ? 'text-danger' : '' ?>">
        <?= sprintf('%.1f', $balances['cl_rem']) ?> <span style="font-size:.9rem;font-weight:normal" class="text-muted">days remaining</span>
      </div>
      <div class="text-xs text-muted mt-1">Used: <?= sprintf('%.1f', $balances['cl_used']) ?> / Quota: <?= $balances['cl_total'] ?></div>
    </div>

    <div class="card" style="padding:16px;border-left:4px solid var(--danger)">
      <div class="text-small text-muted font-bold mb-1">🔴 Sick Leave (SL)</div>
      <div style="font-size:1.6rem;font-weight:700" class="<?= $balances['sl_rem'] < 0 ? 'text-danger' : '' ?>">
        <?= sprintf('%.1f', $balances['sl_rem']) ?> <span style="font-size:.9rem;font-weight:normal" class="text-muted">days remaining</span>
      </div>
      <div class="text-xs text-muted mt-1">Used: <?= sprintf('%.1f', $balances['sl_used']) ?> / Quota: <?= $balances['sl_total'] ?></div>
    </div>

    <div class="card" style="padding:16px;border-left:4px solid var(--info)">
      <div class="text-small text-muted font-bold mb-1">🔵 Comp Off Balance (CO)</div>
      <div style="font-size:1.6rem;font-weight:700">
        <?= sprintf('%.1f', $balances['co_balance']) ?> <span style="font-size:.9rem;font-weight:normal" class="text-muted">days available</span>
      </div>
      <div class="text-xs text-muted mt-1">Earned from Extra Working Days</div>
    </div>
  </div>

  <div style="display:grid;grid-template-columns:360px 1fr;gap:24px;align-items:start">
    
    <!-- Request Leave Form -->
    <div class="card" style="position:sticky;top:80px">
      <div class="card-header"><div class="card-title">➕ Request Leave / Extra Day Work</div></div>
      <div class="card-body">
        <form method="POST">
          <div class="form-group mb-3">
            <label class="form-label">Date <span class="req">*</span></label>
            <input type="date" name="leave_date" class="form-control" required value="<?= date('Y-m-d') ?>">
          </div>
          <div class="form-group mb-3">
            <label class="form-label">Type</label>
            <select name="leave_type" class="form-control">
              <option value="casual">Casual Leave (CL)</option>
              <option value="sick">Sick Leave (SL)</option>
              <option value="comp_off">Comp Off (CO)</option>
            </select>
          </div>
          <div class="form-group mb-3">
            <label class="form-label">Day Type</label>
            <select name="day_type" class="form-control">
              <option value="full">Full Day</option>
              <option value="half">Half Day</option>
            </select>
          </div>
          <div class="form-group mb-4">
            <label class="form-label">Reason / Notes</label>
            <textarea name="notes" class="form-control" rows="3" placeholder="Explain reason for leave or extra day work..." required></textarea>
          </div>
          <button type="submit" class="btn btn-warning btn-block">🟡 Submit Request</button>
        </form>
      </div>
    </div>

    <!-- Leave Requests History -->
    <div>
      <div class="card-title mb-3">My Leave Applications</div>
      <div class="card">
        <div class="table-wrap">
          <table class="data-table">
            <thead>
              <tr>
                <th>Date</th>
                <th>Type</th>
                <th>Day</th>
                <th>Reason / Notes</th>
                <th>Status</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($leaves as $l): ?>
              <tr>
                <td class="font-bold"><?= date('d M Y', strtotime($l['leave_date'])) ?><br>
                  <span class="text-xs text-muted"><?= date('D', strtotime($l['leave_date'])) ?></span></td>
                <td>
                  <?php 
                    $lc = [
                      'casual'    => 'badge-warning',
                      'sick'      => 'badge-danger',
                      'earned'    => 'badge-success',
                      'comp_off'  => 'badge-info',
                      'extra_day' => 'badge-primary'
                    ];
                    $lbl = [
                      'casual'    => 'Casual Leave',
                      'sick'      => 'Sick Leave',
                      'earned'    => 'Earned Leave',
                      'comp_off'  => 'Comp Off',
                      'extra_day' => 'Working Extra Day'
                    ];
                  ?>
                  <span class="badge <?= $lc[$l['leave_type']] ?? 'badge-locked' ?>"><?= $lbl[$l['leave_type']] ?? ucfirst($l['leave_type']) ?></span>
                </td>
                <td><span class="badge <?= $l['day_type']==='half'?'badge-info':'badge-primary' ?>"><?= ucfirst($l['day_type']) ?></span></td>
                <td class="text-small text-muted"><?= htmlspecialchars($l['notes'] ?: '—') ?></td>
                <td>
                  <?php 
                    $sc = ['pending'=>'badge-warning', 'approved'=>'badge-success', 'rejected'=>'badge-danger']; 
                  ?>
                  <span class="badge <?= $sc[$l['status']] ?? 'badge-locked' ?>"><?= ucfirst($l['status']) ?></span>
                </td>
              </tr>
              <?php endforeach; ?>
              <?php if (empty($leaves)): ?>
              <tr><td colspan="5" class="text-center text-muted" style="padding:28px">No leave applications yet.</td></tr>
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
