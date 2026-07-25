<?php
// =============================================
// Manager — Holiday Management
// =============================================
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

requireRole(['super_admin','manager']);

$db     = getDB();
$user   = currentUser();
$initials = substr(implode('', array_map(fn($w) => strtoupper($w[0] ?? ''), explode(' ', $user['name']))), 0, 2);
$msg = $error = '';

// ── Delete ───────────────────────────────────
if (isset($_GET['delete'])) {
    $db->prepare("DELETE FROM holidays WHERE id=?")->execute([(int)$_GET['delete']]);
    header('Location: ' . BASE_URL . '/manager/holidays.php?deleted=1');
    exit;
}
if (isset($_GET['deleted'])) {
    $msg = 'Holiday deleted successfully.';
}

// ── Save ─────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id   = (int)($_POST['id'] ?? 0);
    $name = trim($_POST['name'] ?? '');
    $date = trim($_POST['holiday_date'] ?? '');
    $desc = trim($_POST['description'] ?? '');
    if (!$name || !$date) {
        $error = 'Holiday name and date are required.';
    } else {
        try {
            if ($id > 0) {
                $db->prepare("UPDATE holidays SET name=?,holiday_date=?,description=? WHERE id=?")
                   ->execute([$name,$date,$desc,$id]);
                $msg = 'Holiday updated.';
            } else {
                $db->prepare("INSERT INTO holidays (name,holiday_date,description) VALUES (?,?,?)")
                   ->execute([$name,$date,$desc]);
                $msg = 'Holiday added: ' . htmlspecialchars($name);
            }
        } catch (PDOException $e) {
            $error = str_contains($e->getMessage(),'Duplicate') ? 'A holiday already exists on that date.' : 'Error saving.';
        }
    }
}

// ── Fetch holidays ────────────────────────────
$holidays = $db->query("SELECT * FROM holidays ORDER BY holiday_date")->fetchAll();

// ── Edit target ───────────────────────────────
$editHol = null;
if (isset($_GET['edit'])) {
    $stmt = $db->prepare("SELECT * FROM holidays WHERE id=?");
    $stmt->execute([(int)$_GET['edit']]);
    $editHol = $stmt->fetch();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
  <title>Holidays — SUNFRA</title>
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
  <div class="page-title mb-4">🎉 Holiday Management</div>

  <?php if ($msg): ?><div class="alert alert-success mb-4">✅ <?= $msg ?></div><?php endif; ?>
  <?php if ($error): ?><div class="alert alert-error mb-4">⚠️ <?= htmlspecialchars($error) ?></div><?php endif; ?>

  <div style="display:grid;grid-template-columns:1fr 1fr;gap:24px">

    <!-- Add / Edit Form -->
    <div class="card">
      <div class="card-header">
        <div class="card-title"><?= $editHol ? '✏️ Edit Holiday' : '➕ Add Holiday' ?></div>
        <?php if ($editHol): ?><a href="<?= BASE_URL ?>/manager/holidays.php" class="btn btn-ghost btn-sm">Cancel</a><?php endif; ?>
      </div>
      <div class="card-body">
        <form method="POST">
          <?php if ($editHol): ?><input type="hidden" name="id" value="<?= $editHol['id'] ?>"><?php endif; ?>
          <div class="form-group mb-4">
            <label class="form-label">Holiday Name <span class="req">*</span></label>
            <input type="text" name="name" class="form-control" required
                   value="<?= htmlspecialchars($editHol['name'] ?? '') ?>" placeholder="e.g. Diwali">
          </div>
          <div class="form-group mb-4">
            <label class="form-label">Date <span class="req">*</span></label>
            <input type="date" name="holiday_date" class="form-control" required
                   value="<?= htmlspecialchars($editHol['holiday_date'] ?? '') ?>">
          </div>
          <div class="form-group mb-4">
            <label class="form-label">Description <span class="text-xs text-muted">(optional)</span></label>
            <input type="text" name="description" class="form-control"
                   value="<?= htmlspecialchars($editHol['description'] ?? '') ?>" placeholder="National holiday">
          </div>
          <button type="submit" class="btn btn-primary btn-block"><?= $editHol ? '💾 Update Holiday' : '➕ Add Holiday' ?></button>
        </form>
      </div>
    </div>

    <!-- Holidays List -->
    <div class="card">
      <div class="card-header">
        <div class="card-title">📅 All Holidays</div>
        <span class="badge badge-primary"><?= count($holidays) ?> total</span>
      </div>
      <div class="table-wrap" style="max-height:500px;overflow-y:auto">
        <table class="data-table">
          <thead><tr><th>Date</th><th>Name</th><th>Actions</th></tr></thead>
          <tbody>
            <?php foreach ($holidays as $h):
              $isPast = $h['holiday_date'] < date('Y-m-d');
            ?>
            <tr style="<?= $isPast ? 'opacity:.55' : '' ?>">
              <td class="font-bold text-small"><?= date('d M Y', strtotime($h['holiday_date'])) ?><br>
                <span class="text-xs text-muted"><?= date('l', strtotime($h['holiday_date'])) ?></span>
              </td>
              <td>
                <span class="font-bold"><?= htmlspecialchars($h['name']) ?></span>
                <?php if ($h['description']): ?><br><span class="text-xs text-muted"><?= htmlspecialchars($h['description']) ?></span><?php endif; ?>
              </td>
              <td>
                <div class="flex flex-gap-2">
                  <a href="?edit=<?= $h['id'] ?>" class="btn btn-ghost btn-sm">✏️</a>
                  <a href="?delete=<?= $h['id'] ?>" class="btn btn-danger btn-sm" onclick="return confirm('Delete this holiday?')">🗑️</a>
                </div>
              </td>
            </tr>
            <?php endforeach; ?>
            <?php if (empty($holidays)): ?>
            <tr><td colspan="3" class="text-center text-muted" style="padding:24px">No holidays added yet.</td></tr>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>

  </div>
</div>
</body>
</html>
