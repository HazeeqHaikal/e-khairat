<?php
session_start();

require_once __DIR__ . '/config.php';

// Debug mode
error_reporting(E_ALL);
ini_set('display_errors', 1);

$error = "";
$success = "";
$clear_field = "";

// Variables for success display
$nama_caps = "";
$ic_display = "";
$umur_display = "";
$alamat_display = "";
$no_tel_display = "";
$status_perkahwinan_display = "";
$yuran_display = 20.00;
$status_keahlian_display = "Belum Aktif";

// ================== FUNGSI EMAIL NOTIFICATION (PHP MAIL) ==================
function sendAdminNotification($nama, $ic, $umur, $alamat, $no_tel, $status_perkahwinan, $email_to = "zahirzainal5@gmail.com") {
    $subject = "🎉 Pendaftaran Ahli Baru - e-Khairat";
    
    $message = "
    <!DOCTYPE html>
    <html>
    <head>
      <meta charset='UTF-8'>
      <style>
        body { font-family: Arial, sans-serif; background: #f4f4f4; padding: 0; margin: 0; }
        .container { max-width: 600px; margin: 20px auto; background: white; border-radius: 10px; overflow: hidden; box-shadow: 0 0 20px rgba(0,0,0,0.1); }
        .header { background: linear-gradient(135deg, #10b981 0%, #059669 100%); color: white; padding: 30px; text-align: center; }
        .header h1 { margin: 0; font-size: 24px; }
        .header p { margin: 10px 0 0 0; font-size: 14px; }
        .content { padding: 30px; }
        .content p { line-height: 1.6; color: #333; }
        .info-box { background: #f0fdf4; border-left: 4px solid #10b981; padding: 15px; margin: 15px 0; border-radius: 5px; }
        .info-label { font-weight: bold; color: #059669; margin-bottom: 5px; font-size: 14px; }
        .info-value { color: #065f46; font-size: 16px; }
        .footer { background: #f9fafb; padding: 20px; text-align: center; color: #6b7280; font-size: 12px; }
        .alert-box { background: #fef3c7; border-left: 4px solid #f59e0b; padding: 15px; margin: 20px 0; border-radius: 5px; }
        ul { padding-left: 20px; }
        ul li { margin-bottom: 8px; }
      </style>
    </head>
    <body>
      <div class='container'>
        <div class='header'>
          <h1>🎉 Pendaftaran Ahli Baru!</h1>
          <p>Sistem e-Khairat Masjid Shuhada</p>
        </div>
        
        <div class='content'>
          <p><strong>Assalamualaikum Warahmatullahi Wabarakatuh,</strong></p>
          <p>Seorang ahli baru telah berjaya mendaftar dalam sistem e-Khairat. Berikut adalah maklumat ahli:</p>
          
          <div class='info-box'>
            <div class='info-label'>👤 Nama:</div>
            <div class='info-value'>" . htmlspecialchars($nama) . "</div>
          </div>
          
          <div class='info-box'>
            <div class='info-label'>🆔 No. Kad Pengenalan:</div>
            <div class='info-value'>" . htmlspecialchars($ic) . "</div>
          </div>
          
          <div class='info-box'>
            <div class='info-label'>🎂 Umur:</div>
            <div class='info-value'>" . htmlspecialchars($umur) . " tahun</div>
          </div>
          
          <div class='info-box'>
            <div class='info-label'>📍 Alamat:</div>
            <div class='info-value'>" . htmlspecialchars($alamat) . "</div>
          </div>
          
          <div class='info-box'>
            <div class='info-label'>📞 No. Telefon:</div>
            <div class='info-value'>" . htmlspecialchars($no_tel) . "</div>
          </div>
          
          <div class='info-box'>
            <div class='info-label'>💑 Status Perkahwinan:</div>
            <div class='info-value'>" . htmlspecialchars($status_perkahwinan) . "</div>
          </div>
          
          <div class='alert-box'>
            <strong>⏳ Status Keahlian:</strong> Menunggu pembayaran yuran pendaftaran (RM20.00)
          </div>
          
          <p style='margin-top: 30px;'><strong>Tindakan Seterusnya:</strong></p>
          <ul>
            <li>Sila login ke panel admin untuk semakan</li>
            <li>Ahli perlu membuat pembayaran yuran pendaftaran</li>
            <li>Setelah pembayaran disahkan, status akan diaktifkan</li>
          </ul>
          
          <p style='color: #059669; font-weight: bold; margin-top: 20px;'>Tarikh & Masa Pendaftaran: " . date('d/m/Y H:i:s') . "</p>
        </div>
        
        <div class='footer'>
          <p>Email automatik daripada Sistem e-Khairat</p>
          <p>Masjid Shuhada, Felda Bersia, 33320 | © 2025</p>
          <p style='color: #9ca3af; margin-top: 10px;'>Jangan balas email ini. Untuk pertanyaan, sila hubungi admin sistem.</p>
        </div>
      </div>
    </body>
    </html>
    ";
    
    // Email headers
    $headers = "MIME-Version: 1.0" . "\r\n";
    $headers .= "Content-type: text/html; charset=UTF-8" . "\r\n";
    $headers .= "From: e-Khairat System <noreply@ekhairat.com>" . "\r\n";
    $headers .= "Reply-To: noreply@ekhairat.com" . "\r\n";
    $headers .= "X-Mailer: PHP/" . phpversion();
    
    // Send email
    $result = mail($email_to, $subject, $message, $headers);
    
    // Log untuk debugging
    if (!$result) {
        error_log("Email failed to send to: " . $email_to);
    }
    
    return $result;
}

// ================== FUNGSI VALIDASI ==================

function validateIC($ic, $conn) {
    if (!preg_match("/^\d{6}-\d{2}-\d{4}$/", $ic)) {
        return ["valid" => false, "error" => "Format IC tidak sah. Contoh: 900101-08-1234"];
    }
    
    $year = substr($ic, 0, 2);
    $month = substr($ic, 2, 2);
    $day = substr($ic, 4, 2);
    $stateCode = substr($ic, 7, 2);
    
    if ($month < 1 || $month > 12) {
        return ["valid" => false, "error" => "Bulan dalam IC tidak sah (01-12)"];
    }
    
    if ($day < 1 || $day > 31) {
        return ["valid" => false, "error" => "Hari dalam IC tidak sah (01-31)"];
    }
    
    $fullYear = (int)$year < 50 ? (2000 + (int)$year) : (1900 + (int)$year);
    if (!checkdate($month, $day, $fullYear)) {
        return ["valid" => false, "error" => "Tarikh lahir dalam IC tidak sah"];
    }
    
    $validStateCodes = array_merge(
        range(1, 16), [21, 22, 23, 24, 25, 26, 27, 28, 29],
        range(40, 59), [82]
    );
    
    if (!in_array((int)$stateCode, $validStateCodes)) {
        return ["valid" => false, "error" => "Kod negeri dalam IC tidak sah"];
    }
    
    $last_four_digits = substr($ic, -4);
    $check_stmt = $conn->prepare("SELECT no_kp FROM users WHERE RIGHT(no_kp, 4) = ?");
    $check_stmt->bind_param("s", $last_four_digits);
    $check_stmt->execute();
    $check_stmt->store_result();
    
    if ($check_stmt->num_rows > 0) {
        $check_stmt->close();
        return ["valid" => false, "error" => "4 digit terakhir No. Kad Pengenalan ini sudah didaftarkan"];
    }
    $check_stmt->close();
    
    return ["valid" => true];
}

function validateUmur($ic) {
    if (empty($ic)) {
        return ["valid" => false, "error" => "Sila masukkan IC terlebih dahulu"];
    }
    
    $ic_no_dash = str_replace("-", "", $ic);
    if (strlen($ic_no_dash) < 6) {
        return ["valid" => false, "error" => "Format IC tidak lengkap"];
    }
    
    $yearPart = substr($ic_no_dash, 0, 2);
    $monthPart = substr($ic_no_dash, 2, 2);
    $dayPart = substr($ic_no_dash, 4, 2);
    
    $year = ($yearPart >= 50) ? (1900 + (int)$yearPart) : (2000 + (int)$yearPart);
    
    $birthDate = new DateTime($year . '-' . $monthPart . '-' . $dayPart);
    $today = new DateTime();
    
    $age = $today->diff($birthDate)->y;
    
    if ($age < 18) {
        return [
            "valid" => false, 
            "error" => "❌ KELAYAKAN UMUR GAGAL! Anda hanya berumur {$age} tahun. Minimum: 18 tahun.",
            "umur" => $age
        ];
    }
    
    if ($age > 60) {
        return [
            "valid" => false, 
            "error" => "❌ KELAYAKAN UMUR GAGAL! Anda sudah berumur {$age} tahun. Maksimum: 60 tahun.",
            "umur" => $age
        ];
    }
    
    return [
        "valid" => true,
        "umur" => $age
    ];
}

function validateNamaIslam($nama) {
    $nama = trim($nama);
    
    if (preg_match("/[0-9]/", $nama)) {
        return ["valid" => false, "error" => "❌ Nama tidak boleh mengandungi ANGKA"];
    }
    
    if (strlen($nama) < 5) {
        return ["valid" => false, "error" => "Nama terlalu pendek (minimum 5 aksara)"];
    }
    
    if (!preg_match("/^[A-Za-z\s\-']+$/", $nama)) {
        return ["valid" => false, "error" => "Nama hanya boleh mengandungi huruf, ruang, tanda '-' dan apostrophe (')"];
    }
    
    $namaUpper = strtoupper($nama);
    $hasBin = strpos($namaUpper, ' BIN ') !== false;
    $hasBinti = strpos($namaUpper, ' BINTI ') !== false;
    
    if (!$hasBin && !$hasBinti) {
        return ["valid" => false, "error" => "Nama Islam mesti mengandungi 'BIN' atau 'BINTI'"];
    }
    
    return ["valid" => true];
}

function validateNoTelefon($no_tel) {
    $no_tel = trim($no_tel);
    
    if (preg_match("/[A-Za-z]/", $no_tel)) {
        return ["valid" => false, "error" => "❌ No Telefon tidak boleh mengandungi HURUF"];
    }
    
    $digitsOnly = preg_replace("/[^0-9]/", "", $no_tel);
    
    if (!preg_match("/^01[0-9]{8,9}$/", $digitsOnly)) {
        return ["valid" => false, "error" => "Format No Telefon tidak sah. Contoh: 0123456789"];
    }
    
    return ["valid" => true];
}

// ================== DATA RUMAH FELDA ==================

$rumah_felda = [];
for($i = 1; $i <= 97; $i++) {
    $rumah_felda[] = [
        'no' => $i,
        'label' => "No. $i FELDA Bersia"
    ];
}
$rumah_a = [2, 3, 5, 6, 7, 9, 11, 13, 15, 18, 20, 22, 24, 27, 29, 31, 33, 35, 38, 40, 43, 46, 49, 52, 55, 58, 61, 64, 68, 72, 76, 80, 85, 90, 95];
foreach($rumah_a as $no) {
    $rumah_felda[] = [
        'no' => $no . 'A',
        'label' => "No. {$no}A FELDA Bersia"
    ];
}

usort($rumah_felda, function($a, $b) {
    $num_a = (int)filter_var($a['no'], FILTER_SANITIZE_NUMBER_INT);
    $num_b = (int)filter_var($b['no'], FILTER_SANITIZE_NUMBER_INT);
    if ($num_a == $num_b) {
        return (strpos($a['no'], 'A') !== false) ? 1 : -1;
    }
    return $num_a - $num_b;
});

// ================== AMBIL DATA POST ==================

$nama = isset($_POST['nama']) ? trim($_POST['nama']) : '';
$ic = isset($_POST['ic']) ? trim($_POST['ic']) : '';
$umur = isset($_POST['umur']) ? (int)$_POST['umur'] : '';
$no_rumah = isset($_POST['no_rumah']) ? $_POST['no_rumah'] : '';
$block = isset($_POST['block']) ? $_POST['block'] : '';
$peringkat = isset($_POST['peringkat']) ? $_POST['peringkat'] : '';
$poskod = "33320";
$no_tel = isset($_POST['no_tel']) ? trim($_POST['no_tel']) : '';
$status_perkahwinan = isset($_POST['status_perkahwinan']) ? $_POST['status_perkahwinan'] : 'Bujang';

// ================== PROSES PENDAFTARAN ==================

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $kata_laluan = $_POST['kata_laluan'];
    $kata_laluan2 = $_POST['kata_laluan2'];
    
    $validation_passed = true;

    // Validasi IC
    $icValidation = validateIC($ic, $conn);
    if (!$icValidation['valid']) {
        $error = "❌ " . $icValidation['error'];
        $clear_field = "ic";
        $ic = "";
        $umur = "";
        $validation_passed = false;
    }
    
    // Validasi Umur
    if ($validation_passed) {
        $umurValidation = validateUmur($ic);
        if (!$umurValidation['valid']) {
            $error = $umurValidation['error'];
            $clear_field = "ic";
            $ic = "";
            $umur = "";
            $validation_passed = false;
        } else {
            $umur = $umurValidation['umur'];
        }
    }
    
    // Validasi Nama
    if ($validation_passed) {
        $namaValidation = validateNamaIslam($nama);
        if (!$namaValidation['valid']) {
            $error = $namaValidation['error'];
            $clear_field = "nama";
            $nama = "";
            $validation_passed = false;
        }
    }
    
    // Validasi No Telefon
    if ($validation_passed) {
        $telValidation = validateNoTelefon($no_tel);
        if (!$telValidation['valid']) {
            $error = $telValidation['error'];
            $clear_field = "no_tel";
            $no_tel = "";
            $validation_passed = false;
        }
    }
    
    // Validasi Kata Laluan
    if ($validation_passed) {
        if ($kata_laluan !== $kata_laluan2) {
            $error = "❌ Kata laluan tidak sama.";
            $clear_field = "password";
            $validation_passed = false;
        } elseif (strlen($kata_laluan) < 6) {
            $error = "❌ Kata laluan mesti sekurang-kurangnya 6 aksara.";
            $clear_field = "password";
            $validation_passed = false;
        } elseif (!preg_match('/[A-Z]/', $kata_laluan)) {
            $error = "❌ Kata laluan mesti mempunyai sekurang-kurangnya satu huruf besar.";
            $clear_field = "password";
            $validation_passed = false;
        } elseif (!preg_match('/[!@#$%^&*(),.?":{}|<>]/', $kata_laluan)) {
            $error = "❌ Kata laluan mesti mempunyai sekurang-kurangnya satu simbol (!@#$%^&* dll).";
            $clear_field = "password";
            $validation_passed = false;
        }
    }
    
    // Validasi Alamat
    if ($validation_passed) {
        if (empty($no_rumah)) {
            $error = "❌ Sila pilih No. Rumah anda.";
            $clear_field = "no_rumah";
            $validation_passed = false;
        } elseif (empty($block)) {
            $error = "❌ Sila pilih Block.";
            $clear_field = "block";
            $validation_passed = false;
        } elseif (empty($peringkat)) {
            $error = "❌ Sila pilih Peringkat.";
            $clear_field = "peringkat";
            $validation_passed = false;
        }
    }
    
    // Simpan Data jika semua validasi lulus
    if ($validation_passed) {
        // Calculate tarikh_lahir dari IC
        $ic_no_dash = str_replace("-", "", $ic);
        $tahun_lahir_2digit = substr($ic_no_dash, 0, 2);
        $tahun_lahir_4digit = (int)$tahun_lahir_2digit < 50 ? (2000 + (int)$tahun_lahir_2digit) : (1900 + (int)$tahun_lahir_2digit);
        $bulan = substr($ic_no_dash, 2, 2);
        $hari = substr($ic_no_dash, 4, 2);
        $tarikh_lahir = $tahun_lahir_4digit . '-' . $bulan . '-' . $hari;
        
        // Format data
        $nama_caps = strtoupper($nama);
        $kata_laluan_hashed = hash('sha256', $kata_laluan);
        $alamat_penuh = strtoupper($no_rumah) . ", BLOCK " . $block . ", PERINGKAT " . $peringkat . ", POSKOD: " . $poskod;

        // Start transaction
        $conn->begin_transaction();
        
        try {
            // Double-check 4 digit terakhir
            $last_four_digits = substr($ic, -4);
            $check_ic_stmt = $conn->prepare("SELECT no_kp FROM users WHERE RIGHT(no_kp, 4) = ?");
            $check_ic_stmt->bind_param("s", $last_four_digits);
            $check_ic_stmt->execute();
            $check_ic_stmt->store_result();
            
            if ($check_ic_stmt->num_rows > 0) {
                $check_ic_stmt->close();
                $conn->rollback();
                $error = "❌ 4 digit terakhir No. Kad Pengenalan ini sudah didaftarkan.";
                $clear_field = "ic";
                $ic = "";
                $umur = "";
            } else {
                $check_ic_stmt->close();
                
                // Insert into users table dengan status 'Belum Aktif'
                $status_keahlian = "Pending";
                
                $stmt_user = $conn->prepare("INSERT INTO users (nama, no_kp, kata_laluan, role, status_keahlian) VALUES (?, ?, ?, 'ahli', ?)");
                $stmt_user->bind_param("ssss", $nama_caps, $ic, $kata_laluan_hashed, $status_keahlian);
                
                if (!$stmt_user->execute()) {
                    throw new Exception("Gagal menyimpan data pengguna: " . $stmt_user->error);
                }
                
                $id_user = $stmt_user->insert_id;
                $stmt_user->close();

                // Insert into ahli table
                $stmt_ahli = $conn->prepare("INSERT INTO ahli (id_user, alamat, tarikh_lahir, status_perkahwinan, no_telefon) VALUES (?, ?, ?, ?, ?)");
                $stmt_ahli->bind_param("issss", $id_user, $alamat_penuh, $tarikh_lahir, $status_perkahwinan, $no_tel);
                
                if (!$stmt_ahli->execute()) {
                    throw new Exception("Gagal menyimpan data ahli");
                }
                $stmt_ahli->close();
                
                // Tambah rekod pembayaran pendaftaran
                $yuran_pendaftaran = 20.00;
                $tarikh_sekarang = date('Y-m-d H:i:s');
                $keterangan_yuran = "Yuran Pendaftaran Ahli Baru - Belum Dibayar";
                
                // Check if pembayaran table exists
                $table_check = $conn->query("SHOW TABLES LIKE 'pembayaran'");
                if ($table_check->num_rows == 0) {
                    // Create pembayaran table
                    $create_table = "CREATE TABLE pembayaran (
                        id_bayaran INT AUTO_INCREMENT PRIMARY KEY,
                        id_user INT NOT NULL,
                        jumlah DECIMAL(10,2) NOT NULL,
                        tarikh_bayar DATETIME NOT NULL,
                        kaedah_bayaran VARCHAR(50),
                        status_bayaran VARCHAR(50) DEFAULT 'Belum Dibayar',
                        keterangan TEXT,
                        jenis_bayaran VARCHAR(50) DEFAULT 'Yuran Pendaftaran',
                        bukti_bayaran VARCHAR(255),
                        tarikh_dibuat TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                        FOREIGN KEY (id_user) REFERENCES users(id_user) ON DELETE CASCADE
                    )";
                    $conn->query($create_table);
                }
                
                $bayaran_stmt = $conn->prepare("INSERT INTO pembayaran (id_user, jumlah, tarikh_bayar, kaedah_bayaran, status_bayaran, keterangan, jenis_bayaran) VALUES (?, ?, ?, ?, ?, ?, ?)");
                $kaedah = "Belum Dibayar";
                $status = "Belum Dibayar";
                $jenis = "Yuran Pendaftaran";
                $bayaran_stmt->bind_param("idsssss", $id_user, $yuran_pendaftaran, $tarikh_sekarang, $kaedah, $status, $keterangan_yuran, $jenis);
                $bayaran_stmt->execute();
                $bayaran_stmt->close();
                
                // Commit transaction
                $conn->commit();
                
                // ========== HANTAR EMAIL NOTIFICATION KE ADMIN ==========
                $admin_email = "zahirzainal5@gmail.com"; // <-- TUKAR EMAIL ADMIN
                
                // Call email function
                $email_sent = sendAdminNotification($nama_caps, $ic, $umur, $alamat_penuh, $no_tel, $status_perkahwinan, $admin_email);
                
                // Optional: Log email status
                if ($email_sent) {
                    error_log("Email notification sent successfully to: " . $admin_email);
                } else {
                    error_log("Email notification failed to send to: " . $admin_email);
                }
                
                // Optional: Multiple admins
                // $admin_emails = ["admin1@example.com", "admin2@example.com"];
                // foreach ($admin_emails as $email) {
                //     sendAdminNotification($nama_caps, $ic, $umur, $alamat_penuh, $no_tel, $status_perkahwinan, $email);
                // }
                
                // SET SUCCESS DATA untuk display
                $success = "BERJAYA";
                $ic_display = $ic;
                $umur_display = $umur;
                $alamat_display = $alamat_penuh;
                $no_tel_display = $no_tel;
                $status_perkahwinan_display = $status_perkahwinan;
                
                // Clear semua field untuk form
                $nama = "";
                $ic = "";
                $umur = "";
                $no_rumah = "";
                $block = "";
                $peringkat = "";
                $no_tel = "";
                $status_perkahwinan = "Bujang";
                
                // Log aktiviti
                $ip_address = $_SERVER['REMOTE_ADDR'];
                $log_stmt = $conn->prepare("INSERT INTO log_aktiviti (id_user, aktiviti, keterangan, ip_address) VALUES (?, 'Pendaftaran Ahli', ?, ?)");
                $keterangan = "Ahli baru: " . $nama_caps . " berjaya mendaftar (Status: Pending)";
                $log_stmt->bind_param("iss", $id_user, $keterangan, $ip_address);
                $log_stmt->execute();
                $log_stmt->close();
            }
            
        } catch (Exception $e) {
            // Rollback on error
            $conn->rollback();
            
            if (strpos($e->getMessage(), 'Duplicate entry') !== false) {
                $error = "❌ 4 digit terakhir No. Kad Pengenalan ini sudah didaftarkan.";
                $clear_field = "ic";
                $ic = "";
                $umur = "";
            } else {
                $error = "❌ Ralat: " . $e->getMessage();
            }
        }
    }
}

$conn->close();
?>
<!DOCTYPE html>
<html lang="ms">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Pendaftaran Ahli e-Khairat FELDA Bersia</title>
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
<style>
* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

body {
    font-family: 'Poppins', sans-serif;
    min-height: 100vh;
    background: linear-gradient(135deg, #0c2461 0%, #1e3799 50%, #4a69bd 100%);
    display: flex;
    justify-content: center;
    align-items: center;
    position: relative;
    overflow-x: hidden;
    padding: 10px;
}

body::before {
    content: '';
    position: absolute;
    width: 100%;
    height: 100%;
    background: url('assets/images/corak.png') repeat center/200px;
    opacity: 0.1;
    z-index: 0;
}

.main-container {
    width: 98%;
    max-width: 1600px;
    margin: 10px auto;
    display: grid;
    grid-template-columns: 380px 1fr;
    gap: 20px;
    align-items: start;
    position: relative;
    z-index: 1;
    min-height: 95vh;
    max-height: 95vh;
}

/* Left Panel */
.left-panel {
    background: rgba(255, 255, 255, 0.1);
    backdrop-filter: blur(10px);
    border-radius: 20px;
    padding: 25px;
    border: 1px solid rgba(255, 255, 255, 0.2);
    box-shadow: 0 20px 40px rgba(0, 0, 0, 0.3);
    height: fit-content;
    position: sticky;
    top: 10px;
}

.logo-container {
    text-align: center;
    margin-bottom: 20px;
}

.logo-container img {
    width: 120px;
    height: 120px;
    border-radius: 50%;
    border: 4px solid #00ff88;
    box-shadow: 0 0 25px rgba(0, 255, 136, 0.5);
    animation: logoFloat 3s ease-in-out infinite;
}

@keyframes logoFloat {
    0%, 100% { transform: translateY(0) rotate(0deg); }
    50% { transform: translateY(-10px) rotate(3deg); }
}

.welcome-text h1 {
    color: #fff;
    font-size: 1.8rem;
    margin-bottom: 10px;
    text-align: center;
    text-shadow: 0 0 20px rgba(0, 255, 136, 0.8);
}

.welcome-text h1 span {
    color: #00ff88;
}

.welcome-text p {
    color: rgba(255, 255, 255, 0.9);
    font-size: 0.9rem;
    line-height: 1.5;
    margin-bottom: 15px;
    text-align: center;
}

.features {
    margin-top: 15px;
}

.feature-item {
    display: flex;
    align-items: center;
    margin-bottom: 12px;
    padding: 12px;
    background: rgba(255, 255, 255, 0.05);
    border-radius: 10px;
    transition: transform 0.3s;
}

.feature-item:hover {
    transform: translateX(8px);
    background: rgba(0, 255, 136, 0.1);
}

.feature-icon {
    width: 40px;
    height: 40px;
    background: linear-gradient(135deg, #00ff88, #00cc6a);
    border-radius: 10px;
    display: flex;
    align-items: center;
    justify-content: center;
    margin-right: 15px;
    font-size: 1.2rem;
    color: #000;
    flex-shrink: 0;
}

.feature-text h3 {
    color: #00ff88;
    font-size: 1rem;
    margin-bottom: 3px;
}

.feature-text p {
    color: rgba(255, 255, 255, 0.7);
    font-size: 0.8rem;
    margin: 0;
    text-align: left;
}

/* Right Panel - Form */
.right-panel {
    background: rgba(22, 27, 34, 0.95);
    border-radius: 20px;
    padding: 25px 30px;
    border: 1px solid #30363d;
    box-shadow: 0 25px 50px rgba(0, 0, 0, 0.5);
    max-height: 95vh;
    overflow-y: auto;
    scrollbar-width: thin;
    scrollbar-color: #00ff88 #2d333b;
}

.right-panel::-webkit-scrollbar {
    width: 6px;
}

.right-panel::-webkit-scrollbar-track {
    background: #2d333b;
    border-radius: 10px;
}

.right-panel::-webkit-scrollbar-thumb {
    background: linear-gradient(135deg, #00ff88, #00cc6a);
    border-radius: 10px;
}

.form-header {
    text-align: center;
    margin-bottom: 20px;
}

.form-header h2 {
    color: #fff;
    font-size: 1.6rem;
    margin-bottom: 5px;
    text-shadow: 0 0 15px rgba(0, 255, 136, 0.5);
}

.form-header p {
    color: #a0a0a0;
    font-size: 0.85rem;
}

/* Form Grid */
.form-grid {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 15px 20px;
    margin-bottom: 15px;
}

.form-group {
    margin-bottom: 0;
}

.full-width {
    grid-column: span 3;
}

.half-width {
    grid-column: span 1;
}

.two-thirds {
    grid-column: span 2;
}

.form-group label {
    display: block;
    color: #a0a0a0;
    font-weight: 600;
    margin-bottom: 6px;
    font-size: 0.85rem;
}

.required::after {
    content: " *";
    color: #ff4757;
}

.form-input {
    width: 100%;
    padding: 10px 12px;
    background: #2d333b;
    border: 2px solid #444;
    border-radius: 10px;
    color: #fff;
    font-size: 0.9rem;
    transition: all 0.3s;
    font-family: 'Poppins', sans-serif;
}

.form-input:focus {
    outline: none;
    border-color: #00ff88;
    box-shadow: 0 0 0 3px rgba(0, 255, 136, 0.2);
}

.form-input.error {
    border-color: #ff4757;
}

.form-input.success {
    border-color: #00ff88;
}

/* Password Container */
.password-container {
    position: relative;
}

.password-container .form-input {
    padding-right: 45px;
}

.password-toggle {
    position: absolute;
    right: 12px;
    top: 50%;
    transform: translateY(-50%);
    background: none;
    border: none;
    color: #a0a0a0;
    cursor: pointer;
    font-size: 1rem;
    padding: 5px;
    transition: color 0.3s;
}

.password-toggle:hover {
    color: #00ff88;
}

.password-hints {
    margin-top: 5px;
    padding-left: 15px;
}

.password-hints li {
    color: #a0a0a0;
    font-size: 0.75rem;
    margin-bottom: 2px;
    list-style-type: none;
    position: relative;
}

.password-hints li::before {
    content: '✓';
    color: #00ff88;
    position: absolute;
    left: -15px;
}

/* Select Styling */
.select-wrapper {
    position: relative;
}

.select-wrapper::after {
    content: '▼';
    position: absolute;
    right: 12px;
    top: 50%;
    transform: translateY(-50%);
    color: #a0a0a0;
    pointer-events: none;
    font-size: 0.7rem;
}

.select-wrapper select {
    appearance: none;
    -webkit-appearance: none;
    -moz-appearance: none;
    cursor: pointer;
}

/* Validation Messages */
.validation-message {
    font-size: 0.75rem;
    margin-top: 4px;
    display: flex;
    align-items: center;
    gap: 4px;
}

.validation-message.error {
    color: #ff4757;
}

.validation-message.success {
    color: #00ff88;
}

.validation-message i {
    font-size: 0.8rem;
}

/* Address Preview */
.address-preview {
    background: rgba(0, 255, 136, 0.1);
    border: 2px dashed #00ff88;
    border-radius: 10px;
    padding: 10px;
    margin-top: 10px;
    text-align: center;
}

.address-preview p {
    color: #00ff88;
    font-weight: 600;
    margin: 0;
    font-size: 0.85rem;
}

/* Alerts */
.alert {
    padding: 12px 15px;
    border-radius: 10px;
    margin-bottom: 15px;
    display: flex;
    align-items: center;
    gap: 12px;
    animation: slideInDown 0.5s ease;
    font-size: 0.85rem;
}

@keyframes slideInDown {
    from {
        opacity: 0;
        transform: translateY(-20px);
    }
    to {
        opacity: 1;
        transform: translateY(0);
    }
}

.alert-error {
    background: linear-gradient(135deg, #ff4757, #c44569);
    color: white;
}

.alert i {
    font-size: 1.2rem;
}

/* Submit Button */
.submit-container {
    text-align: center;
    margin-top: 15px;
}

.btn-submit {
    background: linear-gradient(135deg, #00ff88, #00cc6a);
    color: #000;
    border: none;
    padding: 12px 40px;
    font-size: 1rem;
    font-weight: 700;
    border-radius: 12px;
    cursor: pointer;
    transition: all 0.3s;
    display: inline-flex;
    align-items: center;
    gap: 10px;
    text-transform: uppercase;
    letter-spacing: 1px;
    box-shadow: 0 10px 30px rgba(0, 255, 136, 0.3);
}

.btn-submit:hover {
    transform: translateY(-3px);
    box-shadow: 0 15px 40px rgba(0, 255, 136, 0.5);
}

.btn-submit:active {
    transform: translateY(-1px);
}

/* Login Link */
.login-link {
    text-align: center;
    margin-top: 15px;
    color: #a0a0a0;
    font-size: 0.9rem;
}

.login-link a {
    color: #00ff88;
    text-decoration: none;
    font-weight: 600;
    transition: color 0.3s;
}

.login-link a:hover {
    color: #00cc6a;
    text-decoration: underline;
}

/* Age Validation */
.age-display {
    background: rgba(0, 255, 136, 0.1);
    border-radius: 8px;
    padding: 8px;
    margin-top: 6px;
    display: none;
    font-size: 0.75rem;
}

.age-display.show {
    display: block;
    animation: fadeIn 0.3s ease;
}

@keyframes fadeIn {
    from { opacity: 0; }
    to { opacity: 1; }
}

.age-display.valid {
    background: rgba(0, 255, 136, 0.1);
    border-left: 3px solid #00ff88;
}

.age-display.invalid {
    background: rgba(255, 71, 87, 0.1);
    border-left: 3px solid #ff4757;
}

/* ========================================= */
/* SUCCESS MODAL STYLES - FIXED LAYOUT */
/* ========================================= */

/* Confetti */
.confetti {
    position: fixed;
    width: 8px;
    height: 8px;
    top: -10px;
    z-index: 5000;
    animation: confetti-fall 3s linear forwards;
}

@keyframes confetti-fall {
    to {
        transform: translateY(100vh) rotate(720deg);
        opacity: 0;
    }
}

/* Success Modal Container */
.success-modal-enhanced {
    background: white;
    border-radius: 20px;
    max-width: 650px;
    width: 95%;
    margin: 0 auto;
    box-shadow: 0 30px 80px rgba(0, 0, 0, 0.3);
    overflow: hidden;
    animation: modalPopIn 0.6s cubic-bezier(0.68, -0.55, 0.265, 1.55);
}

@keyframes modalPopIn {
    0% {
        opacity: 0;
        transform: scale(0.5) translateY(-50px);
    }
    60% {
        transform: scale(1.05) translateY(0);
    }
    100% {
        opacity: 1;
        transform: scale(1) translateY(0);
    }
}

/* Header */
.success-header {
    background: linear-gradient(135deg, #10b981 0%, #059669 100%);
    padding: 35px 25px;
    text-align: center;
    position: relative;
    overflow: hidden;
}

.success-header::before {
    content: '';
    position: absolute;
    top: -50%;
    right: -50%;
    width: 200%;
    height: 200%;
    background: radial-gradient(circle, rgba(255,255,255,0.15) 0%, transparent 70%);
    animation: shimmer 4s linear infinite;
}

@keyframes shimmer {
    0%, 100% { transform: translate(0, 0) rotate(0deg); }
    50% { transform: translate(-20px, -20px) rotate(180deg); }
}

/* Checkmark */
.success-checkmark {
    width: 100px;
    height: 100px;
    margin: 0 auto 20px;
    position: relative;
    z-index: 2;
    animation: checkBounce 0.8s ease-out;
}

@keyframes checkBounce {
    0% { opacity: 0; transform: scale(0); }
    50% { opacity: 1; transform: scale(1.2); }
    70% { transform: scale(0.9); }
    100% { transform: scale(1); }
}

.success-checkmark-circle {
    width: 100px;
    height: 100px;
    background: white;
    border-radius: 50%;
    box-shadow: 0 8px 25px rgba(16, 185, 129, 0.3);
    display: flex;
    align-items: center;
    justify-content: center;
}

.checkmark-icon {
    font-size: 50px;
    color: #10b981;
    animation: checkPop 0.5s ease-out 0.4s both;
}

@keyframes checkPop {
    0% { opacity: 0; transform: scale(0); }
    50% { transform: scale(1.3); }
    100% { opacity: 1; transform: scale(1); }
}

/* Title */
.success-title {
    font-size: 1.8rem;
    color: white;
    font-weight: 800;
    margin-bottom: 8px;
    position: relative;
    z-index: 2;
    animation: slideInFromTop 0.6s ease-out 0.3s both;
}

.success-subtitle {
    color: rgba(255, 255, 255, 0.95);
    font-size: 1rem;
    position: relative;
    z-index: 2;
    animation: slideInFromTop 0.6s ease-out 0.4s both;
}

@keyframes slideInFromTop {
    from { opacity: 0; transform: translateY(-20px); }
    to { opacity: 1; transform: translateY(0); }
}

/* Info Grid - FIXED LAYOUT */
.success-info-grid {
    padding: 25px;
    display: grid;
    grid-template-columns: 1fr;
    gap: 12px;
    background: #f9fafb;
}

.success-info-card {
    background: linear-gradient(135deg, #ffffff 0%, #f0fdf4 100%);
    border-radius: 12px;
    padding: 15px;
    display: flex;
    align-items: center;
    gap: 12px;
    box-shadow: 0 2px 8px rgba(0, 0, 0, 0.06);
    animation: slideInFromLeft 0.4s ease-out both;
    transition: all 0.3s ease;
    border: 1px solid #e5e7eb;
}

.success-info-card:hover {
    transform: translateX(5px);
    box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
    border-color: #10b981;
}

/* Stagger animation */
.success-info-card:nth-child(1) { animation-delay: 0.5s; }
.success-info-card:nth-child(2) { animation-delay: 0.6s; }
.success-info-card:nth-child(3) { animation-delay: 0.7s; }
.success-info-card:nth-child(4) { animation-delay: 0.8s; }
.success-info-card:nth-child(5) { animation-delay: 0.9s; }
.success-info-card:nth-child(6) { animation-delay: 1.0s; }
.success-info-card:nth-child(7) { animation-delay: 1.1s; }
.success-info-card:nth-child(8) { animation-delay: 1.2s; }

@keyframes slideInFromLeft {
    from { opacity: 0; transform: translateX(-30px); }
    to { opacity: 1; transform: translateX(0); }
}

/* Icon */
.info-icon {
    width: 45px;
    height: 45px;
    background: linear-gradient(135deg, #10b981 0%, #059669 100%);
    border-radius: 10px;
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
    box-shadow: 0 3px 10px rgba(16, 185, 129, 0.25);
}

.info-icon i {
    font-size: 1.3rem;
    color: white;
}

/* Content */
.info-content {
    flex: 1;
    min-width: 0;
}

.info-label {
    font-size: 0.7rem;
    color: #059669;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    margin-bottom: 3px;
}

.info-value {
    font-size: 0.95rem;
    color: #065f46;
    font-weight: 600;
    word-break: break-word;
    line-height: 1.4;
}

/* Status Badge */
.status-badge {
    background: linear-gradient(135deg, #fbbf24 0%, #f59e0b 100%);
    color: white;
    padding: 6px 14px;
    border-radius: 15px;
    font-size: 0.85rem;
    font-weight: 700;
    display: inline-flex;
    align-items: center;
    gap: 6px;
    animation: badgePulse 2s ease-in-out infinite;
}

@keyframes badgePulse {
    0%, 100% { box-shadow: 0 3px 10px rgba(251, 191, 36, 0.4); }
    50% { box-shadow: 0 5px 15px rgba(251, 191, 36, 0.6); }
}

/* Action Section */
.success-action-section {
    padding: 25px;
    background: white;
    text-align: center;
    border-top: 2px solid #e5e7eb;
}

.btn-login-enhanced {
    background: linear-gradient(135deg, #10b981 0%, #059669 100%);
    color: white;
    padding: 16px 40px;
    border: none;
    border-radius: 50px;
    font-size: 1.1rem;
    font-weight: 700;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    gap: 10px;
    text-decoration: none;
    box-shadow: 0 8px 25px rgba(16, 185, 129, 0.4);
    transition: all 0.3s;
    animation: buttonPulse 2s ease-in-out infinite;
}

@keyframes buttonPulse {
    0%, 100% {
        transform: scale(1);
        box-shadow: 0 8px 25px rgba(16, 185, 129, 0.4);
    }
    50% {
        transform: scale(1.05);
        box-shadow: 0 12px 35px rgba(16, 185, 129, 0.6);
    }
}

.btn-login-enhanced:hover {
    transform: translateY(-3px) scale(1.05);
    box-shadow: 0 12px 35px rgba(16, 185, 129, 0.6);
    animation: none;
}

/* Responsive */
@media (max-width: 1400px) {
    .main-container {
        grid-template-columns: 320px 1fr;
    }
    
    .form-grid {
        grid-template-columns: repeat(2, 1fr);
    }
    
    .full-width {
        grid-column: span 2;
    }
}

@media (max-width: 1024px) {
    .main-container {
        grid-template-columns: 1fr;
        gap: 20px;
        max-height: none;
    }
    
    .left-panel {
        position: static;
    }
    
    .right-panel {
        max-height: none;
    }
    
    .form-grid {
        grid-template-columns: 1fr;
    }
    
    .full-width,
    .half-width,
    .two-thirds {
        grid-column: span 1;
    }
}

@media (max-width: 768px) {
    body {
        padding: 5px;
    }
    
    .main-container {
        width: 100%;
        padding: 0;
    }
    
    .left-panel,
    .right-panel {
        padding: 20px;
    }
    
    .welcome-text h1 {
        font-size: 1.5rem;
    }
    
    .form-header h2 {
        font-size: 1.4rem;
    }
    
    .success-modal-enhanced {
        width: 98%;
        border-radius: 15px;
    }
    
    .success-header {
        padding: 25px 20px;
    }
    
    .success-title {
        font-size: 1.5rem;
    }
    
    .success-checkmark {
        width: 80px;
        height: 80px;
    }
    
    .success-checkmark-circle {
        width: 80px;
        height: 80px;
    }
    
    .checkmark-icon {
        font-size: 40px;
    }
    
    .success-info-grid {
        padding: 20px;
        gap: 10px;
    }
    
    .success-info-card {
        padding: 12px;
    }
    
    .info-icon {
        width: 40px;
        height: 40px;
    }
    
    .info-icon i {
        font-size: 1.1rem;
    }
    
    .info-label {
        font-size: 0.65rem;
    }
    
    .info-value {
        font-size: 0.9rem;
    }
    
    .btn-login-enhanced {
        padding: 14px 30px;
        font-size: 1rem;
    }
}
</style>
</head>
<body>

<div class="main-container">
    <!-- Left Panel - Information -->
    <div class="left-panel">
        <div class="logo-container">
            <img src="assets/images/logo masjid.png" alt="Logo Masjid" id="logo">
        </div>
        
        <div class="welcome-text">
            <h1>Daftar Ahli <span>e-Khairat</span></h1>
            <p>Sistem e-Khairat FELDA Bersia - Platform digital untuk urusan khairat, pembayaran yuran dan tuntutan secara online.</p>
        </div>
        
        <div class="features">
            <div class="feature-item">
                <div class="feature-icon">
                    <i class="fas fa-shield-alt"></i>
                </div>
                <div class="feature-text">
                    <h3>Sistem Selamat</h3>
                    <p>Data dilindungi dengan kriptografi</p>
                </div>
            </div>
            
            <div class="feature-item">
                <div class="feature-icon">
                    <i class="fas fa-bolt"></i>
                </div>
                <div class="feature-text">
                    <h3>Pembayaran Cepat</h3>
                    <p>Bayar yuran dengan mudah</p>
                </div>
            </div>
            
            <div class="feature-item">
                <div class="feature-icon">
                    <i class="fas fa-headset"></i>
                </div>
                <div class="feature-text">
                    <h3>Bantuan 24/7</h3>
                    <p>Sokongan bila-bila masa</p>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Right Panel - Registration Form / Success -->
    <div class="right-panel">
        <?php if($error): ?>
        <div class="alert alert-error">
            <i class="fas fa-exclamation-triangle"></i>
            <div><?= htmlspecialchars($error) ?></div>
        </div>
        <?php endif; ?>
        
        <?php if($success === "BERJAYA"): ?>
        <!-- Enhanced Success Modal -->
        <div class="success-modal-enhanced">
            <!-- Animated Header -->
            <div class="success-header">
                <div class="success-checkmark">
                    <div class="success-checkmark-circle">
                        <i class="fas fa-check checkmark-icon"></i>
                    </div>
                </div>
                <h2 class="success-title">PENDAFTARAN BERJAYA!</h2>
                <p class="success-subtitle">Akaun anda telah berjaya didaftarkan 🎉</p>
            </div>

            <!-- Info Grid dengan Animation -->
            <div class="success-info-grid">
                <!-- IC -->
                <div class="success-info-card">
                    <div class="info-icon">
                        <i class="fas fa-id-card"></i>
                    </div>
                    <div class="info-content">
                        <div class="info-label">No. Kad Pengenalan</div>
                        <div class="info-value"><?php echo htmlspecialchars($ic_display); ?></div>
                    </div>
                </div>

                <!-- Nama -->
                <div class="success-info-card">
                    <div class="info-icon">
                        <i class="fas fa-user"></i>
                    </div>
                    <div class="info-content">
                        <div class="info-label">Nama</div>
                        <div class="info-value"><?php echo htmlspecialchars($nama_caps); ?></div>
                    </div>
                </div>

                <!-- Umur -->
                <div class="success-info-card">
                    <div class="info-icon">
                        <i class="fas fa-birthday-cake"></i>
                    </div>
                    <div class="info-content">
                        <div class="info-label">Umur</div>
                        <div class="info-value"><?php echo htmlspecialchars($umur_display); ?> tahun</div>
                    </div>
                </div>

                <!-- Alamat -->
                <div class="success-info-card">
                    <div class="info-icon">
                        <i class="fas fa-map-marker-alt"></i>
                    </div>
                    <div class="info-content">
                        <div class="info-label">Alamat</div>
                        <div class="info-value"><?php echo htmlspecialchars($alamat_display); ?></div>
                    </div>
                </div>

                <!-- No Telefon -->
                <div class="success-info-card">
                    <div class="info-icon">
                        <i class="fas fa-phone"></i>
                    </div>
                    <div class="info-content">
                        <div class="info-label">No. Telefon</div>
                        <div class="info-value"><?php echo htmlspecialchars($no_tel_display); ?></div>
                    </div>
                </div>

                <!-- Status Perkahwinan -->
                <div class="success-info-card">
                    <div class="info-icon">
                        <i class="fas fa-heart"></i>
                    </div>
                    <div class="info-content">
                        <div class="info-label">Status Perkahwinan</div>
                        <div class="info-value"><?php echo htmlspecialchars($status_perkahwinan_display); ?></div>
                    </div>
                </div>

                <!-- Yuran -->
                <div class="success-info-card">
                    <div class="info-icon">
                        <i class="fas fa-money-bill-wave"></i>
                    </div>
                    <div class="info-content">
                        <div class="info-label">Yuran Pendaftaran</div>
                        <div class="info-value">RM<?php echo number_format($yuran_display, 2); ?></div>
                    </div>
                </div>

                <!-- Status Keahlian -->
                <div class="success-info-card">
                    <div class="info-icon">
                        <i class="fas fa-info-circle"></i>
                    </div>
                    <div class="info-content">
                        <div class="info-label">Status Keahlian</div>
                        <div class="info-value">
                            <span class="status-badge">
                                <i class="fas fa-clock"></i>
                                <?php echo htmlspecialchars($status_keahlian_display); ?>
                            </span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Action Section -->
            <div class="success-action-section">
                <a href="index.php" class="btn-login-enhanced">
                    <i class="fas fa-sign-in-alt"></i>
                    <span>LOG MASUK KE SISTEM</span>
                </a>
            </div>
        </div>

        <!-- Confetti JavaScript -->
        <script>
        // Generate Confetti
        function createConfetti() {
            const colors = ['#10b981', '#059669', '#fbbf24', '#f59e0b', '#ec4899', '#8b5cf6', '#3b82f6', '#06b6d4'];
            for (let i = 0; i < 150; i++) {
                setTimeout(() => {
                    const confetti = document.createElement('div');
                    confetti.className = 'confetti';
                    confetti.style.left = Math.random() * 100 + '%';
                    confetti.style.background = colors[Math.floor(Math.random() * colors.length)];
                    confetti.style.animationDuration = (Math.random() * 2 + 2) + 's';
                    confetti.style.animationDelay = (Math.random() * 0.5) + 's';
                    document.body.appendChild(confetti);
                    
                    setTimeout(() => confetti.remove(), 4000);
                }, i * 20);
            }
        }

        // Trigger confetti on page load
        if (document.querySelector('.success-modal-enhanced')) {
            createConfetti();
            
            // Repeat confetti after 3 seconds
            setTimeout(createConfetti, 3000);
        }
        </script>
        
        <?php else: ?>
        
        <div class="form-header">
            <h2>Maklumat Pendaftaran</h2>
            <p>Sila isi semua maklumat dengan betul</p>
        </div>
        
        <form method="POST" action="" id="registrationForm" onsubmit="return validateForm()">
            <div class="form-grid">
                <!-- Nama Penuh -->
                <div class="form-group full-width">
                    <label class="required">Nama Penuh</label>
                    <input type="text" name="nama" id="nama" 
                           class="form-input" 
                           placeholder="AHMAD BIN ALI atau SITI BINTI MAHMUD"
                           value="<?= htmlspecialchars($nama) ?>"
                           oninput="validateName(this)">
                    <div class="validation-message" id="nama-validation"></div>
                </div>
                
                <!-- No. Kad Pengenalan -->
                <div class="form-group">
                    <label class="required">No. Kad Pengenalan</label>
                    <input type="text" name="ic" id="ic" 
                           class="form-input"
                           placeholder="900101-08-1234"
                           maxlength="14"
                           value="<?= htmlspecialchars($ic) ?>"
                           oninput="formatIC(this)">
                    <div class="validation-message" id="ic-validation"></div>
                </div>
                
                <!-- Umur -->
                <div class="form-group">
                    <label class="required">Umur</label>
                    <input type="text" name="umur" id="umur" 
                           class="form-input" 
                           readonly
                           value="<?= htmlspecialchars($umur) ?>">
                    <div class="age-display" id="age-validation"></div>
                </div>
                
                <!-- Status Perkahwinan -->
                <div class="form-group">
                    <label class="required">Status Perkahwinan</label>
                    <div class="select-wrapper">
                        <select name="status_perkahwinan" class="form-input">
                            <option value="Bujang" <?= $status_perkahwinan == 'Bujang' ? 'selected' : '' ?>>Bujang</option>
                            <option value="Berkahwin" <?= $status_perkahwinan == 'Berkahwin' ? 'selected' : '' ?>>Berkahwin</option>
                            <option value="Duda" <?= $status_perkahwinan == 'Duda' ? 'selected' : '' ?>>Duda</option>
                            <option value="Janda" <?= $status_perkahwinan == 'Janda' ? 'selected' : '' ?>>Janda</option>
                        </select>
                    </div>
                </div>
                
                <!-- No. Telefon -->
                <div class="form-group full-width">
                    <label class="required">No. Telefon</label>
                    <input type="text" name="no_tel" id="no_tel" 
                           class="form-input"
                           placeholder="0123456789"
                           value="<?= htmlspecialchars($no_tel) ?>"
                           oninput="formatPhone(this)">
                    <div class="validation-message" id="phone-validation"></div>
                </div>
                
                <!-- Cari Rumah -->
                <div class="form-group full-width">
                    <label>🔍 Cari No. Rumah</label>
                    <input type="text" id="searchHouse" 
                           class="form-input"
                           placeholder="Taip nombor rumah (cth: 25, 25A, 88)"
                           oninput="filterHouses()">
                </div>
                
                <!-- Pilih Rumah -->
                <div class="form-group">
                    <label class="required">No. Rumah</label>
                    <div class="select-wrapper">
                        <select name="no_rumah" id="no_rumah" 
                                class="form-input"
                                onchange="updateAddress()">
                            <option value="">-- Pilih Rumah --</option>
                            <?php foreach($rumah_felda as $rumah): ?>
                            <option value="<?= htmlspecialchars($rumah['label']) ?>"
                                <?= $no_rumah == $rumah['label'] ? 'selected' : '' ?>>
                                <?= htmlspecialchars($rumah['label']) ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                
                <!-- Block -->
                <div class="form-group">
                    <label class="required">Block</label>
                    <div class="select-wrapper">
                        <select name="block" id="block" 
                                class="form-input"
                                onchange="updateAddress()">
                            <option value="">-- Pilih Block --</option>
                            <?php for($i = 1; $i <= 25; $i++): ?>
                            <option value="<?= $i ?>" <?= $block == $i ? 'selected' : '' ?>>
                                Block <?= $i ?>
                            </option>
                            <?php endfor; ?>
                        </select>
                    </div>
                </div>
                
                <!-- Peringkat -->
                <div class="form-group">
                    <label class="required">Peringkat</label>
                    <div class="select-wrapper">
                        <select name="peringkat" id="peringkat" 
                                class="form-input"
                                onchange="updateAddress()">
                            <option value="">-- Pilih Peringkat --</option>
                            <?php for($i = 1; $i <= 4; $i++): ?>
                            <option value="<?= $i ?>" <?= $peringkat == $i ? 'selected' : '' ?>>
                                Peringkat <?= $i ?>
                            </option>
                            <?php endfor; ?>
                        </select>
                    </div>
                </div>
                
                <!-- Address Preview -->
                <div class="form-group full-width" id="addressPreview" style="display: none;">
                    <div class="address-preview">
                        <p id="previewText"></p>
                    </div>
                </div>
                
                <!-- Kata Laluan -->
                <div class="form-group two-thirds">
                    <label class="required">Kata Laluan</label>
                    <div class="password-container">
                        <input type="password" name="kata_laluan" id="kata_laluan" 
                               class="form-input"
                               placeholder="Masukkan kata laluan"
                               oninput="validatePassword()">
                        <button type="button" class="password-toggle" onclick="togglePassword('kata_laluan', this)">
                            <i class="fas fa-eye"></i>
                        </button>
                    </div>
                    <div class="validation-message" id="password-validation"></div>
                    <ul class="password-hints">
                        <li>Min 6 aksara, huruf besar & simbol</li>
                    </ul>
                </div>
                
                <!-- Ulang Kata Laluan -->
                <div class="form-group">
                    <label class="required">Ulang Kata Laluan</label>
                    <div class="password-container">
                        <input type="password" name="kata_laluan2" id="kata_laluan2" 
                               class="form-input"
                               placeholder="Ulang kata laluan"
                               oninput="validatePasswordMatch()">
                        <button type="button" class="password-toggle" onclick="togglePassword('kata_laluan2', this)">
                            <i class="fas fa-eye"></i>
                        </button>
                    </div>
                    <div class="validation-message" id="password2-validation"></div>
                </div>
            </div>
            
            <div class="submit-container">
                <button type="submit" class="btn-submit">
                    <i class="fas fa-user-plus"></i> Daftar Ahli
                </button>
            </div>
        </form>
        
        <div class="login-link">
            Sudah mempunyai akaun? <a href="index.php">Log Masuk di sini</a>
        </div>
        
        <?php endif; ?>
    </div>
</div>

<script>
function togglePassword(inputId, button) {
    const input = document.getElementById(inputId);
    const icon = button.querySelector('i');
    
    if (input.type === 'password') {
        input.type = 'text';
        icon.classList.remove('fa-eye');
        icon.classList.add('fa-eye-slash');
        button.classList.add('active');
    } else {
        input.type = 'password';
        icon.classList.remove('fa-eye-slash');
        icon.classList.add('fa-eye');
        button.classList.remove('active');
    }
}

function validateName(input) {
    const value = input.value.trim();
    const validation = document.getElementById('nama-validation');
    
    validation.className = 'validation-message';
    validation.innerHTML = '';
    
    if (value === '') {
        validation.classList.add('error');
        validation.innerHTML = '<i class="fas fa-exclamation-circle"></i> Sila isi nama';
        return false;
    }
    
    if (/[0-9]/.test(value)) {
        input.classList.add('error');
        validation.classList.add('error');
        validation.innerHTML = '<i class="fas fa-times-circle"></i> Nama tidak boleh ada angka';
        return false;
    }
    
    const upperValue = value.toUpperCase();
    if (!upperValue.includes(' BIN ') && !upperValue.includes(' BINTI ')) {
        input.classList.add('error');
        validation.classList.add('error');
        validation.innerHTML = '<i class="fas fa-times-circle"></i> Mesti ada BIN/BINTI';
        return false;
    }
    
    input.classList.remove('error');
    input.classList.add('success');
    validation.classList.add('success');
    validation.innerHTML = '<i class="fas fa-check-circle"></i> Sah';
    return true;
}

function formatIC(input) {
    let value = input.value.replace(/[^0-9]/g, '');
    
    let formatted = '';
    if (value.length > 0) formatted += value.substring(0, 6);
    if (value.length > 6) formatted += '-' + value.substring(6, 8);
    if (value.length > 8) formatted += '-' + value.substring(8, 12);
    
    input.value = formatted;
    validateIC(input);
    calculateAge();
}

function validateIC(input) {
    const value = input.value;
    const validation = document.getElementById('ic-validation');
    
    validation.className = 'validation-message';
    validation.innerHTML = '';
    
    const icRegex = /^\d{6}-\d{2}-\d{4}$/;
    
    if (!icRegex.test(value)) {
        input.classList.add('error');
        validation.classList.add('error');
        validation.innerHTML = '<i class="fas fa-times-circle"></i> Format IC tidak sah';
        return false;
    }
    
    const day = parseInt(value.substring(4, 6));
    const month = parseInt(value.substring(2, 4));
    
    if (month < 1 || month > 12) {
        input.classList.add('error');
        validation.classList.add('error');
        validation.innerHTML = '<i class="fas fa-times-circle"></i> Bulan tidak sah';
        return false;
    }
    
    if (day < 1 || day > 31) {
        input.classList.add('error');
        validation.classList.add('error');
        validation.innerHTML = '<i class="fas fa-times-circle"></i> Hari tidak sah';
        return false;
    }
    
    input.classList.remove('error');
    input.classList.add('success');
    validation.classList.add('success');
    validation.innerHTML = '<i class="fas fa-check-circle"></i> Sah';
    return true;
}

function calculateAge() {
    const icInput = document.getElementById('ic');
    const ageInput = document.getElementById('umur');
    const ageValidation = document.getElementById('age-validation');
    
    const value = icInput.value.replace(/-/g, '');
    
    if (value.length < 6) {
        ageInput.value = '';
        ageValidation.className = 'age-display';
        ageValidation.innerHTML = '';
        return;
    }
    
    const yearPart = parseInt(value.substring(0, 2));
    const monthPart = parseInt(value.substring(2, 4));
    const dayPart = parseInt(value.substring(4, 6));
    
    if (monthPart < 1 || monthPart > 12 || dayPart < 1 || dayPart > 31) {
        ageInput.value = '';
        ageValidation.className = 'age-display invalid';
        ageValidation.innerHTML = '<i class="fas fa-exclamation-triangle"></i> Tarikh tidak sah';
        return;
    }
    
    const year = (yearPart >= 50) ? 1900 + yearPart : 2000 + yearPart;
    const birthDate = new Date(year, monthPart - 1, dayPart);
    const today = new Date();
    
    if (birthDate > today) {
        ageInput.value = '';
        ageValidation.className = 'age-display invalid';
        ageValidation.innerHTML = '<i class="fas fa-exclamation-triangle"></i> Tarikh masa depan';
        return;
    }
    
    let age = today.getFullYear() - birthDate.getFullYear();
    const m = today.getMonth() - birthDate.getMonth();
    if (m < 0 || (m === 0 && today.getDate() < birthDate.getDate())) {
        age--;
    }
    
    ageInput.value = age;
    ageValidation.className = 'age-display show';
    
    if (age >= 18 && age <= 60) {
        ageValidation.classList.add('valid');
        ageValidation.classList.remove('invalid');
        ageValidation.innerHTML = '<i class="fas fa-check-circle"></i> Sah (' + age + ' thn)';
    } else {
        ageValidation.classList.add('invalid');
        ageValidation.classList.remove('valid');
        if (age < 18) {
            ageValidation.innerHTML = '<i class="fas fa-exclamation-triangle"></i> Bawah 18 thn';
        } else {
            ageValidation.innerHTML = '<i class="fas fa-exclamation-triangle"></i> Atas 60 thn';
        }
    }
}

function formatPhone(input) {
    let value = input.value.replace(/[^0-9]/g, '');
    
    if (value.length > 3 && value.length <= 6) {
        value = value.substring(0, 3) + '-' + value.substring(3);
    } else if (value.length > 6) {
        value = value.substring(0, 3) + '-' + value.substring(3, 9);
    }
    
    input.value = value;
    validatePhone(input);
}

function validatePhone(input) {
    const value = input.value.replace(/-/g, '');
    const validation = document.getElementById('phone-validation');
    
    validation.className = 'validation-message';
    validation.innerHTML = '';
    
    if (value === '') {
        validation.classList.add('error');
        validation.innerHTML = '<i class="fas fa-exclamation-circle"></i> Sila isi no telefon';
        return false;
    }
    
    const phoneRegex = /^01[0-9]{8,9}$/;
    
    if (!phoneRegex.test(value)) {
        input.classList.add('error');
        validation.classList.add('error');
        validation.innerHTML = '<i class="fas fa-times-circle"></i> Format tidak sah';
        return false;
    }
    
    input.classList.remove('error');
    input.classList.add('success');
    validation.classList.add('success');
    validation.innerHTML = '<i class="fas fa-check-circle"></i> Sah';
    return true;
}

function filterHouses() {
    const search = document.getElementById('searchHouse').value.toUpperCase();
    const select = document.getElementById('no_rumah');
    const options = select.options;
    
    for (let i = 0; i < options.length; i++) {
        const text = options[i].text.toUpperCase();
        if (text.includes(search) || search === '') {
            options[i].style.display = '';
        } else {
            options[i].style.display = 'none';
        }
    }
}

function updateAddress() {
    const rumah = document.getElementById('no_rumah').value;
    const block = document.getElementById('block').value;
    const peringkat = document.getElementById('peringkat').value;
    const preview = document.getElementById('addressPreview');
    const previewText = document.getElementById('previewText');
    
    if (rumah && block && peringkat) {
        preview.style.display = 'block';
        previewText.textContent = `${rumah}, Block ${block}, Peringkat ${peringkat}, Poskod 33320`;
    } else {
        preview.style.display = 'none';
    }
}

function validatePassword() {
    const password = document.getElementById('kata_laluan').value;
    const validation = document.getElementById('password-validation');
    
    validation.className = 'validation-message';
    validation.innerHTML = '';
    
    if (password.length < 6) {
        validation.classList.add('error');
        validation.innerHTML = '<i class="fas fa-times-circle"></i> Min 6 aksara';
        return false;
    }
    
    if (!/[A-Z]/.test(password)) {
        validation.classList.add('error');
        validation.innerHTML = '<i class="fas fa-times-circle"></i> Perlu huruf besar';
        return false;
    }
    
    if (!/[!@#$%^&*(),.?":{}|<>]/.test(password)) {
        validation.classList.add('error');
        validation.innerHTML = '<i class="fas fa-times-circle"></i> Perlu simbol';
        return false;
    }
    
    validation.classList.add('success');
    validation.innerHTML = '<i class="fas fa-check-circle"></i> Kuat';
    return true;
}

function validatePasswordMatch() {
    const password1 = document.getElementById('kata_laluan').value;
    const password2 = document.getElementById('kata_laluan2').value;
    const validation = document.getElementById('password2-validation');
    
    validation.className = 'validation-message';
    validation.innerHTML = '';
    
    if (password2 === '') {
        validation.classList.add('error');
        validation.innerHTML = '<i class="fas fa-exclamation-circle"></i> Sila ulang';
        return false;
    }
    
    if (password1 !== password2) {
        validation.classList.add('error');
        validation.innerHTML = '<i class="fas fa-times-circle"></i> Tidak sama';
        return false;
    }
    
    validation.classList.add('success');
    validation.innerHTML = '<i class="fas fa-check-circle"></i> Sama';
    return true;
}

function validateForm() {
    let isValid = true;
    
    const namaValid = validateName(document.getElementById('nama'));
    const icValid = validateIC(document.getElementById('ic'));
    const phoneValid = validatePhone(document.getElementById('no_tel'));
    const passwordValid = validatePassword();
    const passwordMatchValid = validatePasswordMatch();
    
    const noRumah = document.getElementById('no_rumah').value;
    const block = document.getElementById('block').value;
    const peringkat = document.getElementById('peringkat').value;
    
    if (!noRumah) {
        alert('Sila pilih No. Rumah');
        document.getElementById('no_rumah').focus();
        return false;
    }
    
    if (!block) {
        alert('Sila pilih Block');
        document.getElementById('block').focus();
        return false;
    }
    
    if (!peringkat) {
        alert('Sila pilih Peringkat');
        document.getElementById('peringkat').focus();
        return false;
    }
    
    const age = parseInt(document.getElementById('umur').value);
    if (age < 18 || age > 60) {
        alert('Umur mesti antara 18 hingga 60 tahun');
        document.getElementById('ic').focus();
        return false;
    }
    
    if (!namaValid || !icValid || !phoneValid || !passwordValid || !passwordMatchValid) {
        alert('Sila betulkan semua ralat');
        return false;
    }
    
    return true;
}

document.addEventListener('DOMContentLoaded', function() {
    if (document.getElementById('nama').value) validateName(document.getElementById('nama'));
    if (document.getElementById('ic').value) {
        validateIC(document.getElementById('ic'));
        calculateAge();
    }
    if (document.getElementById('no_tel').value) validatePhone(document.getElementById('no_tel'));
    if (document.getElementById('kata_laluan').value) validatePassword();
    if (document.getElementById('kata_laluan2').value) validatePasswordMatch();
    
    if (!document.getElementById('nama').value) {
        document.getElementById('nama').focus();
    }
    
    updateAddress();
});

<?php if($clear_field): ?>
document.addEventListener('DOMContentLoaded', function() {
    setTimeout(function() {
        <?php if($clear_field === "ic"): ?>
        document.getElementById('ic').focus();
        <?php elseif($clear_field === "nama"): ?>
        document.getElementById('nama').focus();
        <?php elseif($clear_field === "no_tel"): ?>
        document.getElementById('no_tel').focus();
        <?php elseif($clear_field === "password"): ?>
        document.getElementById('kata_laluan').focus();
        <?php endif; ?>
    }, 500);
});
<?php endif; ?>
</script>

</body>
</html>