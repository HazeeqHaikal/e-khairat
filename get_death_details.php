<?php
session_start();

// Check if user is logged in and is admin
if (!isset($_SESSION['id']) || $_SESSION['role'] != "admin") {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

// Check if ID is provided
if (!isset($_GET['id'])) {
    echo json_encode(['success' => false, 'message' => 'ID not provided']);
    exit;
}

$id = intval($_GET['id']);

// Connect to database
require_once __DIR__ . '/config.php';

if ($conn->connect_error) {
    echo json_encode(['success' => false, 'message' => 'Database connection failed']);
    exit;
}

// Fetch death record details
$query = "SELECT k.*, u.nama as nama_ahli, u.no_kp as no_kp_ahli 
          FROM kematian k
          JOIN users u ON k.id_ahli = u.id_user
          WHERE k.id_kematian = ?";

$stmt = $conn->prepare($query);
$stmt->bind_param("i", $id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows > 0) {
    $record = $result->fetch_assoc();
    echo json_encode(['success' => true, 'record' => $record]);
} else {
    echo json_encode(['success' => false, 'message' => 'Record not found']);
}

$stmt->close();
$conn->close();
?>