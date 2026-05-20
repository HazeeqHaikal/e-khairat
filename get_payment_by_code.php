<?php
session_start();
header('Content-Type: application/json');

// Check admin access
if (!isset($_SESSION['id']) || $_SESSION['role'] != "admin") {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

require_once __DIR__ . '/config.php';
if ($conn->connect_error) {
    echo json_encode(['success' => false, 'message' => 'Database connection failed']);
    exit;
}

$payment_code = isset($_GET['code']) ? $conn->real_escape_string($_GET['code']) : '';

if(empty($payment_code)) {
    echo json_encode(['success' => false, 'message' => 'Payment code required']);
    exit;
}

// Get payment data with pending status and cash method
$query = "SELECT b.*, u.nama as nama_ahli, u.no_kp 
          FROM bayaran b
          JOIN users u ON b.id_ahli = u.id_user
          WHERE b.payment_code = '$payment_code' 
          AND b.status = 'pending' 
          AND b.kaedah_bayaran = 'Tunai'
          LIMIT 1";

$result = $conn->query($query);

if($result && $result->num_rows > 0) {
    $row = $result->fetch_assoc();
    
    // Return payment data
    echo json_encode([
        'success' => true,
        'id_ahli' => $row['id_ahli'],
        'nama_ahli' => $row['nama_ahli'],
        'no_kp' => $row['no_kp'],
        'bulan_dipilih' => $row['bulan_dipilih'],
        'tahun' => $row['tahun'],
        'jumlah' => $row['jumlah'],
        'status' => 'berjaya', // Change to success when admin confirms
        'kaedah_bayaran' => 'Tunai',
        'payment_code' => $payment_code
    ]);
} else {
    echo json_encode([
        'success' => false, 
        'message' => 'Payment code not found or already processed'
    ]);
}

$conn->close();
?>