<?php
// =============================================
// Login Page
// =============================================
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/db.php';

// Already logged in → redirect to appropriate dashboard
if (isLoggedIn()) {
    $role = $_SESSION['role'] ?? 'employee';
    header('Location: ' . BASE_URL . (isManager() ? '/manager/dashboard.php' : '/employee/dashboard.php'));
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email    = trim($_POST['email'] ?? '');
    $password = trim($_POST['password'] ?? '');

    if (!$email || !$password) {
        $error = 'Please enter email and password.';
    } else {
        try {
            $db   = getDB();
            $stmt = $db->prepare("
                SELECT e.*, d.name AS department_name, des.name AS designation_name
                FROM employees e
                LEFT JOIN departments d    ON e.department_id  = d.id
                LEFT JOIN designations des ON e.designation_id = des.id
                WHERE e.email = ? AND e.is_active = 1
                LIMIT 1
            ");
            $stmt->execute([strtolower($email)]);
            $user = $stmt->fetch();

            if ($user && password_verify($password, $user['password'])) {
                setUserSession($user);
                header('Location: ' . BASE_URL . (isManager() ? '/manager/dashboard.php' : '/employee/dashboard.php'));
                exit;
            } else {
                $error = 'Invalid email or password.';
            }
        } catch (PDOException $e) {
            $error = 'System error. Please try again.';
        }
    }
}

$urlError = $_GET['error'] ?? '';
if ($urlError === 'access_denied') $error = 'Access denied. Please log in again.';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>Login — SUNFRA Attendance</title>
  <meta name="description" content="Employee attendance portal for SUNFRA Group">
  <link rel="stylesheet" href="<?= BASE_URL ?>/index.css">
</head>
<body>
<div class="login-page">
  <div class="login-card">

    <div class="login-logo">
      <div class="login-logo-icon">S</div>
      <span class="login-app-name">SUNFRA</span>
      <span class="login-app-sub">Smart Attendance System</span>
    </div>

    <?php if ($error): ?>
      <div class="alert alert-error mb-4">⚠️ <?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <div class="login-form">
      <h2>Welcome back 👋</h2>
      <form method="POST" action="<?= BASE_URL ?>/index.php" autocomplete="on">

        <div class="form-group mb-4">
          <label class="form-label" for="email">Office Email</label>
          <input
            type="email"
            id="email"
            name="email"
            class="form-control"
            placeholder="you@sunfra.com"
            value="<?= htmlspecialchars($_POST['email'] ?? '') ?>"
            required
            autofocus
          >
        </div>

        <div class="form-group mb-4">
          <label class="form-label" for="password">Password</label>
          <input
            type="password"
            id="password"
            name="password"
            class="form-control"
            placeholder="Enter your password"
            required
          >
        </div>

        <button type="submit" class="login-btn">🔐 Sign In</button>

      </form>
    </div>

    <p class="text-center text-xs text-muted mt-6">
      Having trouble? Contact admin at <?= htmlspecialchars(ADMIN_PHONE) ?>
    </p>

  </div>
</div>
</body>
</html>
