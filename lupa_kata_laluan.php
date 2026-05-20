<?php
session_start();

require_once __DIR__ . '/config.php';

$error = "";
$success = "";
$step = 1; // Step 1: Masukkan IC, Step 2: Masukkan kata laluan baru

// STEP 1: Semak IC
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['check_ic'])) {
    $ic = trim($_POST['ic']);
    
    // Validasi format IC
    if (!preg_match("/^\d{6}-\d{2}-\d{4}$/", $ic)) {
        $error = "Format No. Kad Pengenalan tidak sah. Contoh: 990101-01-1234";
    } else {
        // Semak IC dalam database
        $stmt = $conn->prepare("SELECT id_user, nama, no_kp FROM users WHERE no_kp = ? AND role = 'ahli'");
        $stmt->bind_param("s", $ic);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows > 0) {
            $user = $result->fetch_assoc();
            $_SESSION['reset_user_id'] = $user['id_user'];
            $_SESSION['reset_user_nama'] = $user['nama'];
            $_SESSION['reset_user_ic'] = $user['no_kp'];
            $step = 2;
            $success = "IC dijumpai! Sila masukkan kata laluan baru anda.";
        } else {
            $error = "No. Kad Pengenalan tidak dijumpai dalam sistem!";
        }
        $stmt->close();
    }
}

// STEP 2: Set kata laluan baru
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['reset_password'])) {
    if (!isset($_SESSION['reset_user_id'])) {
        $error = "Sesi tamat. Sila cuba lagi.";
        session_destroy();
        header("Location: lupa_kata_laluan.php");
        exit;
    }
    
    $kata_laluan_baru = $_POST['kata_laluan_baru'];
    $kata_laluan_baru2 = $_POST['kata_laluan_baru2'];
    
    // Validasi kata laluan
    if ($kata_laluan_baru !== $kata_laluan_baru2) {
        $error = "Kata laluan tidak sepadan!";
        $step = 2;
    } elseif (strlen($kata_laluan_baru) < 6) {
        $error = "Kata laluan mesti sekurang-kurangnya 6 aksara.";
        $step = 2;
    } elseif (!preg_match('/[A-Z]/', $kata_laluan_baru)) {
        $error = "Kata laluan mesti ada sekurang-kurangnya satu huruf besar.";
        $step = 2;
    } elseif (!preg_match('/[!@#$%^&*(),.?\":{}|<>]/', $kata_laluan_baru)) {
        $error = "Kata laluan mesti ada sekurang-kurangnya satu simbol (!@#$%^&*).";
        $step = 2;
    } else {
        // Hash kata laluan baru
        $kata_laluan_hashed = hash('sha256', $kata_laluan_baru);
        
        // Update dalam database
        $stmt = $conn->prepare("UPDATE users SET kata_laluan = ? WHERE id_user = ?");
        $stmt->bind_param("si", $kata_laluan_hashed, $_SESSION['reset_user_id']);
        
        if ($stmt->execute()) {
            $success = "✅ Kata laluan berjaya ditukar! Sila log masuk dengan kata laluan baru anda.";
            
            // Log aktiviti (jika table wujud)
            if ($conn->query("SHOW TABLES LIKE 'log_aktiviti'")->num_rows > 0) {
                $ip_address = $_SERVER['REMOTE_ADDR'];
                $log_query = $conn->prepare("INSERT INTO log_aktiviti (id_user, aktiviti, keterangan, ip_address) VALUES (?, ?, ?, ?)");
                $aktiviti = "Reset Kata Laluan";
                $keterangan = $_SESSION['reset_user_nama'] . " telah menukar kata laluan";
                $log_query->bind_param("isss", $_SESSION['reset_user_id'], $aktiviti, $keterangan, $ip_address);
                $log_query->execute();
                $log_query->close();
            }
            
            // Clear session
            unset($_SESSION['reset_user_id']);
            unset($_SESSION['reset_user_nama']);
            unset($_SESSION['reset_user_ic']);
            
            $step = 3; // Step berjaya
        } else {
            $error = "Ralat berlaku. Sila cuba lagi.";
            $step = 2;
        }
        $stmt->close();
    }
}

// Jika ada session dari step sebelum
if (isset($_SESSION['reset_user_id']) && $step == 1) {
    $step = 2;
}

$conn->close();
?>
<!DOCTYPE html>
<html lang="ms">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Lupa Kata Laluan - e-Khairat Masjid Shuhada</title>
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
<style>
:root {
  --primary: #2c5f2d;
  --secondary: #97be5a;
  --gold: #d4af37;
  --blue: #1e3a5f;
  --red: #dc2626;
  --light-bg: #f8f9fa;
  --dark: #1a1a1a;
  --text-dark: #2d3748;
  --text-light: #718096;
  --white: #ffffff;
}

* {
  margin: 0;
  padding: 0;
  box-sizing: border-box;
}

body {
  font-family: 'Poppins', sans-serif;
  background-image: url('assets/images/corak.png');
  background-size: cover;
  background-attachment: fixed;
  background-position: center;
  background-repeat: no-repeat;
  min-height: 100vh;
  display: flex;
  align-items: center;
  justify-content: center;
  padding: 20px;
  position: relative;
  overflow: hidden;
}

body::before {
  content: '';
  position: absolute;
  top: 0;
  left: 0;
  right: 0;
  bottom: 0;
  background: linear-gradient(135deg, rgba(102, 126, 234, 0.85) 0%, rgba(118, 75, 162, 0.85) 100%);
  z-index: 0;
}

body::after {
  content: '';
  position: absolute;
  top: -50%;
  left: -50%;
  width: 200%;
  height: 200%;
  background: 
    radial-gradient(circle at 20% 50%, rgba(212, 175, 55, 0.1) 0%, transparent 50%),
    radial-gradient(circle at 80% 50%, rgba(151, 190, 90, 0.1) 0%, transparent 50%);
  animation: bgMove 20s ease-in-out infinite;
  z-index: 0;
}

@keyframes bgMove {
  0%, 100% { transform: translate(0, 0); }
  50% { transform: translate(-30px, -30px); }
}

.container {
  background: white;
  border-radius: 24px;
  box-shadow: 0 25px 80px rgba(0,0,0,0.3);
  max-width: 500px;
  width: 100%;
  padding: 40px;
  position: relative;
  z-index: 1;
  animation: slideUp 0.5s ease;
}

@keyframes slideUp {
  from {
    opacity: 0;
    transform: translateY(30px);
  }
  to {
    opacity: 1;
    transform: translateY(0);
  }
}

.header {
  text-align: center;
  margin-bottom: 35px;
}

.logo {
  width: 90px;
  height: 90px;
  border-radius: 50%;
  border: 4px solid var(--gold);
  margin: 0 auto 20px;
  padding: 5px;
  box-shadow: 0 8px 25px rgba(212, 175, 55, 0.4);
  animation: glowPulse 2s ease-in-out infinite;
}

@keyframes glowPulse {
  0%, 100% { box-shadow: 0 8px 25px rgba(212, 175, 55, 0.4); }
  50% { box-shadow: 0 12px 35px rgba(212, 175, 55, 0.6); }
}

.header h1 {
  color: var(--primary);
  font-size: 1.8rem;
  font-weight: 800;
  margin-bottom: 10px;
}

.header p {
  color: var(--text-light);
  font-size: 0.95rem;
}

.step-indicator {
  display: flex;
  justify-content: space-between;
  margin-bottom: 35px;
  position: relative;
}

.step-indicator::before {
  content: '';
  position: absolute;
  top: 20px;
  left: 25%;
  right: 25%;
  height: 2px;
  background: #e2e8f0;
  z-index: 0;
}

.step {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 8px;
  position: relative;
  z-index: 1;
  flex: 1;
}

.step-circle {
  width: 40px;
  height: 40px;
  border-radius: 50%;
  background: #e2e8f0;
  color: #a0aec0;
  display: flex;
  align-items: center;
  justify-content: center;
  font-weight: 700;
  font-size: 1.1rem;
  transition: all 0.3s ease;
}

.step.active .step-circle {
  background: linear-gradient(135deg, var(--primary) 0%, var(--blue) 100%);
  color: white;
  box-shadow: 0 6px 20px rgba(44, 95, 45, 0.4);
  transform: scale(1.1);
}

.step.completed .step-circle {
  background: linear-gradient(135deg, #10b981 0%, #059669 100%);
  color: white;
}

.step-label {
  font-size: 0.8rem;
  color: var(--text-light);
  font-weight: 600;
  text-align: center;
}

.step.active .step-label {
  color: var(--primary);
}

.alert {
  padding: 14px 18px;
  border-radius: 12px;
  margin-bottom: 25px;
  display: flex;
  align-items: center;
  gap: 12px;
  font-weight: 500;
  font-size: 0.95rem;
  animation: slideDown 0.4s ease;
}

@keyframes slideDown {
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
  background: #fee2e2;
  border-left: 4px solid var(--red);
  color: #991b1b;
}

.alert-success {
  background: #d1fae5;
  border-left: 4px solid #10b981;
  color: #065f46;
}

.alert i {
  font-size: 1.3rem;
}

.form-group {
  margin-bottom: 25px;
}

.form-group label {
  display: block;
  font-weight: 600;
  margin-bottom: 10px;
  color: var(--text-dark);
  font-size: 0.95rem;
}

.input-wrapper {
  position: relative;
}

.input-icon {
  position: absolute;
  left: 16px;
  top: 50%;
  transform: translateY(-50%);
  color: var(--text-light);
  font-size: 1.1rem;
  z-index: 1;
}

.form-group input {
  width: 100%;
  padding: 15px 15px 15px 48px;
  border: 2px solid #e2e8f0;
  border-radius: 12px;
  font-size: 0.95rem;
  font-family: 'Poppins', sans-serif;
  transition: all 0.3s ease;
  background: #f8f9fa;
}

.form-group input:focus {
  outline: none;
  border-color: var(--primary);
  background: white;
  box-shadow: 0 0 0 4px rgba(44, 95, 45, 0.1);
}

.toggle-password {
  position: absolute;
  right: 16px;
  top: 50%;
  transform: translateY(-50%);
  cursor: pointer;
  color: var(--text-light);
  font-size: 1.1rem;
  transition: 0.3s;
  z-index: 1;
}

.toggle-password:hover {
  color: var(--primary);
}

.password-requirements {
  font-size: 0.8rem;
  color: var(--text-light);
  margin-top: 10px;
  padding-left: 20px;
}

.password-requirements li {
  margin-bottom: 5px;
  list-style: none;
  position: relative;
}

.password-requirements li::before {
  content: '✓';
  position: absolute;
  left: -18px;
  color: #10b981;
  font-weight: bold;
}

.btn-submit {
  width: 100%;
  padding: 16px;
  background: linear-gradient(135deg, var(--primary) 0%, var(--blue) 100%);
  color: white;
  border: none;
  border-radius: 12px;
  font-size: 1.05rem;
  font-weight: 700;
  cursor: pointer;
  text-transform: uppercase;
  letter-spacing: 0.5px;
  box-shadow: 0 6px 20px rgba(44, 95, 45, 0.3);
  transition: all 0.3s ease;
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 10px;
}

.btn-submit:hover {
  transform: translateY(-2px);
  box-shadow: 0 10px 30px rgba(44, 95, 45, 0.4);
}

.btn-submit:active {
  transform: translateY(0);
}

.success-card {
  text-align: center;
  padding: 40px 20px;
}

.success-icon {
  font-size: 80px;
  color: #10b981;
  margin-bottom: 25px;
  animation: successBounce 0.6s ease;
}

@keyframes successBounce {
  0%, 100% { transform: scale(1); }
  50% { transform: scale(1.2); }
}

.success-card h2 {
  color: var(--primary);
  font-size: 1.8rem;
  margin-bottom: 15px;
  font-weight: 800;
}

.success-card p {
  color: var(--text-light);
  font-size: 1rem;
  margin-bottom: 30px;
  line-height: 1.6;
}

.btn-login {
  background: linear-gradient(135deg, #10b981 0%, #059669 100%);
  color: white;
  padding: 14px 40px;
  border-radius: 12px;
  text-decoration: none;
  font-weight: 700;
  display: inline-flex;
  align-items: center;
  gap: 10px;
  box-shadow: 0 6px 20px rgba(16, 185, 129, 0.3);
  transition: all 0.3s ease;
}

.btn-login:hover {
  transform: translateY(-2px);
  box-shadow: 0 10px 30px rgba(16, 185, 129, 0.4);
}

.back-link {
  text-align: center;
  margin-top: 25px;
  padding-top: 20px;
  border-top: 2px solid #e2e8f0;
}

.back-link a {
  color: var(--primary);
  text-decoration: none;
  font-weight: 600;
  display: inline-flex;
  align-items: center;
  gap: 8px;
  transition: 0.3s;
}

.back-link a:hover {
  color: var(--secondary);
  transform: translateX(-5px);
}

@media (max-width: 768px) {
  .container {
    padding: 30px 20px;
  }
  
  .header h1 {
    font-size: 1.5rem;
  }
  
  .step-label {
    font-size: 0.7rem;
  }
}
</style>
</head>
<body>

<div class="container">
  <div class="header">
    <img src="assets/images/logo masjid.png" alt="Logo Masjid" class="logo">
    <h1>🔐 Lupa Kata Laluan</h1>
    <p>Sistem e-Khairat Masjid Shuhada Felda Bersia</p>
  </div>

  <!-- Step Indicator -->
  <div class="step-indicator">
    <div class="step <?php echo ($step >= 1) ? 'active' : ''; ?> <?php echo ($step > 1) ? 'completed' : ''; ?>">
      <div class="step-circle">1</div>
      <span class="step-label">Masukkan No. KP</span>
    </div>
    <div class="step <?php echo ($step >= 2) ? 'active' : ''; ?> <?php echo ($step > 2) ? 'completed' : ''; ?>">
      <div class="step-circle">2</div>
      <span class="step-label">Set Kata Laluan</span>
    </div>
    <div class="step <?php echo ($step == 3) ? 'active completed' : ''; ?>">
      <div class="step-circle">✓</div>
      <span class="step-label">Selesai</span>
    </div>
  </div>

  <?php if($error): ?>
  <div class="alert alert-error">
    <i class="fas fa-exclamation-circle"></i>
    <span><?php echo $error; ?></span>
  </div>
  <?php endif; ?>

  <?php if($success && $step == 2): ?>
  <div class="alert alert-success">
    <i class="fas fa-check-circle"></i>
    <span><?php echo $success; ?></span>
  </div>
  <?php endif; ?>

  <?php if($step == 1): ?>
  <!-- STEP 1: Masukkan No. Kad Pengenalan -->
  <form method="POST" action="">
    <div class="form-group">
      <label>No. Kad Pengenalan:</label>
      <div class="input-wrapper">
        <i class="input-icon fas fa-id-card"></i>
        <input 
          type="text" 
          name="ic" 
          id="ic" 
          placeholder="990101-01-1234" 
          required 
          maxlength="14"
          onkeyup="formatIC(this)"
          autofocus
        >
      </div>
      <small style="color: var(--gold); font-size: 0.85rem; display: block; margin-top: 8px;">
        ℹ️ Masukkan No. Kad Pengenalan yang didaftarkan dalam sistem
      </small>
    </div>

    <button type="submit" name="check_ic" class="btn-submit">
      <i class="fas fa-search"></i> Semak No. Kad Pengenalan
    </button>
  </form>

  <?php elseif($step == 2): ?>
  <!-- STEP 2: Set Kata Laluan Baru -->
  <div style="background: #f0fdfa; padding: 15px; border-radius: 12px; margin-bottom: 25px; border-left: 4px solid #14b8a6;">
    <strong style="color: #0f766e;">👤 Nama:</strong> <span style="color: #0f766e; font-weight: 600;"><?php echo $_SESSION['reset_user_nama']; ?></span><br>
    <strong style="color: #0f766e;">🆔 No. Kad Pengenalan:</strong> <span style="color: #0f766e; font-weight: 600;"><?php echo $_SESSION['reset_user_ic']; ?></span>
  </div>

  <form method="POST" action="">
    <div class="form-group">
      <label>Kata Laluan Baru:</label>
      <div class="input-wrapper">
        <i class="input-icon fas fa-lock"></i>
        <input 
          type="password" 
          name="kata_laluan_baru" 
          id="kata_laluan_baru" 
          placeholder="Masukkan kata laluan baru" 
          required
          autofocus
        >
        <span class="toggle-password" onclick="togglePassword('kata_laluan_baru')">
          <i id="icon1" class="fas fa-eye"></i>
        </span>
      </div>
      <ul class="password-requirements">
        <li>Minimum 6 aksara</li>
        <li>Sekurang-kurangnya 1 huruf besar</li>
        <li>Sekurang-kurangnya 1 simbol (!@#$%^&*)</li>
      </ul>
    </div>

    <div class="form-group">
      <label>Ulang Kata Laluan:</label>
      <div class="input-wrapper">
        <i class="input-icon fas fa-lock"></i>
        <input 
          type="password" 
          name="kata_laluan_baru2" 
          id="kata_laluan_baru2" 
          placeholder="Ulang kata laluan baru" 
          required
        >
        <span class="toggle-password" onclick="togglePassword('kata_laluan_baru2')">
          <i id="icon2" class="fas fa-eye"></i>
        </span>
      </div>
    </div>

    <button type="submit" name="reset_password" class="btn-submit">
      <i class="fas fa-key"></i> Tukar Kata Laluan
    </button>
  </form>

  <?php elseif($step == 3): ?>
  <!-- STEP 3: Berjaya -->
  <div class="success-card">
    <div class="success-icon">✅</div>
    <h2>Berjaya!</h2>
    <p>Kata laluan anda telah berjaya ditukar. Anda kini boleh log masuk menggunakan kata laluan baru anda.</p>
    <a href="index.php" class="btn-login">
      <i class="fas fa-sign-in-alt"></i> Log Masuk Sekarang
    </a>
  </div>
  <?php endif; ?>

  <?php if($step != 3): ?>
  <div class="back-link">
    <a href="index.php">
      <i class="fas fa-arrow-left"></i> Kembali ke Halaman Utama
    </a>
  </div>
  <?php endif; ?>
</div>

<script>
function formatIC(el) {
  let value = el.value.replace(/[^0-9]/g, '');
  let formatted = '';
  if (value.length > 0) formatted += value.substring(0, 6);
  if (value.length > 6) formatted += '-' + value.substring(6, 8);
  if (value.length > 8) formatted += '-' + value.substring(8, 12);
  el.value = formatted;
}

function togglePassword(fieldId) {
  const input = document.getElementById(fieldId);
  const icon = document.getElementById(fieldId === 'kata_laluan_baru' ? 'icon1' : 'icon2');
  
  if (input.type === 'password') {
    input.type = 'text';
    icon.classList.remove('fa-eye');
    icon.classList.add('fa-eye-slash');
  } else {
    input.type = 'password';
    icon.classList.remove('fa-eye-slash');
    icon.classList.add('fa-eye');
  }
}
</script>

</body>
</html>