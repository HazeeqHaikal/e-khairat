<?php
session_start();
if (!isset($_SESSION['id']) || $_SESSION['role'] != "admin") {
    header("Location: index.php");
    exit;
}

$nama_admin = htmlspecialchars($_SESSION['nama'] ?? 'Pentadbir');
require_once __DIR__ . '/config.php';

// Check connection
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// Include SMS/WhatsApp helper if exists
$sms_available = false;
$whatsapp_available = false;
if (file_exists('sms_helper.php')) {
    require_once 'sms_helper.php';
    $sms_available = function_exists('sendSMS');
    $whatsapp_available = function_exists('sendWhatsApp');
}

$success_message = '';
$error_message = '';

// ============================================
// SISTEM NOTIFIKASI AUTOMATIK - PEMBAYARAN BULANAN
// ============================================
function createAutoMonthlyNotifications($conn) {
    $current_day = date('j');
    $current_month = date('n');
    $current_year = date('Y');
    
    // Nama bulan dalam Bahasa Malaysia
    $bulan_malay = [
        1 => 'Januari', 2 => 'Februari', 3 => 'Mac', 4 => 'April',
        5 => 'Mei', 6 => 'Jun', 7 => 'Julai', 8 => 'Ogos',
        9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Disember'
    ];
    
    // 1. NOTIFIKASI AWAL BULAN (1-3 haribulan)
    if ($current_day >= 1 && $current_day <= 3) {
        // Cek jika sudah buat notifikasi untuk bulan ini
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
            // Dapatkan semua ahli aktif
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
                }
            }
            
            // Log aktiviti sistem
            $log_stmt = $conn->prepare("INSERT INTO log_aktiviti (id_user, aktiviti, keterangan) VALUES (0, 'Sistem Notifikasi', 'Notifikasi awal bulan dihantar')");
            if ($log_stmt) {
                $log_stmt->execute();
                $log_stmt->close();
            }
        }
    }
    
    // 2. NOTIFIKASI TENGAH BULAN (10-15 haribulan)
    if ($current_day >= 10 && $current_day <= 15) {
        // Cek jika sudah buat notifikasi untuk bulan ini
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
            // Dapatkan ahli yang belum bayar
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
                }
            }
            $stmt->close();
            
            // Log aktiviti sistem
            $log_stmt = $conn->prepare("INSERT INTO log_aktiviti (id_user, aktiviti, keterangan) VALUES (0, 'Sistem Notifikasi', 'Notifikasi tengah bulan dihantar')");
            if ($log_stmt) {
                $log_stmt->execute();
                $log_stmt->close();
            }
        }
    }
    
    // 3. NOTIFIKASI AKHIR BULAN (25-28 haribulan) - untuk bulan depan
    if ($current_day >= 25 && $current_day <= 28) {
        $next_month = $current_month == 12 ? 1 : $current_month + 1;
        $next_year = $current_month == 12 ? $current_year + 1 : $current_year;
        
        // Cek jika sudah buat notifikasi untuk bulan depan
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
            // Dapatkan semua ahli aktif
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
                }
            }
            
            // Log aktiviti sistem
            $log_stmt = $conn->prepare("INSERT INTO log_aktiviti (id_user, aktiviti, keterangan) VALUES (0, 'Sistem Notifikasi', 'Notifikasi bulan depan dihantar')");
            if ($log_stmt) {
                $log_stmt->execute();
                $log_stmt->close();
            }
        }
    }
    
    // 4. NOTIFIKASI STATUS TIDAK AKTIF (jika lewat 45 hari)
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
        
        // Cek jika sudah ada notifikasi amaran untuk ahli ini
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
            }
        }
    }
}

// Jalankan sistem automatik
createAutoMonthlyNotifications($conn);

// AUTO-NOTIFICATION SYSTEM - Check lewat bayaran (existing code)
try {
    $bulan_semasa = date('m');
    $tahun_semasa = date('Y');
    $hari_semasa = date('d');

    // 1. AUTO-REMINDER: 3 hari sebelum akhir bulan
    if ($hari_semasa >= 27) {
        $stmt = $conn->prepare("
            SELECT u.id_user, u.nama, a.no_telefon 
            FROM users u 
            LEFT JOIN ahli a ON u.id_user = a.id_ahli
            WHERE u.role='ahli' 
            AND u.status_keahlian='Aktif'
            AND u.id_user NOT IN (
                SELECT id_ahli FROM bayaran 
                WHERE bulan = ? 
                AND tahun = ? 
                AND status='berjaya'
            )
        ");
        
        if ($stmt) {
            $stmt->bind_param("ii", $bulan_semasa, $tahun_semasa);
            $stmt->execute();
            $result = $stmt->get_result();
            
            while ($ahli = $result->fetch_assoc()) {
                $today = date('Y-m-d');
                $check_sent = $conn->prepare("
                    SELECT id_notifikasi FROM notifikasi 
                    WHERE id_user = ? 
                    AND jenis = 'bayaran' 
                    AND DATE(tarikh_hantar) = ?
                    AND tajuk LIKE '%Peringatan%'
                ");
                
                if ($check_sent) {
                    $check_sent->bind_param("is", $ahli['id_user'], $today);
                    $check_sent->execute();
                    $check_result = $check_sent->get_result();
                    
                    if ($check_result && $check_result->num_rows == 0) {
                        $tajuk = "Peringatan Bayaran Yuran Bulanan";
                        $mesej = "Assalamualaikum. Yuran bulanan anda untuk bulan " . date('F Y') . " masih belum dijelaskan. Sila bayar sebelum akhir bulan. Terima kasih.";
                        
                        $insert_stmt = $conn->prepare("INSERT INTO notifikasi (id_user, tajuk, mesej, status) VALUES (?, ?, ?, 'belum_baca')");
                        if ($insert_stmt) {
                            $insert_stmt->bind_param("iss", $ahli['id_user'], $tajuk, $mesej);
                            $insert_result = $insert_stmt->execute();
                            
                            if ($insert_result && !empty($ahli['no_telefon'])) {
                                $sms_message = "e-Khairat: Peringatan Bayaran Yuran Bulanan - Assalamualaikum. Yuran bulanan anda untuk bulan " . date('F Y') . " masih belum dijelaskan. Sila bayar sebelum akhir bulan. Terima kasih.";
                                
                                if ($sms_available) {
                                    @sendSMS($ahli['no_telefon'], $sms_message);
                                }
                                
                                if ($whatsapp_available) {
                                    @sendWhatsApp($ahli['no_telefon'], $sms_message);
                                }
                            }
                            $insert_stmt->close();
                        }
                    }
                    $check_sent->close();
                }
            }
            $stmt->close();
        }
    }

    // 2. AUTO-NOTIFICATION: Ahli tiada no telefon (ONCE ONLY)
    $stmt = $conn->prepare("
        SELECT u.id_user 
        FROM users u 
        LEFT JOIN ahli a ON u.id_user = a.id_ahli
        WHERE u.role='ahli' 
        AND (a.no_telefon IS NULL OR a.no_telefon = '')
    ");
    
    if ($stmt) {
        $stmt->execute();
        $result = $stmt->get_result();
        
        while ($ahli = $result->fetch_assoc()) {
            $check_stmt = $conn->prepare("
                SELECT id_notifikasi FROM notifikasi 
                WHERE id_user = ? 
                AND tajuk LIKE '%Nombor Telefon%'
            ");
            
            if ($check_stmt) {
                $check_stmt->bind_param("i", $ahli['id_user']);
                $check_stmt->execute();
                $check_result = $check_stmt->get_result();
                
                if ($check_result && $check_result->num_rows == 0) {
                    $tajuk = "Kemaskini Nombor Telefon";
                    $mesej = "Sila kemaskini nombor telefon anda di profil untuk menerima notifikasi penting melalui SMS/WhatsApp.";
                    
                    $insert_stmt = $conn->prepare("INSERT INTO notifikasi (id_user, tajuk, mesej, status) VALUES (?, ?, ?, 'belum_baca')");
                    if ($insert_stmt) {
                        $insert_stmt->bind_param("iss", $ahli['id_user'], $tajuk, $mesej);
                        $insert_stmt->execute();
                        $insert_stmt->close();
                    }
                }
                $check_stmt->close();
            }
        }
        $stmt->close();
    }
} catch (Exception $e) {
    error_log("Auto-notification error: " . $e->getMessage());
}

// Proses hantar notifikasi
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['hantar_notifikasi'])) {
    try {
        $jenis_notifikasi = trim($_POST['jenis_notifikasi'] ?? '');
        $penerima_type = $_POST['penerima_type'] ?? '';
        $tajuk = trim($_POST['tajuk'] ?? '');
        $mesej = trim($_POST['mesej'] ?? '');
        
        if (empty($tajuk) || empty($mesej) || empty($penerima_type)) {
            throw new Exception("Semua bidang diperlukan");
        }
        
        $penerima_ids = [];
        
        switch($penerima_type) {
            case 'semua':
                $stmt = $conn->prepare("SELECT id_user FROM users WHERE role='ahli'");
                if ($stmt) {
                    $stmt->execute();
                    $result = $stmt->get_result();
                    while ($row = $result->fetch_assoc()) {
                        $penerima_ids[] = (int)$row['id_user'];
                    }
                    $stmt->close();
                }
                break;
                
            case 'aktif':
                $stmt = $conn->prepare("SELECT id_user FROM users WHERE role='ahli' AND status_keahlian='Aktif'");
                if ($stmt) {
                    $stmt->execute();
                    $result = $stmt->get_result();
                    while ($row = $result->fetch_assoc()) {
                        $penerima_ids[] = (int)$row['id_user'];
                    }
                    $stmt->close();
                }
                break;
                
            case 'tidak_aktif':
                $stmt = $conn->prepare("SELECT id_user FROM users WHERE role='ahli' AND status_keahlian='Tidak Aktif'");
                if ($stmt) {
                    $stmt->execute();
                    $result = $stmt->get_result();
                    while ($row = $result->fetch_assoc()) {
                        $penerima_ids[] = (int)$row['id_user'];
                    }
                    $stmt->close();
                }
                break;
                
            case 'individu':
                if (isset($_POST['ahli_dipilih']) && is_array($_POST['ahli_dipilih'])) {
                    foreach ($_POST['ahli_dipilih'] as $id) {
                        $penerima_ids[] = (int)$id;
                    }
                }
                break;
                
            case 'belum_bayar':
                $bulan_semasa = date('m');
                $tahun_semasa = date('Y');
                $stmt = $conn->prepare("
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
                ");
                if ($stmt) {
                    $stmt->bind_param("ii", $bulan_semasa, $tahun_semasa);
                    $stmt->execute();
                    $result = $stmt->get_result();
                    while ($row = $result->fetch_assoc()) {
                        $penerima_ids[] = (int)$row['id_user'];
                    }
                    $stmt->close();
                }
                break;
                
            case 'maklumat_tidak_lengkap':
                $stmt = $conn->prepare("
                    SELECT u.id_user 
                    FROM users u 
                    LEFT JOIN ahli a ON u.id_user = a.id_ahli
                    WHERE u.role='ahli' 
                    AND (
                        a.no_telefon IS NULL 
                        OR a.no_telefon = '' 
                        OR u.nama_waris IS NULL 
                        OR u.nama_waris = ''
                    )
                ");
                if ($stmt) {
                    $stmt->execute();
                    $result = $stmt->get_result();
                    while ($row = $result->fetch_assoc()) {
                        $penerima_ids[] = (int)$row['id_user'];
                    }
                    $stmt->close();
                }
                break;
        }
        
        $jumlah_hantar = 0;
        $jumlah_sms = 0;
        $jumlah_whatsapp = 0;
        
        if (empty($penerima_ids)) {
            throw new Exception("Tiada penerima dipilih");
        }
        
        $insert_stmt = $conn->prepare("INSERT INTO notifikasi (id_user, tajuk, mesej, status) VALUES (?, ?, ?, 'belum_baca')");
        
        foreach ($penerima_ids as $id_user) {
            if ($insert_stmt) {
                $insert_stmt->bind_param("iss", $id_user, $tajuk, $mesej);
                if ($insert_stmt->execute()) {
                    $jumlah_hantar++;
                    
                    if ($jenis_notifikasi == 'bayaran' || $jenis_notifikasi == 'umum') {
                        $phone_stmt = $conn->prepare("SELECT a.no_telefon FROM ahli a WHERE a.id_ahli = ?");
                        if ($phone_stmt) {
                            $phone_stmt->bind_param("i", $id_user);
                            $phone_stmt->execute();
                            $phone_result = $phone_stmt->get_result();
                            
                            if ($phone_result && $phone_result->num_rows > 0) {
                                $phone_data = $phone_result->fetch_assoc();
                                $phone = $phone_data['no_telefon'];
                                
                                if (!empty($phone)) {
                                    $sms_message = "e-Khairat: $tajuk - $mesej";
                                    
                                    if ($sms_available) {
                                        if (@sendSMS($phone, $sms_message)) {
                                            $jumlah_sms++;
                                        }
                                    }
                                    
                                    if ($whatsapp_available) {
                                        if (@sendWhatsApp($phone, $sms_message)) {
                                            $jumlah_whatsapp++;
                                        }
                                    }
                                }
                            }
                            $phone_stmt->close();
                        }
                    }
                }
            }
        }
        
        if ($insert_stmt) {
            $insert_stmt->close();
        }
        
        $posted_to_public = false;
        if (count($penerima_ids) >= 5) {
            $table_check = $conn->query("SHOW TABLES LIKE 'berita_terkini'");
            if ($table_check && $table_check->num_rows == 0) {
                $create_table = "CREATE TABLE IF NOT EXISTS berita_terkini (
                    id_berita INT AUTO_INCREMENT PRIMARY KEY,
                    id_kematian INT NOT NULL,
                    nama_simati VARCHAR(255) NOT NULL,
                    tarikh_kematian DATE NOT NULL,
                    status ENUM('aktif','tidak_aktif') DEFAULT 'aktif',
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
                )";
                $conn->query($create_table);
            }
            $posted_to_public = false;
        }
        
        // Log aktiviti
        $id_admin = (int)$_SESSION['id'];
        $log_keterangan = "Menghantar notifikasi kepada $jumlah_hantar ahli";
        $log_stmt = $conn->prepare("INSERT INTO log_aktiviti (id_user, aktiviti, keterangan) VALUES (?, 'Hantar Notifikasi', ?)");
        if ($log_stmt) {
            $log_stmt->bind_param("is", $id_admin, $log_keterangan);
            $log_stmt->execute();
            $log_stmt->close();
        }
        
        $post_info = '';
        if ($posted_to_public) {
            $post_info = ' <br><strong>📢 Pengumuman ini juga telah disiarkan di laman utama (index.php).</strong>';
        }
        
        $sms_info = '';
        if ($jumlah_sms > 0 || $jumlah_whatsapp > 0) {
            $sms_info = '<br><strong>📱 SMS dihantar: ' . $jumlah_sms . ' ahli | WhatsApp dihantar: ' . $jumlah_whatsapp . ' ahli</strong>';
        }
        
        $success_message = "✅ Notifikasi berjaya dihantar kepada $jumlah_hantar ahli! Ahli boleh melihatnya di papan pemuka dan halaman notifikasi mereka.$post_info$sms_info";
        
    } catch (Exception $e) {
        $error_message = "❌ Ralat berlaku semasa menghantar notifikasi: " . $e->getMessage();
        error_log("Notification send error: " . $e->getMessage());
    }
}

// Ambil senarai ahli untuk dropdown
$ahli_list = [];
$stmt = $conn->prepare("SELECT u.id_user, u.nama, u.no_kp FROM users u WHERE u.role='ahli' ORDER BY u.nama");
if ($stmt) {
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $ahli_list[] = $row;
    }
    $stmt->close();
}

// Ambil statistik notifikasi
$total_notifikasi = 0;
$belum_baca = 0;
$sudah_baca = 0;

$stat_stmt = $conn->prepare("SELECT COUNT(*) as total FROM notifikasi");
if ($stat_stmt) {
    $stat_stmt->execute();
    $result = $stat_stmt->get_result();
    $data = $result->fetch_assoc();
    $total_notifikasi = $data['total'] ?? 0;
    $stat_stmt->close();
}

$stat_stmt = $conn->prepare("SELECT COUNT(*) as total FROM notifikasi WHERE status='belum_baca'");
if ($stat_stmt) {
    $stat_stmt->execute();
    $result = $stat_stmt->get_result();
    $data = $result->fetch_assoc();
    $belum_baca = $data['total'] ?? 0;
    $stat_stmt->close();
}

$stat_stmt = $conn->prepare("SELECT COUNT(*) as total FROM notifikasi WHERE status='sudah_baca'");
if ($stat_stmt) {
    $stat_stmt->execute();
    $result = $stat_stmt->get_result();
    $data = $result->fetch_assoc();
    $sudah_baca = $data['total'] ?? 0;
    $stat_stmt->close();
}

// Statistik notifikasi automatik
$auto_notifications_count = 0;
$auto_notifications_stmt = $conn->prepare("
    SELECT COUNT(*) as count FROM notifikasi 
    WHERE tajuk LIKE '%AWAL BULAN%' 
       OR tajuk LIKE '%AKHIR BAYARAN%' 
       OR tajuk LIKE '%BULAN DEPAN%'
       OR tajuk LIKE '%AMARAN TIDAK AKTIF%'
");
if ($auto_notifications_stmt) {
    $auto_notifications_stmt->execute();
    $result = $auto_notifications_stmt->get_result();
    $data = $result->fetch_assoc();
    $auto_notifications_count = $data['count'] ?? 0;
    $auto_notifications_stmt->close();
}

// Statistik hari ini
$today_notifications = 0;
$today = date('Y-m-d');
$today_stmt = $conn->prepare("SELECT COUNT(*) as count FROM notifikasi WHERE DATE(tarikh_hantar) = ?");
if ($today_stmt) {
    $today_stmt->bind_param("s", $today);
    $today_stmt->execute();
    $result = $today_stmt->get_result();
    $data = $result->fetch_assoc();
    $today_notifications = $data['count'] ?? 0;
    $today_stmt->close();
}

// Ambil sejarah notifikasi terkini
$sejarah_notifikasi = [];
$stmt = $conn->prepare("
    SELECT n.*, u.nama as nama_ahli, n.tarikh_hantar
    FROM notifikasi n
    JOIN users u ON n.id_user = u.id_user
    ORDER BY n.tarikh_hantar DESC
    LIMIT 50
");
if ($stmt) {
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $sejarah_notifikasi[] = $row;
    }
    $stmt->close();
}

$conn->close();
?>

<!DOCTYPE html>
<html lang="ms">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Hantar Notifikasi - e-Khairat</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <style>
        :root {
            --primary: #2c5f2d;
            --secondary: #97be5a;
            --gold: #d4af37;
            --blue: #1e3a5f;
            --light-bg: #f8f9fa;
            --dark: #1a1a1a;
            --text-dark: #2d3748;
            --text-light: #718096;
            --white: #ffffff;
            --success: #10b981;
            --warning: #f59e0b;
            --danger: #ef4444;
            --info: #3b82f6;
            --sidebar-width: 280px;
            --font-size-multiplier: 1;
        }

        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        body {
            font-family: 'Poppins', sans-serif;
            background-image: url('assets/images/corak.png');
            background-size: cover;
            background-attachment: fixed;
            background-position: center;
            color: var(--text-dark);
            min-height: 100vh;
            display: flex;
            font-size: calc(16px * var(--font-size-multiplier));
            transition: font-size 0.3s ease;
        }

        body::before {
            content: '';
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(255, 255, 255, 0.96);
            z-index: 0;
        }

        /* ============================================ */
        /* FONT CONTROLLER - SAMA DESIGN SEPERTI MANAGE MEMBER */
        /* ============================================ */
        .font-controller {
            position: fixed;
            bottom: 40px;
            right: 40px;
            z-index: 3000;
            background: linear-gradient(135deg, var(--primary), var(--blue));
            padding: 15px 20px;
            border-radius: 50px;
            box-shadow: 0 10px 35px rgba(0,0,0,0.25);
            display: flex;
            gap: 15px;
            align-items: center;
            border: 3px solid var(--gold);
            animation: pulse 2s infinite;
        }

        @keyframes pulse {
            0% { box-shadow: 0 10px 35px rgba(0,0,0,0.25); }
            50% { box-shadow: 0 10px 35px rgba(212,175,55,0.5); }
            100% { box-shadow: 0 10px 35px rgba(0,0,0,0.25); }
        }

        .font-controller-label {
            font-size: calc(1rem * var(--font-size-multiplier));
            color: var(--white);
            font-weight: 700;
            margin: 0 10px;
            white-space: nowrap;
            text-shadow: 1px 1px 2px rgba(0,0,0,0.3);
        }

        .font-controller-btn {
            width: 45px;
            height: 45px;
            border-radius: 50%;
            border: 3px solid var(--white);
            background: linear-gradient(135deg, var(--gold), #f4d03f);
            color: #1a1a1a;
            font-size: calc(1.5rem * var(--font-size-multiplier));
            font-weight: 900;
            cursor: pointer;
            transition: all 0.3s;
            display: flex;
            align-items: center;
            justify-content: center;
            box-shadow: 0 5px 15px rgba(0,0,0,0.2);
        }

        .font-controller-btn:hover {
            transform: scale(1.15);
            background: linear-gradient(135deg, #f4d03f, var(--gold));
            box-shadow: 0 8px 20px rgba(212,175,55,0.6);
        }

        .font-controller-btn:active {
            transform: scale(0.95);
        }

        .font-controller-btn:nth-child(3) {
            background: linear-gradient(135deg, var(--secondary), #97be5a);
            color: var(--white);
            border: 3px solid var(--white);
        }

        .font-controller-btn:nth-child(3):hover {
            background: linear-gradient(135deg, #86ae4a, var(--secondary));
        }

        /* Responsive untuk font controller */
        @media (max-width: 768px) {
            .font-controller {
                bottom: 20px;
                right: 20px;
                padding: 10px 15px;
                gap: 8px;
            }

            .font-controller-btn {
                width: 35px;
                height: 35px;
                font-size: calc(1.2rem * var(--font-size-multiplier));
            }

            .font-controller-label {
                font-size: calc(0.8rem * var(--font-size-multiplier));
            }
        }

        /* ============================================ */
        /* SIDEBAR */
        /* ============================================ */
        .sidebar {
            width: var(--sidebar-width);
            background: linear-gradient(180deg, var(--primary) 0%, var(--blue) 100%);
            position: fixed;
            top: 0;
            left: 0;
            height: 100vh;
            z-index: 1000;
            display: flex;
            flex-direction: column;
            box-shadow: 4px 0 20px rgba(0,0,0,0.15);
            overflow-y: auto;
            transition: transform 0.3s ease;
        }

        .sidebar::-webkit-scrollbar {
            width: 6px;
        }

        .sidebar::-webkit-scrollbar-track {
            background: rgba(0,0,0,0.1);
        }

        .sidebar::-webkit-scrollbar-thumb {
            background: rgba(255,255,255,0.3);
            border-radius: 10px;
        }

        .sidebar-header {
            padding: 30px 20px;
            background: rgba(0,0,0,0.1);
            display: flex;
            align-items: center;
            gap: 15px;
            border-bottom: 1px solid rgba(255,255,255,0.1);
        }

        .sidebar-header img {
            width: 50px;
            height: 50px;
            border-radius: 50%;
            border: 3px solid var(--gold);
            box-shadow: 0 4px 12px rgba(212, 175, 55, 0.4);
        }

        .sidebar-header h2 {
            font-size: calc(1.3rem * var(--font-size-multiplier));
            font-weight: 700;
            color: var(--white);
        }

        .user-profile {
            padding: 25px 20px;
            background: rgba(255,255,255,0.1);
            backdrop-filter: blur(10px);
            margin: 20px;
            border-radius: 16px;
            display: flex;
            align-items: center;
            gap: 15px;
            border: 1px solid rgba(255,255,255,0.15);
        }

        .user-avatar {
            width: 60px;
            height: 60px;
            border-radius: 50%;
            background: var(--gold);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: calc(1.8rem * var(--font-size-multiplier));
            font-weight: 700;
            color: var(--dark);
            box-shadow: 0 4px 12px rgba(212, 175, 55, 0.4);
        }

        .user-info {
            flex: 1;
        }

        .user-greeting {
            font-size: calc(0.8rem * var(--font-size-multiplier));
            color: rgba(255,255,255,0.7);
            margin-bottom: 4px;
        }

        .user-name {
            font-size: calc(1.05rem * var(--font-size-multiplier));
            font-weight: 700;
            color: var(--white);
        }

        .nav-menu {
            list-style: none;
            padding: 10px 15px;
            flex-grow: 1;
        }

        .nav-item {
            margin-bottom: 5px;
        }

        .nav-item a {
            display: flex;
            align-items: center;
            padding: 14px 18px;
            color: rgba(255,255,255,0.8);
            text-decoration: none;
            transition: all 0.3s;
            font-size: calc(0.95rem * var(--font-size-multiplier));
            font-weight: 500;
            border-radius: 12px;
            gap: 12px;
        }

        .nav-item a i {
            font-size: calc(1.1rem * var(--font-size-multiplier));
            width: 24px;
            text-align: center;
        }

        .nav-item a:hover {
            background: rgba(255,255,255,0.1);
            color: var(--white);
            transform: translateX(4px);
        }

        .nav-item.active a {
            background: var(--gold);
            color: var(--dark);
            font-weight: 700;
            box-shadow: 0 4px 12px rgba(212, 175, 55, 0.3);
        }

        .sidebar-footer {
            padding: 20px;
            border-top: 1px solid rgba(255,255,255,0.1);
        }

        .sidebar-footer a {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
            padding: 14px;
            background: var(--danger);
            color: var(--white);
            text-decoration: none;
            border-radius: 12px;
            font-weight: 700;
            font-size: calc(0.95rem * var(--font-size-multiplier));
            transition: all 0.3s;
            box-shadow: 0 4px 12px rgba(239, 68, 68, 0.3);
        }

        .sidebar-footer a:hover {
            background: #dc2626;
            transform: translateY(-2px);
        }

        /* ============================================ */
        /* MOBILE MENU */
        /* ============================================ */
        .menu-toggle {
            display: none;
            position: fixed;
            top: 20px;
            left: 20px;
            z-index: 1100;
            background: var(--primary);
            color: var(--white);
            padding: 12px 16px;
            border-radius: 10px;
            cursor: pointer;
            box-shadow: 0 4px 12px rgba(0,0,0,0.2);
            border: none;
            font-size: calc(1.2rem * var(--font-size-multiplier));
        }

        .sidebar-overlay {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0,0,0,0.5);
            z-index: 999;
            opacity: 0;
            transition: opacity 0.3s ease;
        }

        .sidebar-overlay.active {
            opacity: 1;
        }

        @media (max-width: 768px) {
            .menu-toggle {
                display: block;
            }

            .sidebar {
                transform: translateX(-100%);
            }

            .sidebar.active {
                transform: translateX(0);
            }

            .sidebar-overlay {
                display: block;
            }
        }

        /* ============================================ */
        /* MAIN CONTENT */
        /* ============================================ */
        .main-content {
            flex-grow: 1;
            margin-left: var(--sidebar-width);
            padding: 50px 60px 60px 60px;
            position: relative;
            z-index: 1;
            width: calc(100% - var(--sidebar-width));
            max-width: calc(100vw - var(--sidebar-width));
        }

        @media (max-width: 768px) {
            .main-content {
                margin-left: 0;
                padding: 25px 20px 30px 20px;
                width: 100%;
                max-width: 100vw;
            }
        }

        .page-header {
            margin-bottom: 30px;
            animation: fadeInDown 0.6s ease-out;
        }

        @keyframes fadeInDown {
            from { opacity: 0; transform: translateY(-20px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .page-header h1 {
            font-size: calc(2.5rem * var(--font-size-multiplier));
            font-weight: 800;
            color: var(--primary);
            margin-bottom: 8px;
        }

        .page-header p {
            color: var(--text-light);
            font-size: calc(1.05rem * var(--font-size-multiplier));
            font-weight: 500;
        }

        /* ============================================ */
        /* ALERTS */
        /* ============================================ */
        .alert {
            padding: 20px 25px;
            border-radius: 16px;
            margin-bottom: 25px;
            display: flex;
            align-items: center;
            gap: 15px;
            animation: slideDown 0.4s ease;
            box-shadow: 0 4px 16px rgba(0,0,0,0.1);
        }

        @keyframes slideDown {
            from { opacity: 0; transform: translateY(-10px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .alert-success {
            background: linear-gradient(135deg, #d1fae5 0%, #a7f3d0 100%);
            color: #065f46;
            border-left: 4px solid var(--success);
        }

        .alert-danger {
            background: linear-gradient(135deg, #fee2e2 0%, #fecaca 100%);
            color: #991b1b;
            border-left: 4px solid var(--danger);
        }

        .alert i {
            font-size: calc(1.5rem * var(--font-size-multiplier));
        }

        /* ============================================ */
        /* INFO BUTTON ROW */
        /* ============================================ */
        .info-btn-row {
            display: flex;
            gap: 15px;
            margin-bottom: 25px;
            flex-wrap: wrap;
        }

        /* ============================================ */
        /* STATS GRID */
        /* ============================================ */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
            gap: 25px;
            margin-bottom: 30px;
            animation: fadeIn 0.6s ease-out 0.2s both;
        }

        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(10px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .stat-card {
            background: rgba(255, 255, 255, 0.98);
            backdrop-filter: blur(10px);
            padding: 30px 25px;
            border-radius: 20px;
            box-shadow: 0 4px 20px rgba(0,0,0,0.1);
            transition: all 0.3s;
            position: relative;
            overflow: hidden;
            border: 2px solid rgba(226, 232, 240, 0.8);
        }

        .stat-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 4px;
        }

        .stat-card.primary::before { background: linear-gradient(90deg, #2c5f2d, #4caf50); }
        .stat-card.warning::before { background: linear-gradient(90deg, #f59e0b, #fbbf24); }
        .stat-card.success::before { background: linear-gradient(90deg, #10b981, #34d399); }
        .stat-card.info::before { background: linear-gradient(90deg, var(--info), #2563eb); }
        .stat-card.secondary::before { background: linear-gradient(90deg, var(--secondary), #86ae4a); }

        .stat-card:hover {
            transform: translateY(-6px);
            box-shadow: 0 12px 32px rgba(0,0,0,0.15);
        }

        .stat-icon {
            width: 70px;
            height: 70px;
            border-radius: 14px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: calc(2rem * var(--font-size-multiplier));
            margin-bottom: 20px;
        }

        .stat-card.primary .stat-icon {
            background: linear-gradient(135deg, #2c5f2d, #4caf50);
            color: white;
        }

        .stat-card.warning .stat-icon {
            background: linear-gradient(135deg, #f59e0b, #fbbf24);
            color: white;
        }

        .stat-card.success .stat-icon {
            background: linear-gradient(135deg, #10b981, #34d399);
            color: white;
        }

        .stat-card.info .stat-icon {
            background: linear-gradient(135deg, var(--info), #2563eb);
            color: white;
        }

        .stat-card.secondary .stat-icon {
            background: linear-gradient(135deg, var(--secondary), #86ae4a);
            color: white;
        }

        .stat-label {
            font-size: calc(0.9rem * var(--font-size-multiplier));
            color: #4b5563;
            margin-bottom: 10px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .stat-value {
            font-size: calc(2.5rem * var(--font-size-multiplier));
            font-weight: 800;
            color: #1f2937;
            line-height: 1;
        }

        .stat-subtext {
            font-size: calc(0.85rem * var(--font-size-multiplier));
            color: var(--text-light);
            margin-top: 5px;
        }

        /* ============================================ */
        /* FORM CONTAINER */
        /* ============================================ */
        .form-container {
            background: rgba(255, 255, 255, 0.98);
            backdrop-filter: blur(10px);
            padding: 35px;
            border-radius: 20px;
            box-shadow: 0 4px 20px rgba(0,0,0,0.1);
            margin-bottom: 30px;
            border: 2px solid rgba(226, 232, 240, 0.8);
        }

        @media (max-width: 768px) {
            .form-container {
                padding: 25px 20px;
            }
        }

        .form-container h2 {
            font-size: calc(1.5rem * var(--font-size-multiplier));
            font-weight: 700;
            color: var(--primary);
            margin-bottom: 25px;
            padding-bottom: 15px;
            border-bottom: 3px solid var(--gold);
        }

        .form-group {
            margin-bottom: 25px;
        }

        .form-group label {
            display: block;
            margin-bottom: 10px;
            font-weight: 600;
            color: var(--text-dark);
            font-size: calc(0.95rem * var(--font-size-multiplier));
        }

        .form-group label .required {
            color: var(--danger);
        }

        .form-control {
            width: 100%;
            padding: 14px 18px;
            border: 2px solid #e2e8f0;
            border-radius: 12px;
            font-size: calc(0.95rem * var(--font-size-multiplier));
            transition: all 0.3s;
            font-family: 'Poppins', sans-serif;
        }

        .form-control:focus {
            outline: none;
            border-color: var(--gold);
            box-shadow: 0 0 0 3px rgba(212, 175, 55, 0.1);
        }

        textarea.form-control {
            resize: vertical;
            min-height: 120px;
        }

        select.form-control {
            cursor: pointer;
        }

        .form-control-note {
            color: var(--text-light);
            font-size: calc(0.8rem * var(--font-size-multiplier));
            margin-top: 6px;
        }

        .checkbox-group {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(250px, 1fr));
            gap: 10px;
            max-height: 300px;
            overflow-y: auto;
            padding: 15px;
            background: var(--light-bg);
            border-radius: 12px;
            border: 2px solid #e2e8f0;
        }

        @media (max-width: 768px) {
            .checkbox-group {
                grid-template-columns: 1fr;
            }
        }

        .checkbox-item {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 8px;
        }

        .checkbox-item input[type="checkbox"] {
            width: 18px;
            height: 18px;
            cursor: pointer;
            accent-color: var(--primary);
        }

        .checkbox-item label {
            margin: 0;
            cursor: pointer;
            font-weight: 500;
            font-size: calc(0.9rem * var(--font-size-multiplier));
        }

        .checkbox-item label small {
            color: #718096;
            font-size: calc(0.8rem * var(--font-size-multiplier));
        }

        /* ============================================ */
        /* BUTTONS */
        /* ============================================ */
        .btn {
            padding: 12px 28px;
            border: none;
            border-radius: 12px;
            font-size: calc(0.95rem * var(--font-size-multiplier));
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            text-decoration: none;
            font-family: 'Poppins', sans-serif;
            box-shadow: 0 4px 12px rgba(0,0,0,0.1);
        }

        .btn-primary {
            background: linear-gradient(135deg, var(--primary), var(--blue));
            color: var(--white);
        }

        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 20px rgba(44, 95, 45, 0.3);
        }

        .btn-info {
            background: linear-gradient(135deg, var(--info), #2563eb);
            color: var(--white);
        }

        .btn-info:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 20px rgba(59, 130, 246, 0.3);
        }

        .btn-secondary-outline {
            background: linear-gradient(135deg, var(--secondary), #86ae4a);
            color: var(--white);
        }

        .btn-secondary-outline:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 20px rgba(151, 190, 90, 0.3);
        }

        .btn-danger {
            background: linear-gradient(135deg, var(--danger), #f87171);
            color: var(--white);
        }

        .btn-sm {
            padding: 8px 16px;
            font-size: calc(0.85rem * var(--font-size-multiplier));
        }

        .btn-group {
            display: flex;
            gap: 15px;
            margin-top: 25px;
        }

        .btn-group-sm {
            display: flex;
            gap: 10px;
            margin-top: 12px;
        }

        /* ============================================ */
        /* HISTORY SECTION */
        /* ============================================ */
        .history-section {
            background: rgba(255, 255, 255, 0.98);
            backdrop-filter: blur(10px);
            padding: 35px;
            border-radius: 20px;
            box-shadow: 0 4px 20px rgba(0,0,0,0.1);
            border: 2px solid rgba(226, 232, 240, 0.8);
        }

        @media (max-width: 768px) {
            .history-section {
                padding: 25px 20px;
            }
        }

        .history-section h2 {
            font-size: calc(1.5rem * var(--font-size-multiplier));
            font-weight: 700;
            color: var(--primary);
            margin-bottom: 25px;
            padding-bottom: 15px;
            border-bottom: 3px solid var(--gold);
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .table-container {
            overflow-x: auto;
        }

        table {
            width: 100%;
            border-collapse: collapse;
        }

        thead {
            background: linear-gradient(135deg, var(--primary) 0%, var(--blue) 100%);
            color: var(--white);
        }

        thead th {
            padding: 18px;
            text-align: left;
            font-weight: 700;
            font-size: calc(0.9rem * var(--font-size-multiplier));
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        tbody tr {
            border-bottom: 1px solid #e2e8f0;
            transition: background 0.2s;
        }

        tbody tr:hover {
            background: rgba(44, 95, 45, 0.05);
        }

        tbody td {
            padding: 16px 18px;
            font-size: calc(0.9rem * var(--font-size-multiplier));
        }

        @media (max-width: 768px) {
            table {
                font-size: calc(0.8rem * var(--font-size-multiplier));
            }

            thead th,
            tbody td {
                padding: 12px 10px;
            }
        }

        .badge {
            padding: 6px 14px;
            border-radius: 25px;
            font-size: calc(0.85rem * var(--font-size-multiplier));
            font-weight: 600;
            display: inline-block;
        }

        .badge-success {
            background: linear-gradient(135deg, #d1fae5, #a7f3d0);
            color: #065f46;
        }

        .badge-warning {
            background: linear-gradient(135deg, #fef3c7, #fde68a);
            color: #92400e;
        }

        .history-show-more {
            text-align: center;
            margin-top: 20px;
            padding-top: 20px;
            border-top: 2px solid #e2e8f0;
        }

        .history-show-more p {
            color: var(--text-light);
            margin-bottom: 15px;
            font-size: calc(0.95rem * var(--font-size-multiplier));
        }

        /* ============================================ */
        /* INFO / WARNING BOXES */
        /* ============================================ */
        .info-box {
            background: linear-gradient(135deg, #dbeafe 0%, #e0e7ff 100%);
            border-left: 4px solid var(--info);
            padding: 20px;
            border-radius: 12px;
            margin-bottom: 25px;
        }

        .info-box i {
            color: var(--info);
            font-size: calc(1.5rem * var(--font-size-multiplier));
            margin-right: 15px;
        }

        .info-box p {
            display: inline-block;
            color: var(--text-dark);
            font-weight: 500;
            font-size: calc(0.95rem * var(--font-size-multiplier));
        }

        .warning-box {
            background: linear-gradient(135deg, #fef3c7 0%, #fde68a 100%);
            border-left: 4px solid var(--warning);
            padding: 20px;
            border-radius: 12px;
            margin-bottom: 25px;
        }

        .warning-box i {
            color: var(--warning);
            font-size: calc(1.5rem * var(--font-size-multiplier));
            margin-right: 15px;
        }

        .warning-box p {
            display: inline-block;
            color: var(--text-dark);
            font-weight: 600;
            font-size: calc(0.95rem * var(--font-size-multiplier));
        }

        /* ============================================ */
        /* MODALS */
        /* ============================================ */
        .modal {
            display: none;
            position: fixed;
            z-index: 9999;
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0,0,0,0.6);
            backdrop-filter: blur(5px);
            animation: fadeIn 0.3s;
            justify-content: center;
            align-items: flex-start;
            padding-top: 3vh;
        }

        .modal.show {
            display: flex;
        }

        @keyframes fadeIn {
            from { opacity: 0; }
            to { opacity: 1; }
        }

        .modal-content {
            background-color: var(--white);
            border-radius: 20px;
            width: 90%;
            max-width: 900px;
            max-height: 90vh;
            overflow-y: auto;
            box-shadow: 0 20px 60px rgba(0,0,0,0.3);
            animation: slideIn 0.3s;
        }

        @keyframes slideIn {
            from { transform: translateY(-50px); opacity: 0; }
            to { transform: translateY(0); opacity: 1; }
        }

        .modal-content::-webkit-scrollbar {
            width: 8px;
        }

        .modal-content::-webkit-scrollbar-track {
            background: #f1f1f1;
            border-radius: 10px;
        }

        .modal-content::-webkit-scrollbar-thumb {
            background: var(--gold);
            border-radius: 10px;
        }

        .modal-header {
            position: relative;
            background: linear-gradient(135deg, var(--info) 0%, var(--primary) 100%);
            color: white;
            padding: 25px 30px;
            border-radius: 20px 20px 0 0;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .modal-header h2 {
            margin: 0;
            font-size: calc(1.4rem * var(--font-size-multiplier));
            font-weight: 700;
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .close-modal {
            background: rgba(255,255,255,0.15);
            border: 2px solid rgba(255,255,255,0.3);
            width: 40px;
            height: 40px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: calc(1.5rem * var(--font-size-multiplier));
            cursor: pointer;
            color: var(--white);
            transition: all 0.3s;
        }

        .close-modal:hover {
            background: var(--danger);
            border-color: var(--danger);
            transform: rotate(90deg);
        }

        .modal-body {
            padding: 30px;
        }

        .modal-footer {
            display: flex;
            justify-content: flex-end;
            gap: 10px;
            padding: 20px 30px;
            border-top: 1px solid #e2e8f0;
        }

        /* History modal specific */
        #historyModal .modal-content {
            max-width: 1100px;
        }

        #historyModal .modal-header {
            background: linear-gradient(135deg, var(--primary) 0%, var(--blue) 100%);
        }

        #historyModal .modal-body {
            max-height: 65vh;
            overflow-y: auto;
        }

        .modal-search-bar {
            margin-bottom: 20px;
        }

        .modal-search-bar input {
            width: 100%;
            padding: 14px 18px 14px 50px;
            border: 2px solid #e2e8f0;
            border-radius: 12px;
            font-size: calc(0.95rem * var(--font-size-multiplier));
            font-family: 'Poppins', sans-serif;
            transition: all 0.3s;
            position: relative;
        }

        .modal-search-bar input:focus {
            outline: none;
            border-color: var(--gold);
            box-shadow: 0 0 0 3px rgba(212, 175, 55, 0.1);
        }

        .modal-search-bar {
            position: relative;
        }

        .modal-search-bar i {
            position: absolute;
            left: 18px;
            top: 50%;
            transform: translateY(-50%);
            color: var(--text-light);
        }

        @media (max-width: 768px) {
            .modal-content {
                width: 95%;
                margin-top: 2vh;
            }

            .modal-body {
                padding: 20px;
            }
        }
    </style>
</head>
<body>

<?php require 'sidebar_admin.php'; ?>

<!-- ============================================ -->
<!-- MAIN CONTENT -->
<!-- ============================================ -->
<div class="main-content">
    <div class="page-header">
        <h1><i class="fas fa-bell"></i> Hantar Notifikasi</h1>
        <p>Menghantar notifikasi kepada ahli e-Khairat</p>
    </div>

    <?php if ($success_message): ?>
        <div class="alert alert-success">
            <i class="fas fa-check-circle"></i>
            <span><?= $success_message ?></span>
        </div>
    <?php endif; ?>

    <?php if ($error_message): ?>
        <div class="alert alert-danger">
            <i class="fas fa-exclamation-circle"></i>
            <span><?= htmlspecialchars($error_message) ?></span>
        </div>
    <?php endif; ?>

    <!-- Info Button Row -->
    <div class="info-btn-row">
        <button type="button" class="btn btn-info" onclick="openModal('infoModal')">
            <i class="fas fa-info-circle"></i> Maklumat Sistem Notifikasi
        </button>
        
        <button type="button" class="btn btn-secondary-outline" onclick="runAutoSystem()">
            <i class="fas fa-robot"></i> Jalankan Sistem Automatik
        </button>
    </div>

    <!-- Stats Cards -->
    <div class="stats-grid">
        <div class="stat-card primary">
            <div class="stat-icon">
                <i class="fas fa-bell"></i>
            </div>
            <div class="stat-label">Total Notifikasi</div>
            <div class="stat-value"><?= number_format($total_notifikasi) ?></div>
        </div>
        <div class="stat-card warning">
            <div class="stat-icon">
                <i class="fas fa-clock"></i>
            </div>
            <div class="stat-label">Belum Dibaca</div>
            <div class="stat-value"><?= number_format($belum_baca) ?></div>
        </div>
        <div class="stat-card success">
            <div class="stat-icon">
                <i class="fas fa-check-circle"></i>
            </div>
            <div class="stat-label">Sudah Dibaca</div>
            <div class="stat-value"><?= number_format($sudah_baca) ?></div>
        </div>
        <!-- TAMBAHAN: Statistik Automatik -->
        <div class="stat-card info">
            <div class="stat-icon">
                <i class="fas fa-robot"></i>
            </div>
            <div class="stat-label">Notifikasi Automatik</div>
            <div class="stat-value"><?= number_format($auto_notifications_count) ?></div>
            <div class="stat-subtext">Sistem bulanan</div>
        </div>
        <!-- TAMBAHAN: Statistik Hari Ini -->
        <div class="stat-card secondary">
            <div class="stat-icon">
                <i class="fas fa-calendar-day"></i>
            </div>
            <div class="stat-label">Hari Ini</div>
            <div class="stat-value"><?= number_format($today_notifications) ?></div>
            <div class="stat-subtext"><?= date('d/m/Y') ?></div>
        </div>
    </div>

    <!-- Send Notification Form -->
    <div class="form-container">
        <h2><i class="fas fa-paper-plane"></i> Borang Hantar Notifikasi</h2>
        
        <form method="POST" id="notificationForm">
            <div class="form-group">
                <label>Jenis Notifikasi <span class="required">*</span></label>
                <select name="jenis_notifikasi" class="form-control" required>
                    <option value="bayaran">💳 Bayaran</option>
                    <option value="tuntutan">💰 Tuntutan</option>
                    <option value="sistem">⚙️ Sistem</option>
                    <option value="umum">📢 Umum</option>
                </select>
                <small class="form-control-note">Nota: Jenis hanya untuk rujukan UI, tidak disimpan dalam pangkalan data</small>
            </div>

            <div class="form-group">
                <label>Hantar Kepada <span class="required">*</span></label>
                <select name="penerima_type" id="penerimaType" class="form-control" required onchange="togglePenerimaOptions()">
                    <option value="semua">Semua Ahli</option>
                    <option value="aktif">Ahli Aktif Sahaja</option>
                    <option value="tidak_aktif">Ahli Tidak Aktif Sahaja</option>
                    <option value="belum_bayar">Ahli Belum Bayar Bulan Ini</option>
                    <option value="maklumat_tidak_lengkap">Ahli Maklumat Tidak Lengkap</option>
                    <option value="individu">Pilih Individu</option>
                </select>
            </div>

            <div class="form-group" id="individuGroup" style="display: none;">
                <label>Cari dan Pilih Ahli</label>
                <div style="margin-bottom: 15px; position: relative;">
                    <i class="fas fa-search" style="position: absolute; left: 18px; top: 50%; transform: translateY(-50%); color: var(--text-light);"></i>
                    <input type="text" 
                           id="searchAhli" 
                           class="form-control" 
                           style="padding-left: 48px;"
                           placeholder="Cari nama atau No. Kad Pengenalan..." 
                           onkeyup="filterAhli()">
                </div>
                <div class="checkbox-group" id="ahliList">
                    <?php foreach ($ahli_list as $ahli): ?>
                        <div class="checkbox-item" data-nama="<?= strtolower(htmlspecialchars($ahli['nama'])) ?>" data-ic="<?= htmlspecialchars($ahli['no_kp']) ?>">
                            <input type="checkbox" name="ahli_dipilih[]" value="<?= (int)$ahli['id_user'] ?>" id="ahli_<?= $ahli['id_user'] ?>">
                            <label for="ahli_<?= $ahli['id_user'] ?>">
                                <?= htmlspecialchars($ahli['nama']) ?><br>
                                <small>IC: <?= htmlspecialchars($ahli['no_kp']) ?></small>
                            </label>
                        </div>
                    <?php endforeach; ?>
                </div>
                <div class="btn-group-sm">
                    <button type="button" class="btn btn-info btn-sm" onclick="selectAllAhli()">
                        <i class="fas fa-check-double"></i> Pilih Semua
                    </button>
                    <button type="button" class="btn btn-danger btn-sm" onclick="deselectAllAhli()">
                        <i class="fas fa-times"></i> Nyahpilih Semua
                    </button>
                </div>
            </div>

            <div class="form-group">
                <label>Tajuk Notifikasi <span class="required">*</span></label>
                <input type="text" name="tajuk" class="form-control" required placeholder="Contoh: Peringatan Bayaran Yuran" maxlength="255">
            </div>

            <div class="form-group">
                <label>Mesej <span class="required">*</span></label>
                <textarea name="mesej" class="form-control" required placeholder="Tulis mesej notifikasi di sini..." rows="5"></textarea>
            </div>

            <div class="btn-group">
                <button type="submit" name="hantar_notifikasi" class="btn btn-primary">
                    <i class="fas fa-paper-plane"></i> Hantar Notifikasi
                </button>
            </div>
        </form>
    </div>

    <!-- Notification History -->
    <div class="history-section">
        <h2>
            <span><i class="fas fa-history"></i> Sejarah Notifikasi Terkini (5)</span>
            <button type="button" class="btn btn-info btn-sm" onclick="openModal('historyModal')">
                <i class="fas fa-list"></i> Lihat Semua (<?= count($sejarah_notifikasi) ?>)
            </button>
        </h2>
        
        <div class="table-container">
            <table>
                <thead>
                    <tr>
                        <th>Tarikh</th>
                        <th>Penerima</th>
                        <th>Tajuk</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($sejarah_notifikasi)): ?>
                        <tr>
                            <td colspan="4" style="text-align: center; padding: 60px 20px;">
                                <i class="fas fa-inbox" style="font-size: 4rem; display: block; margin-bottom: 15px; color: #cbd5e0; opacity: 0.5;"></i>
                                <p style="color: var(--text-light); font-size: calc(1.05rem * var(--font-size-multiplier)); font-weight: 500;">Tiada sejarah notifikasi</p>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php 
                        $displayed = array_slice($sejarah_notifikasi, 0, 5);
                        foreach ($displayed as $notifikasi): 
                        ?>
                            <tr>
                                <td><?= date('d/m/Y H:i', strtotime($notifikasi['tarikh_hantar'])) ?></td>
                                <td><strong><?= htmlspecialchars($notifikasi['nama_ahli']) ?></strong></td>
                                <td><?= htmlspecialchars($notifikasi['tajuk']) ?></td>
                                <td>
                                    <?php if ($notifikasi['status'] == 'sudah_baca'): ?>
                                        <span class="badge badge-success"><i class="fas fa-check"></i> Dibaca</span>
                                    <?php else: ?>
                                        <span class="badge badge-warning"><i class="fas fa-clock"></i> Belum Dibaca</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        
        <?php if (count($sejarah_notifikasi) > 5): ?>
            <div class="history-show-more">
                <p>Menunjukkan 5 daripada <?= count($sejarah_notifikasi) ?> rekod</p>
                <button type="button" class="btn btn-primary btn-sm" onclick="openModal('historyModal')">
                    <i class="fas fa-list"></i> Lihat Semua Sejarah
                </button>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- ============================================ -->
<!-- INFO MODAL -->
<!-- ============================================ -->
<div id="infoModal" class="modal">
    <div class="modal-content" style="max-width: 800px;">
        <div class="modal-header">
            <h2><i class="fas fa-info-circle"></i> Maklumat Sistem Notifikasi</h2>
            <button class="close-modal" onclick="closeModal('infoModal')">&times;</button>
        </div>
        <div class="modal-body">
            <div class="info-box">
                <i class="fas fa-bell"></i>
                <p><strong>Notifikasi Papan Pemula:</strong> Semua notifikasi dihantar ke papan pemuka ahli secara automatik.</p>
            </div>
            
            <div class="warning-box">
                <i class="fas fa-database"></i>
                <p><strong>Struktur Pangkalan Data:</strong> Notifikasi disimpan dalam table <code>notifikasi</code> tanpa ruangan 'jenis'.</p>
            </div>
            
            <div class="info-box" style="background: linear-gradient(135deg, #d1fae5 0%, #a7f3d0 100%); border-left: 4px solid var(--success);">
                <i class="fas fa-mobile-alt" style="color: var(--success);"></i>
                <div>
                    <p><strong>AUTO SMS/WhatsApp:</strong></p>
                    <ul style="margin-left: 20px; margin-top: 10px; color: var(--text-dark); font-weight: 500;">
                        <li style="margin-bottom: 6px;">Terpakai untuk jenis <strong>BAYARAN</strong> dan <strong>UMUM</strong></li>
                        <li style="margin-bottom: 6px;">Hanya ahli dengan no telefon terima SMS/WhatsApp</li>
                        <li style="margin-bottom: 6px;">Format: "e-Khairat: [Tajuk] - [Mesej]"</li>
                    </ul>
                </div>
            </div>
            
            <!-- TAMBAHAN: Info Sistem Automatik -->
            <div class="info-box" style="background: linear-gradient(135deg, #e0e7ff 0%, #c7d2fe 100%); border-left: 4px solid var(--secondary);">
                <i class="fas fa-calendar-alt" style="color: var(--secondary);"></i>
                <div>
                    <p><strong>SISTEM NOTIFIKASI AUTOMATIK:</strong></p>
                    <ul style="margin-left: 20px; margin-top: 10px; color: var(--text-dark); font-weight: 500;">
                        <li style="margin-bottom: 6px;"><strong>1-3 Haribulan:</strong> Pemberitahuan bayaran bulanan dibuka</li>
                        <li style="margin-bottom: 6px;"><strong>10-15 Haribulan:</strong> Peringatan akhir bayaran</li>
                        <li style="margin-bottom: 6px;"><strong>25-28 Haribulan:</strong> Pemberitahuan untuk bulan depan</li>
                        <li style="margin-bottom: 6px;"><strong>Lewat 45 Hari:</strong> Amaran status tidak aktif</li>
                    </ul>
                    <p style="margin-top: 10px; color: var(--primary); font-weight: 600;">
                        <i class="fas fa-robot"></i> Sistem berjalan automatik setiap kali halaman ini diload
                    </p>
                </div>
            </div>
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-primary" onclick="closeModal('infoModal')">
                <i class="fas fa-check"></i> Faham
            </button>
        </div>
    </div>
</div>

<!-- ============================================ -->
<!-- HISTORY MODAL -->
<!-- ============================================ -->
<div id="historyModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h2><i class="fas fa-history"></i> Sejarah Lengkap (<?= count($sejarah_notifikasi) ?>)</h2>
            <button class="close-modal" onclick="closeModal('historyModal')">&times;</button>
        </div>
        <div class="modal-body">
            <div class="modal-search-bar">
                <i class="fas fa-search"></i>
                <input type="text" id="searchHistory" placeholder="🔍 Cari tajuk atau penerima..." onkeyup="filterHistory()">
            </div>
            
            <div class="table-container">
                <table id="historyTable">
                    <thead>
                        <tr>
                            <th>Bil</th>
                            <th>Tarikh</th>
                            <th>Penerima</th>
                            <th>Tajuk</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php 
                        $bil = 1;
                        foreach ($sejarah_notifikasi as $notifikasi): 
                        ?>
                            <tr class="history-row" data-tajuk="<?= strtolower(htmlspecialchars($notifikasi['tajuk'])) ?>" data-penerima="<?= strtolower(htmlspecialchars($notifikasi['nama_ahli'])) ?>">
                                <td><strong><?= $bil++ ?></strong></td>
                                <td><?= date('d/m/Y H:i', strtotime($notifikasi['tarikh_hantar'])) ?></td>
                                <td><strong><?= htmlspecialchars($notifikasi['nama_ahli']) ?></strong></td>
                                <td><?= htmlspecialchars($notifikasi['tajuk']) ?></td>
                                <td>
                                    <span class="badge <?= $notifikasi['status'] == 'sudah_baca' ? 'badge-success' : 'badge-warning' ?>">
                                        <?= $notifikasi['status'] == 'sudah_baca' ? '✓ Dibaca' : '⏰ Belum Dibaca' ?>
                                    </span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- ============================================ -->
<!-- JAVASCRIPT -->
<!-- ============================================ -->
<script>
// ============================================
// FONT SIZE CONTROLLER - SAMA LOGIC MANAGE MEMBER
// ============================================
let currentFontSize = 1;

function changeFontSize(action) {
    if (action === 'increase' && currentFontSize < 1.5) {
        currentFontSize += 0.1;
    } else if (action === 'decrease' && currentFontSize > 0.8) {
        currentFontSize -= 0.1;
    } else if (action === 'reset') {
        currentFontSize = 1;
    }

    // Round to 1 decimal
    currentFontSize = Math.round(currentFontSize * 10) / 10;

    document.documentElement.style.setProperty('--font-size-multiplier', currentFontSize);
    document.querySelector('.font-controller-label').textContent = 'Saiz: ' + Math.round(currentFontSize * 100) + '%';
    localStorage.setItem('notificationFontSize', currentFontSize);
}

// Load saved font size on page load
window.addEventListener('DOMContentLoaded', function() {
    const savedSize = localStorage.getItem('notificationFontSize');
    if (savedSize) {
        currentFontSize = parseFloat(savedSize);
        document.documentElement.style.setProperty('--font-size-multiplier', currentFontSize);
        document.querySelector('.font-controller-label').textContent = 'Saiz: ' + Math.round(currentFontSize * 100) + '%';
    }
});

// ============================================
// MOBILE SIDEBAR TOGGLE
// ============================================
function toggleSidebar() {
    const sidebar = document.getElementById('sidebar');
    const overlay = document.querySelector('.sidebar-overlay');
    sidebar.classList.toggle('active');
    overlay.classList.toggle('active');
}

// ============================================
// MODAL FUNCTIONS
// ============================================
function openModal(modalId) {
    document.getElementById(modalId).classList.add('show');
    document.body.style.overflow = 'hidden';
}

function closeModal(modalId) {
    document.getElementById(modalId).classList.remove('show');
    document.body.style.overflow = 'auto';
}

// Close modal when clicking outside modal-content
window.onclick = function(event) {
    ['infoModal', 'historyModal'].forEach(function(id) {
        const modal = document.getElementById(id);
        if (event.target === modal) {
            closeModal(id);
        }
    });
}

// Close modal with Escape key
document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
        ['infoModal', 'historyModal'].forEach(function(id) {
            const modal = document.getElementById(id);
            if (modal && modal.classList.contains('show')) {
                closeModal(id);
            }
        });
    }
});

// ============================================
// RECIPIENT TOGGLE
// ============================================
function togglePenerimaOptions() {
    document.getElementById('individuGroup').style.display = 
        document.getElementById('penerimaType').value === 'individu' ? 'block' : 'none';
}

// ============================================
// FILTER AHLI (INDIVIDUAL SEARCH)
// ============================================
function filterAhli() {
    const search = document.getElementById('searchAhli').value.toLowerCase();
    document.querySelectorAll('.checkbox-item').forEach(function(item) {
        const matchNama = item.getAttribute('data-nama').includes(search);
        const matchIC = item.getAttribute('data-ic').includes(search);
        item.style.display = (matchNama || matchIC) ? 'flex' : 'none';
    });
}

function selectAllAhli() {
    document.querySelectorAll('#ahliList input[type="checkbox"]').forEach(function(cb) {
        if (cb.closest('.checkbox-item').style.display !== 'none') {
            cb.checked = true;
        }
    });
}

function deselectAllAhli() {
    document.querySelectorAll('#ahliList input[type="checkbox"]').forEach(function(cb) {
        cb.checked = false;
    });
}

// ============================================
// FILTER HISTORY (MODAL SEARCH)
// ============================================
function filterHistory() {
    const search = document.getElementById('searchHistory').value.toLowerCase();
    document.querySelectorAll('.history-row').forEach(function(row) {
        const matchTajuk = row.getAttribute('data-tajuk').includes(search);
        const matchPenerima = row.getAttribute('data-penerima').includes(search);
        row.style.display = (matchTajuk || matchPenerima) ? '' : 'none';
    });
}

// ============================================
// FORM SUBMIT VALIDATION
// ============================================
document.getElementById('notificationForm').addEventListener('submit', function(e) {
    const penerimaType = document.getElementById('penerimaType').value;
    if (penerimaType === 'individu') {
        const checkboxes = document.querySelectorAll('#ahliList input[type="checkbox"]:checked');
        if (checkboxes.length === 0) {
            e.preventDefault();
            alert('Sila pilih sekurang-kurangnya seorang ahli.');
            return;
        }
    }
    
    if (!confirm('Adakah anda pasti untuk menghantar notifikasi ini?')) {
        e.preventDefault();
    }
});

// ============================================
// MANUAL TRIGGER SISTEM AUTOMATIK
// ============================================
function runAutoSystem() {
    if (confirm('Jalankan sistem notifikasi automatik sekarang?\n\nSistem akan:\n1. Hantar notifikasi awal/tengah/akhir bulan\n2. Cek status tidak aktif\n3. Hantar notifikasi amaran')) {
        // Show loading
        const button = event.target;
        const originalText = button.innerHTML;
        button.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Sedang berjalan...';
        button.disabled = true;
        
        // AJAX request to run auto system
        fetch('run_auto_notifications.php')
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    alert('✅ Sistem automatik berjaya dijalankan!\n' + data.message);
                    // Reload page to update stats
                    setTimeout(() => location.reload(), 1000);
                } else {
                    alert('❌ Ralat: ' + data.message);
                    button.innerHTML = originalText;
                    button.disabled = false;
                }
            })
            .catch(error => {
                alert('❌ Ralat rangkaian: ' + error.message);
                button.innerHTML = originalText;
                button.disabled = false;
            });
    }
}

// ============================================
// AUTO-HIDE ALERT AFTER 5 SECONDS
// ============================================
setTimeout(function() {
    const alert = document.querySelector('.alert');
    if (alert) {
        alert.style.transition = 'all 0.3s ease';
        alert.style.opacity = '0';
        alert.style.transform = 'translateY(-20px)';
        setTimeout(function() { alert.remove(); }, 300);
    }
}, 5000);

// ============================================
// DISPLAY CURRENT DATE
// ============================================
document.addEventListener('DOMContentLoaded', function() {
    const now = new Date();
    const hari = ['Ahad', 'Isnin', 'Selasa', 'Rabu', 'Khamis', 'Jumaat', 'Sabtu'];
    const bulan = ['Januari', 'Februari', 'Mac', 'April', 'Mei', 'Jun', 'Julai', 'Ogos', 'September', 'Oktober', 'November', 'Disember'];
    
    const dateStr = `${hari[now.getDay()]}, ${now.getDate()} ${bulan[now.getMonth()]} ${now.getFullYear()}`;
    
    // Add date display if you want
    console.log('📅 Sistem Notifikasi Sedia - ' + dateStr);
    console.log('🤖 Sistem Automatik: Aktif');
    console.log('📊 Statistik: ' + <?= $total_notifikasi ?> + ' notifikasi total');
});
</script>

</body>
</html>