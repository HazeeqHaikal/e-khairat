<?php
session_start();
header('Content-Type: application/json');

// Semak authentication
if (!isset($_SESSION['id']) || $_SESSION['role'] != "admin") {
    echo json_encode(['success' => false, 'message' => 'Akses ditolak!']);
    exit;
}

// Database connection
require_once __DIR__ . '/config.php';

if ($conn->connect_error) {
    echo json_encode(['success' => false, 'message' => 'Ralat sambungan database']);
    exit;
}

// Dapatkan ID kematian
if (!isset($_POST['id_kematian']) || empty($_POST['id_kematian'])) {
    echo json_encode(['success' => false, 'message' => 'ID kematian tidak ditemui']);
    exit;
}

$id_kematian = intval($_POST['id_kematian']);
$id_admin = $_SESSION['id'];

// Start transaction
$conn->begin_transaction();

try {
    // 1. Semak rekod kematian
    $check_query = "SELECT k.*, u.nama as nama_ahli 
                    FROM kematian k
                    JOIN users u ON k.id_ahli = u.id_user
                    WHERE k.id_kematian = ? AND k.status_tuntutan = 'selesai'";
    
    $check_stmt = $conn->prepare($check_query);
    $check_stmt->bind_param("i", $id_kematian);
    $check_stmt->execute();
    $result = $check_stmt->get_result();

    if ($result->num_rows === 0) {
        throw new Exception('Rekod tidak dijumpai atau status bukan "Selesai"');
    }

    $kematian = $result->fetch_assoc();

    // 2. Semak sudah hebah atau belum
    if ($kematian['hebahkan'] == 1) {
        throw new Exception('Kematian ini sudah dihebahkan!');
    }

    // 3. Update table kematian - set hebahkan = 1
    $update_kematian = $conn->prepare("UPDATE kematian SET hebahkan = 1, tarikh_hebah = NOW() WHERE id_kematian = ?");
    $update_kematian->bind_param("i", $id_kematian);
    
    if (!$update_kematian->execute()) {
        throw new Exception('Ralat update kematian');
    }

    // 4. Masukkan ke table berita_terkini (untuk news ticker)
    $check_berita = $conn->prepare("SELECT id_berita FROM berita_terkini WHERE id_kematian = ?");
    $check_berita->bind_param("i", $id_kematian);
    $check_berita->execute();
    $berita_result = $check_berita->get_result();

    if ($berita_result->num_rows == 0) {
        // Insert baru
        $insert_berita = $conn->prepare("INSERT INTO berita_terkini (id_kematian, nama_simati, tarikh_kematian, status) VALUES (?, ?, ?, 'aktif')");
        $insert_berita->bind_param("iss", $id_kematian, $kematian['nama_simati'], $kematian['tarikh_kematian']);
        
        if (!$insert_berita->execute()) {
            throw new Exception('Ralat insert berita');
        }
    } else {
        // Update jadi aktif
        $update_berita = $conn->prepare("UPDATE berita_terkini SET status = 'aktif', created_at = NOW() WHERE id_kematian = ?");
        $update_berita->bind_param("i", $id_kematian);
        $update_berita->execute();
    }

    // 5. Log aktiviti (optional)
    $log_stmt = $conn->prepare("INSERT INTO log_aktiviti (id_user, aktiviti, keterangan, ip_address) VALUES (?, 'Hebahkan Kematian', ?, ?)");
    $keterangan = "Hebahkan: " . $kematian['nama_simati'];
    $ip = $_SERVER['REMOTE_ADDR'];
    $log_stmt->bind_param("iss", $id_admin, $keterangan, $ip);
    $log_stmt->execute();

    // Commit transaction
    $conn->commit();
    
    echo json_encode([
        'success' => true,
        'message' => 'Kematian "' . htmlspecialchars($kematian['nama_simati']) . '" berjaya dihebahkan!'
    ]);

} catch (Exception $e) {
    $conn->rollback();
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}

// Close connections
$conn->close();
?>