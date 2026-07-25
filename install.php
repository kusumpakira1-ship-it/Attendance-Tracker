<?php
// =============================================
// SUNFRA Attendance - One-Time DB Installer
// DELETE THIS FILE after setup is complete!
// =============================================
require_once __DIR__ . '/config.php';

try {
    $dsn = "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4";
    $pdo = new PDO($dsn, DB_USER, DB_PASS, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
} catch (PDOException $e) {
    die("<div style='color:red;font-family:sans-serif;padding:20px'>❌ DB Error: " . $e->getMessage() . "</div>");
}

$log = [];

function run(PDO $pdo, string $sql, string $label, array &$log): void {
    try {
        $pdo->exec($sql);
        $log[] = ['ok', $label];
    } catch (PDOException $e) {
        $log[] = ['err', "$label — " . $e->getMessage()];
    }
}

// ── Tables ──────────────────────────────────

run($pdo, "CREATE TABLE IF NOT EXISTS departments (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    name       VARCHAR(100) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB", "Table: departments", $log);

run($pdo, "CREATE TABLE IF NOT EXISTS designations (
    id            INT AUTO_INCREMENT PRIMARY KEY,
    name          VARCHAR(100) NOT NULL,
    department_id INT NULL,
    created_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE SET NULL
) ENGINE=InnoDB", "Table: designations", $log);

// Migration for existing tables
try {
    $pdo->exec("ALTER TABLE designations ADD COLUMN department_id INT NULL");
} catch (PDOException $e) {}
try {
    $pdo->exec("ALTER TABLE designations ADD CONSTRAINT fk_designation_dept FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE SET NULL");
} catch (PDOException $e) {}
try {
    $pdo->exec("ALTER TABLE attendance ADD COLUMN break2_start DATETIME NULL AFTER tea_skipped");
} catch (PDOException $e) {}
try {
    $pdo->exec("ALTER TABLE attendance ADD COLUMN break2_end DATETIME NULL AFTER break2_start");
} catch (PDOException $e) {}
try {
    $pdo->exec("ALTER TABLE attendance ADD COLUMN break2_skipped TINYINT(1) DEFAULT 0 AFTER break2_end");
} catch (PDOException $e) {}
try {
    $pdo->exec("ALTER TABLE employees ADD COLUMN break2_duration INT UNSIGNED DEFAULT 15 AFTER tea_duration");
} catch (PDOException $e) {}
try {
    $pdo->exec("ALTER TABLE employees ADD COLUMN casual_leave_quota INT UNSIGNED DEFAULT 12 AFTER break2_duration");
} catch (PDOException $e) {}
try {
    $pdo->exec("ALTER TABLE employees ADD COLUMN sick_leave_quota INT UNSIGNED DEFAULT 12 AFTER casual_leave_quota");
} catch (PDOException $e) {}
try {
    $pdo->exec("ALTER TABLE employees ADD COLUMN comp_off_balance DECIMAL(4,1) DEFAULT 0.0 AFTER sick_leave_quota");
} catch (PDOException $e) {}
try {
    $pdo->exec("ALTER TABLE leaves MODIFY COLUMN leave_type ENUM('casual','sick','comp_off') DEFAULT 'casual'");
} catch (PDOException $e) {}
try {
    $pdo->exec("ALTER TABLE leaves ADD COLUMN status ENUM('pending','approved','rejected') DEFAULT 'approved' AFTER notes");
} catch (PDOException $e) {}

run($pdo, "CREATE TABLE IF NOT EXISTS employees (
    id                 INT AUTO_INCREMENT PRIMARY KEY,
    name               VARCHAR(100) NOT NULL,
    email              VARCHAR(100) UNIQUE NOT NULL,
    password           VARCHAR(255) NOT NULL,
    phone              VARCHAR(20),
    whatsapp           VARCHAR(20),
    department_id      INT,
    designation_id     INT,
    role               ENUM('super_admin','manager','employee') DEFAULT 'employee',
    working_days       TINYINT UNSIGNED DEFAULT 5,
    office_start       TIME DEFAULT '10:00:00',
    office_end         TIME DEFAULT '19:00:00',
    lunch_duration     INT UNSIGNED DEFAULT 40,
    tea_duration       INT UNSIGNED DEFAULT 20,
    break2_duration    INT UNSIGNED DEFAULT 15,
    casual_leave_quota INT UNSIGNED DEFAULT 12,
    sick_leave_quota   INT UNSIGNED DEFAULT 12,
    comp_off_balance   DECIMAL(4,1) DEFAULT 0.0,
    joining_date       DATE,
    leaving_date       DATE,
    is_active          TINYINT(1) DEFAULT 1,
    created_at         TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB", "Table: employees", $log);

run($pdo, "CREATE TABLE IF NOT EXISTS holidays (
    id           INT AUTO_INCREMENT PRIMARY KEY,
    name         VARCHAR(150) NOT NULL,
    holiday_date DATE NOT NULL,
    description  TEXT,
    created_at   TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uk_hdate (holiday_date)
) ENGINE=InnoDB", "Table: holidays", $log);

run($pdo, "CREATE TABLE IF NOT EXISTS leaves (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    employee_id INT NOT NULL,
    leave_date  DATE NOT NULL,
    leave_type  ENUM('casual','sick','comp_off') DEFAULT 'casual',
    day_type    ENUM('full','half') DEFAULT 'full',
    notes       TEXT,
    status      ENUM('pending','approved','rejected') DEFAULT 'approved',
    created_by  INT,
    created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB", "Table: leaves", $log);

run($pdo, "CREATE TABLE IF NOT EXISTS attendance (
    id               INT AUTO_INCREMENT PRIMARY KEY,
    employee_id      INT NOT NULL,
    attendance_date  DATE NOT NULL,
    login_time       DATETIME,
    lunch_start      DATETIME,
    lunch_end        DATETIME,
    lunch_skipped    TINYINT(1) DEFAULT 0,
    tea_start        DATETIME,
    tea_end          DATETIME,
    tea_skipped      TINYINT(1) DEFAULT 0,
    break2_start     DATETIME,
    break2_end       DATETIME,
    break2_skipped   TINYINT(1) DEFAULT 0,
    logout_time      DATETIME,
    status           ENUM('present','late','absent','half_day','holiday','leave','site_visit','wfh') DEFAULT 'present',
    working_hours    DECIMAL(5,2),
    overtime         DECIMAL(5,2),
    is_late          TINYINT(1) DEFAULT 0,
    early_logout     TINYINT(1) DEFAULT 0,
    notes            TEXT,
    marked_by        INT,
    created_at       TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uk_emp_date (employee_id, attendance_date)
) ENGINE=InnoDB", "Table: attendance", $log);

run($pdo, "CREATE TABLE IF NOT EXISTS audit_log (
    id            INT AUTO_INCREMENT PRIMARY KEY,
    attendance_id INT,
    employee_id   INT,
    action        VARCHAR(100),
    field_changed VARCHAR(50),
    old_value     TEXT,
    new_value     TEXT,
    changed_by    INT,
    changed_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB", "Table: audit_log", $log);

// ── Seed: Departments ────────────────────────
$depts = ['Development','HR','Sales','Marketing','Finance','Operations','IT Support','Administration'];
foreach ($depts as $d)
    run($pdo, "INSERT IGNORE INTO departments (name) VALUES (" . $pdo->quote($d) . ")", "Dept: $d", $log);

// ── Seed: Designations ───────────────────────
$desigs = ['PHP Developer','UI/UX Designer','Project Manager','HR Manager','Sales Executive',
           'Team Lead','Senior Developer','Junior Developer','Accountant','Administrator',
           'Business Analyst','Quality Analyst'];
foreach ($desigs as $d)
    run($pdo, "INSERT IGNORE INTO designations (name) VALUES (" . $pdo->quote($d) . ")", "Desig: $d", $log);

// ── Seed: Holidays 2026 ──────────────────────
$existingHolCount = (int)$pdo->query("SELECT COUNT(*) FROM holidays")->fetchColumn();
if ($existingHolCount === 0) {
    $holidays = [
        ['2026-01-01', "New Year's Day"],
        ['2026-01-26', 'Republic Day'],
        ['2026-03-25', 'Holi'],
        ['2026-04-14', 'Dr. Ambedkar Jayanti'],
        ['2026-04-18', 'Good Friday'],
        ['2026-08-15', 'Independence Day'],
        ['2026-10-02', 'Gandhi Jayanti'],
        ['2026-10-24', 'Dussehra'],
        ['2026-11-13', 'Diwali'],
        ['2026-11-14', 'Diwali (Laxmi Puja)'],
        ['2026-12-25', 'Christmas Day'],
    ];
    foreach ($holidays as [$date, $name])
        run($pdo, "INSERT IGNORE INTO holidays (holiday_date, name) VALUES ('$date', " . $pdo->quote($name) . ")", "Holiday: $name", $log);
}

// ── Seed: Departments & Designations ─────────
$mapping = [
    'Human Resources'   => ['HR'],
    'Accounts & Finance'=> ['Accountant'],
    'Development'       => ['AI Developer'],
    'Quality Assurance' => ['Manual Tester'],
    'Sales & Marketing' => ['Business Development', 'Digital Marketing', 'Sales'],
    'Embedded'          => ['Embedded'],
    'Administration'    => ['Admin']
];

$allowedDepts  = array_keys($mapping);
$allowedDesigs = [];
foreach ($mapping as $list) {
    $allowedDesigs = array_merge($allowedDesigs, $list);
}

try {
    // Truncate designations and departments to cleanly reset everything and prevent any duplicates
    $pdo->exec("SET FOREIGN_KEY_CHECKS = 0;");
    $pdo->exec("TRUNCATE TABLE designations;");
    $pdo->exec("TRUNCATE TABLE departments;");
    $pdo->exec("SET FOREIGN_KEY_CHECKS = 1;");

    // 3. Delete designations not in our allowed list
    $placeholders = implode(',', array_fill(0, count($allowedDesigs), '?'));
    $stmt = $pdo->prepare("DELETE FROM designations WHERE name NOT IN ($placeholders)");
    $stmt->execute($allowedDesigs);

    // 4. Delete departments not in our allowed list
    $placeholders = implode(',', array_fill(0, count($allowedDepts), '?'));
    $stmt = $pdo->prepare("DELETE FROM departments WHERE name NOT IN ($placeholders)");
    $stmt->execute($allowedDepts);

    // 5. Seed / Update the mapping
    foreach ($mapping as $deptName => $desigList) {
        $stmt = $pdo->prepare("INSERT IGNORE INTO departments (name) VALUES (?)");
        $stmt->execute([$deptName]);
        
        $stmt = $pdo->prepare("SELECT id FROM departments WHERE name = ?");
        $stmt->execute([$deptName]);
        $deptId = $stmt->fetchColumn();
        
        if ($deptId) {
            foreach ($desigList as $desigName) {
                // If it already exists, update its department_id
                $stmt = $pdo->prepare("SELECT id FROM designations WHERE name = ?");
                $stmt->execute([$desigName]);
                $desigId = $stmt->fetchColumn();
                if ($desigId) {
                    $pdo->prepare("UPDATE designations SET department_id = ? WHERE id = ?")
                        ->execute([$deptId, $desigId]);
                } else {
                    $pdo->prepare("INSERT INTO designations (name, department_id) VALUES (?, ?)")
                        ->execute([$desigName, $deptId]);
                }
            }
        }
    }
    $log[] = ['ok', 'Cleaned up database and seeded ONLY requested Departments and Designations.'];
} catch (PDOException $e) {
    $log[] = ['err', 'Seed Clean: ' . $e->getMessage()];
}

// ── Seed: Super Admin ────────────────────────
$hash = password_hash('Admin@2026', PASSWORD_DEFAULT);
try {
    $stmt = $pdo->prepare("INSERT IGNORE INTO employees
        (name, email, password, role, working_days, office_start, office_end, lunch_duration, tea_duration)
        VALUES ('Administrator', 'admin@sunfra.com', ?, 'super_admin', 6, '10:00:00', '19:00:00', 40, 20)");
    $stmt->execute([$hash]);
    $log[] = ['ok', 'Super admin created: admin@sunfra.com / Admin@2026'];
} catch (PDOException $e) {
    $log[] = ['err', 'Admin: ' . $e->getMessage()];
}

?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>SUNFRA Attendance — Installer</title>
<style>
  * { box-sizing: border-box; margin: 0; padding: 0; }
  body { font-family: 'Segoe UI', sans-serif; background: #f0f4ff; min-height: 100vh; display: flex; align-items: center; justify-content: center; }
  .card { background: #fff; border-radius: 16px; padding: 36px; max-width: 680px; width: 95%; box-shadow: 0 8px 32px rgba(0,0,0,.1); }
  h1 { color: #4f46e5; font-size: 1.6rem; margin-bottom: 6px; }
  p.sub { color: #64748b; margin-bottom: 24px; font-size: .95rem; }
  .log { list-style: none; max-height: 320px; overflow-y: auto; }
  .log li { padding: 7px 12px; border-radius: 6px; margin-bottom: 4px; font-size: .875rem; display: flex; align-items: center; gap: 10px; }
  .ok  { background: #dcfce7; color: #166534; }
  .err { background: #fee2e2; color: #991b1b; }
  .creds { background: #ede9fe; border-radius: 10px; padding: 18px 22px; margin: 22px 0; border-left: 4px solid #7c3aed; }
  .creds h3 { color: #6d28d9; margin-bottom: 10px; }
  .creds p { margin: 4px 0; color: #1e293b; }
  code { background: #1e293b; color: #f8fafc; padding: 2px 8px; border-radius: 4px; font-size: .9rem; }
  .warn { background: #fef3c7; border-radius: 10px; padding: 14px 18px; margin-top: 16px; color: #92400e; font-weight: 600; border-left: 4px solid #f59e0b; }
  .btn { display: inline-block; background: #4f46e5; color: #fff; padding: 10px 24px; border-radius: 8px; text-decoration: none; font-weight: 600; margin-top: 18px; }
  .btn:hover { background: #4338ca; }
</style>
</head>
<body>
<div class="card">
  <h1>🚀 SUNFRA Attendance Installer</h1>
  <p class="sub">Setting up database tables and default data…</p>

  <ul class="log">
    <?php foreach ($log as [$type, $msg]): ?>
      <li class="<?= $type ?>">
        <?= $type === 'ok' ? '✅' : '❌' ?>
        <?= htmlspecialchars($msg) ?>
      </li>
    <?php endforeach; ?>
  </ul>

  <div class="creds">
    <h3>🔐 Default Admin Credentials</h3>
    <p><strong>Email:</strong> <code>admin@sunfra.com</code></p>
    <p><strong>Password:</strong> <code>Admin@2026</code></p>
    <p style="margin-top:8px;color:#64748b;font-size:.85rem">Change the password after first login.</p>
  </div>

  <div class="warn">⚠️ DELETE <code>install.php</code> from your server after setup is complete!</div>

  <a class="btn" href="<?= BASE_URL ?>/index.php">→ Go to Login</a>
</div>
</body>
</html>
