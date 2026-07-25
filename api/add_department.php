<?php
// =============================================
// API — Dynamic Add Department
// =============================================
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

requireRole(['super_admin', 'manager']);

header('Content-Type: application/json');

$name = trim($_POST['name'] ?? '');
if (!$name) {
    echo json_encode(['success' => false, 'message' => 'Department name is required.']);
    exit;
}

try {
    $db = getDB();
    // Check if it already exists (case-insensitive)
    $stmt = $db->prepare("SELECT * FROM departments WHERE LOWER(name) = LOWER(?)");
    $stmt->execute([$name]);
    $existing = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($existing) {
        echo json_encode(['success' => true, 'id' => (int)$existing['id'], 'name' => $existing['name'], 'message' => 'Department already exists.']);
        exit;
    }

    $stmt = $db->prepare("INSERT INTO departments (name) VALUES (?)");
    $stmt->execute([$name]);
    $newId = (int)$db->lastInsertId();

    echo json_encode(['success' => true, 'id' => $newId, 'name' => $name]);
} catch (PDOException $e) {
    echo json_encode(['success' => false, 'message' => 'Database error.']);
}
