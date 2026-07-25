<?php
// =============================================
// API — Dynamic Edit Department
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
    
    // Check if another department already has this name
    $stmt = $db->prepare("SELECT * FROM departments WHERE LOWER(name) = LOWER(?) AND id != ?");
    $stmt->execute([$name, $id]);
    if ($stmt->fetch()) {
        echo json_encode(['success' => false, 'message' => 'Another department with this name already exists.']);
        exit;
    }

    $stmt = $db->prepare("UPDATE departments SET name = ? WHERE id = ?");
    $stmt->execute([$name, $id]);

    echo json_encode(['success' => true, 'id' => $id, 'name' => $name]);
} catch (PDOException $e) {
    echo json_encode(['success' => false, 'message' => 'Database error.']);
}
