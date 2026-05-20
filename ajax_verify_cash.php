<?php
session_start();
header('Content-Type: application/json');

if (!isset($_SESSION['id']) || $_SESSION['role'] != "admin") {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

require_once __DIR__ . '/config.php';

if($conn->connect_error) {
    echo json_encode(['success' => false, 'message' => 'Database error']);
    exit;
}

$payment_code = isset($_POST['payment_code']) ? trim($_POST['payment_code']) : '';

if(empty($payment_code)) {
    echo json_encode(['success' => false, 'message' => 'Kod bayaran tidak sah!']);
    exit;
}

// Get payment details
$stmt = $conn->prepare("SELECT b.*, u.nama, u.no_kp 
                        FROM bayaran b 
                        JOIN users u ON b.id_ahli = u.id_user 
                        WHERE b.payment_code = ? AND b.status = 'pending' AND b.kaedah_bayaran = 'Tunai'");
$stmt->bind_param("s", $payment_code);
$stmt->execute();
$result = $stmt->get_result();

if($result->num_rows > 0) {
    $payment = $result->fetch_assoc();
    
    // Check expiry (3 days)
    $tarikh_bayaran = new DateTime($payment['tarikh_bayaran']);
    $now = new DateTime();
    $diff = $now->diff($tarikh_bayaran)->days;
    
    if($diff > 3) {
        echo json_encode(['success' => false, 'message' => 'Kod bayaran telah tamat tempoh! (Lebih 3 hari)']);
    } else {
        echo json_encode([
            'success' => true,
            'nama' => $payment['nama'],
            'no_kp' => $payment['no_kp'],
            'bulan_dipilih' => $payment['bulan_dipilih'],
            'tahun' => $payment['tahun'],
            'jumlah' => $payment['jumlah'],
            'tarikh_bayaran' => date('d/m/Y h:i A', strtotime($payment['tarikh_bayaran']))
        ]);
    }
} else {
    echo json_encode(['success' => false, 'message' => 'Kod bayaran tidak sah atau telah disahkan!']);
}

$conn->close();
?>