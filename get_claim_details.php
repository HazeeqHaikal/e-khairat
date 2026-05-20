<?php
// get_claim_details.php
session_start();
header('Content-Type: application/json');

if (!isset($_SESSION['id']) || $_SESSION['role'] != "admin") {
    echo json_encode(['success' => false, 'message' => 'Akses tidak dibenarkan']);
    exit;
}

require_once __DIR__ . '/config.php';

if ($conn->connect_error) {
    echo json_encode(['success' => false, 'message' => 'Ralat sambungan pangkalan data']);
    exit;
}

$id = $_GET['id'] ?? 0;

$stmt = $conn->prepare("SELECT t.*, u.nama, u.no_kp, u.emel, a.no_telefon 
                        FROM tuntutan t 
                        JOIN users u ON t.id_user = u.id_user 
                        LEFT JOIN ahli a ON u.id_user = a.id_ahli 
                        WHERE t.id_tuntutan = ?");
$stmt->bind_param("i", $id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows > 0) {
    $claim = $result->fetch_assoc();
    echo json_encode(['success' => true, 'claim' => $claim]);
} else {
    echo json_encode(['success' => false, 'message' => 'Tuntutan tidak dijumpai']);
}

$stmt->close();
$conn->close();
?>