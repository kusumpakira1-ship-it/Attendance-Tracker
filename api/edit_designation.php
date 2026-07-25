<?php
// =============================================
// API — Dynamic Edit Designation
// =============================================
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

requireRole(['super_admin', 'manager']);

header('Content-Type: application/json');

$id = (int)($_POST['id'] ?? 0);
$name = trim($_POST['name'] ?? '');

if (!$id || !$name) {
    echo json_encode(['success' => false, 'message' => 'ID and name are required.']);
    exit;
}

try {
    $db = getDB();
    
    // Check if another designation already has this name in the same department
    $stmt = $db->prepare("
        SELECT d1.* FROM designations d1
        JOIN designations d2 ON d1.department_id = d2.department_id
        WHERE d2.id = ? AND LOWER(d1.name) = LOWER(?) AND d1.id != ?
    ");
    $stmt->execute([$id, $name, $id]);
    if ($stmt->fetch()) {
        echo json_encode(['success' => false, 'message' => 'Another designation with this name already exists in this department.']);
        exit;
    }

    $stmt = $db->prepare("UPDATE designations SET name = ? WHERE id = ?");
    $stmt->execute([$name, $id]);

    echo json_encode(['success' => true, 'id' => $id, 'name' => $name]);
} catch (PDOException $e) {
    echo json_encode(['success' => false, 'message' => 'Database error.']);
}
