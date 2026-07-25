<?php
// =============================================
// API — Dynamic Add Designation
// =============================================
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

requireRole(['super_admin', 'manager']);

header('Content-Type: application/json');

$name = trim($_POST['name'] ?? '');
$deptId = (int)($_POST['department_id'] ?? 0);

if (!$name) {
    echo json_encode(['success' => false, 'message' => 'Designation name is required.']);
    exit;
}
if (!$deptId) {
    echo json_encode(['success' => false, 'message' => 'Please select a department first.']);
    exit;
}

try {
    $db = getDB();
    // Check if it already exists (case-insensitive)
    $stmt = $db->prepare("SELECT * FROM designations WHERE LOWER(name) = LOWER(?) AND department_id = ?");
    $stmt->execute([$name, $deptId]);
    $existing = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($existing) {
        echo json_encode(['success' => true, 'id' => (int)$existing['id'], 'name' => $existing['name'], 'message' => 'Designation already exists.']);
        exit;
    }

    $stmt = $db->prepare("INSERT INTO designations (name, department_id) VALUES (?, ?)");
    $stmt->execute([$name, $deptId]);
    $newId = (int)$db->lastInsertId();

    echo json_encode(['success' => true, 'id' => $newId, 'name' => $name]);
} catch (PDOException $e) {
    echo json_encode(['success' => false, 'message' => 'Database error.']);
}
