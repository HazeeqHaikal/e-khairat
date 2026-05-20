<?php
session_start();
if (!isset($_SESSION['id']) || $_SESSION['role'] != "ahli") {
    header("Location: index.php");
    exit;
}

$nama_ahli = htmlspecialchars($_SESSION['nama'] ?? 'Ahli Berdaftar');
$id_ahli = $_SESSION['id'] ?? 'M001';

require_once __DIR__ . '/config.php';
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// Get profile image
$profile_image = 'assets/images/logo masjid.png';
if (!$conn->connect_error) {
    $profile_query = $conn->query("SELECT profile_image FROM users WHERE id_user='$id_ahli'");
    if ($profile_query && $profile_row = $profile_query->fetch_assoc()) {
        if (!empty($profile_row['profile_image']) && file_exists('uploads/profile/' . $profile_row['profile_image'])) {
            $profile_image = 'uploads/profile/' . $profile_row['profile_image'];
        }
    }
}

// Get ahli data for waris dropdown
$ahli_data = null;
$ahli_query = $conn->query("SELECT nama, no_kp FROM users WHERE id_user='$id_ahli'");
if ($ahli_query && $ahli_query->num_rows > 0) {
    $ahli_data = $ahli_query->fetch_assoc();
}

// Get waris data from users table
$waris_list = [];
$waris_query = $conn->query("SELECT nama_waris, no_kp_waris, hubungan_waris FROM users WHERE id_user='$id_ahli' AND nama_waris IS NOT NULL");
if ($waris_query) {
    while($row = $waris_query->fetch_assoc()) {
        if (!empty($row['nama_waris'])) {
            $waris_list[] = $row;
        }
    }
}

$error = "";
$success = "";

// ============================================
// ADD: SPECIAL VALIDATION - IF SI MATI = AHLI
// ============================================
$nama_simati_adalah_ahli = false;
$boleh_submit_jika_simati_ahli = false;

// Determine if can submit when si mati = ahli
$boleh_submit_jika_simati_ahli = (count($waris_list) > 0);
// === END ADD ===

// ============================================
// ADD: CHECK AHLI AKTIF STATUS
// ============================================
$ahli_aktif = false;
$stmt_aktif = $conn->prepare("SELECT status_keahlian FROM users WHERE id_user = ?");
$stmt_aktif->bind_param("s", $id_ahli);
$stmt_aktif->execute();
$res_aktif = $stmt_aktif->get_result();
if ($res_aktif->num_rows > 0) {
    $row_aktif = $res_aktif->fetch_assoc();
    if (strtolower($row_aktif['status_keahlian']) === 'aktif') {
        $ahli_aktif = true;
    }
}
$stmt_aktif->close();
// === END ADD ===

// ============================================
// VALIDATION: CHECK PAYMENT REQUIREMENTS
// ============================================
$can_submit_claim = false;
$validation_message = "";
$eligibility_status = "not_eligible";

// ADD: If not aktif, block immediately
if (!$ahli_aktif) {
    $validation_message = "Status keahlian anda tidak AKTIF. Anda tidak boleh membuat permohonan tuntutan.";
    $eligibility_status = "not_aktif";
} else {
    // Check 1: Registration payment (RM20)
    $has_paid_registration = false;
    $check_reg = $conn->query("SELECT id_pembayaran FROM pembayaran WHERE id_user='$id_ahli' AND status_bayaran='Dibayar' LIMIT 1");
    if($check_reg && $check_reg->num_rows > 0) {
        $has_paid_registration = true;
    }

    // Check 2: At least 1 month payment (RM10)
    $paid_months_count = 0;
    $check_monthly = $conn->query("SELECT COUNT(*) as total FROM bayaran WHERE id_ahli='$id_ahli' AND status='berjaya'");
    if($check_monthly) {
        $row = $check_monthly->fetch_assoc();
        $paid_months_count = $row['total'];
    }

    // Final validation
    if(!$has_paid_registration) {
        $validation_message = "Anda perlu membayar yuran keahlian (RM20.00) terlebih dahulu sebelum membuat tuntutan.";
        $eligibility_status = "need_registration";
    } elseif($paid_months_count < 1) {
        $validation_message = "Anda perlu membayar sekurang-kurangnya 1 bulan yuran bulanan (RM10.00) sebelum membuat tuntutan.";
        $eligibility_status = "need_monthly";
    } else {
        $can_submit_claim = true;
        $validation_message = "Anda layak membuat permohonan tuntutan.";
        $eligibility_status = "eligible";
    }
} // end else (ahli_aktif)

// ============================================
// ADD: KEMASKINI MODE — load existing record
// ============================================
$kemaskini_mode = false;
$kemaskini_id = 0;
$prefill = [];

if (isset($_GET['kemaskini']) && intval($_GET['kemaskini']) > 0 && $can_submit_claim) {
    $kemaskini_id = intval($_GET['kemaskini']);
    $stmt_k = $conn->prepare("SELECT * FROM tuntutan WHERE id_tuntutan = ? AND id_user = ? AND status IN ('pending','ditolak')");
    $stmt_k->bind_param("is", $kemaskini_id, $id_ahli);
    $stmt_k->execute();
    $res_k = $stmt_k->get_result();
    if ($res_k->num_rows > 0) {
        $prefill = $res_k->fetch_assoc();
        $kemaskini_mode = true;
    } else {
        $error = "Permohonan tidak ditemui atau tidak boleh dikemaskini.";
    }
    $stmt_k->close();
}
// === END ADD ===

// Process tuntutan submission
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['submit_tuntutan'])) {
    
    // ADD: block if not aktif
    if (!$ahli_aktif) {
        $error = "Status keahlian anda tidak AKTIF.";
    }
    // Validate eligibility first
    elseif(!$can_submit_claim) {
        $error = "Anda tidak layak membuat tuntutan. " . $validation_message;
    } else {
        // Get form data
        $nama_simati = isset($_POST['nama_simati_pilihan']) && $_POST['nama_simati_pilihan'] == 'other' 
            ? trim($_POST['nama_simati_custom'] ?? '')
            : trim($_POST['nama_simati_pilihan'] ?? '');
        
        $ic_simati = trim($_POST['ic_simati'] ?? '');
        $tarikh_kematian = $_POST['tarikh_kematian'] ?? '';
        $sebab_kematian = trim($_POST['sebab_kematian_pilihan'] ?? '');
        $nama_waris = trim($_POST['nama_waris'] ?? '');
        $ic_waris = trim($_POST['ic_waris'] ?? '');
        $hubungan = trim($_POST['hubungan'] ?? '');
        $no_tel_waris = trim($_POST['no_tel_waris'] ?? '');
        $no_akaun_bank = trim($_POST['no_akaun_bank'] ?? '');
        $nama_bank = trim($_POST['nama_bank'] ?? '');
        $catatan = trim($_POST['catatan'] ?? '');
        $kategori_bantuan = $_POST['kategori_bantuan'] ?? '';
        
        // ============================================
        // ADD: VALIDATION - SI MATI = AHLI MUST HAVE WARIS
        // ============================================
        if ($ahli_data && strtolower($nama_simati) === strtolower($ahli_data['nama'])) {
            if (count($waris_list) == 0) {
                $error = "Nama si mati adalah ahli sendiri. Anda mesti mendaftarkan waris terlebih dahulu.";
            } else {
                // Check if selected waris is valid (ahli or registered waris)
                $is_valid_waris = false;
                
                // Check if waris = ahli
                if (strtolower($nama_waris) === strtolower($ahli_data['nama'])) {
                    $is_valid_waris = true;
                }
                
                // Check if waris in registered list
                foreach ($waris_list as $w) {
                    if (strtolower($nama_waris) === strtolower($w['nama_waris'])) {
                        $is_valid_waris = true;
                        break;
                    }
                }
                
                if (!$is_valid_waris) {
                    $error = "Apabila nama si mati adalah ahli sendiri, hanya ahli atau waris yang didaftarkan sahaja boleh membuat tuntutan.";
                }
            }
        }
        // === END ADD ===
        
        $tarikh_mohon = date('Y-m-d H:i:s');
        $status_tuntutan = 'pending';
        
        // Determine bantuan amount based on kategori
        switch($kategori_bantuan) {
            case 'dewasa':
                $jumlah_tuntutan = 1000.00;
                break;
            case 'kanak':
                $jumlah_tuntutan = 500.00;
                break;
            case 'keguguran':
                $jumlah_tuntutan = 250.00;
                break;
            default:
                $jumlah_tuntutan = 0;
                $error = "Sila pilih kategori Tuntutan.";
        }

        // ADD: detect kemaskini (UPDATE) vs new (INSERT)
        $is_update = (isset($_POST['kemaskini_id']) && intval($_POST['kemaskini_id']) > 0);
        $update_id = $is_update ? intval($_POST['kemaskini_id']) : 0;
        $existing_surat = '';

        if ($is_update) {
            // verify ownership + status
            $stmt_v = $conn->prepare("SELECT surat_kematian FROM tuntutan WHERE id_tuntutan = ? AND id_user = ? AND status IN ('pending','ditolak')");
            $stmt_v->bind_param("is", $update_id, $id_ahli);
            $stmt_v->execute();
            $res_v = $stmt_v->get_result();
            if ($res_v->num_rows > 0) {
                $existing_surat = $res_v->fetch_assoc()['surat_kematian'];
            } else {
                $error = "Permohonan tidak ditemui atau tidak boleh dikemaskini.";
                $is_update = false;
            }
            $stmt_v->close();
        }
        // === END ADD ===
        
        // Handle file upload
        $surat_kematian = '';
        if(empty($error) && isset($_FILES['surat_kematian']) && $_FILES['surat_kematian']['error'] == 0 && $_FILES['surat_kematian']['size'] > 0) {
            $allowed_types = ['image/jpeg', 'image/jpg', 'image/png', 'application/pdf'];
            $file_type = $_FILES['surat_kematian']['type'];
            $file_size = $_FILES['surat_kematian']['size'];
            $max_size = 5 * 1024 * 1024; // 5MB
            
            if(!in_array($file_type, $allowed_types)) {
                $error = "Format fail tidak sah. Hanya JPG, PNG atau PDF dibenarkan.";
            } elseif($file_size > $max_size) {
                $error = "Saiz fail terlalu besar. Maksimum 5MB.";
            } else {
                $upload_dir = 'uploads/surat_kematian/';
                if (!file_exists($upload_dir)) {
                    mkdir($upload_dir, 0777, true);
                }
                
                $file_extension = pathinfo($_FILES['surat_kematian']['name'], PATHINFO_EXTENSION);
                $new_filename = 'surat_' . $id_ahli . '_' . time() . '.' . $file_extension;
                $upload_path = $upload_dir . $new_filename;
                
                if(move_uploaded_file($_FILES['surat_kematian']['tmp_name'], $upload_path)) {
                    $surat_kematian = $upload_path;
                } else {
                    $error = "Gagal memuat naik fail.";
                }
            }
        } elseif(empty($error)) {
            // ADD: kemaskini — keep existing surat if no new file uploaded
            if ($is_update && !empty($existing_surat)) {
                $surat_kematian = $existing_surat;
            } elseif (!$is_update) {
                $error = "Sila muat naik surat pengesahan kematian.";
            }
            // === END ADD ===
        }
        
        // Validation
        if(empty($error) && (empty($nama_simati) || empty($ic_simati) || empty($tarikh_kematian) || empty($nama_waris) || empty($hubungan) || empty($no_tel_waris) || empty($no_akaun_bank) || empty($nama_bank))) {
            $error = "Sila isi semua maklumat yang diperlukan.";
        }
        
        if(empty($error) && !preg_match('/^[0-9\-+\s()]+$/', $no_tel_waris)) {
            $error = "Format nombor telefon tidak sah.";
        }
        
        if(empty($error) && !preg_match('/^[0-9]+$/', $no_akaun_bank)) {
            $error = "Nombor akaun bank hanya boleh mengandungi angka.";
        }

        if(empty($error)) {
            // ============================================
            // ADD: UPDATE path (kemaskini)
            // ============================================
            if ($is_update) {
                $stmt = $conn->prepare("UPDATE tuntutan SET
                    nama_si_mati = ?,
                    no_kp_si_mati = ?,
                    tarikh_kematian = ?,
                    nama_waris = ?,
                    no_kp_waris = ?,
                    hubungan = ?,
                    no_telefon_waris = ?,
                    jumlah_tuntutan = ?,
                    status = ?,
                    catatan = ?,
                    tarikh_mohon = ?,
                    surat_kematian = ?,
                    kategori_bantuan = ?,
                    sebab_kematian = ?,
                    nama_bank = ?,
                    no_akaun_bank = ?
                    WHERE id_tuntutan = ? AND id_user = ?");

                if($stmt) {
                    $stmt->bind_param("sssssssdssssssssis",
                        $nama_simati,
                        $ic_simati,
                        $tarikh_kematian,
                        $nama_waris,
                        $ic_waris,
                        $hubungan,
                        $no_tel_waris,
                        $jumlah_tuntutan,
                        $status_tuntutan,
                        $catatan,
                        $tarikh_mohon,
                        $surat_kematian,
                        $kategori_bantuan,
                        $sebab_kematian,
                        $nama_bank,
                        $no_akaun_bank,
                        $update_id,
                        $id_ahli
                    );

                    if($stmt->execute()) {
                        // delete old file if new one was uploaded
                        if (!empty($existing_surat) && $existing_surat !== $surat_kematian && file_exists($existing_surat)) {
                            unlink($existing_surat);
                        }
                        $stmt->close();
                        header("Location: permohonan_tuntutan.php?success=2");
                        exit;
                    } else {
                        $error = "Ralat kemaskini: " . $stmt->error;
                    }
                    $stmt->close();
                } else {
                    $error = "Ralat prepare statement: " . $conn->error;
                }
            } else {
                // ============================================
                // ORIGINAL: INSERT (unchanged)
                // ============================================
                // Prepare statement - COLUMN surat_kematian MEMANG WUJUD dalam table
                $stmt = $conn->prepare("INSERT INTO tuntutan (
                    id_user, 
                    nama_si_mati, 
                    no_kp_si_mati, 
                    tarikh_kematian, 
                    nama_waris, 
                    no_kp_waris, 
                    hubungan, 
                    no_telefon_waris, 
                    jumlah_tuntutan, 
                    status, 
                    catatan, 
                    tarikh_mohon, 
                    surat_kematian,
                    kategori_bantuan,
                    sebab_kematian,
                    nama_bank,
                    no_akaun_bank
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                
                if($stmt) {
                    $stmt->bind_param("ssssssssdssssssss", 
                        $id_ahli, 
                        $nama_simati, 
                        $ic_simati, 
                        $tarikh_kematian, 
                        $nama_waris,
                        $ic_waris,
                        $hubungan, 
                        $no_tel_waris, 
                        $jumlah_tuntutan, 
                        $status_tuntutan, 
                        $catatan, 
                        $tarikh_mohon,
                        $surat_kematian,
                        $kategori_bantuan,
                        $sebab_kematian,
                        $nama_bank,
                        $no_akaun_bank
                    );
                    
                    if($stmt->execute()) {
                        $success = "Permohonan tuntutan berjaya dihantar. Pentadbir akan semak permohonan anda.";
                        header("Location: permohonan_tuntutan.php?success=1");
                        exit;
                    } else {
                        $error = "Ralat: " . $stmt->error;
                    }
                    
                    $stmt->close();
                } else {
                    $error = "Ralat prepare statement: " . $conn->error;
                }
            } // ADD: close else (INSERT)
        }
    }
}

// Check for success message from redirect
if(isset($_GET['success']) && $_GET['success'] == 1) {
    $success = "Permohonan tuntutan berjaya dihantar. Pentadbir akan semak permohonan anda.";
}
// ADD: kemaskini success message
if(isset($_GET['success']) && $_GET['success'] == 2) {
    $success = "Permohonan tuntutan berjaya dikemaskini dan dihantar semula. Pentadbir akan semak semula.";
}
// === END ADD ===

// Get tuntutan history
$tuntutan_list = [];
$query = $conn->query("SELECT * FROM tuntutan WHERE id_user='$id_ahli' ORDER BY tarikh_mohon DESC");
if($query) {
    while($row = $query->fetch_assoc()) {
        $tuntutan_list[] = $row;
    }
}

$conn->close();

$current_page = basename($_SERVER['PHP_SELF']);
?>
<!DOCTYPE html>
<html lang="ms">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Permohonan Tuntutan - e-Khairat</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&family=Scheherazade+New:wght@400;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <style>
        :root {
            --primary: #2c5f2d;
            --secondary: #97be5a;
            --gold: #d4af37;
            --blue: #1e3a5f;
            --white: #ffffff;
            --success: #10b981;
            --warning: #f59e0b;
            --danger: #ef4444;
            --sidebar-width: 280px;
            --font-size-multiplier: 1;
            
            /* NEW COLORS FOR CLAIM STATUS */
            --claim-green: #10b981; /* For DIMOHON (Pending) */
            --claim-blue: #3b82f6;  /* For DILULUSKAN (Approved) */
        }

        /* ============================================ */
        /* ELIGIBILITY BANNER - BLOCKING STYLE */
        /* ============================================ */
        .eligibility-banner {
            padding: 30px 40px;
            border-radius: 20px;
            margin-bottom: 30px;
            display: flex;
            align-items: center;
            gap: 20px;
            animation: slideIn 0.5s ease;
            box-shadow: 0 8px 24px rgba(0,0,0,0.15);
        }

        .eligibility-banner.not-eligible {
            background: linear-gradient(135deg, rgba(239,68,68,0.15), rgba(220,38,38,0.1));
            border: 3px solid var(--danger);
        }

        .eligibility-banner.eligible {
            background: linear-gradient(135deg, rgba(16,185,129,0.15), rgba(5,150,105,0.1));
            border: 3px solid var(--success);
        }

        .eligibility-icon {
            width: 80px;
            height: 80px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
            font-size: 2.5rem;
        }

        .eligibility-banner.not-eligible .eligibility-icon {
            background: var(--danger);
            color: white;
        }

        .eligibility-banner.eligible .eligibility-icon {
            background: var(--success);
            color: white;
        }

        .eligibility-content h3 {
            font-size: 1.8rem;
            margin-bottom: 10px;
            font-weight: 800;
        }

        .eligibility-banner.not-eligible .eligibility-content h3 {
            color: var(--danger);
        }

        .eligibility-banner.eligible .eligibility-content h3 {
            color: var(--success);
        }

        .eligibility-content p {
            font-size: 1.1rem;
            line-height: 1.8;
            color: #2d3748;
        }

        .payment-requirements {
            margin-top: 20px;
            padding: 20px;
            background: rgba(255,255,255,0.8);
            border-radius: 12px;
            border-left: 4px solid var(--gold);
        }

        .payment-requirements h4 {
            color: var(--primary);
            margin-bottom: 15px;
            font-size: 1.2rem;
        }

        .requirement-item {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 10px 0;
            border-bottom: 1px solid rgba(0,0,0,0.1);
        }

        .requirement-item:last-child {
            border-bottom: none;
        }

        .requirement-status {
            width: 30px;
            height: 30px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }

        .requirement-status.completed {
            background: var(--success);
            color: white;
        }

        .requirement-status.incomplete {
            background: var(--danger);
            color: white;
        }

        .requirement-text {
            flex: 1;
            font-weight: 600;
            color: #2d3748;
        }

        .btn-pay-now {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            padding: 16px 32px;
            background: linear-gradient(135deg, var(--gold), #f4d03f);
            color: #1a1a1a;
            text-decoration: none;
            border-radius: 12px;
            font-weight: 700;
            font-size: 1.1rem;
            margin-top: 20px;
            transition: all 0.3s;
            box-shadow: 0 6px 20px rgba(212,175,55,0.4);
        }

        .btn-pay-now:hover {
            transform: translateY(-3px);
            box-shadow: 0 10px 30px rgba(212,175,55,0.5);
        }

        /* Disable form when not eligible */
        .form-disabled {
            opacity: 0.5;
            pointer-events: none;
            filter: grayscale(50%);
            position: relative;
        }

        .form-disabled::after {
            content: '🔒 Form Dikunci - Sila Lengkapkan Bayaran Terlebih Dahulu';
            position: absolute;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
            background: rgba(239,68,68,0.95);
            color: white;
            padding: 30px 50px;
            border-radius: 20px;
            font-size: 1.5rem;
            font-weight: 800;
            text-align: center;
            box-shadow: 0 10px 40px rgba(0,0,0,0.3);
            z-index: 10;
        }

        /* ADD: kemaskini banner */
        .kemaskini-banner {
            background: linear-gradient(135deg, #fff3cd, #ffeeba);
            border: 2px solid var(--warning);
            border-radius: 16px;
            padding: 22px 28px;
            margin-bottom: 28px;
            display: flex;
            align-items: center;
            gap: 18px;
            box-shadow: 0 6px 18px rgba(245,158,11,0.2);
        }
        .kemaskini-banner-icon {
            width: 56px; height: 56px; border-radius: 50%;
            background: var(--warning); color: white;
            display: flex; align-items: center; justify-content: center;
            font-size: 1.8rem; flex-shrink: 0;
        }
        .kemaskini-banner-content h3 { color: #92400e; font-size: 1.3rem; margin-bottom: 6px; }
        .kemaskini-banner-content p { color: #78350f; font-size: 0.95rem; margin: 0; line-height: 1.6; }
        .kemaskini-banner-content .ref-badge {
            display: inline-block; background: rgba(245,158,11,0.2);
            color: #92400e; padding: 3px 10px; border-radius: 20px;
            font-weight: 700; font-size: 0.85rem; margin-top: 6px;
        }
        /* ADD: existing surat notice */
        .existing-surat-notice {
            background: linear-gradient(135deg, #e3f2fd, #bbdefb);
            border: 2px solid #2196f3; border-radius: 12px; padding: 18px 22px;
            margin-top: 15px; display: flex; align-items: center; gap: 14px;
        }
        .existing-surat-notice i { color: #1565c0; font-size: 1.6rem; flex-shrink: 0; }
        .existing-surat-notice .notice-text { flex: 1; }
        .existing-surat-notice .notice-text strong { color: #0d47a1; display: block; margin-bottom: 4px; }
        .existing-surat-notice .notice-text span { color: #1565c0; font-size: 0.9rem; }
        .existing-surat-notice a { color: #1565c0; font-weight: 600; text-decoration: underline; font-size: 0.9rem; white-space: nowrap; }
        /* ADD: kemaskini submit button */
        .btn-submit.kemaskini-submit {
            background: linear-gradient(135deg, #d97706, #92400e);
            box-shadow: 0 4px 14px rgba(217,119,6,0.35);
        }
        .btn-submit.kemaskini-submit:hover {
            box-shadow: 0 8px 24px rgba(217,119,6,0.45);
        }
        /* === END ADD === */

        /* ============================================ */
        /* CLAIM AMOUNT DISPLAY - COLOR CODED */
        /* ============================================ */
        .claim-amount-card {
            background: white;
            padding: 30px;
            border-radius: 20px;
            text-align: center;
            margin: 30px 0;
            box-shadow: 0 8px 24px rgba(0,0,0,0.1);
            border: 3px solid;
        }

        .claim-amount-card.pending-claim {
            border-color: var(--claim-green);
            background: linear-gradient(135deg, rgba(16,185,129,0.05), rgba(16,185,129,0.1));
        }

        .claim-amount-card.approved-claim {
            border-color: var(--claim-blue);
            background: linear-gradient(135deg, rgba(59,130,246,0.05), rgba(59,130,246,0.1));
        }

        .claim-amount-label {
            font-size: 1.2rem;
            font-weight: 700;
            margin-bottom: 15px;
            text-transform: uppercase;
            letter-spacing: 1px;
        }

        .claim-amount-card.pending-claim .claim-amount-label {
            color: var(--claim-green);
        }

        .claim-amount-card.approved-claim .claim-amount-label {
            color: var(--claim-blue);
        }

        .claim-amount-value {
            font-size: 4rem;
            font-weight: 900;
            line-height: 1;
            text-shadow: 2px 2px 4px rgba(0,0,0,0.1);
        }

        .claim-amount-card.pending-claim .claim-amount-value {
            color: var(--claim-green);
        }

        .claim-amount-card.approved-claim .claim-amount-value {
            color: var(--claim-blue);
        }

        .claim-status-description {
            margin-top: 15px;
            padding: 15px;
            border-radius: 12px;
            font-size: 1rem;
            font-weight: 600;
        }

        .claim-amount-card.pending-claim .claim-status-description {
            background: rgba(16,185,129,0.1);
            color: #065f46;
        }

        .claim-amount-card.approved-claim .claim-status-description {
            background: rgba(59,130,246,0.1);
            color: #1e40af;
        }

        /* Status badges in table */
        .status-badge {
            padding: 8px 16px;
            border-radius: 20px;
            font-weight: 700;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            font-size: 0.9rem;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .status-pending {
            background: rgba(16,185,129,0.15);
            color: var(--claim-green);
            border: 2px solid var(--claim-green);
        }

        .status-diluluskan {
            background: rgba(59,130,246,0.15);
            color: var(--claim-blue);
            border: 2px solid var(--claim-blue);
        }

        .status-ditolak {
            background: rgba(239,68,68,0.15);
            color: var(--danger);
            border: 2px solid var(--danger);
        }

        /* Amount in table */
        .claim-amount-table {
            font-size: 1.3rem;
            font-weight: 900;
        }

        .claim-amount-table.pending {
            color: var(--claim-green);
        }

        .claim-amount-table.approved {
            color: var(--claim-blue);
        }

        * { box-sizing: border-box; margin: 0; padding: 0; }

        body {
            font-family: 'Poppins', sans-serif;
            background-image: url('assets/images/corak.png');
            background-size: cover;
            background-attachment: fixed;
            background-position: center;
            background-repeat: repeat;
            color: #2d3748;
            min-height: 100vh;
            display: flex;
            position: relative;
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
            background: rgba(255, 255, 255, 0.95);
            z-index: 0;
        }

        /* Sidebar and main content styles remain the same as original */
        .sidebar {
            position: relative;
            z-index: 1000;
        }

        .main-content {
            position: relative;
            z-index: 1;
        }

        .sidebar {
            width: var(--sidebar-width);
            background: linear-gradient(180deg, var(--primary) 0%, var(--blue) 100%);
            position: fixed;
            height: 100vh;
            z-index: 1000;
            display: flex;
            flex-direction: column;
            box-shadow: 4px 0 20px rgba(0,0,0,0.1);
            overflow-y: auto;
        }

        .sidebar-header {
            padding: 30px 20px;
            background: rgba(0,0,0,0.1);
            display: flex;
            align-items: center;
            gap: 15px;
            border-bottom: 1px solid rgba(255,255,255,0.1);
            flex-shrink: 0;
        }

        .sidebar-header img {
            width: 50px;
            height: 50px;
            border-radius: 50%;
            border: 3px solid var(--gold);
            box-shadow: 0 4px 12px rgba(212, 175, 55, 0.4);
            object-fit: cover;
        }

        .sidebar-header h2 {
            font-size: 1.3rem;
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
            transition: all 0.3s;
            cursor: pointer;
            border: 1px solid rgba(255,255,255,0.15);
            flex-shrink: 0;
        }

        .user-profile:hover {
            background: rgba(255,255,255,0.15);
            transform: translateY(-2px);
        }

        .user-avatar {
            width: 60px;
            height: 60px;
            border-radius: 50%;
            background: var(--gold);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.8rem;
            font-weight: 700;
            color: #1a1a1a;
            box-shadow: 0 4px 12px rgba(212, 175, 55, 0.4);
            overflow: hidden;
            flex-shrink: 0;
        }

        .user-avatar img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .user-info {
            flex: 1;
            min-width: 0;
        }

        .user-greeting {
            font-size: 0.8rem;
            color: rgba(255,255,255,0.7);
            margin-bottom: 4px;
        }

        .user-name {
            font-size: 1.05rem;
            font-weight: 700;
            color: var(--white);
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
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
            font-size: 0.95rem;
            font-weight: 500;
            border-radius: 12px;
            gap: 12px;
            transition: all 0.3s;
        }

        .nav-item a i {
            font-size: 1.1rem;
            width: 24px;
            text-align: center;
            flex-shrink: 0;
        }

        .nav-item a:hover {
            background: rgba(255,255,255,0.1);
            color: var(--white);
            transform: translateX(4px);
        }

        .nav-item.active a {
            background: var(--gold);
            color: #1a1a1a;
            font-weight: 700;
            box-shadow: 0 4px 12px rgba(212, 175, 55, 0.3);
        }

        .sidebar-footer {
            padding: 20px;
            border-top: 1px solid rgba(255,255,255,0.1);
            flex-shrink: 0;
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
            transition: all 0.3s;
            box-shadow: 0 4px 12px rgba(239, 68, 68, 0.3);
        }

        .sidebar-footer a:hover {
            background: #dc2626;
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(239, 68, 68, 0.4);
        }

        .main-content {
            flex-grow: 1;
            margin-left: var(--sidebar-width);
            padding: 40px;
        }

        .bismillah {
            font-family: 'Scheherazade New', serif;
            font-size: 1.8rem;
            color: var(--gold);
            margin-bottom: 10px;
        }

        .main-header h1 {
            font-size: 2.5rem;
            font-weight: 800;
            color: var(--primary);
            margin-bottom: 8px;
        }

        .main-header p {
            color: #718096;
            font-size: 1.05rem;
        }

        .content-card {
            background: var(--white);
            padding: 40px;
            border-radius: 24px;
            box-shadow: 0 4px 20px rgba(0,0,0,0.08);
            border: 1px solid #e2e8f0;
            margin-top: 30px;
        }

        .section-title {
            font-size: 1.8rem;
            font-weight: 700;
            color: var(--primary);
            margin-bottom: 30px;
            padding-bottom: 15px;
            border-bottom: 3px solid var(--gold);
            display: inline-block;
        }

        .alert {
            padding: 20px;
            border-radius: 12px;
            margin-bottom: 25px;
            display: flex;
            align-items: center;
            gap: 15px;
            animation: slideIn 0.3s ease-out;
        }

        @keyframes slideIn {
            from {
                opacity: 0;
                transform: translateY(-10px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .alert-success {
            background: rgba(16, 185, 129, 0.1);
            border: 1px solid rgba(16, 185, 129, 0.3);
            color: #10b981;
        }

        .alert-error {
            background: rgba(239, 68, 68, 0.1);
            border: 1px solid rgba(239, 68, 68, 0.3);
            color: #ef4444;
        }

        .info-box {
            background: linear-gradient(135deg, #e8f5e9 0%, #f1f8e9 100%);
            border-left: 4px solid var(--secondary);
            padding: 25px;
            border-radius: 12px;
            margin-bottom: 30px;
        }

        .info-box h3 {
            color: var(--primary);
            margin-bottom: 15px;
            font-size: 1.3rem;
        }

        .info-box ul {
            margin-left: 20px;
            color: #2d3748;
            line-height: 2;
        }

        .info-box ul li {
            margin-bottom: 8px;
        }

        .info-box ul li strong {
            color: var(--primary);
        }

        .form-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 25px;
            margin: 30px 0;
        }

        .form-group {
            margin-bottom: 25px;
        }

        .form-group label {
            display: block;
            font-weight: 600;
            margin-bottom: 8px;
            color: #2d3748;
            font-size: 0.95rem;
        }

        .form-group label .required {
            color: var(--danger);
        }

        .form-group input,
        .form-group select,
        .form-group textarea {
            width: 100%;
            padding: 14px;
            border: 2px solid #e2e8f0;
            border-radius: 10px;
            font-size: 0.95rem;
            font-family: 'Poppins', sans-serif;
            transition: all 0.3s;
        }

        .form-group input:focus,
        .form-group select:focus,
        .form-group textarea:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 4px rgba(44, 95, 45, 0.1);
        }

        .form-group textarea {
            min-height: 100px;
            resize: vertical;
        }

        .radio-group {
            display: flex;
            flex-direction: column;
            gap: 15px;
            margin-top: 10px;
        }

        .radio-option {
            display: flex;
            align-items: flex-start;
            padding: 18px;
            border: 2px solid #e2e8f0;
            border-radius: 12px;
            cursor: pointer;
            transition: all 0.3s;
            position: relative;
        }

        .radio-option:hover {
            border-color: var(--primary);
            background: rgba(44, 95, 45, 0.02);
        }

        .radio-option input[type="radio"] {
            width: 20px;
            height: 20px;
            margin-right: 15px;
            cursor: pointer;
            flex-shrink: 0;
            margin-top: 2px;
        }

        .radio-option.selected {
            border-color: var(--primary);
            background: linear-gradient(135deg, rgba(44, 95, 45, 0.05) 0%, rgba(44, 95, 45, 0.1) 100%);
        }

        .radio-content {
            flex-grow: 1;
        }

        .radio-label {
            font-weight: 600;
            font-size: 1.05rem;
            margin-bottom: 5px;
            display: block;
            color: #2d3748;
        }

        .radio-option.selected .radio-label {
            color: var(--primary);
        }

        .radio-amount {
            color: var(--gold);
            font-weight: 700;
            font-size: 1.3rem;
            margin-bottom: 5px;
        }

        .radio-desc {
            color: #718096;
            font-size: 0.9rem;
            line-height: 1.6;
        }

        /* ============================================ */
        /* IMPROVED FILE UPLOAD WITH PREVIEW */
        /* ============================================ */
        .file-upload-wrapper {
            position: relative;
            border: 2px dashed #e2e8f0;
            border-radius: 12px;
            padding: 30px;
            text-align: center;
            background: linear-gradient(135deg, #f8f9fa 0%, #ffffff 100%);
            transition: all 0.3s;
            cursor: pointer;
            min-height: 250px;
            display: flex;
            flex-direction: column;
            justify-content: center;
            align-items: center;
        }

        .file-upload-wrapper:hover {
            border-color: var(--primary);
            background: linear-gradient(135deg, #e8f5e9 0%, #f1f8e9 100%);
            transform: translateY(-3px);
            box-shadow: 0 10px 25px rgba(44, 95, 45, 0.1);
        }

        .file-upload-wrapper.has-file {
            border-color: var(--success);
            background: linear-gradient(135deg, rgba(16, 185, 129, 0.05) 0%, rgba(16, 185, 129, 0.1) 100%);
        }

        .file-upload-wrapper input[type="file"] {
            position: absolute;
            opacity: 0;
            width: 100%;
            height: 100%;
            cursor: pointer;
            top: 0;
            left: 0;
            z-index: 2;
        }

        .file-upload-icon {
            font-size: 4rem;
            color: var(--primary);
            margin-bottom: 20px;
            transition: all 0.3s;
        }

        .file-upload-wrapper:hover .file-upload-icon {
            transform: scale(1.1);
            color: var(--gold);
        }

        .file-upload-text {
            color: #2d3748;
            font-weight: 700;
            margin-bottom: 10px;
            font-size: 1.1rem;
        }

        .file-upload-hint {
            color: #718096;
            font-size: 0.9rem;
            max-width: 400px;
        }

        /* File Preview Container */
        .file-preview-container {
            margin-top: 25px;
            width: 100%;
            display: none;
            animation: slideInUp 0.5s ease;
        }

        @keyframes slideInUp {
            from {
                opacity: 0;
                transform: translateY(20px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .file-preview-container.show {
            display: block;
        }

        .file-preview-card {
            background: white;
            border-radius: 15px;
            padding: 25px;
            box-shadow: 0 8px 25px rgba(0,0,0,0.1);
            border: 2px solid var(--gold);
        }

        .file-info-header {
            display: flex;
            align-items: center;
            gap: 15px;
            margin-bottom: 20px;
            padding-bottom: 15px;
            border-bottom: 2px solid #f1f5f9;
        }

        .file-type-icon {
            width: 60px;
            height: 60px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 2rem;
            flex-shrink: 0;
        }

        .file-type-icon.pdf {
            background: rgba(239, 68, 68, 0.15);
            color: var(--danger);
            border: 2px solid var(--danger);
        }

        .file-type-icon.image {
            background: rgba(16, 185, 129, 0.15);
            color: var(--success);
            border: 2px solid var(--success);
        }

        .file-info-details {
            flex-grow: 1;
        }

        .file-name {
            font-weight: 700;
            color: #2d3748;
            font-size: 1.1rem;
            margin-bottom: 5px;
            word-break: break-all;
        }

        .file-size {
            color: #718096;
            font-size: 0.9rem;
        }

        .file-preview-content {
            margin-top: 20px;
            text-align: center;
        }

        .preview-title {
            font-weight: 700;
            color: var(--primary);
            margin-bottom: 15px;
            font-size: 1.2rem;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
        }

        .preview-area {
            margin-top: 15px;
            border-radius: 12px;
            overflow: hidden;
            border: 2px solid #e2e8f0;
            min-height: 300px;
            max-height: 400px;
            display: flex;
            flex-direction: column;
        }

        .pdf-preview {
            width: 100%;
            height: 100%;
            min-height: 300px;
        }

        .image-preview {
            max-width: 100%;
            max-height: 350px;
            object-fit: contain;
            margin: auto;
            display: block;
        }

        .preview-actions {
            display: flex;
            gap: 15px;
            justify-content: center;
            margin-top: 25px;
        }

        .btn-preview {
            padding: 12px 25px;
            border-radius: 10px;
            font-weight: 700;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 10px;
            transition: all 0.3s;
            border: 2px solid;
            cursor: pointer;
            font-family: 'Poppins', sans-serif;
            font-size: 0.95rem;
            background: none;
        }

        .btn-view {
            background: linear-gradient(135deg, var(--primary), var(--blue));
            color: white;
            border-color: var(--primary);
        }

        .btn-view:hover {
            background: linear-gradient(135deg, var(--blue), var(--primary));
            transform: translateY(-3px);
            box-shadow: 0 8px 20px rgba(44, 95, 45, 0.3);
        }

        .btn-change {
            background: white;
            color: var(--gold);
            border-color: var(--gold);
        }

        .btn-change:hover {
            background: rgba(212, 175, 55, 0.1);
            transform: translateY(-3px);
        }

        .btn-remove {
            background: rgba(239, 68, 68, 0.1);
            color: var(--danger);
            border-color: var(--danger);
        }

        .btn-remove:hover {
            background: var(--danger);
            color: white;
            transform: translateY(-3px);
        }

        .btn-submit {
            width: 100%;
            padding: 18px;
            background: linear-gradient(135deg, var(--primary) 0%, var(--blue) 100%);
            color: var(--white);
            border: none;
            border-radius: 12px;
            font-size: 1.1rem;
            font-weight: 700;
            cursor: pointer;
            transition: all 0.3s;
            margin-top: 20px;
        }

        .btn-submit:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 20px rgba(44, 95, 45, 0.3);
        }

        .btn-submit:active {
            transform: translateY(0);
        }

        .btn-submit:disabled {
            opacity: 0.5;
            cursor: not-allowed;
        }

        table {
            width: 100%;
            border-collapse: separate;
            border-spacing: 0 10px;
            margin-top: 30px;
        }

        thead th {
            background: linear-gradient(135deg, var(--primary) 0%, var(--blue) 100%);
            color: var(--white);
            padding: 18px;
            font-weight: 600;
            font-size: 0.95rem;
            text-transform: uppercase;
            text-align: left;
        }

        thead th:first-child { border-radius: 12px 0 0 12px; }
        thead th:last-child { border-radius: 0 12px 12px 0; }

        tbody tr {
            background: var(--white);
            transition: all 0.3s;
            box-shadow: 0 2px 8px rgba(0,0,0,0.05);
        }

        tbody tr:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 16px rgba(44, 95, 45, 0.15);
        }

        tbody td {
            padding: 20px 18px;
            border-top: 1px solid #e2e8f0;
            border-bottom: 1px solid #e2e8f0;
        }

        tbody td:first-child {
            border-left: 1px solid #e2e8f0;
            border-radius: 12px 0 0 12px;
        }

        tbody td:last-child {
            border-right: 1px solid #e2e8f0;
            border-radius: 0 12px 12px 0;
        }

        .back-link {
            text-align: center;
            margin-top: 30px;
        }

        .back-link a {
            color: var(--primary);
            text-decoration: none;
            font-weight: 600;
            transition: all 0.3s;
        }

        .back-link a:hover {
            color: var(--blue);
        }

        /* ============================================ */
        /* FONT SIZE CONTROLLER - IMPROVED VERSION */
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

        /* Reset button specific style */
        .font-controller-btn:nth-child(3) {
            background: linear-gradient(135deg, var(--secondary), #97be5a);
            color: var(--white);
            border: 3px solid var(--white);
        }

        .font-controller-btn:nth-child(3):hover {
            background: linear-gradient(135deg, #86ae4a, var(--secondary));
        }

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

            .sidebar {
                transform: translateX(-100%);
            }
            
            .main-content {
                margin-left: 0;
                padding: 24px;
            }

            .main-header h1 {
                font-size: 1.8rem;
            }

            .bismillah {
                font-size: 1.4rem;
            }

            .content-card {
                padding: 24px;
            }

            .form-grid {
                grid-template-columns: 1fr;
            }

            table {
                font-size: 0.85rem;
            }

            thead th, tbody td {
                padding: 12px 10px;
            }
            
            .file-upload-wrapper {
                padding: 20px;
                min-height: 200px;
            }
            
            .file-upload-icon {
                font-size: 3rem;
            }
            
            .preview-area {
                min-height: 250px;
                max-height: 300px;
            }
            
            .preview-actions {
                flex-direction: column;
            }
            
            .btn-preview {
                width: 100%;
                justify-content: center;
            }
        }
    </style>
</head>
<body>

<?php require 'sidebar.php'; ?>

<div class="main-content">
    <div class="main-header">
        <div class="bismillah">بسم الله الرحمن الرحيم</div>
        <!-- ADD: change title if kemaskini mode -->
        <h1><?= $kemaskini_mode ? 'Kemaskini Permohonan Tuntutan' : 'Permohonan Tuntutan Khairat' ?></h1>
        <p><?= $kemaskini_mode ? 'Kemaskini dan hantar semula permohonan tuntutan anda' : 'Borang permohonan tuntutan khairat kematian' ?></p>
        <!-- === END ADD === -->
    </div>

    <div class="content-card">
        <?php if($success): ?>
        <div class="alert alert-success">
            <i class="fas fa-check-circle" style="font-size: 1.5rem;"></i>
            <span><?= htmlspecialchars($success) ?></span>
        </div>
        <?php endif; ?>

        <?php if($error): ?>
        <div class="alert alert-error">
            <i class="fas fa-exclamation-circle" style="font-size: 1.5rem;"></i>
            <span><?= htmlspecialchars($error) ?></span>
        </div>
        <?php endif; ?>

        <!-- ADD: KEMASKINI BANNER -->
        <?php if ($kemaskini_mode): ?>
        <div class="kemaskini-banner">
            <div class="kemaskini-banner-icon"><i class="fas fa-pen-alt"></i></div>
            <div class="kemaskini-banner-content">
                <h3>✏️ Mode Kemaskini Permohonan</h3>
                <p>Anda sedang mengemaskini permohonan tuntutan. Maklumat asal telah diisi semula. Sila kemaskini mengikut keperluan dan hantar semula. Status akan dikembalikan kepada <strong>"Dalam Semakan"</strong>.</p>
                <span class="ref-badge">📋 No. Rujukan: TUNT-<?= intval($prefill['id_tuntutan']) ?> | Status Asal: <?= ($prefill['status'] == 'pending' ? 'Dalam Semakan' : 'Ditolak') ?></span>
            </div>
        </div>
        <?php endif; ?>
        <!-- === END ADD === -->

        <!-- ============================================ -->
        <!-- ELIGIBILITY BANNER -->
        <!-- ============================================ -->
        <div class="eligibility-banner <?= $can_submit_claim ? 'eligible' : 'not-eligible' ?>">
            <div class="eligibility-icon">
                <?php if($can_submit_claim): ?>
                    <i class="fas fa-check-circle"></i>
                <?php else: ?>
                    <i class="fas fa-lock"></i>
                <?php endif; ?>
            </div>
            <div class="eligibility-content">
                <h3><?= $can_submit_claim ? '✅ Anda Layak Membuat Tuntutan' : '🔒 Permohonan Tuntutan Dikunci' ?></h3>
                <p><?= htmlspecialchars($validation_message) ?></p>
                
                <!-- ADD: only show payment requirements if ahli is aktif -->
                <?php if ($ahli_aktif): ?>
                <div class="payment-requirements">
                    <h4><i class="fas fa-clipboard-list"></i> Keperluan Untuk Membuat Tuntutan:</h4>
                    
                    <div class="requirement-item">
                        <div class="requirement-status <?= $has_paid_registration ? 'completed' : 'incomplete' ?>">
                            <i class="fas fa-<?= $has_paid_registration ? 'check' : 'times' ?>"></i>
                        </div>
                        <div class="requirement-text">
                            Yuran Keahlian (RM20.00) - <?= $has_paid_registration ? 'SELESAI ✓' : 'BELUM DIBAYAR ✗' ?>
                        </div>
                    </div>
                    
                    <div class="requirement-item">
                        <div class="requirement-status <?= $paid_months_count >= 1 ? 'completed' : 'incomplete' ?>">
                            <i class="fas fa-<?= $paid_months_count >= 1 ? 'check' : 'times' ?>"></i>
                        </div>
                        <div class="requirement-text">
                            Yuran Bulanan Minimum 1 Bulan (RM10.00) - 
                            <?php if($paid_months_count >= 1): ?>
                                SELESAI ✓ (<?= $paid_months_count ?> bulan dibayar)
                            <?php else: ?>
                                BELUM DIBAYAR ✗ (0 bulan dibayar)
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                <?php endif; ?>

                <?php if(!$can_submit_claim && $ahli_aktif): ?>
                <a href="bayar.php" class="btn-pay-now">
                    <i class="fas fa-credit-card"></i>
                    Bayar Sekarang
                </a>
                <?php endif; ?>
                <!-- === END ADD === -->
            </div>
        </div>

        <!-- ============================================ -->
        <!-- ADD: WARNING BANNER IF SI MATI = AHLI -->
        <!-- ============================================ -->
        <div id="simati-ahli-warning" style="display: none;" class="eligibility-banner not-eligible">
            <div class="eligibility-icon">
                <i class="fas fa-exclamation-triangle"></i>
            </div>
            <div class="eligibility-content">
                <h3>⚠️ Perhatian: Nama Si Mati Adalah Ahli Sendiri</h3>
                <p id="simati-ahli-message">
                    <!-- Dynamic message akan diisi oleh JavaScript -->
                </p>
                <div class="payment-requirements" id="waris-requirement" style="display: none;">
                    <h4><i class="fas fa-users"></i> Waris Yang Didaftarkan:</h4>
                    <div id="waris-list-display">
                        <!-- Will be populated by JS -->
                    </div>
                </div>
            </div>
        </div>
        <!-- === END ADD === -->

        <?php if($can_submit_claim && !$kemaskini_mode): ?>
        <div class="info-box">
            <h3><i class="fas fa-info-circle"></i> Maklumat Bantuan Khairat</h3>
            <ul>
                <li>Jika seseorang ahli atau tanggungan ahli meninggal, bantuan akan diberi mengikut peringkat seperti berikut:</li>
                <li><strong>Dewasa :</strong> Bantuan sebanyak <strong>RM1,000.00</strong> (Mesti mempunyai surat kematian)</li>
                <li><strong>Kanak-kanak:</strong> Bantuan sebanyak <strong>RM500.00</strong> (Mesti mempunyai surat kematian)</li>
                <li><strong>Keguguran (5-9 bulan):</strong> Bantuan sebanyak <strong>RM250.00</strong> (Mesti mempunyai surat kematian)</li>
                <li>Status keahlian mesti <strong>AKTIF</strong></li>
            </ul>
        </div>
        <?php endif; ?>

        <!-- ADD: change section title if kemaskini -->
        <h2 class="section-title"><i class="fas fa-file-alt"></i> <?= $kemaskini_mode ? 'Kemaskini Permohonan' : 'Borang Permohonan' ?></h2>
        <!-- === END ADD === -->

        <form method="POST" action="" enctype="multipart/form-data" class="<?= !$can_submit_claim ? 'form-disabled' : '' ?>" id="tuntutanForm">

            <!-- ADD: hidden field for kemaskini ID -->
            <input type="hidden" name="kemaskini_id" value="<?= $kemaskini_mode ? intval($prefill['id_tuntutan']) : 0 ?>">
            <!-- === END ADD === -->
            
            <h3 style="color: var(--primary); margin: 30px 0 20px; font-size: 1.3rem;">
                <i class="fas fa-layer-group"></i> Kategori Bantuan <span class="required">*</span>
            </h3>

            <!-- ADD: resolve prefill for kategori -->
            <?php $sel_kat = $kemaskini_mode ? ($prefill['kategori_bantuan'] ?? '') : (isset($_POST['kategori_bantuan']) ? $_POST['kategori_bantuan'] : ''); ?>
            <!-- === END ADD === -->
            
            <div class="radio-group">
                <label class="radio-option <?= ($sel_kat == 'dewasa') ? 'selected' : '' ?>">
                    <input type="radio" name="kategori_bantuan" value="dewasa" required onchange="updateRadioSelection(this)" <?= !$can_submit_claim ? 'disabled' : '' ?> <?= ($sel_kat == 'dewasa') ? 'checked' : '' ?>>
                    <div class="radio-content">
                        <span class="radio-label">Dewasa</span>
                        <div class="radio-amount">RM 1,000.00</div>
                        <div class="radio-desc">Untuk si mati yang mempunyai kad pengenalan. Perlu sertakan surat kematian.</div>
                    </div>
                </label>

                <label class="radio-option <?= ($sel_kat == 'kanak') ? 'selected' : '' ?>">
                    <input type="radio" name="kategori_bantuan" value="kanak" required onchange="updateRadioSelection(this)" <?= !$can_submit_claim ? 'disabled' : '' ?> <?= ($sel_kat == 'kanak') ? 'checked' : '' ?>>
                    <div class="radio-content">
                        <span class="radio-label">Kanak-kanak </span>
                        <div class="radio-amount">RM 500.00</div>
                        <div class="radio-desc">Untuk kanak-kanak yang  mempunyai kad pengenalan. Perlu sertakan surat kematian.</div>
                    </div>
                </label>

                <label class="radio-option <?= ($sel_kat == 'keguguran') ? 'selected' : '' ?>">
                    <input type="radio" name="kategori_bantuan" value="keguguran" required onchange="updateRadioSelection(this)" <?= !$can_submit_claim ? 'disabled' : '' ?> <?= ($sel_kat == 'keguguran') ? 'checked' : '' ?>>
                    <div class="radio-content">
                        <span class="radio-label">Keguguran (5-9 bulan)</span>
                        <div class="radio-amount">RM 250.00</div>
                        <div class="radio-desc">Untuk kes keguguran dalam kandungan 5 hingga 9 bulan. Perlu sertakan surat kematian.</div>
                    </div>
                </label>
            </div>

            <h3 style="color: var(--primary); margin: 40px 0 20px; font-size: 1.3rem;">
                <i class="fas fa-user-times"></i> Maklumat Si Mati
            </h3>

            <!-- ADD: resolve prefill values for all fields -->
            <?php
            $pf_nama_simati   = $kemaskini_mode ? ($prefill['nama_si_mati'] ?? '')         : (isset($_POST['nama_simati_custom']) ? $_POST['nama_simati_custom'] : (isset($_POST['nama_simati_pilihan']) ? $_POST['nama_simati_pilihan'] : ''));
            $pf_ic_simati     = $kemaskini_mode ? ($prefill['no_kp_si_mati'] ?? '')        : (isset($_POST['ic_simati']) ? $_POST['ic_simati'] : '');
            $pf_tarikh        = $kemaskini_mode ? ($prefill['tarikh_kematian'] ?? '')      : (isset($_POST['tarikh_kematian']) ? $_POST['tarikh_kematian'] : '');
            $pf_sebab         = $kemaskini_mode ? ($prefill['sebab_kematian'] ?? '')       : (isset($_POST['sebab_kematian_pilihan']) ? $_POST['sebab_kematian_pilihan'] : '');
            $pf_nama_waris    = $kemaskini_mode ? ($prefill['nama_waris'] ?? '')          : (isset($_POST['nama_waris']) ? $_POST['nama_waris'] : '');
            $pf_ic_waris      = $kemaskini_mode ? ($prefill['no_kp_waris'] ?? '')         : (isset($_POST['ic_waris']) ? $_POST['ic_waris'] : '');
            $pf_hubungan      = $kemaskini_mode ? ($prefill['hubungan'] ?? '')            : (isset($_POST['hubungan']) ? $_POST['hubungan'] : '');
            $pf_no_tel        = $kemaskini_mode ? ($prefill['no_telefon_waris'] ?? '')    : (isset($_POST['no_tel_waris']) ? $_POST['no_tel_waris'] : '');
            $pf_no_akaun      = $kemaskini_mode ? ($prefill['no_akaun_bank'] ?? '')       : (isset($_POST['no_akaun_bank']) ? $_POST['no_akaun_bank'] : '');
            $pf_nama_bank     = $kemaskini_mode ? ($prefill['nama_bank'] ?? '')          : (isset($_POST['nama_bank']) ? $_POST['nama_bank'] : '');
            $pf_catatan       = $kemaskini_mode ? ($prefill['catatan'] ?? '')            : (isset($_POST['catatan']) ? $_POST['catatan'] : '');

            // detect if simati is "other" in kemaskini mode
            $pf_simati_is_other = false;
            if ($kemaskini_mode && !empty($pf_nama_simati)) {
                $pf_simati_is_other = true;
                if ($ahli_data && $pf_nama_simati == $ahli_data['nama']) $pf_simati_is_other = false;
                foreach ($waris_list as $w) {
                    if ($pf_nama_simati == $w['nama_waris']) { $pf_simati_is_other = false; break; }
                }
            }
            
            // detect if waris is "other" in kemaskini mode
            $pf_waris_is_other = false;
            if ($kemaskini_mode && !empty($pf_nama_waris)) {
                $pf_waris_is_other = true;
                if ($ahli_data && $pf_nama_waris == $ahli_data['nama']) $pf_waris_is_other = false;
                foreach ($waris_list as $w) {
                    if ($pf_nama_waris == $w['nama_waris']) { $pf_waris_is_other = false; break; }
                }
            }
            ?>
            <!-- === END ADD === -->
            
            <div class="form-grid">
                <!-- ============================================ -->
                <!-- NAMA SI MATI - DROPDOWN WITH CUSTOM INPUT -->
                <!-- ============================================ -->
                <div class="form-group">
                    <label>Nama Penuh Si Mati <span class="required">*</span></label>
                    <select name="nama_simati_pilihan" id="nama_simati_select" required onchange="handleSimatiSelection(this)" <?= !$can_submit_claim ? 'disabled' : '' ?>>
                        <option value="">Pilih Nama Si Mati...</option>
                        
                        <!-- Ahli sendiri -->
                        <?php if ($ahli_data): ?>
                        <option value="<?= htmlspecialchars($ahli_data['nama']) ?>" 
                                data-ic="<?= htmlspecialchars($ahli_data['no_kp'] ?? '') ?>"
                                data-is-ahli="true"
                                <?= (!$pf_simati_is_other && $pf_nama_simati == $ahli_data['nama']) ? 'selected' : '' ?>>
                            <?= htmlspecialchars($ahli_data['nama']) ?> (DIRI SENDIRI)
                        </option>
                        <?php endif; ?>
                        
                        <!-- Waris yang telah didaftarkan -->
                        <?php if (!empty($waris_list)): ?>
                            <?php foreach($waris_list as $waris): ?>
                            <option value="<?= htmlspecialchars($waris['nama_waris']) ?>" 
                                    data-ic="<?= htmlspecialchars($waris['no_kp_waris'] ?? '') ?>"
                                    data-is-ahli="false"
                                    <?= (!$pf_simati_is_other && $pf_nama_simati == $waris['nama_waris']) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($waris['nama_waris']) ?> (<?= htmlspecialchars($waris['hubungan_waris'] ?? 'Waris') ?>)
                            </option>
                            <?php endforeach; ?>
                        <?php endif; ?>
                        
                        <!-- Lain-lain (manual input) -->
                        <option value="other" <?= $pf_simati_is_other ? 'selected' : '' ?>>
                            Lain-lain (Nama Lain)
                        </option>
                    </select>
                    
                    <!-- Custom input untuk nama lain -->
                    <div id="custom_simati_group" style="display: <?= $pf_simati_is_other ? 'block' : 'none' ?>; margin-top: 15px;">
                        <input type="text" name="nama_simati_custom" id="nama_simati_custom" 
                               placeholder="Masukkan nama penuh si mati" 
                               value="<?= $pf_simati_is_other ? htmlspecialchars($pf_nama_simati) : '' ?>"
                               style="width: 100%; padding: 14px; border: 2px solid #e2e8f0; border-radius: 10px; font-size: 0.95rem;"
                               <?= !$can_submit_claim ? 'disabled' : '' ?>>
                    </div>
                    
                    <!-- Hidden input untuk simpan nama final -->
                    <input type="hidden" name="nama_simati" id="nama_simati_hidden" value="<?= htmlspecialchars($pf_nama_simati) ?>">
                </div>

                <div class="form-group">
                    <label>No. Kad Pengenalan <span class="required">*</span></label>
                    <input type="text" name="ic_simati" id="ic_simati" required placeholder="YYMMDD-SS-XXXX atau TIADA" value="<?= htmlspecialchars($pf_ic_simati) ?>" <?= !$can_submit_claim ? 'disabled' : '' ?>>
                </div>

                <div class="form-group">
                    <label>Tarikh Kematian <span class="required">*</span></label>
                    <input type="date" name="tarikh_kematian" required max="<?= date('Y-m-d') ?>" value="<?= htmlspecialchars($pf_tarikh) ?>" <?= !$can_submit_claim ? 'disabled' : '' ?>>
                </div>

                <div class="form-group">
                    <label>Sebab Kematian</label>
                    <select name="sebab_kematian_pilihan" class="form-control" <?= !$can_submit_claim ? 'disabled' : '' ?>>
                        <option value="">Pilih Sebab Kematian...</option>
                        <option value="Sakit Tua" <?= ($pf_sebab == 'Sakit Tua') ? 'selected' : '' ?>>Sakit Tua (Natural Causes)</option>
                        <option value="Serangan Jantung" <?= ($pf_sebab == 'Serangan Jantung') ? 'selected' : '' ?>>Serangan Jantung (Heart Attack)</option>
                        <option value="Kegagalan Jantung Kongestif" <?= ($pf_sebab == 'Kegagalan Jantung Kongestif') ? 'selected' : '' ?>>Kegagalan Jantung Kongestif (CHF)</option>
                        <option value="Strok" <?= ($pf_sebab == 'Strok') ? 'selected' : '' ?>>Strok (Stroke/Angin Ahmar)</option>
                        <option value="Komplikasi Buah Pinggang/Dialisis" <?= ($pf_sebab == 'Komplikasi Buah Pinggang/Dialisis') ? 'selected' : '' ?>>Komplikasi Buah Pinggang/Dialisis</option>
                        <option value="Kanser (Semua Jenis)" <?= ($pf_sebab == 'Kanser (Semua Jenis)') ? 'selected' : '' ?>>Kanser (Semua Jenis)</option>
                        <option value="Pneumonia/Jangkitan Paru-paru" <?= ($pf_sebab == 'Pneumonia/Jangkitan Paru-paru') ? 'selected' : '' ?>>Pneumonia/Jangkitan Paru-paru</option>
                        <option value="Penyakit Hati Kronik" <?= ($pf_sebab == 'Penyakit Hati Kronik') ? 'selected' : '' ?>>Penyakit Hati Kronik (Chronic Liver Disease)</option>
                        <option value="Penyakit Alzheimer/Dementia" <?= ($pf_sebab == 'Penyakit Alzheimer/Dementia') ? 'selected' : '' ?>>Penyakit Alzheimer/Dementia</option>
                        <option value="Kencing Manis (Diabetes Mellitus)" <?= ($pf_sebab == 'Kencing Manis (Diabetes Mellitus))') ? 'selected' : '' ?>>Kencing Manis (Diabetes Mellitus)</option>
                        <option value="Komplikasi Tiga Serangkai" <?= ($pf_sebab == 'Komplikasi Tiga Serangkai') ? 'selected' : '' ?>>Komplikasi Tiga Serangkai (Diabetes, Jantung, Darah Tinggi)</option>
                        <option value="Kemalangan Jalan Raya" <?= ($pf_sebab == 'Kemalangan Jalan Raya') ? 'selected' : '' ?>>Kemalangan Jalan Raya</option>
                        <option value="Kecederaan Akibat Jatuh" <?= ($pf_sebab == 'Kecederaan Akibat Jatuh') ? 'selected' : '' ?>>Kecederaan Akibat Jatuh</option>
                        <option value="Komplikasi Pembedahan" <?= ($pf_sebab == 'Komplikasi Pembedahan') ? 'selected' : '' ?>>Komplikasi Pembedahan</option>
                        <option value="Tidak Diketahui / Pihak Berkuasa" <?= ($pf_sebab == 'Tidak Diketahui / Pihak Berkuasa') ? 'selected' : '' ?>>Tidak Diketahui / Pihak Berkuasa (Forensik)</option>
                        <option value="Lain-lain" <?= ($pf_sebab == 'Lain-lain') ? 'selected' : '' ?>>Lain-lain (Sila Nyatakan dalam Catatan)</option>
                    </select>
                </div>
            </div>

            <h3 style="color: var(--primary); margin: 40px 0 20px; font-size: 1.3rem;">
                <i class="fas fa-users"></i> Maklumat Waris
            </h3>

            <div class="form-grid">
                <!-- ============================================ -->
                <!-- NAMA WARIS - RESTRICTED TO AHLI + WARIS ONLY -->
                <!-- ============================================ -->
                <div class="form-group">
                    <label>Nama Waris <span class="required">*</span></label>
                    <select name="nama_waris" required onchange="handleWarisSelection(this)" <?= !$can_submit_claim ? 'disabled' : '' ?> id="nama_waris_select">
                        <option value="">Pilih Nama Waris...</option>
                        
                        <!-- ONLY show ahli + waris (no "other" option) -->
                        <option value="<?= htmlspecialchars($ahli_data['nama']) ?>" 
                                data-ic="<?= htmlspecialchars($ahli_data['no_kp'] ?? '') ?>"
                                data-is-ahli="true"
                                class="waris-option waris-valid-for-ahli"
                                <?= (!$pf_waris_is_other && $pf_nama_waris == $ahli_data['nama']) ? 'selected' : '' ?>>
                            <?= htmlspecialchars($ahli_data['nama']) ?> (AHLI SENDIRI)
                        </option>
                        
                        <?php if (!empty($waris_list)): ?>
                            <?php foreach($waris_list as $waris): ?>
                            <option value="<?= htmlspecialchars($waris['nama_waris']) ?>" 
                                    data-ic="<?= htmlspecialchars($waris['no_kp_waris'] ?? '') ?>"
                                    data-hubungan="<?= htmlspecialchars($waris['hubungan_waris'] ?? '') ?>"
                                    data-is-waris="true"
                                    class="waris-option waris-valid-for-ahli"
                                    <?= (!$pf_waris_is_other && $pf_nama_waris == $waris['nama_waris']) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($waris['nama_waris']) ?> (<?= htmlspecialchars($waris['hubungan_waris'] ?? 'Waris') ?>)
                            </option>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label>No. Kad Pengenalan Waris </label>
                    <input type="text" name="ic_waris" id="ic_waris" placeholder="YYMMDD-SS-XXXX" 
                           value="<?= htmlspecialchars($pf_ic_waris) ?>" <?= !$can_submit_claim ? 'disabled' : '' ?>>
                </div>

                <div class="form-group">
                    <label>Hubungan <span class="required">*</span></label>
                    <select name="hubungan" required id="hubungan" <?= !$can_submit_claim ? 'disabled' : '' ?>>
                        <option value="">Pilih...</option>
                        <option value="Anak" <?= ($pf_hubungan == 'Anak') ? 'selected' : '' ?>>Anak</option>
                        <option value="Isteri" <?= ($pf_hubungan == 'Isteri') ? 'selected' : '' ?>>Isteri</option>
                        <option value="Suami" <?= ($pf_hubungan == 'Suami') ? 'selected' : '' ?>>Suami</option>
                        <option value="Ibu Bapa" <?= ($pf_hubungan == 'Ibu Bapa') ? 'selected' : '' ?>>Ibu Bapa</option>
                        <option value="Adik Beradik" <?= ($pf_hubungan == 'Adik Beradik') ? 'selected' : '' ?>>Adik Beradik</option>
                        <option value="Lain-lain" <?= ($pf_hubungan == 'Lain-lain') ? 'selected' : '' ?>>Lain-lain</option>
                    </select>
                </div>

                <div class="form-group">
                    <label>No. Telefon Waris <span class="required">*</span></label>
                    <input type="text" name="no_tel_waris" required placeholder="012-3456789" 
                           value="<?= htmlspecialchars($pf_no_tel) ?>" <?= !$can_submit_claim ? 'disabled' : '' ?>>
                </div>
            </div>

            <h3 style="color: var(--primary); margin: 40px 0 20px; font-size: 1.3rem;">
                <i class="fas fa-university"></i> Maklumat Bank
            </h3>

            <div class="form-grid">
                <div class="form-group">
                    <label>No. Akaun Bank <span class="required">*</span></label>
                    <input type="text" name="no_akaun_bank" required placeholder="1234567890" 
                           value="<?= htmlspecialchars($pf_no_akaun) ?>" <?= !$can_submit_claim ? 'disabled' : '' ?>>
                </div>

                <div class="form-group">
                    <label>Nama Bank <span class="required">*</span></label>
                    <select name="nama_bank" required <?= !$can_submit_claim ? 'disabled' : '' ?>>
                        <option value="">Pilih Bank...</option>
                        <option value="Maybank" <?= ($pf_nama_bank == 'Maybank') ? 'selected' : '' ?>>Maybank</option>
                        <option value="CIMB Bank" <?= ($pf_nama_bank == 'CIMB Bank') ? 'selected' : '' ?>>CIMB Bank</option>
                        <option value="Public Bank" <?= ($pf_nama_bank == 'Public Bank') ? 'selected' : '' ?>>Public Bank</option>
                        <option value="RHB Bank" <?= ($pf_nama_bank == 'RHB Bank') ? 'selected' : '' ?>>RHB Bank</option>
                        <option value="Hong Leong Bank" <?= ($pf_nama_bank == 'Hong Leong Bank') ? 'selected' : '' ?>>Hong Leong Bank</option>
                        <option value="AmBank" <?= ($pf_nama_bank == 'AmBank') ? 'selected' : '' ?>>AmBank</option>
                        <option value="Bank Islam" <?= ($pf_nama_bank == 'Bank Islam') ? 'selected' : '' ?>>Bank Islam</option>
                        <option value="Bank Rakyat" <?= ($pf_nama_bank == 'Bank Rakyat') ? 'selected' : '' ?>>Bank Rakyat</option>
                        <option value="BSN" <?= ($pf_nama_bank == 'BSN') ? 'selected' : '' ?>>BSN</option>
                        <option value="Lain-lain" <?= ($pf_nama_bank == 'Lain-lain') ? 'selected' : '' ?>>Lain-lain</option>
                    </select>
                </div>
            </div>

            <div class="form-group">
                <label>Catatan Tambahan</label>
                <textarea name="catatan" placeholder="Sebarang maklumat tambahan..." <?= !$can_submit_claim ? 'disabled' : '' ?> id="catatan"><?= htmlspecialchars($pf_catatan) ?></textarea>
            </div>

            <h3 style="color: var(--primary); margin: 40px 0 20px; font-size: 1.3rem;">
                <i class="fas fa-file-upload"></i> Surat Pengesahan Kematian <?= !$kemaskini_mode ? '<span class="required">*</span>' : '' ?>
            </h3>

            <div class="form-group">
                <div class="file-upload-wrapper" id="fileUploadWrapper">
                    <input type="file" name="surat_kematian" id="surat_kematian" accept=".jpg,.jpeg,.png,.pdf" <?= !$kemaskini_mode ? 'required' : '' ?> onchange="handleFileSelect(event)" <?= !$can_submit_claim ? 'disabled' : '' ?>>
                    <div class="file-upload-icon">
                        <i class="fas fa-cloud-upload-alt"></i>
                    </div>
                    <div class="file-upload-text">Klik atau seret fail ke sini untuk muat naik</div>
                    <div class="file-upload-hint">Format: JPG, PNG atau PDF (Maksimum 5MB)</div>
                </div>

                <!-- ADD: show existing surat notice in kemaskini mode -->
                <?php if ($kemaskini_mode && !empty($prefill['surat_kematian']) && file_exists($prefill['surat_kematian'])): ?>
                <div class="existing-surat-notice">
                    <i class="fas fa-file-alt"></i>
                    <div class="notice-text">
                        <strong>📎 Surat kematian asal wujud</strong>
                        <span>Jika anda tidak muat naik fail baru, surat kematian asal akan dikekalkan.</span>
                    </div>
                    <a href="<?= htmlspecialchars($prefill['surat_kematian']) ?>" target="_blank">🔗 Lihat</a>
                </div>
                <?php endif; ?>
                <!-- === END ADD === -->
                
                <!-- File Preview Container -->
                <div class="file-preview-container" id="filePreviewContainer">
                    <div class="file-preview-card">
                        <div class="file-info-header">
                            <div class="file-type-icon" id="fileTypeIcon">
                                <i class="fas fa-file"></i>
                            </div>
                            <div class="file-info-details">
                                <div class="file-name" id="previewFileName"></div>
                                <div class="file-size" id="previewFileSize"></div>
                            </div>
                        </div>
                        
                        <div class="file-preview-content">
                            <div class="preview-title">
                                <i class="fas fa-eye"></i> Pratonton Dokumen
                            </div>
                            <div class="preview-area" id="previewArea">
                                <!-- Preview will be inserted here -->
                            </div>
                            
                            <div class="preview-actions">
                                <button type="button" class="btn-preview btn-change" id="changeFileBtn" onclick="document.getElementById('surat_kematian').click()">
                                    <i class="fas fa-exchange-alt"></i> Tukar Fail
                                </button>
                                <button type="button" class="btn-preview btn-remove" onclick="removeFile()">
                                    <i class="fas fa-trash"></i> Buang
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <input type="hidden" name="submit_tuntutan" value="1">
            <!-- ADD: kemaskini submit button styling + text -->
            <button type="submit" class="btn-submit <?= $kemaskini_mode ? 'kemaskini-submit' : '' ?>" <?= !$can_submit_claim ? 'disabled' : '' ?> id="submitBtn">
                <i class="fas fa-paper-plane"></i> <?= $kemaskini_mode ? 'Hantar Semula Permohonan' : 'Hantar Permohonan' ?>
            </button>
            <!-- === END ADD === -->
        </form>
    </div>

    <?php if(!empty($tuntutan_list)): ?>
    <div class="content-card" style="margin-top: 40px;">
        <h2 class="section-title"><i class="fas fa-history"></i> Sejarah Permohonan</h2>

        <div style="overflow-x: auto;">
            <table>
                <thead>
                    <tr>
                        <th>Tarikh</th>
                        <th>Nama Si Mati</th>
                        <th>Jumlah</th>
                        <th>Status</th>
                        <th>Tindakan</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach($tuntutan_list as $tuntut): ?>
                    <tr>
                        <td><?= date('d/m/Y', strtotime($tuntut['tarikh_mohon'])) ?></td>
                        <td><strong><?= htmlspecialchars($tuntut['nama_si_mati']) ?></strong></td>
                        <td>
                            <span class="claim-amount-table <?= $tuntut['status'] == 'diluluskan' ? 'approved' : 'pending' ?>">
                                RM<?= number_format($tuntut['jumlah_tuntutan'], 2) ?>
                            </span>
                        </td>
                        <td>
                            <?php
                            $status_class = 'status-pending';
                            $status_icon = 'clock';
                            $status_text = 'DALAM SEMAKAN';
                            
                            if($tuntut['status'] == 'diluluskan') {
                                $status_class = 'status-diluluskan';
                                $status_icon = 'check-circle';
                                $status_text = 'DILULUSKAN';
                            } elseif($tuntut['status'] == 'ditolak') {
                                $status_class = 'status-ditolak';
                                $status_icon = 'times-circle';
                                $status_text = 'DITOLAK';
                            }
                            ?>
                            <span class="status-badge <?= $status_class ?>">
                                <i class="fas fa-<?= $status_icon ?>"></i>
                                <?= $status_text ?>
                            </span>
                        </td>
                        <td>
                            <?php if($tuntut['status'] == 'pending' || $tuntut['status'] == 'ditolak'): ?>
                                <a href="?kemaskini=<?= $tuntut['id_tuntutan'] ?>" style="color: var(--warning); font-weight: 600; text-decoration: none; margin-right: 15px;">
                                    <i class="fas fa-edit"></i> Kemaskini
                                </a>
                            <?php endif; ?>
                            <a href="generate_tuntutan_pdf.php?id=<?= $tuntut['id_tuntutan'] ?>" style="color: var(--primary); font-weight: 600; text-decoration: none;">
                                <i class="fas fa-eye"></i> Lihat
                            </a>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php endif; ?>

    <div class="back-link">
        <a href="dashboardahli.php">
            <i class="fas fa-arrow-left"></i> Kembali ke Halaman Utama
        </a>
    </div>
</div>

<!-- Font Size Controller - IMPROVED -->
<div class="font-controller">
    <span class="font-controller-label"><i class="fas fa-text-height"></i> Saiz: 100%</span>
    <button class="font-controller-btn" onclick="changeFontSize('decrease')" title="Perkecil Teks">
        <i class="fas fa-minus"></i>
    </button>
    <button class="font-controller-btn" onclick="changeFontSize('reset')" title="Saiz Asal">
        <i class="fas fa-undo"></i>
    </button>
    <button class="font-controller-btn" onclick="changeFontSize('increase')" title="Perbesar Teks">
        <i class="fas fa-plus"></i>
    </button>
</div>

<script>
    let selectedFile = null;
    let fileObjectURL = null;
    let currentFontSize = 1;

    // ============================================
    // NAMA SI MATI SELECTION HANDLER
    // ============================================
    function handleSimatiSelection(select) {
        const selectedOption = select.options[select.selectedIndex];
        const customSimatiGroup = document.getElementById('custom_simati_group');
        const customSimatiInput = document.getElementById('nama_simati_custom');
        const hiddenInput = document.getElementById('nama_simati_hidden');
        const icSimatiInput = document.getElementById('ic_simati');
        const warningBanner = document.getElementById('simati-ahli-warning');
        const warisSelect = document.getElementById('nama_waris_select');
        const submitBtn = document.getElementById('submitBtn');
        
        const isAhli = selectedOption.getAttribute('data-is-ahli') === 'true';
        const selectedValue = select.value;
        const icValue = selectedOption.getAttribute('data-ic');
        
        // Handle custom input visibility
        if (selectedValue === 'other') {
            customSimatiGroup.style.display = 'block';
            customSimatiInput.required = true;
            hiddenInput.value = customSimatiInput.value;
            icSimatiInput.value = '';
            
            // Hide warning when "other" selected
            warningBanner.style.display = 'none';
            enableAllWarisOptions();
            submitBtn.disabled = false;
            
        } else {
            customSimatiGroup.style.display = 'none';
            customSimatiInput.required = false;
            customSimatiInput.value = '';
            hiddenInput.value = selectedValue;
            
            // Auto-fill IC if available
            if (icValue) {
                icSimatiInput.value = icValue;
            } else {
                icSimatiInput.value = '';
            }
            
            // Check if si mati = ahli
            if (isAhli) {
                showSimatiAhliWarning();
                restrictWarisToRegistered();
            } else {
                warningBanner.style.display = 'none';
                enableAllWarisOptions();
                submitBtn.disabled = false;
            }
        }
    }

    // ============================================
    // SHOW WARNING IF SI MATI = AHLI
    // ============================================
    function showSimatiAhliWarning() {
        const warningBanner = document.getElementById('simati-ahli-warning');
        const messageDiv = document.getElementById('simati-ahli-message');
        const warisRequirement = document.getElementById('waris-requirement');
        const warisListDisplay = document.getElementById('waris-list-display');
        const submitBtn = document.getElementById('submitBtn');
        
        const warisList = <?= json_encode($waris_list) ?>;
        const hasWaris = warisList && warisList.length > 0;
        
        warningBanner.style.display = 'flex';
        
        if (!hasWaris) {
            messageDiv.innerHTML = `
                <strong>❌ TIDAK BOLEH MOHON:</strong> Nama si mati adalah ahli sendiri, tetapi tiada waris yang didaftarkan. 
                <br><br>
                Sila <a href="profile.php" style="color: var(--gold); text-decoration: underline; font-weight: 700;">
                daftarkan maklumat waris</a> terlebih dahulu sebelum membuat permohonan tuntutan.
            `;
            warisRequirement.style.display = 'none';
            submitBtn.disabled = true;
            submitBtn.innerHTML = '<i class="fas fa-lock"></i> 🔒 DIKUNCI - Tiada Waris Didaftarkan';
            submitBtn.style.background = 'linear-gradient(135deg, #94a3b8, #64748b)';
            submitBtn.style.cursor = 'not-allowed';
            
        } else {
            messageDiv.innerHTML = `
                <strong>✅ BOLEH MOHON:</strong> Nama si mati adalah ahli sendiri. Hanya waris yang didaftarkan boleh membuat tuntutan.
                <br>
                Sila pilih salah satu waris yang telah didaftarkan di bawah.
            `;
            warisRequirement.style.display = 'block';
            
            // Display registered waris
            let warisHTML = '';
            warisList.forEach((w, index) => {
                warisHTML += `
                    <div class="requirement-item">
                        <div class="requirement-status completed">
                            <i class="fas fa-user-check"></i>
                        </div>
                        <div class="requirement-text">
                            ${index + 1}. ${w.nama_waris} - ${w.hubungan_waris || 'Waris'} (${w.no_kp_waris || 'Tiada IC'})
                        </div>
                    </div>
                `;
            });
            warisListDisplay.innerHTML = warisHTML;
            
            submitBtn.disabled = false;
            submitBtn.innerHTML = '<?= $kemaskini_mode ? "<i class=\"fas fa-paper-plane\"></i> Hantar Semula Permohonan" : "<i class=\"fas fa-paper-plane\"></i> Hantar Permohonan" ?>';
            submitBtn.style.background = '';
            submitBtn.style.cursor = '';
        }
    }

    // ============================================
    // RESTRICT WARIS TO REGISTERED ONLY
    // ============================================
    function restrictWarisToRegistered() {
        const warisSelect = document.getElementById('nama_waris_select');
        const validOptions = warisSelect.querySelectorAll('.waris-valid-for-ahli');
        const allOptions = warisSelect.querySelectorAll('.waris-option');
        
        // All options are already valid since we removed "other" option
        const currentValue = warisSelect.value;
        let isCurrentValid = false;
        validOptions.forEach(opt => {
            if (opt.value === currentValue) isCurrentValid = true;
        });
        
        if (!isCurrentValid) {
            warisSelect.value = '';
        }
    }

    // ============================================
    // ENABLE ALL WARIS OPTIONS (when si mati != ahli)
    // ============================================
    function enableAllWarisOptions() {
        const warisSelect = document.getElementById('nama_waris_select');
        const allOptions = warisSelect.querySelectorAll('.waris-option');
        
        allOptions.forEach(opt => {
            opt.style.display = 'block';
            opt.disabled = false;
        });
    }

    function handleFileSelect(event) {
        const file = event.target.files[0];
        const wrapper = document.getElementById('fileUploadWrapper');
        const previewContainer = document.getElementById('filePreviewContainer');
        const fileNameSpan = document.getElementById('previewFileName');
        const fileSizeSpan = document.getElementById('previewFileSize');
        const fileTypeIcon = document.getElementById('fileTypeIcon');
        const previewArea = document.getElementById('previewArea');
        const changeFileBtn = document.getElementById('changeFileBtn');
        
        if (file) {
            // Validation
            const allowedTypes = ['image/jpeg', 'image/jpg', 'image/png', 'application/pdf'];
            const maxSize = 5 * 1024 * 1024; // 5MB
            
            if (!allowedTypes.includes(file.type)) {
                showAlert('error', 'Format fail tidak sah. Hanya JPG, PNG atau PDF dibenarkan.');
                resetFileInput();
                return;
            }
            
            if (file.size > maxSize) {
                showAlert('error', 'Saiz fail terlalu besar. Maksimum 5MB.');
                resetFileInput();
                return;
            }
            
            // Store file object
            selectedFile = file;
            
            // Update UI
            wrapper.classList.add('has-file');
            previewContainer.classList.add('show');
            
            // File info
            fileNameSpan.textContent = file.name;
            fileSizeSpan.textContent = formatFileSize(file.size);
            
            // Set icon based on file type
            if (file.type === 'application/pdf') {
                fileTypeIcon.className = 'file-type-icon pdf';
                fileTypeIcon.innerHTML = '<i class="fas fa-file-pdf"></i>';
            } else {
                fileTypeIcon.className = 'file-type-icon image';
                fileTypeIcon.innerHTML = '<i class="fas fa-file-image"></i>';
            }
            
            // Create preview
            createFilePreview(file, previewArea);
            
            // Show success message
            showAlert('success', 'Fail berjaya dimuat naik. Anda boleh melihat pratonton di bawah.');
            
        } else {
            resetFileInput();
        }
    }

    function createFilePreview(file, previewArea) {
        // Clear previous preview
        previewArea.innerHTML = '';
        
        // Clear previous actions
        const existingActions = previewArea.parentNode.querySelector('.preview-actions');
        if (existingActions && existingActions !== previewArea.parentNode.querySelector('.preview-actions:first-child')) {
            existingActions.remove();
        }
        
        // Revoke previous object URL if exists
        if (fileObjectURL) {
            URL.revokeObjectURL(fileObjectURL);
        }
        
        if (file.type === 'application/pdf') {
            // Create PDF preview using embed
            const embed = document.createElement('embed');
            embed.className = 'pdf-preview';
            fileObjectURL = URL.createObjectURL(file);
            embed.src = fileObjectURL;
            embed.type = 'application/pdf';
            embed.title = file.name;
            previewArea.appendChild(embed);
            
            // Also create a view button
            const viewBtn = document.createElement('a');
            viewBtn.href = fileObjectURL;
            viewBtn.target = '_blank';
            viewBtn.className = 'btn-preview btn-view';
            viewBtn.innerHTML = '<i class="fas fa-external-link-alt"></i> Buka Dalam Tab Baru';
            viewBtn.onclick = (e) => {
                e.stopPropagation();
            };
            
            const actionsDiv = document.createElement('div');
            actionsDiv.className = 'preview-actions';
            actionsDiv.appendChild(viewBtn);
            
            // Add after preview area
            previewArea.parentNode.appendChild(actionsDiv);
            
        } else {
            // Create image preview
            const img = document.createElement('img');
            img.className = 'image-preview';
            img.alt = 'Preview Image';
            
            const reader = new FileReader();
            reader.onload = function(e) {
                img.src = e.target.result;
                fileObjectURL = e.target.result;
            };
            reader.readAsDataURL(file);
            
            previewArea.appendChild(img);
        }
    }

    function formatFileSize(bytes) {
        if (bytes === 0) return '0 Bytes';
        const k = 1024;
        const sizes = ['Bytes', 'KB', 'MB', 'GB'];
        const i = Math.floor(Math.log(bytes) / Math.log(k));
        return parseFloat((bytes / Math.pow(k, i)).toFixed(2)) + ' ' + sizes[i];
    }

    function resetFileInput() {
        const fileInput = document.getElementById('surat_kematian');
        const wrapper = document.getElementById('fileUploadWrapper');
        const previewContainer = document.getElementById('filePreviewContainer');
        const previewArea = document.getElementById('previewArea');
        
        if (fileInput) fileInput.value = '';
        if (wrapper) wrapper.classList.remove('has-file');
        if (previewContainer) previewContainer.classList.remove('show');
        if (previewArea) previewArea.innerHTML = '';
        
        selectedFile = null;
        
        // Revoke object URL
        if (fileObjectURL) {
            URL.revokeObjectURL(fileObjectURL);
            fileObjectURL = null;
        }
    }

    function removeFile() {
        resetFileInput();
        showAlert('info', 'Fail telah dialih keluar. Sila pilih fail baru.');
    }

    function showAlert(type, message) {
        // Remove existing alerts
        const existingAlerts = document.querySelectorAll('.temp-alert');
        existingAlerts.forEach(alert => alert.remove());
        
        const alertDiv = document.createElement('div');
        alertDiv.className = `alert alert-${type} temp-alert`;
        alertDiv.style.cssText = `
            position: fixed;
            top: 20px;
            right: 20px;
            z-index: 9999;
            min-width: 300px;
            animation: slideInRight 0.3s ease;
            box-shadow: 0 5px 20px rgba(0,0,0,0.15);
        `;
        
        const icon = type === 'success' ? 'fa-check-circle' : 
                    type === 'error' ? 'fa-exclamation-circle' : 'fa-info-circle';
        const bgColor = type === 'success' ? '#10b981' : 
                       type === 'error' ? '#ef4444' : '#3b82f6';
        
        alertDiv.innerHTML = `
            <i class="fas ${icon}" style="font-size: 1.5rem; color: ${bgColor};"></i>
            <span style="font-weight: 600;">${message}</span>
        `;
        
        document.body.appendChild(alertDiv);
        
        // Auto remove after 5 seconds
        setTimeout(() => {
            alertDiv.style.opacity = '0';
            alertDiv.style.transform = 'translateX(100%)';
            setTimeout(() => alertDiv.remove(), 300);
        }, 5000);
    }

    // Font Size Controller Functions
    function changeFontSize(action) {
        const buttons = document.querySelectorAll('.font-controller-btn');
        const label = document.querySelector('.font-controller-label');
        
        if (action === 'increase' && currentFontSize < 1.5) {
            currentFontSize += 0.1;
            buttons[2].style.transform = 'scale(1.1)';
            setTimeout(() => buttons[2].style.transform = '', 200);
        } else if (action === 'decrease' && currentFontSize > 0.8) {
            currentFontSize -= 0.1;
            buttons[0].style.transform = 'scale(1.1)';
            setTimeout(() => buttons[0].style.transform = '', 200);
        } else if (action === 'reset') {
            currentFontSize = 1;
            buttons[1].style.transform = 'scale(1.1)';
            setTimeout(() => buttons[1].style.transform = '', 200);
        } else {
            return;
        }
        
        document.documentElement.style.setProperty('--font-size-multiplier', currentFontSize);
        localStorage.setItem('tuntutanFontSize', currentFontSize);
        
        // Update label
        if (label) {
            label.textContent = `Saiz: ${(currentFontSize * 100).toFixed(0)}%`;
            label.style.color = currentFontSize > 1 ? '#f4d03f' : 
                               currentFontSize < 1 ? '#97be5a' : 'white';
        }
    }

    function updateRadioSelection(radio) {
        document.querySelectorAll('.radio-option').forEach(option => {
            option.classList.remove('selected');
        });
        if(radio.checked) {
            radio.closest('.radio-option').classList.add('selected');
        }
    }

    function handleWarisSelection(select) {
        const selectedOption = select.options[select.selectedIndex];
        const icWarisInput = document.getElementById('ic_waris');
        const hubunganSelect = document.getElementById('hubungan');
        
        // Auto-fill IC waris
        const icValue = selectedOption.getAttribute('data-ic');
        if (icValue) {
            icWarisInput.value = icValue;
        } else {
            icWarisInput.value = '';
        }
        
        // Auto-fill hubungan
        const hubunganValue = selectedOption.getAttribute('data-hubungan');
        if (hubunganValue) {
            hubunganSelect.value = hubunganValue;
        } else {
            hubunganSelect.value = '';
        }
    }

    // Initialize on page load
    window.addEventListener('DOMContentLoaded', function() {
        // Font size
        const savedSize = localStorage.getItem('tuntutanFontSize');
        if (savedSize) {
            currentFontSize = parseFloat(savedSize);
            document.documentElement.style.setProperty('--font-size-multiplier', currentFontSize);
        }
        
        // Update font size label
        const label = document.querySelector('.font-controller-label');
        if (label) {
            label.textContent = `Saiz: ${(currentFontSize * 100).toFixed(0)}%`;
            label.style.color = currentFontSize > 1 ? '#f4d03f' : 
                               currentFontSize < 1 ? '#97be5a' : 'white';
        }
        
        // Initialize radio buttons
        const selectedRadio = document.querySelector('input[name="kategori_bantuan"]:checked');
        if(selectedRadio) {
            updateRadioSelection(selectedRadio);
        }
        
        // Initialize waris dropdown
        const warisSelect = document.querySelector('select[name="nama_waris"]');
        if (warisSelect) {
            handleWarisSelection(warisSelect);
        }
        
        // ============================================
        // ADD: Initialize simati selection
        // ============================================
        const customSimatiInput = document.getElementById('nama_simati_custom');
        const hiddenInput = document.getElementById('nama_simati_hidden');
        
        if (customSimatiInput) {
            customSimatiInput.addEventListener('input', function() {
                hiddenInput.value = this.value;
            });
        }
        
        // Initialize on page load - check if simati = ahli
        const simatiSelect = document.getElementById('nama_simati_select');
        if (simatiSelect && simatiSelect.value) {
            handleSimatiSelection(simatiSelect);
        }
        // === END ADD ===
        
        // Check for existing file on form submission error
        const fileInput = document.getElementById('surat_kematian');
        if (fileInput && fileInput.files.length > 0) {
            handleFileSelect({ target: fileInput });
        }
        
        // Auto-hide alerts after 5 seconds
        setTimeout(function() {
            const alerts = document.querySelectorAll('.alert:not(.temp-alert)');
            alerts.forEach(function(alert) {
                alert.style.transition = 'opacity 0.5s';
                alert.style.opacity = '0';
                setTimeout(function() {
                    alert.style.display = 'none';
                }, 500);
            });
        }, 5000);
        
        // Drag and drop functionality
        const fileUploadWrapper = document.getElementById('fileUploadWrapper');
        if (fileUploadWrapper) {
            ['dragenter', 'dragover', 'dragleave', 'drop'].forEach(eventName => {
                fileUploadWrapper.addEventListener(eventName, preventDefaults, false);
            });
            
            function preventDefaults(e) {
                e.preventDefault();
                e.stopPropagation();
            }
            
            ['dragenter', 'dragover'].forEach(eventName => {
                fileUploadWrapper.addEventListener(eventName, highlight, false);
            });
            
            ['dragleave', 'drop'].forEach(eventName => {
                fileUploadWrapper.addEventListener(eventName, unhighlight, false);
            });
            
            function highlight(e) {
                fileUploadWrapper.classList.add('has-file');
            }
            
            function unhighlight(e) {
                fileUploadWrapper.classList.remove('has-file');
            }
            
            fileUploadWrapper.addEventListener('drop', handleDrop, false);
            
            function handleDrop(e) {
                const dt = e.dataTransfer;
                const files = dt.files;
                const fileInput = document.getElementById('surat_kematian');
                
                if (files.length > 0) {
                    fileInput.files = files;
                    handleFileSelect({ target: fileInput });
                }
            }
        }
    });

    // ============================================
    // FORM VALIDATION BEFORE SUBMIT
    // ============================================
    document.getElementById('tuntutanForm')?.addEventListener('submit', function(e) {
        const simatiSelect = document.getElementById('nama_simati_select');
        const selectedOption = simatiSelect.options[simatiSelect.selectedIndex];
        const isAhli = selectedOption.getAttribute('data-is-ahli') === 'true';
        
        const warisList = <?= json_encode($waris_list) ?>;
        const hasWaris = warisList && warisList.length > 0;
        
        // Block if si mati = ahli but no waris
        if (isAhli && !hasWaris) {
            e.preventDefault();
            alert('❌ TIDAK BOLEH HANTAR!\n\nNama si mati adalah ahli sendiri, tetapi tiada waris yang didaftarkan.\n\nSila daftarkan maklumat waris di menu Profil & Kemaskini terlebih dahulu.');
            window.location.href = 'profile.php';
            return false;
        }
        
        const fileInput = document.getElementById('surat_kematian');
        const kategoriBantuan = document.querySelector('input[name="kategori_bantuan"]:checked');
        const submitBtn = document.getElementById('submitBtn');
        const isKemaskini = (document.querySelector('input[name="kemaskini_id"]').value !== '0');
        
        // Check if eligible
        if (!<?= $can_submit_claim ? 'true' : 'false' ?>) {
            e.preventDefault();
            showAlert('error', 'Anda perlu melengkapkan bayaran terlebih dahulu sebelum membuat tuntutan.');
            return;
        }
        
        // Check category selected
        if (!kategoriBantuan) {
            e.preventDefault();
            showAlert('error', 'Sila pilih kategori bantuan.');
            return;
        }
        
        // Ensure nama_simati_hidden has value
        const hiddenInput = document.getElementById('nama_simati_hidden');
        const customInput = document.getElementById('nama_simati_custom');
        
        if (simatiSelect.value === 'other') {
            if (!customInput.value.trim()) {
                e.preventDefault();
                alert('❌ Sila masukkan nama si mati!');
                customInput.focus();
                return false;
            }
            hiddenInput.value = customInput.value.trim();
        }
        
        // Check file selected
        if (!isKemaskini && (!fileInput || !fileInput.files.length)) {
            e.preventDefault();
            showAlert('error', 'Sila muat naik surat pengesahan kematian.');
            return;
        }
        
        // Disable button to prevent double submission
        if (submitBtn) {
            submitBtn.disabled = true;
            submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Menghantar...';
        }
    });
</script>

</body>
</html>