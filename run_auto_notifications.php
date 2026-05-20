<?php
session_start();
if (!isset($_SESSION['id']) || $_SESSION['role'] != "admin") {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Akses ditolak']);
    exit;
}

require_once __DIR__ . '/config.php';

if ($conn->connect_error) {
    echo json_encode(['success' => false, 'message' => 'Database connection failed']);
    exit;
}

// Fungsi sistem automatik (sama seperti di atas)
function createAutoMonthlyNotifications($conn) {
    $current_day = date('j');
    $current_month = date('n');
    $current_year = date('Y');
    
    $bulan_malay = [
        1 => 'Januari', 2 => 'Februari', 3 => 'Mac', 4 => 'April',
        5 => 'Mei', 6 => 'Jun', 7 => 'Julai', 8 => 'Ogos',
        9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Disember'
    ];
    
    $total_sent = 0;
    
    // 1. NOTIFIKASI AWAL BULAN (1-3 haribulan)
    if ($current_day >= 1 && $current_day <= 3) {
        $check_query = "SELECT COUNT(*) as count FROM notifikasi 
                       WHERE MONTH(tarikh_hantar) = ? 
                       AND YEAR(tarikh_hantar) = ?
                       AND tajuk LIKE '%AWAL BULAN%'";
        
        $stmt = $conn->prepare($check_query);
        $stmt->bind_param("ii", $current_month, $current_year);
        $stmt->execute();
        $result = $stmt->get_result();
        $row = $result->fetch_assoc();
        $stmt->close();
        
        if ($row['count'] == 0) {
            $ahli_query = "SELECT id_user FROM users WHERE role='ahli' AND status_keahlian='Aktif'";
            $result = $conn->query($ahli_query);
            
            while ($ahli = $result->fetch_assoc()) {
                $tajuk = "🔔 AWAL BULAN: Peringatan Bayaran Bulanan";
                $mesej = "Assalamualaikum. Bayaran untuk bulan " . $bulan_malay[$current_month] . " " . $current_year . " kini dibuka. Sila buat pembayaran sebelum 15 haribulan untuk mengelak status tidak aktif.";
                
                $insert_stmt = $conn->prepare("INSERT INTO notifikasi (id_user, tajuk, mesej, status) VALUES (?, ?, ?, 'belum_baca')");
                if ($insert_stmt) {
                    $insert_stmt->bind_param("iss", $ahli['id_user'], $tajuk, $mesej);
                    $insert_stmt->execute();
                    $insert_stmt->close();
                    $total_sent++;
                }
            }
        }
    }
    
    // 2. NOTIFIKASI TENGAH BULAN (10-15 haribulan)
    if ($current_day >= 10 && $current_day <= 15) {
        $check_query = "SELECT COUNT(*) as count FROM notifikasi 
                       WHERE MONTH(tarikh_hantar) = ? 
                       AND YEAR(tarikh_hantar) = ?
                       AND tajuk LIKE '%AKHIR BAYARAN%'";
        
        $stmt = $conn->prepare($check_query);
        $stmt->bind_param("ii", $current_month, $current_year);
        $stmt->execute();
        $result = $stmt->get_result();
        $row = $result->fetch_assoc();
        $stmt->close();
        
        if ($row['count'] == 0) {
            $belum_bayar_query = "
                SELECT DISTINCT u.id_user 
                FROM users u 
                WHERE u.role='ahli' 
                AND u.status_keahlian='Aktif'
                AND u.id_user NOT IN (
                    SELECT id_ahli 
                    FROM bayaran 
                    WHERE bulan = ? 
                    AND tahun = ? 
                    AND status='berjaya'
                )
            ";
            
            $stmt = $conn->prepare($belum_bayar_query);
            $stmt->bind_param("ii", $current_month, $current_year);
            $stmt->execute();
            $result = $stmt->get_result();
            
            while ($ahli = $result->fetch_assoc()) {
                $tajuk = "⚠️ AKHIR BAYARAN: Peringatan Lewat";
                $mesej = "Assalamualaikum. Tempoh bayaran untuk bulan " . $bulan_malay[$current_month] . " " . $current_year . " akan tamat tidak lama lagi. Sila selesaikan pembayaran sebelum 20 haribulan untuk mengelak denda lewat bayar.";
                
                $insert_stmt = $conn->prepare("INSERT INTO notifikasi (id_user, tajuk, mesej, status) VALUES (?, ?, ?, 'belum_baca')");
                if ($insert_stmt) {
                    $insert_stmt->bind_param("iss", $ahli['id_user'], $tajuk, $mesej);
                    $insert_stmt->execute();
                    $insert_stmt->close();
                    $total_sent++;
                }
            }
            $stmt->close();
        }
    }
    
    // 3. NOTIFIKASI AKHIR BULAN (25-28 haribulan) - untuk bulan depan
    if ($current_day >= 25 && $current_day <= 28) {
        $next_month = $current_month == 12 ? 1 : $current_month + 1;
        $next_year = $current_month == 12 ? $current_year + 1 : $current_year;
        
        $check_query = "SELECT COUNT(*) as count FROM notifikasi 
                       WHERE MONTH(tarikh_hantar) = ? 
                       AND YEAR(tarikh_hantar) = ?
                       AND tajuk LIKE '%BULAN DEPAN%'";
        
        $stmt = $conn->prepare($check_query);
        $stmt->bind_param("ii", $next_month, $next_year);
        $stmt->execute();
        $result = $stmt->get_result();
        $row = $result->fetch_assoc();
        $stmt->close();
        
        if ($row['count'] == 0) {
            $ahli_query = "SELECT id_user FROM users WHERE role='ahli' AND status_keahlian='Aktif'";
            $result = $conn->query($ahli_query);
            
            while ($ahli = $result->fetch_assoc()) {
                $tajuk = "📅 BULAN DEPAN: Pemberitahuan Awal";
                $mesej = "Assalamualaikum. Bayaran untuk bulan " . $bulan_malay[$next_month] . " " . $next_year . " akan dibuka mulai 1 haribulan depan. Pastikan akaun anda mencukupi untuk bayaran automatik.";
                
                $insert_stmt = $conn->prepare("INSERT INTO notifikasi (id_user, tajuk, mesej, status) VALUES (?, ?, ?, 'belum_baca')");
                if ($insert_stmt) {
                    $insert_stmt->bind_param("iss", $ahli['id_user'], $tajuk, $mesej);
                    $insert_stmt->execute();
                    $insert_stmt->close();
                    $total_sent++;
                }
            }
        }
    }
    
    // 4. NOTIFIKASI STATUS TIDAK AKTIF
    $check_inactive_query = "
        SELECT u.id_user, u.nama, MAX(b.tarikh_bayaran) as last_payment
        FROM users u
        LEFT JOIN bayaran b ON u.id_user = b.id_ahli
        WHERE u.role='ahli' 
        AND u.status_keahlian='Aktif'
        GROUP BY u.id_user
        HAVING last_payment IS NULL OR DATEDIFF(CURDATE(), last_payment) >= 45
    ";
    
    $result = $conn->query($check_inactive_query);
    while ($ahli = $result->fetch_assoc()) {
        $days_since = $ahli['last_payment'] ? 
            floor((time() - strtotime($ahli['last_payment'])) / (60 * 60 * 24)) : 
            999;
        
        $check_amaran = "SELECT COUNT(*) as count FROM notifikasi 
                        WHERE id_user = ? 
                        AND tajuk LIKE '%AMARAN TIDAK AKTIF%'
                        AND DATE(tarikh_hantar) = CURDATE()";
        
        $stmt = $conn->prepare($check_amaran);
        $stmt->bind_param("i", $ahli['id_user']);
        $stmt->execute();
        $check_result = $stmt->get_result();
        $check_row = $check_result->fetch_assoc();
        $stmt->close();
        
        if ($check_row['count'] == 0) {
            $tajuk = "🚨 AMARAN TIDAK AKTIF";
            $mesej = "Assalamualaikum. Status keahlian anda akan menjadi TIDAK AKTIF dalam " . (60 - $days_since) . " hari jika tiada bayaran dibuat. Sila buat pembayaran segera untuk mengekalkan status aktif.";
            
            $insert_stmt = $conn->prepare("INSERT INTO notifikasi (id_user, tajuk, mesej, status) VALUES (?, ?, ?, 'belum_baca')");
            if ($insert_stmt) {
                $insert_stmt->bind_param("iss", $ahli['id_user'], $tajuk, $mesej);
                $insert_stmt->execute();
                $insert_stmt->close();
                $total_sent++;
            }
        }
    }
    
    return $total_sent;
}

// Run the system
$total_sent = createAutoMonthlyNotifications($conn);

// Log activity
$id_admin = $_SESSION['id'];
$log_keterangan = "Manual trigger sistem automatik - $total_sent notifikasi dihantar";
$log_stmt = $conn->prepare("INSERT INTO log_aktiviti (id_user, aktiviti, keterangan) VALUES (?, 'Sistem Automatik', ?)");
if ($log_stmt) {
    $log_stmt->bind_param("is", $id_admin, $log_keterangan);
    $log_stmt->execute();
    $log_stmt->close();
}

$conn->close();

echo json_encode([
    'success' => true,
    'message' => 'Sistem automatik berjaya dijalankan. ' . $total_sent . ' notifikasi dihantar.',
    'count' => $total_sent
]);