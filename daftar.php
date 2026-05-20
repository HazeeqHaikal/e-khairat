<?php
session_start();

require_once __DIR__ . '/config.php';

$error = "";
$success = "";
$registration_success = false;
$registered_data = [];

// ================== DATA RUMAH FELDA ==================
$rumah_felda = [];
for($i = 1; $i <= 97; $i++) {
    $rumah_felda[] = [
        'no' => $i,
        'label' => "No. $i FELDA Bersia",
        'lat' => 5.4150 + ($i * 0.0001),
        'lng' => 101.1350 + ($i * 0.0001)
    ];
}
$rumah_a = [2, 3, 5, 6, 7, 9, 11, 13, 15, 18, 20, 22, 24, 27, 29, 31, 33, 35, 38, 40, 43, 46, 49, 52, 55, 58, 61, 64, 68, 72, 76, 80, 85, 90, 95];
foreach($rumah_a as $no) {
    $rumah_felda[] = [
        'no' => $no . 'A',
        'label' => "No. {$no}A FELDA Bersia",
        'lat' => 5.4150 + ($no * 0.0001) + 0.00005,
        'lng' => 101.1350 + ($no * 0.0001) + 0.00005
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

// ================== FUNGSI VALIDASI ==================
function validateIC($ic, $conn) {
    if (!preg_match("/^\d{6}-\d{2}-\d{4}$/", $ic)) {
        return ["valid" => false, "error" => "Format IC tidak sah. Contoh: 900101-08-1234"];
    }
    $year  = substr($ic, 0, 2);
    $month = substr($ic, 2, 2);
    $day   = substr($ic, 4, 2);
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
        range(1, 16), [21, 22, 23, 24], [25, 26, 27],
        [28, 29], range(40, 49), range(50, 59), [82]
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
    $yearPart  = substr($ic_no_dash, 0, 2);
    $monthPart = substr($ic_no_dash, 2, 2);
    $dayPart   = substr($ic_no_dash, 4, 2);
    $year = ($yearPart >= 50) ? (1900 + (int)$yearPart) : (2000 + (int)$yearPart);
    $birthDate = new DateTime($year . '-' . $monthPart . '-' . $dayPart);
    $today = new DateTime();
    $age = $today->diff($birthDate)->y;
    if ($age < 18) {
        return ["valid" => false, "error" => "❌ Umur {$age} tahun. Minimum: 18 tahun", "umur" => $age];
    }
    if ($age > 60) {
        return ["valid" => false, "error" => "❌ Umur {$age} tahun. Maksimum: 60 tahun", "umur" => $age];
    }
    return ["valid" => true, "umur" => $age];
}

function validateNamaIslam($nama) {
    $nama = trim($nama);
    if (preg_match("/[0-9]/", $nama)) {
        return ["valid" => false, "error" => "Nama tidak boleh mengandungi nombor"];
    }
    if (strlen($nama) < 5) {
        return ["valid" => false, "error" => "Nama terlalu pendek (minimum 5 aksara)"];
    }
    if (!preg_match("/^[A-Za-z\s\-']+$/", $nama)) {
        return ["valid" => false, "error" => "Nama hanya boleh mengandungi huruf, ruang, dan sempang"];
    }
    $namaUpper = strtoupper($nama);
    if (!strpos($namaUpper, ' BIN ') && !strpos($namaUpper, ' BINTI ')) {
        return ["valid" => false, "error" => "Nama mesti mengandungi 'BIN' atau 'BINTI'"];
    }
    return ["valid" => true];
}

function validateNoTelefon($no_tel) {
    $no_tel = trim($no_tel);
    if (preg_match("/[A-Za-z]/", $no_tel)) {
        return ["valid" => false, "error" => "No. Telefon tidak boleh mengandungi huruf"];
    }
    $digitsOnly = preg_replace("/[^0-9]/", "", $no_tel);
    if (!preg_match("/^01[0-9]{8,9}$/", $digitsOnly)) {
        return ["valid" => false, "error" => "Format No. Telefon tidak sah (contoh: 012-3456789)"];
    }
    return ["valid" => true];
}

// ================== HANDLE REGISTRATION ==================
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['register_submit'])) {
    $nama               = trim($_POST['nama']);
    $ic                 = trim($_POST['ic']);
    $no_rumah           = trim($_POST['no_rumah']);
    $block              = trim($_POST['block']);
    $peringkat          = trim($_POST['peringkat']);
    $poskod             = "33320";
    $no_tel             = trim($_POST['no_tel']);
    $status_perkahwinan = $_POST['status_perkahwinan'];
    $kata_laluan        = $_POST['kata_laluan_reg'];
    $kata_laluan2       = $_POST['kata_laluan2_reg'];
    $umur               = isset($_POST['umur']) ? (int)$_POST['umur'] : '';
    $validation_passed  = true;

    $icValidation = validateIC($ic, $conn);
    if (!$icValidation['valid']) {
        $error = "❌ " . $icValidation['error'];
        $validation_passed = false;
    }

    if ($validation_passed) {
        $umurValidation = validateUmur($ic);
        if (!$umurValidation['valid']) {
            $error = $umurValidation['error'];
            $validation_passed = false;
        } else {
            $umur = $umurValidation['umur'];
        }
    }

    if ($validation_passed) {
        $namaValidation = validateNamaIslam($nama);
        if (!$namaValidation['valid']) {
            $error = $namaValidation['error'];
            $validation_passed = false;
        }
    }

    if ($validation_passed) {
        $telValidation = validateNoTelefon($no_tel);
        if (!$telValidation['valid']) {
            $error = $telValidation['error'];
            $validation_passed = false;
        }
    }

    if ($validation_passed) {
        if ($kata_laluan !== $kata_laluan2) {
            $error = "❌ Kata laluan tidak sama";
            $validation_passed = false;
        } elseif (strlen($kata_laluan) < 6) {
            $error = "❌ Kata laluan minimum 6 aksara";
            $validation_passed = false;
        } elseif (!preg_match('/[A-Z]/', $kata_laluan)) {
            $error = "❌ Kata laluan mesti ada huruf besar";
            $validation_passed = false;
        } elseif (!preg_match('/[!@#$%^&*(),.?\":{}|<>]/', $kata_laluan)) {
            $error = "❌ Kata laluan mesti ada simbol";
            $validation_passed = false;
        }
    }

    if ($validation_passed) {
        if (empty($no_rumah) || empty($block) || empty($peringkat)) {
            $error = "❌ Sila lengkapkan alamat";
            $validation_passed = false;
        }
    }

    if ($validation_passed) {
        $ic_no_dash          = str_replace("-", "", $ic);
        $tahun_lahir_2digit  = substr($ic_no_dash, 0, 2);
        $tahun_lahir_4digit  = (int)$tahun_lahir_2digit < 50 ? (2000 + (int)$tahun_lahir_2digit) : (1900 + (int)$tahun_lahir_2digit);
        $bulan               = substr($ic_no_dash, 2, 2);
        $hari                = substr($ic_no_dash, 4, 2);
        $tarikh_lahir        = $tahun_lahir_4digit . '-' . $bulan . '-' . $hari;

        $nama_caps    = strtoupper($nama);
        $kata_laluan_hashed = hash('sha256', $kata_laluan);
        $alamat_penuh = strtoupper($no_rumah) . ", BLOCK " . $block . ", PERINGKAT " . $peringkat . ", POSKOD: " . $poskod;

        $koordinat = "";
        foreach ($rumah_felda as $rumah) {
            if ($rumah['label'] == $no_rumah) {
                $koordinat = $rumah['lat'] . "," . $rumah['lng'];
                break;
            }
        }

        $conn->begin_transaction();
        try {
            $stmt_user = $conn->prepare("INSERT INTO users (nama, no_kp, kata_laluan, role, status_keahlian) VALUES (?, ?, ?, 'ahli', 'Belum Aktif')");
            $stmt_user->bind_param("sss", $nama_caps, $ic, $kata_laluan_hashed);
            if (!$stmt_user->execute()) {
                throw new Exception("Gagal menyimpan data pengguna");
            }
            $id_user = $stmt_user->insert_id;
            $stmt_user->close();

            $stmt_ahli = $conn->prepare("INSERT INTO ahli (id_ahli, alamat, tarikh_lahir, status_perkahwinan, no_telefon, koordinat_rumah) VALUES (?, ?, ?, ?, ?, ?)");
            $stmt_ahli->bind_param("isssss", $id_user, $alamat_penuh, $tarikh_lahir, $status_perkahwinan, $no_tel, $koordinat);
            if (!$stmt_ahli->execute()) {
                throw new Exception("Gagal menyimpan data ahli");
            }
            $stmt_ahli->close();

            $yuran_pendaftaran  = 20.00;
            $tarikh_sekarang    = date('Y-m-d H:i:s');
            $keterangan_yuran   = "Yuran Pendaftaran - Belum Dibayar";
            $bayaran_stmt = $conn->prepare("INSERT INTO pembayaran (id_user, jumlah, tarikh_bayar, kaedah_bayaran, status_bayaran, keterangan, jenis_bayaran) VALUES (?, ?, ?, 'Belum Dibayar', 'Belum Dibayar', ?, 'Yuran Pendaftaran')");
            $bayaran_stmt->bind_param("idss", $id_user, $yuran_pendaftaran, $tarikh_sekarang, $keterangan_yuran);
            $bayaran_stmt->execute();
            $bayaran_stmt->close();

            $conn->commit();

            $registration_success = true;
            $registered_data = [
                'nama'               => $nama_caps,
                'ic'                 => $ic,
                'umur'               => $umur,
                'alamat'             => $alamat_penuh,
                'no_tel'             => $no_tel,
                'status_perkahwinan' => $status_perkahwinan,
                'yuran_pendaftaran'  => $yuran_pendaftaran,
                'status_keahlian'    => 'Belum Aktif',
                'id_user'            => $id_user
            ];
        } catch (Exception $e) {
            $conn->rollback();
            $error = "❌ Ralat: " . $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="ms">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Pendaftaran Ahli - e-Khairat Masjid Shuhada</title>
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&family=Scheherazade+New:wght@400;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">

<style>
  :root {
    --primary:    #1a4731;
    --primary-md: #246042;
    --accent:     #c9a84c;
    --accent-lt:  #f0d98a;
    --danger:     #c0392b;
    --success:    #1e7e34;
    --text:       #1c2b20;
    --muted:      #6b7c72;
    --border:     #dce5dc;
    --bg:         #f4f7f4;
    --white:      #ffffff;
  }

  *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }

  body {
    font-family: 'Poppins', sans-serif;
    min-height: 100vh;
    display: flex;
    background: var(--bg);
  }

  /* ── Left panel ── */
  .panel-left {
    display: none;
    width: 40%;
    background: var(--primary);
    position: relative;
    overflow: hidden;
  }
  @media (min-width: 900px) { .panel-left { display: flex; flex-direction: column; } }

  .panel-left::before {
    content: '';
    position: absolute; inset: 0;
    background:
      radial-gradient(ellipse 80% 60% at 30% 20%, rgba(201,168,76,.18) 0%, transparent 60%),
      radial-gradient(ellipse 60% 80% at 80% 80%, rgba(255,255,255,.06) 0%, transparent 50%);
  }

  .panel-left-inner {
    position: relative; z-index: 1;
    display: flex; flex-direction: column;
    justify-content: center; align-items: center;
    height: 100%;
    padding: 48px 40px;
    text-align: center;
    color: var(--white);
  }

  .panel-logo {
    width: 110px; height: 110px;
    border-radius: 50%;
    border: 3px solid var(--accent);
    box-shadow: 0 0 0 8px rgba(201,168,76,.15);
    object-fit: cover;
    margin-bottom: 28px;
  }

  .panel-bismillah {
    font-family: 'Scheherazade New', serif;
    font-size: 2.2rem;
    color: var(--accent-lt);
    line-height: 1.4;
    margin-bottom: 20px;
  }

  .panel-title {
    font-size: 1.55rem;
    font-weight: 700;
    letter-spacing: .3px;
    margin-bottom: 8px;
  }

  .panel-sub {
    font-size: .9rem;
    opacity: .7;
    line-height: 1.7;
    max-width: 280px;
  }

  .panel-divider {
    width: 48px; height: 3px;
    background: var(--accent);
    border-radius: 2px;
    margin: 24px auto;
  }

  .panel-pills {
    display: flex; flex-direction: column; gap: 12px;
    margin-top: 8px; width: 100%; max-width: 280px;
  }

  .panel-pill {
    background: rgba(255,255,255,.08);
    border: 1px solid rgba(255,255,255,.12);
    border-radius: 10px;
    padding: 12px 16px;
    display: flex; align-items: center; gap: 12px;
    font-size: .85rem;
    text-align: left;
  }
  .panel-pill i { color: var(--accent-lt); font-size: 1rem; flex-shrink: 0; }

  /* ── Right panel (scrollable form) ── */
  .panel-right {
    flex: 1;
    display: flex; flex-direction: column;
    align-items: center;
    padding: 40px 24px 60px;
    overflow-y: auto;
  }

  .form-wrap {
    width: 100%; max-width: 520px;
    animation: fadeUp .45s ease both;
  }

  @keyframes fadeUp {
    from { opacity: 0; transform: translateY(18px); }
    to   { opacity: 1; transform: translateY(0); }
  }

  /* Mobile header */
  .mobile-header {
    display: flex; flex-direction: column; align-items: center;
    margin-bottom: 32px; text-align: center;
  }
  @media (min-width: 900px) { .mobile-header { display: none; } }
  .mobile-header img {
    width: 72px; height: 72px;
    border-radius: 50%;
    border: 3px solid var(--accent);
    margin-bottom: 14px;
    object-fit: cover;
  }
  .mobile-header .bismillah-sm {
    font-family: 'Scheherazade New', serif;
    font-size: 1.6rem;
    color: var(--accent);
    margin-bottom: 6px;
  }
  .mobile-header h2 { font-size: 1.2rem; color: var(--primary); font-weight: 700; }
  .mobile-header p  { font-size: .82rem; color: var(--muted); margin-top: 4px; }

  /* Headings */
  .form-heading { margin-bottom: 24px; }
  .form-heading h2 { font-size: 1.5rem; font-weight: 700; color: var(--text); }
  .form-heading p  { font-size: .875rem; color: var(--muted); margin-top: 4px; }

  /* Alerts */
  .alert {
    display: flex; align-items: flex-start; gap: 10px;
    padding: 13px 16px;
    border-radius: 10px;
    font-size: .875rem;
    font-weight: 500;
    margin-bottom: 20px;
    line-height: 1.5;
  }
  .alert i { margin-top: 1px; flex-shrink: 0; font-size: 1rem; }
  .alert-error   { background: #fdf2f2; border: 1px solid #f5c6c6; color: #8b1a1a; animation: shake .4s ease; }
  .alert-success { background: #f0faf3; border: 1px solid #b7e1c4; color: #155724; }
  .alert-error   i { color: var(--danger); }
  .alert-success i { color: var(--success); }

  @keyframes shake {
    0%,100% { transform: translateX(0); }
    20%,60% { transform: translateX(-4px); }
    40%,80% { transform: translateX(4px); }
  }

  /* Form elements */
  .form-group { margin-bottom: 18px; }
  .form-group label {
    display: block;
    font-size: .82rem; font-weight: 600;
    color: var(--text);
    margin-bottom: 6px;
  }
  .form-group .req { color: var(--danger); }
  .input-wrap { position: relative; }
  .input-icon {
    position: absolute; left: 14px; top: 50%;
    transform: translateY(-50%);
    color: var(--muted); font-size: .95rem;
    pointer-events: none;
  }
  .form-group input,
  .form-group select,
  .form-group textarea {
    width: 100%;
    padding: 11px 14px 11px 42px;
    border: 1.5px solid var(--border);
    border-radius: 9px;
    font-size: .9rem;
    font-family: 'Poppins', sans-serif;
    color: var(--text);
    background: var(--white);
    transition: border-color .2s, box-shadow .2s;
    appearance: none;
  }
  .form-group input::placeholder { color: #aab8af; }
  .form-group input:focus,
  .form-group select:focus {
    outline: none;
    border-color: var(--primary-md);
    box-shadow: 0 0 0 3px rgba(36,96,66,.12);
  }
  .form-group input.readonly-field {
    background: #f0f3f0; cursor: not-allowed;
  }
  .form-group select {
    cursor: pointer;
    background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='10' height='6' viewBox='0 0 10 6'%3E%3Cpath fill='%236b7c72' d='M0 0l5 6 5-6z'/%3E%3C/svg%3E");
    background-repeat: no-repeat;
    background-position: right 14px center;
    padding-right: 36px;
  }
  .toggle-pw {
    position: absolute; right: 13px; top: 50%;
    transform: translateY(-50%);
    cursor: pointer; color: var(--muted); font-size: .95rem;
    transition: color .2s; user-select: none;
  }
  .toggle-pw:hover { color: var(--primary); }
  .field-hint {
    font-size: .78rem; color: var(--muted);
    margin-top: 5px; display: flex; align-items: center; gap: 4px;
  }

  /* Age badge */
  .age-badge {
    display: none;
    margin-top: 6px; padding: 6px 12px;
    border-radius: 20px; font-size: .8rem; font-weight: 600;
    width: fit-content;
  }
  .age-ok   { background: #e6f9ed; color: var(--success); border: 1px solid #b7e1c4; }
  .age-fail { background: #fdf2f2; color: var(--danger);  border: 1px solid #f5c6c6; }

  /* Grid */
  .form-row { display: grid; grid-template-columns: 1fr 1fr; gap: 14px; }

  /* Address preview */
  .address-badge {
    display: none;
    margin: 6px 0 12px;
    padding: 8px 14px;
    background: linear-gradient(135deg, var(--primary), var(--primary-md));
    color: var(--white);
    border-radius: 20px;
    font-size: .82rem; font-weight: 600;
    width: fit-content;
  }

  /* Map iframe */
  #map-preview {
    display: none;
    width: 100%; height: 180px;
    border-radius: 10px;
    border: 1.5px solid var(--border);
    margin-bottom: 16px;
  }

  /* Divider */
  .section-divider {
    border: none; border-top: 1.5px solid var(--border);
    margin: 24px 0;
  }

  /* Submit button */
  .btn-submit {
    width: 100%; margin-top: 8px;
    padding: 13px;
    background: var(--primary);
    color: var(--white);
    border: none; border-radius: 10px;
    font-size: .95rem; font-weight: 700;
    font-family: 'Poppins', sans-serif;
    letter-spacing: .4px; text-transform: uppercase;
    cursor: pointer;
    transition: background .2s, transform .15s, box-shadow .2s;
    box-shadow: 0 4px 15px rgba(26,71,49,.25);
  }
  .btn-submit:hover {
    background: var(--primary-md);
    transform: translateY(-2px);
    box-shadow: 0 6px 20px rgba(26,71,49,.35);
  }
  .btn-submit:active { transform: translateY(0); }

  /* Back link */
  .back-link {
    display: inline-flex; align-items: center; gap: 8px;
    margin-bottom: 20px;
    color: var(--primary-md); font-size: .85rem; font-weight: 600;
    text-decoration: none;
    transition: color .2s;
  }
  .back-link:hover { color: var(--accent); }

  /* Success card */
  .success-card {
    background: var(--white);
    border: 1.5px solid #b7e1c4;
    border-radius: 16px;
    padding: 32px;
    text-align: center;
    animation: fadeUp .5s ease both;
  }
  .success-card .check-icon {
    font-size: 3.5rem; color: var(--success);
    margin-bottom: 16px;
    animation: bounceIn .6s ease both;
  }
  @keyframes bounceIn {
    0%   { transform: scale(0); opacity: 0; }
    60%  { transform: scale(1.15); opacity: 1; }
    100% { transform: scale(1); }
  }
  .success-card h3 {
    font-size: 1.4rem; font-weight: 800;
    color: var(--primary); margin-bottom: 20px;
  }
  .data-table { width: 100%; text-align: left; border-collapse: collapse; margin-bottom: 20px; }
  .data-table td { padding: 8px 10px; font-size: .875rem; border-bottom: 1px solid var(--border); }
  .data-table td:first-child { font-weight: 600; color: var(--primary); width: 48%; }
  .info-box {
    background: #fffbec; border: 1px solid #f0d98a;
    border-radius: 10px; padding: 14px 16px;
    text-align: left; margin-bottom: 20px;
  }
  .info-box h4 { font-size: .875rem; font-weight: 700; color: #856404; margin-bottom: 8px; }
  .info-box ol { padding-left: 18px; font-size: .82rem; color: var(--text); line-height: 2; }
  .btn-masuk {
    width: 100%; padding: 13px;
    background: var(--success);
    color: var(--white);
    border: none; border-radius: 10px;
    font-size: .95rem; font-weight: 700;
    font-family: 'Poppins', sans-serif;
    text-transform: uppercase; letter-spacing: .4px;
    cursor: pointer;
    transition: background .2s, transform .15s;
    text-decoration: none; display: block; text-align: center;
  }
  .btn-masuk:hover { background: #155724; transform: translateY(-2px); }

  /* Bottom link */
  .bottom-note {
    margin-top: 24px; text-align: center;
    font-size: .85rem; color: var(--muted);
  }
  .bottom-note a { color: var(--primary-md); font-weight: 600; text-decoration: none; }
  .bottom-note a:hover { color: var(--accent); }

  /* Password rules */
  .pw-rules { list-style: disc; padding-left: 20px; font-size: .78rem; color: var(--muted); margin-top: 6px; line-height: 1.9; }
</style>
</head>
<body>

<!-- Left panel -->
<div class="panel-left">
  <div class="panel-left-inner">
    <img src="assets/images/logo masjid.png" alt="Logo Masjid" class="panel-logo">
    <div class="panel-bismillah">بِسْمِ اللهِ الرَّحْمٰنِ الرَّحِيْمِ</div>
    <div class="panel-divider"></div>
    <div class="panel-title">Sistem e-Khairat</div>
    <div class="panel-sub">Masjid Shuhada Felda Bersia<br>Pengurusan Khairat Kematian Digital</div>
    <div class="panel-pills" style="margin-top:28px;">
      <div class="panel-pill"><i class="fas fa-shield-alt"></i><span>Pendaftaran selamat &amp; terlindung</span></div>
      <div class="panel-pill"><i class="fas fa-clock"></i><span>Proses pendaftaran mudah &amp; pantas</span></div>
      <div class="panel-pill"><i class="fas fa-hand-holding-heart"></i><span>Perlindungan khairat kematian</span></div>
      <div class="panel-pill"><i class="fas fa-users"></i><span>Untuk penduduk Felda Bersia</span></div>
    </div>
  </div>
</div>

<!-- Right panel -->
<div class="panel-right">
  <div class="form-wrap">

    <!-- Mobile header -->
    <div class="mobile-header">
      <img src="assets/images/logo masjid.png" alt="Logo">
      <div class="bismillah-sm">بِسْمِ اللهِ</div>
      <h2>Sistem e-Khairat</h2>
      <p>Masjid Shuhada Felda Bersia</p>
    </div>

    <a href="index.php" class="back-link"><i class="fas fa-arrow-left"></i> Kembali ke Laman Utama</a>

    <?php if ($registration_success): ?>
    <!-- ====== SUCCESS STATE ====== -->
    <div class="success-card">
      <div class="check-icon"><i class="fas fa-check-circle"></i></div>
      <h3>PENDAFTARAN BERJAYA!</h3>
      <table class="data-table">
        <tr><td>No. Kad Pengenalan</td><td><?php echo htmlspecialchars($registered_data['ic']); ?></td></tr>
        <tr><td>Nama</td><td><?php echo htmlspecialchars($registered_data['nama']); ?></td></tr>
        <tr><td>Umur</td><td><?php echo htmlspecialchars($registered_data['umur']); ?> tahun</td></tr>
        <tr><td>Alamat</td><td><?php echo htmlspecialchars($registered_data['alamat']); ?></td></tr>
        <tr><td>No. Telefon</td><td><?php echo htmlspecialchars($registered_data['no_tel']); ?></td></tr>
        <tr><td>Status Perkahwinan</td><td><?php echo htmlspecialchars($registered_data['status_perkahwinan']); ?></td></tr>
        <tr><td>Yuran Pendaftaran</td><td>RM<?php echo number_format($registered_data['yuran_pendaftaran'], 2); ?></td></tr>
        <tr><td>Status Keahlian</td><td style="color:#856404;font-weight:700;"><?php echo htmlspecialchars($registered_data['status_keahlian']); ?></td></tr>
      </table>
      <div class="info-box">
        <h4><i class="fas fa-info-circle"></i> Arahan Seterusnya:</h4>
        <ol>
          <li>Klik "Log Masuk ke Sistem" di bawah</li>
          <li>Masukkan No. Kad Pengenalan dan kata laluan anda</li>
          <li>Di Dashboard Ahli, klik "Bayar Yuran"</li>
          <li>Pilih kaedah pembayaran dan ikuti arahan</li>
          <li>Setelah pembayaran berjaya, keahlian akan diaktifkan</li>
        </ol>
      </div>
      <a href="login.php" class="btn-masuk"><i class="fas fa-sign-in-alt"></i> LOG MASUK KE SISTEM</a>
      <p style="margin-top:14px;font-size:.8rem;color:var(--muted);">Atau <a href="index.php" style="color:var(--primary-md);font-weight:600;">kembali ke laman utama</a></p>
    </div>

    <?php else: ?>
    <!-- ====== FORM STATE ====== -->
    <div class="form-heading">
      <h2>Pendaftaran Ahli</h2>
      <p>📍 FELDA Bersia, 33320 &mdash; Sila lengkapkan semua maklumat</p>
    </div>

    <?php if ($error): ?>
    <div class="alert alert-error"><i class="fas fa-exclamation-circle"></i><span><?php echo htmlspecialchars($error); ?></span></div>
    <?php endif; ?>

    <form method="POST" action="" onsubmit="return validateForm(event)">

      <!-- NAMA -->
      <div class="form-group">
        <label>Nama Penuh <span class="req">*</span></label>
        <div class="input-wrap">
          <i class="fas fa-user input-icon"></i>
          <input type="text" name="nama" oninput="toUpperName(this)" onpaste="setTimeout(()=>validateNama(this),10)"
                 placeholder="AHMAD BIN ALI atau SITI BINTI MAHMUD" required
                 value="<?php echo isset($_POST['nama']) ? htmlspecialchars($_POST['nama']) : ''; ?>">
        </div>
        <div class="field-hint"><i class="fas fa-info-circle"></i> Nama HANYA boleh mengandungi huruf (TIADA angka)</div>
      </div>

      <!-- IC -->
      <div class="form-group">
        <label>No. Kad Pengenalan <span class="req">*</span></label>
        <div class="input-wrap">
          <i class="fas fa-id-card input-icon"></i>
          <input type="text" name="ic" id="ic_input" maxlength="14"
                 placeholder="Format: 900101-08-1234" required
                 onkeyup="formatIC(this)" onpaste="setTimeout(()=>formatIC(this),10)"
                 value="<?php echo isset($_POST['ic']) ? htmlspecialchars($_POST['ic']) : ''; ?>">
        </div>
        <div class="field-hint"><i class="fas fa-info-circle"></i> 12 digit, format: YYMMDD-PP-NNNN</div>
        <div id="age-badge" class="age-badge"></div>
      </div>

      <!-- UMUR (readonly) -->
      <div class="form-group">
        <label>Umur <span class="req">*</span></label>
        <div class="input-wrap">
          <i class="fas fa-birthday-cake input-icon"></i>
          <input type="number" name="umur" id="umur_input" placeholder="Dikira automatik dari IC"
                 min="18" max="60" required readonly class="readonly-field"
                 value="<?php echo isset($_POST['umur']) ? htmlspecialchars($_POST['umur']) : ''; ?>">
        </div>
        <div class="field-hint"><i class="fas fa-exclamation-triangle"></i> Umur mesti antara 18 hingga 60 tahun</div>
      </div>

      <hr class="section-divider">

      <!-- CARI RUMAH -->
      <div class="form-group">
        <label>🔍 Cari No. Rumah</label>
        <div class="input-wrap">
          <i class="fas fa-search input-icon"></i>
          <input type="text" id="search_rumah" placeholder="Taip no. rumah (contoh: 25 atau 25A)" oninput="filterRumah()">
        </div>
      </div>

      <!-- PILIH RUMAH -->
      <div class="form-group">
        <label>Pilih No. Rumah <span class="req">*</span></label>
        <div class="input-wrap">
          <i class="fas fa-home input-icon"></i>
          <select name="no_rumah" id="no_rumah_input" required onchange="onRumahChange()">
            <option value="">-- Sila Pilih No. Rumah --</option>
            <?php foreach ($rumah_felda as $rumah): ?>
            <option value="<?= htmlspecialchars($rumah['label']); ?>"
              <?= (isset($_POST['no_rumah']) && $_POST['no_rumah'] == $rumah['label']) ? 'selected' : ''; ?>>
              <?= htmlspecialchars($rumah['label']); ?>
            </option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>

      <!-- BLOCK & PERINGKAT -->
      <div class="form-row">
        <div class="form-group">
          <label>🏢 Block <span class="req">*</span></label>
          <div class="input-wrap">
            <i class="fas fa-building input-icon"></i>
            <select name="block" id="block_input" required onchange="updateAddressPreview()">
              <option value="">-- Block --</option>
              <?php for ($i = 1; $i <= 25; $i++): ?>
              <option value="<?= $i ?>" <?= (isset($_POST['block']) && $_POST['block'] == $i) ? 'selected' : ''; ?>>Block <?= $i ?></option>
              <?php endfor; ?>
            </select>
          </div>
        </div>
        <div class="form-group">
          <label>🏠 Peringkat <span class="req">*</span></label>
          <div class="input-wrap">
            <i class="fas fa-layer-group input-icon"></i>
            <select name="peringkat" id="peringkat_input" required onchange="updateAddressPreview()">
              <option value="">-- Peringkat --</option>
              <?php for ($i = 1; $i <= 4; $i++): ?>
              <option value="<?= $i ?>" <?= (isset($_POST['peringkat']) && $_POST['peringkat'] == $i) ? 'selected' : ''; ?>>Peringkat <?= $i ?></option>
              <?php endfor; ?>
            </select>
          </div>
        </div>
      </div>

      <div id="address-badge" class="address-badge"></div>
      <iframe id="map-preview" frameborder="0" scrolling="no"></iframe>

      <hr class="section-divider">

      <!-- NO TELEFON -->
      <div class="form-group">
        <label>No. Telefon <span class="req">*</span></label>
        <div class="input-wrap">
          <i class="fas fa-phone input-icon"></i>
          <input type="text" name="no_tel" id="no_tel_input"
                 placeholder="012-3456789 atau 0123456789" required maxlength="12"
                 oninput="validateTel(this)" onpaste="setTimeout(()=>validateTel(this),10)"
                 value="<?php echo isset($_POST['no_tel']) ? htmlspecialchars($_POST['no_tel']) : ''; ?>">
        </div>
        <div class="field-hint"><i class="fas fa-info-circle"></i> No. Telefon HANYA boleh mengandungi angka</div>
      </div>

      <!-- STATUS PERKAHWINAN -->
      <div class="form-group">
        <label>Status Perkahwinan <span class="req">*</span></label>
        <div class="input-wrap">
          <i class="fas fa-heart input-icon"></i>
          <select name="status_perkahwinan" required>
            <option value="Bujang"    <?= (isset($_POST['status_perkahwinan']) && $_POST['status_perkahwinan']=='Bujang')    ? 'selected':'' ?>>Bujang</option>
            <option value="Berkahwin" <?= (isset($_POST['status_perkahwinan']) && $_POST['status_perkahwinan']=='Berkahwin') ? 'selected':'' ?>>Berkahwin</option>
            <option value="Duda"      <?= (isset($_POST['status_perkahwinan']) && $_POST['status_perkahwinan']=='Duda')      ? 'selected':'' ?>>Duda</option>
            <option value="Janda"     <?= (isset($_POST['status_perkahwinan']) && $_POST['status_perkahwinan']=='Janda')     ? 'selected':'' ?>>Janda</option>
          </select>
        </div>
      </div>

      <hr class="section-divider">

      <!-- KATA LALUAN -->
      <div class="form-group">
        <label>Kata Laluan <span class="req">*</span></label>
        <div class="input-wrap">
          <i class="fas fa-lock input-icon"></i>
          <input type="password" name="kata_laluan_reg" id="kata_laluan_reg" placeholder="Kata laluan" required>
          <span class="toggle-pw" onclick="togglePw('kata_laluan_reg','icon_pw1')"><i id="icon_pw1" class="fas fa-eye"></i></span>
        </div>
        <ul class="pw-rules">
          <li>Minimum 6 aksara</li>
          <li>Sekurang-kurangnya satu huruf besar (A–Z)</li>
          <li>Sekurang-kurangnya satu simbol (!@#$%^&amp;*)</li>
        </ul>
      </div>

      <!-- ULANG KATA LALUAN -->
      <div class="form-group">
        <label>Ulang Kata Laluan <span class="req">*</span></label>
        <div class="input-wrap">
          <i class="fas fa-lock input-icon"></i>
          <input type="password" name="kata_laluan2_reg" id="kata_laluan2_reg" placeholder="Ulang kata laluan" required>
          <span class="toggle-pw" onclick="togglePw('kata_laluan2_reg','icon_pw2')"><i id="icon_pw2" class="fas fa-eye"></i></span>
        </div>
      </div>

      <input type="hidden" name="register_submit" value="1">

      <button type="submit" class="btn-submit">
        <i class="fas fa-user-check"></i> DAFTAR SEKARANG
      </button>
    </form>

    <div class="bottom-note">
      Sudah mempunyai akaun? <a href="login.php"><i class="fas fa-sign-in-alt"></i> Log Masuk</a>
    </div>
    <?php endif; ?>

  </div>
</div>

<script>
const rumahData = <?php echo json_encode($rumah_felda); ?>;

function toUpperName(el) {
  el.value = el.value.toUpperCase();
}

function formatIC(el) {
  let v = el.value.replace(/[^0-9]/g, '');
  let f = '';
  if (v.length > 0) f += v.substring(0, 6);
  if (v.length > 6) f += '-' + v.substring(6, 8);
  if (v.length > 8) f += '-' + v.substring(8, 12);
  el.value = f;
  calculateAge();
}

function calculateAge() {
  const ic = document.getElementById('ic_input').value.replace(/[^0-9]/g, '');
  const umurInput = document.getElementById('umur_input');
  const badge = document.getElementById('age-badge');

  if (ic.length < 6) {
    umurInput.value = '';
    badge.style.display = 'none';
    return;
  }

  const yy = parseInt(ic.substring(0, 2));
  const mm = parseInt(ic.substring(2, 4));
  const dd = parseInt(ic.substring(4, 6));

  if (mm < 1 || mm > 12 || dd < 1 || dd > 31) {
    badge.style.display = 'none'; return;
  }

  const year = (yy >= 50) ? 1900 + yy : 2000 + yy;
  const birth = new Date(year, mm - 1, dd);
  const today = new Date();
  if (birth > today) { badge.style.display = 'none'; return; }

  let age = today.getFullYear() - birth.getFullYear();
  const m = today.getMonth() - birth.getMonth();
  if (m < 0 || (m === 0 && today.getDate() < birth.getDate())) age--;

  umurInput.value = isNaN(age) ? '' : age;
  badge.style.display = 'block';

  if (age < 18) {
    badge.className = 'age-badge age-fail';
    badge.innerHTML = '<i class="fas fa-times-circle"></i> Umur ' + age + ' tahun — terlalu muda (min. 18 tahun)';
  } else if (age > 60) {
    badge.className = 'age-badge age-fail';
    badge.innerHTML = '<i class="fas fa-times-circle"></i> Umur ' + age + ' tahun — terlalu tua (maks. 60 tahun)';
  } else {
    badge.className = 'age-badge age-ok';
    badge.innerHTML = '<i class="fas fa-check-circle"></i> Umur ' + age + ' tahun — layak';
  }
}

function filterRumah() {
  const filter = document.getElementById('search_rumah').value.toUpperCase();
  const sel = document.getElementById('no_rumah_input');
  for (let i = 0; i < sel.options.length; i++) {
    const opt = sel.options[i];
    opt.style.display = (!opt.value || opt.text.toUpperCase().includes(filter)) ? '' : 'none';
  }
  const visible = Array.from(sel.options).filter(o => o.style.display !== 'none' && o.value !== '');
  if (visible.length === 1) {
    sel.value = visible[0].value;
    onRumahChange();
  }
}

function onRumahChange() {
  const sel = document.getElementById('no_rumah_input');
  const map = document.getElementById('map-preview');
  if (!sel.value) { map.style.display = 'none'; updateAddressPreview(); return; }
  const rumah = rumahData.find(r => r.label === sel.value);
  if (rumah) {
    map.src = 'https://maps.google.com/maps?q=' + rumah.lat + ',' + rumah.lng + '&z=17&output=embed';
    map.style.display = 'block';
  }
  updateAddressPreview();
}

function updateAddressPreview() {
  const rumah    = document.getElementById('no_rumah_input').value;
  const block    = document.getElementById('block_input').value;
  const peringkat = document.getElementById('peringkat_input').value;
  const badge    = document.getElementById('address-badge');
  if (rumah && block && peringkat) {
    badge.textContent = rumah.toUpperCase() + ', Block ' + block + ', Peringkat ' + peringkat + ', 33320';
    badge.style.display = 'block';
  } else {
    badge.style.display = 'none';
  }
}

function validateTel(el) {
  const digits = el.value.replace(/[^0-9]/g, '');
  // Remove alphabets silently
  el.value = el.value.replace(/[A-Za-z]/g, '');
}

function togglePw(fieldId, iconId) {
  const input = document.getElementById(fieldId);
  const icon  = document.getElementById(iconId);
  if (input.type === 'password') {
    input.type = 'text';
    icon.classList.replace('fa-eye', 'fa-eye-slash');
  } else {
    input.type = 'password';
    icon.classList.replace('fa-eye-slash', 'fa-eye');
  }
}

function validateNama(el) {
  // Client-side hint only; server does full validation
}

function validateForm(event) {
  const umur = parseInt(document.getElementById('umur_input').value);
  if (umur < 18 || umur > 60 || isNaN(umur)) {
    alert('Umur mesti antara 18 hingga 60 tahun untuk mendaftar.');
    event.preventDefault();
    return false;
  }
  const pw  = document.getElementById('kata_laluan_reg').value;
  const pw2 = document.getElementById('kata_laluan2_reg').value;
  if (pw !== pw2) {
    alert('Kata laluan tidak sepadan!');
    event.preventDefault();
    return false;
  }
  return true;
}

// Auto-run age calc if IC pre-filled (e.g. on validation error re-render)
window.addEventListener('DOMContentLoaded', () => {
  if (document.getElementById('ic_input').value) calculateAge();
  if (document.getElementById('no_rumah_input').value) onRumahChange();
});
</script>
</body>
</html>
