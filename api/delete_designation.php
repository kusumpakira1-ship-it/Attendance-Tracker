<?php
// =============================================
// API — Dynamic Delete Designation
// =============================================
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

requireRole(['super_admin', 'manager']);

header('Content-Type: application/json');

$id = (int)($_POST['id'] ?? 0);

if (!$id) {
    echo json_encode(['success' => false, 'message' => 'ID is required.']);
    exit;
}

try {
    $db = getDB();
    $stmt = $db->prepare("DELETE FROM designations WHERE id = ?");
    $stmt->execute([$id]);

    echo json_encode(['success' => true, 'id' => $id]);
} catch (PDOException $e) {
    echo json_encode(['success' => false, 'message' => 'Database error.']);
}
