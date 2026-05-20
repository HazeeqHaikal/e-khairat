<?php
session_start();

require_once __DIR__ . '/config.php';

$error = "";
$success = "";

// Ambil mesej success dari pendaftaran (jika ada)
if (isset($_SESSION['registration_success'])) {
    $success = $_SESSION['registration_success'];
    unset($_SESSION['registration_success']);
}

// Ambil mesej success dari reset password (jika ada)
if (isset($_SESSION['password_reset_success'])) {
    $success = $_SESSION['password_reset_success'];
    unset($_SESSION['password_reset_success']);
}

// Bila butang login ditekan
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $identifier_input = trim($_POST['identifier_input']); 
    $kata_laluan = trim($_POST['kata_laluan']);
    $role_selected = $_POST['role'];

    // ✅ FIXED: Tentukan cara semak berdasarkan role
    if ($role_selected == "admin") {
        // ADMIN LOGIN - guna EMAIL sahaja
        $query = "SELECT id_user, nama, kata_laluan, role, status_keahlian 
                  FROM users WHERE emel = ? AND role = 'admin'";
        $redirect_url = "dashboard_admin.php";
        
        $stmt = $conn->prepare($query);
        $stmt->bind_param("s", $identifier_input);
        
    } else {
        // AHLI LOGIN - guna IC (dengan atau tanpa dash)
        $ic_no_dash = str_replace("-", "", $identifier_input);
        
        $query = "SELECT id_user, nama, no_kp, kata_laluan, role, status_keahlian 
                  FROM users 
                  WHERE (REPLACE(no_kp, '-', '') = ? OR no_kp = ?) 
                  AND role = 'ahli'";
        $redirect_url = "dashboardahli.php";
        
        $stmt = $conn->prepare($query);
        $stmt->bind_param("ss", $ic_no_dash, $identifier_input);
    }
    
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result && $result->num_rows == 1) {
        $user = $result->fetch_assoc();

        // ✅ Hash kata laluan input untuk dibandingkan
        $hashed_input = hash('sha256', $kata_laluan);
        
        // ✅ DEBUGGING - Uncomment untuk test (REMOVE SELEPAS SELESAI)
        /*
        echo "<pre style='background:#f0f0f0;padding:20px;border:3px solid #333;'>";
        echo "<h3>🔍 DEBUG LOGIN:</h3>";
        echo "<strong>Role:</strong> " . $role_selected . "<br>";
        echo "<strong>Input Identifier:</strong> [" . $identifier_input . "]<br>";
        if($role_selected == 'ahli') {
            echo "<strong>IC dari DB:</strong> [" . ($user['no_kp'] ?? 'N/A') . "]<br>";
        } else {
            echo "<strong>Email dari Query:</strong> [" . $identifier_input . "]<br>";
        }
        echo "<strong>Input Password (raw):</strong> [" . $kata_laluan . "]<br>";
        echo "<strong>Input Hash:</strong> [" . $hashed_input . "]<br>";
        echo "<strong>DB Hash:</strong> [" . $user['kata_laluan'] . "]<br>";
        echo "<strong>Match:</strong> " . ($hashed_input === $user['kata_laluan'] ? "✅ YES" : "❌ NO");
        echo "</pre>";
        exit; // REMOVE THIS LINE AFTER DEBUGGING
        */
        
        // ✅ Bandingkan hash
        if ($hashed_input === $user['kata_laluan']) {
            // Semak status keahlian untuk ahli
            if ($user['role'] == 'ahli' && $user['status_keahlian'] !== 'Aktif') {
                $error = "Akaun anda tidak aktif. Sila hubungi pentadbir.";
            } else {
                // ✅ Set session
                $_SESSION['id'] = $user['id_user'];
                $_SESSION['nama'] = $user['nama'];
                $_SESSION['role'] = $user['role'];
                
                // Log aktiviti login
                if ($conn->query("SHOW TABLES LIKE 'log_aktiviti'")->num_rows > 0) {
                    $ip_address = $_SERVER['REMOTE_ADDR'];
                    $log_query = $conn->prepare("INSERT INTO log_aktiviti (id_user, aktiviti, keterangan, ip_address) VALUES (?, ?, ?, ?)");
                    $aktiviti = "Login " . ucfirst($user['role']);
                    $keterangan = $user['nama'] . " log masuk ke sistem";
                    $log_query->bind_param("isss", $user['id_user'], $aktiviti, $keterangan, $ip_address);
                    $log_query->execute();
                    $log_query->close();
                }
                
                // ✅ Redirect ke dashboard
                header("Location: $redirect_url");
                exit;
            }
        } else {
            $error = "Kata laluan salah! Sila cuba lagi.";
        }
    } else {
        if ($role_selected == "ahli") {
            $error = "No. Kad Pengenalan tidak dijumpai! Sila daftar terlebih dahulu.";
        } else {
            $error = "Emel admin tidak dijumpai! Sila semak emel anda.";
        }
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
<title>Log Masuk - e-Khairat Masjid Shuhada</title>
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
    width: 44%;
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

  /* ── Right panel (form) ── */
  .panel-right {
    flex: 1;
    display: flex; flex-direction: column;
    justify-content: center; align-items: center;
    padding: 40px 24px;
    overflow-y: auto;
  }

  .form-wrap {
    width: 100%; max-width: 420px;
    animation: fadeUp .45s ease both;
  }

  @keyframes fadeUp {
    from { opacity: 0; transform: translateY(18px); }
    to   { opacity: 1; transform: translateY(0); }
  }

  /* Mobile header (shown only when left panel is hidden) */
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

  /* Section heading (desktop) */
  .form-heading {
    margin-bottom: 28px;
  }

  .form-heading h2 {
    font-size: 1.5rem;
    font-weight: 700;
    color: var(--text);
  }

  .form-heading p {
    font-size: .875rem;
    color: var(--muted);
    margin-top: 4px;
  }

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

  .alert-error   { background: #fdf2f2; border: 1px solid #f5c6c6; color: #8b1a1a; }
  .alert-success { background: #f0faf3; border: 1px solid #b7e1c4; color: #155724; }
  .alert-info    { background: #f0f6ff; border: 1px solid #c3d9f5; color: #1e3a5f; }
  .alert-error   i { color: var(--danger); }
  .alert-success i { color: var(--success); }
  .alert-info    i { color: #2563eb; }

  @keyframes shake {
    0%,100% { transform: translateX(0); }
    20%,60% { transform: translateX(-4px); }
    40%,80% { transform: translateX(4px); }
  }
  .alert-error { animation: shake .4s ease; }

  /* Form elements */
  .form-group { margin-bottom: 18px; }

  .form-group label {
    display: block;
    font-size: .82rem;
    font-weight: 600;
    color: var(--text);
    margin-bottom: 6px;
    letter-spacing: .2px;
  }

  .input-wrap { position: relative; }

  .input-icon {
    position: absolute; left: 14px; top: 50%;
    transform: translateY(-50%);
    color: var(--muted); font-size: .95rem;
    pointer-events: none;
  }

  .form-group input,
  .form-group select {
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

  .form-group select {
    cursor: pointer;
    background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='10' height='6' viewBox='0 0 10 6'%3E%3Cpath fill='%236b7c72' d='M0 0l5 6 5-6z'/%3E%3C/svg%3E");
    background-repeat: no-repeat;
    background-position: right 14px center;
    padding-right: 36px;
  }

  .toggle-password {
    position: absolute; right: 13px; top: 50%;
    transform: translateY(-50%);
    cursor: pointer; color: var(--muted); font-size: .95rem;
    transition: color .2s; user-select: none;
  }
  .toggle-password:hover { color: var(--primary); }

  .field-hint {
    display: flex; justify-content: flex-end;
    margin-top: 6px;
  }

  .field-hint a {
    font-size: .8rem; font-weight: 600;
    color: var(--primary-md); text-decoration: none;
    transition: color .2s;
  }
  .field-hint a:hover { color: var(--accent); }

  /* Submit button */
  .btn-login {
    width: 100%; margin-top: 8px;
    padding: 13px;
    background: var(--primary);
    color: var(--white);
    border: none; border-radius: 9px;
    font-family: 'Poppins', sans-serif;
    font-size: .95rem; font-weight: 600;
    letter-spacing: .4px;
    cursor: pointer;
    display: flex; align-items: center; justify-content: center; gap: 8px;
    transition: background .2s, transform .15s, box-shadow .2s;
    box-shadow: 0 4px 14px rgba(26,71,49,.25);
  }

  .btn-login:hover  { background: var(--primary-md); transform: translateY(-1px); box-shadow: 0 6px 18px rgba(26,71,49,.3); }
  .btn-login:active { transform: translateY(0); box-shadow: none; }

  /* Register strip */
  .register-strip {
    margin-top: 28px; padding-top: 22px;
    border-top: 1.5px solid var(--border);
    text-align: center;
  }

  .register-strip p { font-size: .85rem; color: var(--muted); margin-bottom: 12px; }

  .btn-register {
    display: inline-flex; align-items: center; gap: 7px;
    padding: 10px 24px;
    background: transparent;
    border: 2px solid var(--accent);
    color: var(--text); border-radius: 8px;
    font-family: 'Poppins', sans-serif;
    font-size: .875rem; font-weight: 600;
    text-decoration: none;
    transition: background .2s, color .2s, transform .15s;
  }

  .btn-register i { color: var(--accent); font-size: .9rem; }
  .btn-register:hover { background: var(--accent); color: var(--white); transform: translateY(-1px); }
  .btn-register:hover i { color: var(--white); }

  /* Footer */
  .form-footer {
    text-align: center; margin-top: 20px;
    font-size: .78rem; color: var(--muted);
    display: flex; align-items: center; justify-content: center; gap: 5px;
  }

  .form-footer i { color: var(--accent); }

  /* Back button */
  .back-btn {
    display: inline-flex; align-items: center; gap: 6px;
    margin-bottom: 24px;
    color: var(--muted); font-size: .82rem; font-weight: 600;
    text-decoration: none;
    transition: color .2s;
  }
  .back-btn:hover { color: var(--primary); }
  .back-btn i { font-size: .9rem; }

  /* Demo credentials */
  .demo-panel {
    background: #fffbea;
    border: 1.5px dashed var(--accent);
    border-radius: 10px;
    padding: 14px 16px;
    margin-bottom: 20px;
  }

  .demo-panel .demo-label {
    font-size: .75rem;
    font-weight: 700;
    color: var(--accent);
    text-transform: uppercase;
    letter-spacing: .5px;
    margin-bottom: 10px;
    display: flex;
    align-items: center;
    gap: 6px;
  }

  .demo-btns {
    display: flex;
    gap: 8px;
  }

  .demo-btn {
    flex: 1;
    padding: 8px 10px;
    border: 1.5px solid var(--border);
    border-radius: 8px;
    background: var(--white);
    font-family: 'Poppins', sans-serif;
    font-size: .8rem;
    font-weight: 600;
    cursor: pointer;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    transition: background .2s, border-color .2s, transform .15s;
  }

  .demo-btn:hover { transform: translateY(-1px); }

  .demo-btn.admin { border-color: #c3d9f5; color: #1e3a5f; }
  .demo-btn.admin:hover { background: #e8f1fd; border-color: #2563eb; }

  .demo-btn.ahli { border-color: #b7e1c4; color: #155724; }
  .demo-btn.ahli:hover { background: #e8f7ed; border-color: #1e7e34; }
</style>

<script>
function tukarLabel() {
  var role = document.getElementById('role').value;
  var label = document.getElementById('label_identifier');
  var input = document.getElementById('identifier_input');
  var icon = document.getElementById('identifier_icon');
  var passwordInput = document.getElementById('kata_laluan');
  
  input.value = '';
  passwordInput.value = '';
  
  if(role === 'admin'){
    label.textContent = "Emel Admin";
    input.placeholder = "admin@ekhairat.com";
    input.type = "email";
    input.removeAttribute('pattern');
    input.removeAttribute('maxlength');
    icon.className = "fas fa-envelope input-icon";
  } else {
    label.textContent = "Nombor Kad Pengenalan Ahli";
    input.placeholder = "857545-05-5689 atau 857545055689";
    input.type = "text";
    input.removeAttribute('pattern');
    input.setAttribute('maxlength', '14');
    icon.className = "fas fa-id-card input-icon";
  }
  input.focus();
}

function fillDemo(role) {
  var roleSelect = document.getElementById('role');
  roleSelect.value = role;
  tukarLabel();
  if (role === 'admin') {
    document.getElementById('identifier_input').value = 'zahirzainal5@gmail.com';
    document.getElementById('kata_laluan').value = 'Admin@123';
  } else {
    document.getElementById('identifier_input').value = '857545-05-5689';
    document.getElementById('kata_laluan').value = 'Ahli@123';
  }
}

function togglePasswordVisibility() {
  const input = document.getElementById('kata_laluan');
  const icon = document.getElementById('toggleIcon');
  if (input.type === "password") {
    input.type = "text";
    icon.classList.replace('fa-eye', 'fa-eye-slash');
  } else {
    input.type = "password";
    icon.classList.replace('fa-eye-slash', 'fa-eye');
  }
}

window.onload = function() { tukarLabel(); };
</script>
</head>

<body>

<!-- Left branding panel -->
<div class="panel-left">
  <div class="panel-left-inner">
    <img src="assets/images/logo masjid.png" alt="Logo Masjid Shuhada" class="panel-logo" onerror="this.style.display='none'">
    <div class="panel-bismillah">بسم الله الرحمن الرحيم</div>
    <div class="panel-title">e-Khairat Masjid Shuhada</div>
    <div class="panel-sub">Sistem Pengurusan Khairat Kematian<br>Felda Bersia</div>
    <div class="panel-divider"></div>
    <div class="panel-pills">
      <div class="panel-pill"><i class="fas fa-users"></i><span>Urus keahlian ahli dengan mudah</span></div>
      <div class="panel-pill"><i class="fas fa-hand-holding-heart"></i><span>Proses tuntutan khairat dengan cepat</span></div>
      <div class="panel-pill"><i class="fas fa-bell"></i><span>Notifikasi automatik kepada ahli</span></div>
    </div>
  </div>
</div>

<!-- Right form panel -->
<div class="panel-right">
  <div class="form-wrap">

    <!-- Mobile-only header -->
    <div class="mobile-header">
      <img src="assets/images/logo masjid.png" alt="Logo" onerror="this.style.display='none'">
      <div class="bismillah-sm">بسم الله الرحمن الرحيم</div>
      <h2>e-Khairat Masjid Shuhada</h2>
      <p>Sistem Pengurusan Khairat Kematian Felda Bersia</p>
    </div>

    <a href="index.php" class="back-btn">
      <i class="fas fa-arrow-left"></i> Kembali ke Laman Utama
    </a>

    <div class="form-heading">
      <h2>Log Masuk</h2>
      <p>Sila masukkan maklumat anda untuk meneruskan.</p>
    </div>

    <!-- Info -->
    <div class="alert alert-info">
      <i class="fas fa-info-circle"></i>
      <span><strong>Panduan:</strong> Ahli gunakan No. Kad Pengenalan, Admin gunakan Emel untuk log masuk.</span>
    </div>

    <!-- Error Alert -->
    <?php if($error): ?>
    <div class="alert alert-error">
      <i class="fas fa-exclamation-circle"></i>
      <span><?php echo htmlspecialchars($error); ?></span>
    </div>
    <?php endif; ?>

    <!-- Success Alert -->
    <?php if($success): ?>
    <div class="alert alert-success">
      <i class="fas fa-check-circle"></i>
      <span><?php echo htmlspecialchars($success); ?></span>
    </div>
    <?php endif; ?>

    <!-- Demo Credentials -->
    <div class="demo-panel">
      <div class="demo-label"><i class="fas fa-flask"></i> Demo Credentials</div>
      <div class="demo-btns">
        <button type="button" class="demo-btn admin" onclick="fillDemo('admin')">
          <i class="fas fa-user-shield"></i> Admin
        </button>
        <button type="button" class="demo-btn ahli" onclick="fillDemo('ahli')">
          <i class="fas fa-id-card"></i> Ahli
        </button>
      </div>
    </div>

    <!-- Login Form -->
    <form method="POST" action="">
      <div class="form-group">
        <label for="role">Peranan</label>
        <div class="input-wrap">
          <i class="input-icon fas fa-user-shield"></i>
          <select name="role" id="role" onchange="tukarLabel()" required>
            <option value="ahli" <?php echo (!isset($_POST['role']) || $_POST['role'] == 'ahli') ? 'selected' : ''; ?>>Ahli</option>
            <option value="admin" <?php echo (isset($_POST['role']) && $_POST['role'] == 'admin') ? 'selected' : ''; ?>>Admin</option>
          </select>
        </div>
      </div>

      <div class="form-group">
        <label for="identifier_input" id="label_identifier">Nombor Kad Pengenalan Ahli</label>
        <div class="input-wrap">
          <i id="identifier_icon" class="input-icon fas fa-id-card"></i>
          <input
            type="text"
            name="identifier_input"
            id="identifier_input"
            placeholder="857545-05-5689 atau 857545055689"
            value="<?php echo isset($_POST['identifier_input']) ? htmlspecialchars($_POST['identifier_input']) : ''; ?>"
            required
          >
        </div>
      </div>

      <div class="form-group">
        <label for="kata_laluan">Kata Laluan</label>
        <div class="input-wrap">
          <i class="input-icon fas fa-lock"></i>
          <input
            type="password"
            name="kata_laluan"
            id="kata_laluan"
            placeholder="Masukkan kata laluan anda"
            required
          >
          <span class="toggle-password" onclick="togglePasswordVisibility()">
            <i id="toggleIcon" class="fas fa-eye"></i>
          </span>
        </div>
        <div class="field-hint">
          <a href="lupa_kata_laluan.php"><i class="fas fa-key"></i> Lupa Kata Laluan?</a>
        </div>
      </div>

      <button type="submit" class="btn-login">
        <i class="fas fa-sign-in-alt"></i> Log Masuk
      </button>
    </form>

    <!-- Register -->
    <div class="register-strip">
      <p>Belum mempunyai akaun?</p>
      <a href="pendaftaran.php" class="btn-register">
        <i class="fas fa-user-plus"></i> Daftar Ahli Baru
      </a>
    </div>

    <div class="form-footer">
      <i class="fas fa-shield-alt"></i>
      <span>Maklumat anda dilindungi dengan selamat</span>
    </div>

  </div>
</div>

</body>
</html>