<?php
// =============================================
// Manager — Leave Management
// =============================================
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

requireRole(['super_admin','manager']);

$db       = getDB();
$user     = currentUser();
$initials = substr(implode('', array_map(fn($w) => strtoupper($w[0] ?? ''), explode(' ', $user['name']))), 0, 2);
$msg = $error = '';

// ── Delete ───────────────────────────────────
if (isset($_GET['delete'])) {
    $db->prepare("DELETE FROM leaves WHERE id=?")->execute([(int)$_GET['delete']]);
    $msg = 'Leave record deleted.';
}

// ── Approve ──────────────────────────────────
if (isset($_GET['approve'])) {
    $db->prepare("UPDATE leaves SET status='approved' WHERE id=?")->execute([(int)$_GET['approve']]);
    $msg = 'Leave request approved successfully.';
}

// ── Reject ───────────────────────────────────
if (isset($_GET['reject'])) {
    $db->prepare("UPDATE leaves SET status='rejected' WHERE id=?")->execute([(int)$_GET['reject']]);
    $msg = 'Leave request rejected.';
}

// ── Filters ───────────────────────────────────
$month   = $_GET['month'] ?? date('Y-m');
$selDate = $_GET['date'] ?? '';
$empId   = (int)($_GET['emp_id'] ?? 0);
$deptId  = (int)($_GET['dept_id'] ?? 0);

if (!preg_match('/^\d{4}-\d{2}$/', $month)) $month = date('Y-m');
if ($selDate && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $selDate)) $selDate = '';

// Build query for approved leaves
$sql = "
    SELECT l.*, e.name AS emp_name, d.name AS dept
    FROM leaves l
    JOIN employees e ON e.id = l.employee_id
    LEFT JOIN departments d ON d.id = e.department_id
    WHERE l.status = 'approved'
";
$params = [];

if ($selDate) {
    $sql .= " AND l.leave_date = ?";
    $params[] = $selDate;
} else {
    $sql .= " AND DATE_FORMAT(l.leave_date,'%Y-%m') = ?";
    $params[] = $month;
}

if ($empId) {
    $sql .= " AND l.employee_id = ?";
    $params[] = $empId;
}
if ($deptId) {
    $sql .= " AND e.department_id = ?";
    $params[] = $deptId;
}

$sql .= " ORDER BY l.leave_date DESC";

$stmt = $db->prepare($sql);
$stmt->execute($params);
$leaves = $stmt->fetchAll();

// Fetch Pending Leaves
$pendingLeavesStmt = $db->query("
    SELECT l.*, e.name AS emp_name, d.name AS dept
    FROM leaves l
    JOIN employees e ON e.id = l.employee_id
    LEFT JOIN departments d ON d.id = e.department_id
    WHERE l.status = 'pending'
    ORDER BY l.leave_date ASC
");
$pendingLeaves = $pendingLeavesStmt->fetchAll();
$pendingCount = count($pendingLeaves);

$employees = getAllEmployees(true, true);
$depts     = getDepartments();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
  <title>Leaves — SUNFRA</title>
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
  <div class="page-title mb-1">🟡 Leave Applications & Records</div>
  <div class="text-muted mb-4">Review pending leave requisitions and inspect historical leaves by employee, department, or date.</div>

  <?php if ($msg): ?><div class="alert alert-success mb-4">✅ <?= $msg ?></div><?php endif; ?>
  <?php if ($error): ?><div class="alert alert-error mb-4">⚠️ <?= htmlspecialchars($error) ?></div><?php endif; ?>

  <div style="display:flex;flex-direction:column;gap:24px">
      
    <!-- Pending Applications -->
    <div class="card mb-2">
      <div class="card-header flex-between">
        <div class="card-title">📋 Pending Leave Applications</div>
        <span class="badge <?= $pendingCount > 0 ? 'badge-danger' : 'badge-success' ?>"><?= $pendingCount ?> Pending</span>
      </div>
      <div class="table-wrap">
        <table class="data-table">
          <thead>
            <tr>
              <th>Employee</th>
              <th>Department</th>
              <th>Date</th>
              <th>Type</th>
              <th>Day</th>
              <th>Notes</th>
              <th>Actions</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($pendingLeaves as $pl): ?>
            <tr>
              <td class="font-bold"><?= htmlspecialchars($pl['emp_name']) ?></td>
              <td class="text-small text-muted"><?= htmlspecialchars($pl['dept'] ?? '—') ?></td>
              <td class="font-bold"><?= date('d M Y', strtotime($pl['leave_date'])) ?><br>
                <span class="text-xs text-muted"><?= date('D', strtotime($pl['leave_date'])) ?></span></td>
              <td>
                <?php 
                  $lc = ['casual'=>'badge-warning','sick'=>'badge-danger','earned'=>'badge-success','comp_off'=>'badge-info','extra_day'=>'badge-primary']; 
                  $lbl = ['casual'=>'Casual','sick'=>'Sick','earned'=>'Earned','comp_off'=>'Comp Off','extra_day'=>'Working Extra Day'];
                ?>
                <span class="badge <?= $lc[$pl['leave_type']] ?? 'badge-locked' ?>"><?= $lbl[$pl['leave_type']] ?? ucfirst($pl['leave_type']) ?></span>
              </td>
              <td><span class="badge <?= $pl['day_type']==='half'?'badge-info':'badge-primary' ?>"><?= ucfirst($pl['day_type']) ?></span></td>
              <td class="text-small text-muted"><?= htmlspecialchars($pl['notes'] ?: '—') ?></td>
              <td>
                <a href="?approve=<?= $pl['id'] ?>&month=<?= $month ?>&emp_id=<?= $empId ?>&dept_id=<?= $deptId ?>&date=<?= $selDate ?>" class="btn btn-success btn-sm" title="Approve">✔️ Approve</a>
                <a href="?reject=<?= $pl['id'] ?>&month=<?= $month ?>&emp_id=<?= $empId ?>&dept_id=<?= $deptId ?>&date=<?= $selDate ?>" class="btn btn-danger btn-sm" title="Reject" style="margin-left:4px">❌ Reject</a>
              </td>
            </tr>
            <?php endforeach; ?>
            <?php if (empty($pendingLeaves)): ?>
            <tr><td colspan="7" class="text-center text-muted" style="padding:20px">No pending leave requests.</td></tr>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>

    <!-- Approved Record List & Filter Controls -->
    <div class="card">
      <div class="card-header">
        <div class="card-title">🔍 Search & Filter Approved Leaves</div>
      </div>
      <div class="card-body">
        <form method="GET" class="flex flex-wrap flex-gap-3" style="align-items:flex-end">
          <div class="form-group mb-0">
            <label class="form-label text-xs">Filter Month</label>
            <input type="month" name="month" value="<?= htmlspecialchars($month) ?>" class="form-control" style="width:160px">
          </div>
          <div class="form-group mb-0">
            <label class="form-label text-xs">Specific Date</label>
            <input type="date" name="date" value="<?= htmlspecialchars($selDate) ?>" class="form-control" style="width:160px">
          </div>
          <div class="form-group mb-0">
            <label class="form-label text-xs">Employee</label>
            <select name="emp_id" class="form-control" style="width:180px">
              <option value="">All Employees</option>
              <?php foreach ($employees as $e): ?>
              <option value="<?= $e['id'] ?>" <?= $empId === (int)$e['id'] ? 'selected' : '' ?>><?= htmlspecialchars($e['name']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="form-group mb-0">
            <label class="form-label text-xs">Department</label>
            <select name="dept_id" class="form-control" style="width:170px">
              <option value="">All Departments</option>
              <?php foreach ($depts as $d): ?>
              <option value="<?= $d['id'] ?>" <?= $deptId === (int)$d['id'] ? 'selected' : '' ?>><?= htmlspecialchars($d['name']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="flex flex-gap-2">
            <button type="submit" class="btn btn-primary btn-sm">Filter</button>
            <a href="<?= BASE_URL ?>/manager/leaves.php" class="btn btn-ghost btn-sm">Reset</a>
          </div>
        </form>
      </div>

      <div class="table-wrap">
        <table class="data-table">
          <thead>
            <tr>
              <th>Employee</th>
              <th>Department</th>
              <th>Date</th>
              <th>Type</th>
              <th>Day</th>
              <th>Notes</th>
              <th>Action</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($leaves as $l): ?>
            <tr>
              <td class="font-bold"><?= htmlspecialchars($l['emp_name']) ?></td>
              <td class="text-small text-muted"><?= htmlspecialchars($l['dept'] ?? '—') ?></td>
              <td class="font-bold"><?= date('d M Y', strtotime($l['leave_date'])) ?><br>
                <span class="text-xs text-muted"><?= date('D', strtotime($l['leave_date'])) ?></span></td>
              <td>
                <?php 
                  $lc = ['casual'=>'badge-warning','sick'=>'badge-danger','earned'=>'badge-success','comp_off'=>'badge-info','extra_day'=>'badge-primary']; 
                  $lbl = ['casual'=>'Casual','sick'=>'Sick','earned'=>'Earned','comp_off'=>'Comp Off','extra_day'=>'Working Extra Day'];
                ?>
                <span class="badge <?= $lc[$l['leave_type']] ?? 'badge-locked' ?>"><?= $lbl[$l['leave_type']] ?? ucfirst($l['leave_type']) ?></span>
              </td>
              <td><span class="badge <?= $l['day_type']==='half'?'badge-info':'badge-primary' ?>"><?= ucfirst($l['day_type']) ?></span></td>
              <td class="text-small text-muted"><?= htmlspecialchars($l['notes'] ?: '—') ?></td>
              <td><a href="?delete=<?= $l['id'] ?>&month=<?= $month ?>&emp_id=<?= $empId ?>&dept_id=<?= $deptId ?>&date=<?= $selDate ?>" class="btn btn-danger btn-sm"
                     onclick="return confirm('Delete this leave record?')">🗑️</a></td>
            </tr>
            <?php endforeach; ?>
            <?php if (empty($leaves)): ?>
            <tr><td colspan="7" class="text-center text-muted" style="padding:28px">No approved leaves found matching selected criteria.</td></tr>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>

  </div>
</div>
</body>
</html>
