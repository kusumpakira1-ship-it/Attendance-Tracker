<?php
// =============================================
// Manager — Employee Management
// =============================================
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

requireRole(['super_admin','manager']);

$db     = getDB();
$action = $_GET['action'] ?? 'list';
$msg    = '';
$error  = '';



$user     = currentUser();
$initials = substr(implode('', array_map(fn($w) => strtoupper($w[0] ?? ''), explode(' ', $user['name']))), 0, 2);

// ── Save / Update Employee or Change Password ────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (isset($_POST['action_change_password'])) {
            $id = (int)$_POST['id'];
            $email = strtolower(trim($_POST['email'] ?? ''));
            $newPass = trim($_POST['new_password'] ?? '');
            
            if (!$email) {
                $error = 'Email ID cannot be empty.';
            } else {
                try {
                    // Check if email already exists for another employee
                    $stmt = $db->prepare("SELECT id FROM employees WHERE email = ? AND id != ?");
                    $stmt->execute([$email, $id]);
                    if ($stmt->fetch()) {
                        $error = 'Email already exists.';
                    } else {
                        // Update email
                        $db->prepare("UPDATE employees SET email = ? WHERE id = ?")->execute([$email, $id]);
                        
                        // Update password only if provided
                        if ($newPass !== '') {
                            $db->prepare("UPDATE employees SET password = ? WHERE id = ?")
                               ->execute([password_hash($newPass, PASSWORD_DEFAULT), $id]);
                            $msg = "Email and Password updated successfully for " . htmlspecialchars($_POST['emp_name']) . ".";
                        } else {
                            $msg = "Email ID updated successfully for " . htmlspecialchars($_POST['emp_name']) . ".";
                        }
                    }
                } catch (PDOException $e) {
                    $error = "Database error updating credentials.";
                }
            }
            $action = $error ? 'change_password' : 'list';
    } else {
        $id       = (int)($_POST['id'] ?? 0);
        $name     = trim($_POST['name'] ?? '');
        $email    = strtolower(trim($_POST['email'] ?? ''));
        $phone    = trim($_POST['phone'] ?? '');
        $whatsapp = trim($_POST['whatsapp'] ?? '');
        $deptId   = (int)($_POST['department_id'] ?? 0);
        $desigId  = (int)($_POST['designation_id'] ?? 0);
        $role     = $_POST['role'] ?? 'employee';
        $wdays    = (int)($_POST['working_days'] ?? 5);
        $oStart   = $_POST['office_start'] ?? '10:00';
        $oEnd     = $_POST['office_end'] ?? '19:00';
        $lunchD   = (int)($_POST['lunch_duration'] ?? 40);
        $teaD     = (int)($_POST['tea_duration'] ?? 20);
        $joining  = $_POST['joining_date'] ?? null;
        $leaving  = $_POST['leaving_date'] ?: null;
        $newPass  = $_POST['password'] ?? '';

        $casualQuota = (int)($_POST['casual_leave_quota'] ?? 12);
        $sickQuota   = (int)($_POST['sick_leave_quota'] ?? 12);
        $compOffBal  = (float)($_POST['comp_off_balance'] ?? 0.0);

        if (!$name || !$email) {
            $error = 'Name and email are required.';
        } else {
            try {
                if ($id > 0) {
                    // Update
                    $sql    = "UPDATE employees SET name=?,email=?,phone=?,whatsapp=?,department_id=?,designation_id=?,
                               role=?,working_days=?,office_start=?,office_end=?,lunch_duration=?,tea_duration=?,
                               casual_leave_quota=?,sick_leave_quota=?,comp_off_balance=?,joining_date=?,leaving_date=? WHERE id=?";
                    $params = [$name,$email,$phone,$whatsapp,$deptId ?: null,$desigId ?: null,
                               $role,$wdays,"$oStart:00","$oEnd:00",$lunchD,$teaD,$casualQuota,$sickQuota,$compOffBal,
                               $joining ?: null,$leaving,$id];
                    $db->prepare($sql)->execute($params);
                    // Update password only if provided
                    if ($newPass) {
                        $db->prepare("UPDATE employees SET password=? WHERE id=?")
                           ->execute([password_hash($newPass, PASSWORD_DEFAULT), $id]);
                    }
                    $msg = "Employee updated successfully.";
                } else {
                    // Create
                    if (!$newPass) {
                        $error = 'Password is required for new employee.';
                    } else {
                        $hash = password_hash($newPass, PASSWORD_DEFAULT);
                        $db->prepare("INSERT INTO employees (name,email,password,phone,whatsapp,department_id,designation_id,
                                      role,working_days,office_start,office_end,lunch_duration,tea_duration,
                                      casual_leave_quota,sick_leave_quota,comp_off_balance,joining_date,leaving_date)
                                      VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)")
                           ->execute([$name,$email,$hash,$phone,$whatsapp,$deptId ?: null,$desigId ?: null,
                                      $role,$wdays,"$oStart:00","$oEnd:00",$lunchD,$teaD,$casualQuota,$sickQuota,$compOffBal,$joining ?: null,$leaving]);
                        $msg = "Employee <strong>" . htmlspecialchars($name) . "</strong> created. Email: <code>$email</code>";
                    }
                }
            } catch (PDOException $e) {
                $error = str_contains($e->getMessage(), 'Duplicate') ? 'Email already exists.' : 'Database error.';
            }
        }
        $action = $error ? $action : 'list';
    }
}

// ── Toggle Active ────────────────────────────
if ($action === 'toggle' && isset($_GET['id'])) {
    $tid = (int)$_GET['id'];
    $db->prepare("UPDATE employees SET is_active = NOT is_active WHERE id=?")->execute([$tid]);
    $msg = 'Employee status updated.';
    $action = 'list';
}

// ── Delete Employee ───────────────────────────
if ($action === 'delete' && isset($_GET['id'])) {
    $tid = (int)$_GET['id'];
    try {
        $db->prepare("DELETE FROM attendance WHERE employee_id=?")->execute([$tid]);
        $db->prepare("DELETE FROM leaves WHERE employee_id=?")->execute([$tid]);
        $db->prepare("DELETE FROM employees WHERE id=?")->execute([$tid]);
        $msg = 'Employee and all associated records deleted successfully.';
    } catch (PDOException $e) {
        $error = 'Database error deleting employee.';
    }
    $action = 'list';
}

$changePassEmp = null;
if ($action === 'change_password' && (isset($_GET['id']) || isset($_POST['id']))) {
    $targetId = (int)($_GET['id'] ?? $_POST['id']);
    $changePassEmp = getEmployee($targetId);
    if (!$changePassEmp) { $action = 'list'; $error = 'Employee not found.'; }
}

// ── Get edit target ───────────────────────────
$editEmp = null;
if ($action === 'edit' && isset($_GET['id'])) {
    $editEmp = getEmployee((int)$_GET['id']);
    if (!$editEmp) { $action = 'list'; $error = 'Employee not found.'; }
}

$employees = getAllEmployees(false, false);
$depts     = getDepartments();
$desigs    = getDesignations();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
  <title>Employees — SUNFRA</title>
  <link rel="stylesheet" href="<?= BASE_URL ?>/index.css">
  <style>
    .custom-select-container {
        position: relative;
        width: 100%;
    }
    .custom-select-trigger {
        display: flex;
        justify-content: space-between;
        align-items: center;
        padding: 8px 12px;
        background: #ffffff;
        border: 1px solid var(--border);
        border-radius: 8px;
        cursor: pointer;
        user-select: none;
        font-size: 0.95rem;
        height: 38px;
        box-sizing: border-box;
    }
    .custom-select-trigger::after {
        content: '▼';
        font-size: 0.7rem;
        color: var(--text-muted);
        margin-left: 8px;
    }
    .custom-select-menu {
        position: absolute;
        top: calc(100% + 4px);
        left: 0;
        right: 0;
        background: #ffffff;
        border: 1px solid var(--border);
        border-radius: 8px;
        box-shadow: 0 4px 12px rgba(0,0,0,0.1);
        z-index: 100;
        max-height: 200px;
        overflow-y: auto;
        display: none;
    }
    .custom-select-menu.open {
        display: block;
    }
    .custom-select-item {
        display: flex;
        justify-content: space-between;
        align-items: center;
        padding: 8px 12px;
        cursor: pointer;
        transition: background 0.2s;
        font-size: 0.9rem;
    }
    .custom-select-item:hover {
        background: #f3f4f6;
    }
    .custom-select-item-text {
        flex: 1;
        color: var(--text);
    }
    .custom-select-item-actions {
        display: flex;
        gap: 8px;
        opacity: 0.4;
        transition: opacity 0.2s;
    }
    .custom-select-item:hover .custom-select-item-actions {
        opacity: 1;
    }
    .custom-select-item-actions span {
        cursor: pointer;
        padding: 2px 6px;
        border-radius: 4px;
        font-size: 0.85rem;
        transition: background 0.2s;
    }
    .custom-select-item-actions span:hover {
        background: #e5e7eb;
    }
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
    <div class="nav-user"><div class="nav-avatar"><?= htmlspecialchars($initials) ?></div><span class="text-small font-bold"><?= htmlspecialchars($user['name']) ?></span></div>
    <a href="<?= BASE_URL ?>/logout.php" class="btn btn-ghost btn-sm">Logout</a>
    <button class="hamburger" onclick="document.getElementById('navLinks').classList.toggle('open')">☰</button>
  </div>
</nav>

<div class="page-wrap">
  <div class="flex-between mb-4">
    <div>
      <div class="page-title">👥 Employee Management</div>
      <div class="page-subtitle">Add, edit, or disable employees</div>
    </div>
    <?php if ($action === 'list'): ?>
    <a href="?action=add" class="btn btn-primary">+ Add Employee</a>
    <?php endif; ?>
  </div>

  <?php if ($msg): ?><div class="alert alert-success mb-4">✅ <?= $msg ?></div><?php endif; ?>
  <?php if ($error): ?><div class="alert alert-error mb-4">⚠️ <?= htmlspecialchars($error) ?></div><?php endif; ?>

  <?php if ($action === 'change_password' && $changePassEmp): ?>
  <!-- ── Change Credentials Form ─────────────────── -->
  <div class="card" style="max-width: 480px; margin: 0 auto;">
    <div class="card-header">
      <div class="card-title">🔑 Change Credentials for <?= htmlspecialchars($changePassEmp['name']) ?></div>
    </div>
    <div class="card-body">
      <form method="POST">
        <input type="hidden" name="action_change_password" value="1">
        <input type="hidden" name="id" value="<?= $changePassEmp['id'] ?>">
        <input type="hidden" name="emp_name" value="<?= htmlspecialchars($changePassEmp['name']) ?>">
        
        <div class="form-group mb-3">
          <label class="form-label">Email ID <span class="req">*</span></label>
          <input type="email" name="email" class="form-control" required value="<?= htmlspecialchars($changePassEmp['email']) ?>" placeholder="Enter email address">
        </div>

        <div class="form-group mb-4">
          <label class="form-label">New Password</label>
          <input type="text" name="new_password" class="form-control" placeholder="Leave blank to keep current password">
        </div>
        
        <div class="flex flex-gap-2">
          <button type="submit" class="btn btn-primary">💾 Update Credentials</button>
          <a href="?action=list" class="btn btn-ghost">Cancel</a>
        </div>
      </form>
    </div>
  </div>

  <?php elseif ($action === 'add' || $action === 'edit'): ?>
  <!-- ── Add / Edit Form ─────────────────── -->
  <div class="card">
    <div class="card-header">
      <div class="card-title"><?= $action === 'edit' ? '✏️ Edit Employee' : '➕ Add Employee' ?></div>
    </div>
    <div class="card-body">
    <form method="POST">
      <?php if ($editEmp): ?><input type="hidden" name="id" value="<?= $editEmp['id'] ?>"><?php endif; ?>
      <div class="form-grid">

        <div class="form-group">
          <label class="form-label">Full Name <span class="req">*</span></label>
          <input type="text" name="name" class="form-control" required
                 value="<?= htmlspecialchars($editEmp['name'] ?? '') ?>" placeholder="e.g. Kusum Pakira">
        </div>

        <div class="form-group">
          <label class="form-label">Office Email <span class="req">*</span></label>
          <input type="email" name="email" class="form-control" required
                 value="<?= htmlspecialchars($editEmp['email'] ?? '') ?>" placeholder="kusum@sunfra.com">
        </div>

        <div class="form-group">
          <label class="form-label">Password <?= $editEmp ? '(leave blank to keep)' : '<span class="req">*</span>' ?></label>
          <input type="text" name="password" class="form-control"
                 placeholder="<?= $editEmp ? 'Enter new password to change' : 'Set login password' ?>"
                 <?= !$editEmp ? 'required' : '' ?>>
          <div class="form-hint">Provide to employee privately</div>
        </div>

        <div class="form-group">
          <label class="form-label">Role</label>
          <select name="role" class="form-control">
            <?php foreach(['employee'=>'Employee','manager'=>'Manager','super_admin'=>'Super Admin'] as $v=>$l): ?>
            <option value="<?= $v ?>" <?= ($editEmp['role'] ?? 'employee') === $v ? 'selected' : '' ?>><?= $l ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="form-group">
          <label class="form-label">Department</label>
          <div class="flex flex-gap-2">
            <div class="custom-select-container" id="deptContainer" style="flex:1">
              <div class="custom-select-trigger" id="deptTrigger">
                <span id="deptSelectedText">— Select —</span>
              </div>
              <div class="custom-select-menu" id="deptMenu">
                <div class="custom-select-item" onclick="selectDept('', '— Select —')">
                  <div class="custom-select-item-text text-muted">— Select —</div>
                </div>
                <?php foreach ($depts as $d): ?>
                <div class="custom-select-item" data-id="<?= $d['id'] ?>" onclick="selectDept('<?= $d['id'] ?>', '<?= htmlspecialchars(addslashes($d['name'])) ?>')">
                  <div class="custom-select-item-text"><?= htmlspecialchars($d['name']) ?></div>
                  <div class="custom-select-item-actions" onclick="event.stopPropagation()">
                    <span onclick="editDeptItem('<?= $d['id'] ?>', event)" title="Edit">✏️</span>
                    <span onclick="deleteDeptItem('<?= $d['id'] ?>', event)" title="Delete">🗑️</span>
                  </div>
                </div>
                <?php endforeach; ?>
              </div>
              <input type="hidden" name="department_id" id="hiddenDeptId" value="<?= $editEmp['department_id'] ?? '' ?>">
            </div>
            <button type="button" class="btn btn-ghost font-bold text-lg" onclick="addNewDepartment()" title="Add new department" style="padding:0 12px; height:38px;">➕</button>
          </div>
        </div>

        <div class="form-group">
          <label class="form-label">Designation</label>
          <div class="flex flex-gap-2">
            <div class="custom-select-container" id="desigContainer" style="flex:1">
              <div class="custom-select-trigger" id="desigTrigger">
                <span id="desigSelectedText">— Select —</span>
              </div>
              <div class="custom-select-menu" id="desigMenu">
                <div class="custom-select-item" onclick="selectDesig('', '— Select —')">
                  <div class="custom-select-item-text text-muted">— Select —</div>
                </div>
                <?php foreach ($desigs as $d): ?>
                <div class="custom-select-item" data-id="<?= $d['id'] ?>" data-dept-id="<?= $d['department_id'] ?>" onclick="selectDesig('<?= $d['id'] ?>', '<?= htmlspecialchars(addslashes($d['name'])) ?>')">
                  <div class="custom-select-item-text"><?= htmlspecialchars($d['name']) ?></div>
                  <div class="custom-select-item-actions" onclick="event.stopPropagation()">
                    <span onclick="editDesigItem('<?= $d['id'] ?>', event)" title="Edit">✏️</span>
                    <span onclick="deleteDesigItem('<?= $d['id'] ?>', event)" title="Delete">🗑️</span>
                  </div>
                </div>
                <?php endforeach; ?>
              </div>
              <input type="hidden" name="designation_id" id="hiddenDesigId" value="<?= $editEmp['designation_id'] ?? '' ?>">
            </div>
            <button type="button" class="btn btn-ghost font-bold text-lg" onclick="addNewDesignation()" title="Add new designation" style="padding:0 12px; height:38px;">➕</button>
          </div>
        </div>

        <div class="form-group">
          <label class="form-label">Phone</label>
          <input type="tel" name="phone" class="form-control"
                 value="<?= htmlspecialchars($editEmp['phone'] ?? '') ?>" placeholder="10-digit mobile">
        </div>

        <div class="form-group">
          <label class="form-label">WhatsApp Number</label>
          <input type="tel" name="whatsapp" class="form-control"
                 value="<?= htmlspecialchars($editEmp['whatsapp'] ?? '') ?>" placeholder="10-digit">
        </div>

        <div class="form-group">
          <label class="form-label">Working Days / Week</label>
          <select name="working_days" class="form-control">
            <?php foreach([5=>'5 Days (Mon–Fri)',6=>'6 Days (Mon–Sat)',7=>'7 Days (All)'] as $v=>$l): ?>
            <option value="<?= $v ?>" <?= ($editEmp['working_days'] ?? 5) == $v ? 'selected' : '' ?>><?= $l ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="form-group">
          <label class="form-label">Office Start Time</label>
          <input type="time" name="office_start" class="form-control"
                 value="<?= substr($editEmp['office_start'] ?? '10:00:00', 0, 5) ?>">
        </div>

        <div class="form-group">
          <label class="form-label">Office End Time</label>
          <input type="time" name="office_end" class="form-control"
                 value="<?= substr($editEmp['office_end'] ?? '19:00:00', 0, 5) ?>">
        </div>

        <div class="form-group">
          <label class="form-label">Lunch Duration (min)</label>
          <input type="number" name="lunch_duration" class="form-control" min="10" max="120"
                 value="<?= (int)($editEmp['lunch_duration'] ?? 40) ?>">
        </div>

        <div class="form-group">
          <label class="form-label">Tea Break Duration (min)</label>
          <input type="number" name="tea_duration" class="form-control" min="5" max="60"
                 value="<?= (int)($editEmp['tea_duration'] ?? 20) ?>">
        </div>

        <div class="form-group">
          <label class="form-label">Casual Leave Quota (per year)</label>
          <input type="number" name="casual_leave_quota" class="form-control" min="0" max="60"
                 value="<?= (int)($editEmp['casual_leave_quota'] ?? 12) ?>">
        </div>

        <div class="form-group">
          <label class="form-label">Sick Leave Quota (per year)</label>
          <input type="number" name="sick_leave_quota" class="form-control" min="0" max="60"
                 value="<?= (int)($editEmp['sick_leave_quota'] ?? 12) ?>">
        </div>

        <div class="form-group">
          <label class="form-label">Comp Off Balance (days)</label>
          <input type="number" step="0.5" name="comp_off_balance" class="form-control" min="0" max="100"
                 value="<?= sprintf('%.1f', $editEmp['comp_off_balance'] ?? 0.0) ?>">
        </div>

        <div class="form-group">
          <label class="form-label">Joining Date</label>
          <input type="date" name="joining_date" class="form-control"
                 value="<?= htmlspecialchars($editEmp['joining_date'] ?? '') ?>">
        </div>

        <div class="form-group">
          <label class="form-label">Leaving Date <span class="text-xs text-muted">(if applicable)</span></label>
          <input type="date" name="leaving_date" class="form-control"
                 value="<?= htmlspecialchars($editEmp['leaving_date'] ?? '') ?>">
        </div>

      </div><!-- /form-grid -->

      <div class="flex flex-gap-2 mt-6">
        <button type="submit" class="btn btn-primary"><?= $action === 'edit' ? '💾 Save Changes' : '✅ Create Employee' ?></button>
        <a href="?action=list" class="btn btn-ghost">Cancel</a>
      </div>
    </form>
    </div>
  </div>

  <?php else: ?>
  <!-- ── Employees List ──────────────────── -->
  <div class="card">
    <div class="table-wrap">
    <table class="data-table">
      <thead>
        <tr>
          <th>#</th><th>Name</th><th>Email</th><th>Department</th><th>Designation</th>
          <th>Role</th><th>Quotas (CL/SL/CO)</th><th>Status</th><th>Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($employees as $i => $e): ?>
        <tr style="<?= !$e['is_active'] ? 'opacity:.5' : '' ?>">
          <td class="text-muted text-xs" style="white-space:nowrap"><?= $i + 1 ?></td>
          <td class="font-bold" style="white-space:nowrap"><?= htmlspecialchars($e['name']) ?></td>
          <td class="text-small" style="white-space:nowrap"><?= htmlspecialchars($e['email']) ?></td>
          <td class="text-small" style="white-space:nowrap"><?= htmlspecialchars($e['department_name'] ?? '—') ?></td>
          <td class="text-small" style="white-space:nowrap"><?= htmlspecialchars($e['designation_name'] ?? '—') ?></td>
          <td style="white-space:nowrap"><span class="badge <?= $e['role']==='super_admin'?'badge-danger':($e['role']==='manager'?'badge-primary':'badge-info') ?>">
            <?= ucfirst(str_replace('_',' ',$e['role'])) ?></span></td>
          <td class="text-small" style="white-space:nowrap">
            <span class="badge badge-warning" title="Casual Leave Quota">CL: <?= (int)($e['casual_leave_quota'] ?? 12) ?></span>
            <span class="badge badge-danger" title="Sick Leave Quota">SL: <?= (int)($e['sick_leave_quota'] ?? 12) ?></span>
            <span class="badge badge-info" title="Earned Comp Off Balance">CO: <?= sprintf('%.1f', $e['comp_off_balance'] ?? 0) ?></span>
          </td>
          <td style="white-space:nowrap"><span class="badge <?= $e['is_active']?'badge-success':'badge-locked' ?>">
            <?= $e['is_active']?'Active':'Disabled' ?></span></td>
          <td style="white-space:nowrap">
            <div style="display:flex;flex-direction:row;flex-wrap:nowrap;gap:4px;align-items:center">
              <a href="?action=edit&id=<?= $e['id'] ?>" class="btn btn-warning btn-sm" title="Edit Employee" style="padding:4px 8px;font-size:0.95rem">✏️</a>
              <a href="?action=change_password&id=<?= $e['id'] ?>" class="btn btn-primary btn-sm" title="Change Password / Email" style="padding:4px 8px;font-size:0.95rem">🔑</a>
              <a href="?action=delete&id=<?= $e['id'] ?>"
                 class="btn btn-danger btn-sm"
                 title="Delete Employee"
                 style="padding:4px 8px;font-size:0.95rem"
                 onclick="return confirm('Are you sure you want to delete <?= htmlspecialchars($e['name']) ?>? This will permanently delete all their historical attendance and leave data!')">
                🗑️
              </a>
            </div>
          </td>
        </tr>
        <?php endforeach; ?>
        <?php if (empty($employees)): ?>
        <tr><td colspan="8" class="text-center text-muted" style="padding:32px">No employees yet. <a href="?action=add">Add the first employee →</a></td></tr>
        <?php endif; ?>
      </tbody>
    </table>
    </div>
  </div>
  <?php endif; ?>

</div>
<script>
// Helper to escape single quotes for JS inline attributes safely
function escapeJSString(str) {
    return str.replace(/'/g, "\\'");
}

// All designation item elements cached
let cachedDesigItems = [];

// Toggle menus
const deptTrigger = document.getElementById('deptTrigger');
const deptMenu = document.getElementById('deptMenu');
const desigTrigger = document.getElementById('desigTrigger');
const desigMenu = document.getElementById('desigMenu');

if (deptTrigger && deptMenu) {
    deptTrigger.addEventListener('click', () => {
        deptMenu.classList.toggle('open');
        if (desigMenu) desigMenu.classList.remove('open');
    });
}
if (desigTrigger && desigMenu) {
    desigTrigger.addEventListener('click', () => {
        desigMenu.classList.toggle('open');
        if (deptMenu) deptMenu.classList.remove('open');
    });
}

// Close menus when clicking outside
document.addEventListener('click', (e) => {
    if (deptTrigger && !deptTrigger.contains(e.target) && !deptMenu.contains(e.target)) {
        deptMenu.classList.remove('open');
    }
    if (desigTrigger && !desigTrigger.contains(e.target) && !desigMenu.contains(e.target)) {
        desigMenu.classList.remove('open');
    }
});

document.addEventListener('DOMContentLoaded', () => {
    const desigMenu = document.getElementById('desigMenu');
    if (desigMenu) {
        // Cache all items except the default empty one (index 0)
        cachedDesigItems = Array.from(desigMenu.querySelectorAll('.custom-select-item')).slice(1);
    }
    
    // Initial display text setup
    setupInitialSelectionText();
});

function setupInitialSelectionText() {
    const hiddenDept = document.getElementById('hiddenDeptId');
    const hiddenDesig = document.getElementById('hiddenDesigId');
    
    if (hiddenDept && hiddenDept.value) {
        const deptItem = document.querySelector(`#deptMenu .custom-select-item[data-id="${hiddenDept.value}"]`);
        if (deptItem) {
            document.getElementById('deptSelectedText').textContent = deptItem.querySelector('.custom-select-item-text').textContent;
        }
    }
    if (hiddenDesig && hiddenDesig.value) {
        const desigItem = document.querySelector(`#desigMenu .custom-select-item[data-id="${hiddenDesig.value}"]`);
        if (desigItem) {
            document.getElementById('desigSelectedText').textContent = desigItem.querySelector('.custom-select-item-text').textContent;
        }
    }
    
    // Initial filter designations
    if (hiddenDept) {
        filterDesigItems(hiddenDept.value);
    }
}

function selectDept(id, name) {
    const hiddenDept = document.getElementById('hiddenDeptId');
    const triggerText = document.getElementById('deptSelectedText');
    const menu = document.getElementById('deptMenu');
    
    hiddenDept.value = id;
    triggerText.textContent = name;
    menu.classList.remove('open');
    
    filterDesigItems(id);
}

function filterDesigItems(deptId) {
    const desigMenu = document.getElementById('desigMenu');
    if (!desigMenu) return;
    
    // Clear and add back the default empty item
    const defaultItem = desigMenu.querySelector('.custom-select-item:not([data-id])');
    desigMenu.innerHTML = '';
    desigMenu.appendChild(defaultItem);
    
    let currentValid = false;
    const hiddenDesig = document.getElementById('hiddenDesigId');
    const desigText = document.getElementById('desigSelectedText');
    
    cachedDesigItems.forEach(item => {
        const itemDeptId = item.getAttribute('data-dept-id');
        if (deptId === '' || itemDeptId === deptId) {
            desigMenu.appendChild(item);
            if (item.getAttribute('data-id') === hiddenDesig.value) {
                currentValid = true;
            }
        }
    });
    
    if (!currentValid) {
        hiddenDesig.value = '';
        desigText.textContent = '— Select —';
    }
}

function selectDesig(id, name) {
    const hiddenDesig = document.getElementById('hiddenDesigId');
    const triggerText = document.getElementById('desigSelectedText');
    const menu = document.getElementById('desigMenu');
    
    hiddenDesig.value = id;
    triggerText.textContent = name;
    menu.classList.remove('open');
}

// Dynamic Add Department
function addNewDepartment() {
    const name = prompt("Enter new department name:");
    if (!name || !name.trim()) return;
    
    const formData = new FormData();
    formData.append('name', name.trim());
    
    fetch('<?= BASE_URL ?>/api/add_department.php', {
        method: 'POST',
        body: formData
    })
    .then(res => res.json())
    .then(data => {
        if (data.success) {
            const menu = document.getElementById('deptMenu');
            const safeName = escapeJSString(data.name);
            
            // Check if option already exists in DOM
            let item = menu.querySelector(`.custom-select-item[data-id="${data.id}"]`);
            if (!item) {
                item = document.createElement('div');
                item.className = 'custom-select-item';
                item.setAttribute('data-id', data.id);
                item.setAttribute('onclick', `selectDept('${data.id}', '${safeName}')`);
                item.innerHTML = `
                    <div class="custom-select-item-text">${data.name}</div>
                    <div class="custom-select-item-actions" onclick="event.stopPropagation()">
                        <span onclick="editDeptItem('${data.id}', event)" title="Edit">✏️</span>
                        <span onclick="deleteDeptItem('${data.id}', event)" title="Delete">🗑️</span>
                    </div>
                `;
                menu.appendChild(item);
            }
            
            selectDept(data.id, data.name);
            alert(data.message || "Department added successfully!");
        } else {
            alert("Error adding department: " + (data.message || "Unknown error"));
        }
    })
    .catch(err => console.error(err));
}

// Dynamic Edit Department
function editDeptItem(id, event) {
    event.stopPropagation();
    const item = document.querySelector(`#deptMenu .custom-select-item[data-id="${id}"]`);
    const nameEl = item.querySelector('.custom-select-item-text');
    const oldName = nameEl.textContent;
    
    const newName = prompt("Edit department name:", oldName);
    if (!newName || !newName.trim() || newName.trim() === oldName) return;
    
    const formData = new FormData();
    formData.append('id', id);
    formData.append('name', newName.trim());
    
    fetch('<?= BASE_URL ?>/api/edit_department.php', {
        method: 'POST',
        body: formData
    })
    .then(res => res.json())
    .then(data => {
        if (data.success) {
            nameEl.textContent = data.name;
            const safeName = escapeJSString(data.name);
            item.setAttribute('onclick', `selectDept('${id}', '${safeName}')`);
            
            // If currently selected, update trigger text
            const hiddenDept = document.getElementById('hiddenDeptId');
            if (hiddenDept.value == id) {
                document.getElementById('deptSelectedText').textContent = data.name;
            }
            alert("Department updated successfully!");
        } else {
            alert("Error: " + (data.message || "Unknown error"));
        }
    })
    .catch(err => console.error(err));
}

// Dynamic Delete Department
function deleteDeptItem(id, event) {
    event.stopPropagation();
    const item = document.querySelector(`#deptMenu .custom-select-item[data-id="${id}"]`);
    const name = item.querySelector('.custom-select-item-text').textContent;
    
    if (!confirm(`Are you sure you want to delete department "${name}"? All designations and employee associations will be cleared!`)) return;
    
    const formData = new FormData();
    formData.append('id', id);
    
    fetch('<?= BASE_URL ?>/api/delete_department.php', {
        method: 'POST',
        body: formData
    })
    .then(res => res.json())
    .then(data => {
        if (data.success) {
            // Remove designations of this department from cached cache
            cachedDesigItems = cachedDesigItems.filter(des => des.getAttribute('data-dept-id') != id);
            
            // Remove item from DOM
            item.remove();
            
            // Reset selection if currently selected
            const hiddenDept = document.getElementById('hiddenDeptId');
            if (hiddenDept.value == id) {
                selectDept('', '— Select —');
            }
            alert("Department deleted successfully!");
        } else {
            alert("Error: " + (data.message || "Unknown error"));
        }
    })
    .catch(err => console.error(err));
}

// Dynamic Add Designation
function addNewDesignation() {
    const hiddenDept = document.getElementById('hiddenDeptId');
    if (!hiddenDept || !hiddenDept.value) {
        alert("Please select a department first before adding a designation.");
        return;
    }
    
    const name = prompt("Enter new designation name:");
    if (!name || !name.trim()) return;
    
    const formData = new FormData();
    formData.append('name', name.trim());
    formData.append('department_id', hiddenDept.value);
    
    fetch('<?= BASE_URL ?>/api/add_designation.php', {
        method: 'POST',
        body: formData
    })
    .then(res => res.json())
    .then(data => {
        if (data.success) {
            const safeName = escapeJSString(data.name);
            
            // Check if option already exists in cache
            let item = cachedDesigItems.find(el => el.getAttribute('data-id') == data.id);
            if (!item) {
                item = document.createElement('div');
                item.className = 'custom-select-item';
                item.setAttribute('data-id', data.id);
                item.setAttribute('data-dept-id', hiddenDept.value);
                item.setAttribute('onclick', `selectDesig('${data.id}', '${safeName}')`);
                item.innerHTML = `
                    <div class="custom-select-item-text">${data.name}</div>
                    <div class="custom-select-item-actions" onclick="event.stopPropagation()">
                        <span onclick="editDesigItem('${data.id}', event)" title="Edit">✏️</span>
                        <span onclick="deleteDesigItem('${data.id}', event)" title="Delete">🗑️</span>
                    </div>
                `;
                cachedDesigItems.push(item);
            }
            
            // Refresh visible designations
            filterDesigItems(hiddenDept.value);
            
            selectDesig(data.id, data.name);
            alert(data.message || "Designation added successfully!");
        } else {
            alert("Error adding designation: " + (data.message || "Unknown error"));
        }
    })
    .catch(err => console.error(err));
}

// Dynamic Edit Designation
function editDesigItem(id, event) {
    event.stopPropagation();
    const item = cachedDesigItems.find(el => el.getAttribute('data-id') == id);
    const nameEl = item.querySelector('.custom-select-item-text');
    const oldName = nameEl.textContent;
    
    const newName = prompt("Edit designation name:", oldName);
    if (!newName || !newName.trim() || newName.trim() === oldName) return;
    
    const formData = new FormData();
    formData.append('id', id);
    formData.append('name', newName.trim());
    
    fetch('<?= BASE_URL ?>/api/edit_designation.php', {
        method: 'POST',
        body: formData
    })
    .then(res => res.json())
    .then(data => {
        if (data.success) {
            nameEl.textContent = data.name;
            const safeName = escapeJSString(data.name);
            item.setAttribute('onclick', `selectDesig('${id}', '${safeName}')`);
            
            // If currently selected, update trigger text
            const hiddenDesig = document.getElementById('hiddenDesigId');
            if (hiddenDesig.value == id) {
                document.getElementById('desigSelectedText').textContent = data.name;
            }
            alert("Designation updated successfully!");
        } else {
            alert("Error: " + (data.message || "Unknown error"));
        }
    })
    .catch(err => console.error(err));
}

// Dynamic Delete Designation
function deleteDesigItem(id, event) {
    event.stopPropagation();
    const item = cachedDesigItems.find(el => el.getAttribute('data-id') == id);
    const name = item.querySelector('.custom-select-item-text').textContent;
    
    if (!confirm(`Are you sure you want to delete designation "${name}"?`)) return;
    
    const formData = new FormData();
    formData.append('id', id);
    
    fetch('<?= BASE_URL ?>/api/delete_designation.php', {
        method: 'POST',
        body: formData
    })
    .then(res => res.json())
    .then(data => {
        if (data.success) {
            // Remove from cache
            cachedDesigItems = cachedDesigItems.filter(el => el.getAttribute('data-id') != id);
            // Remove from DOM
            item.remove();
            
            // Reset selection if currently selected
            const hiddenDesig = document.getElementById('hiddenDesigId');
            if (hiddenDesig.value == id) {
                selectDesig('', '— Select —');
            }
            alert("Designation deleted successfully!");
        } else {
            alert("Error: " + (data.message || "Unknown error"));
        }
    })
    .catch(err => console.error(err));
}
</script>
</body>
</html>
</body>
</html>
