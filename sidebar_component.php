<?php
// sidebar_component.php
// Komponen sidebar yang konsisten untuk semua halaman ahli

// Pastikan session sudah start
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Validate session
if (!isset($_SESSION['id']) || $_SESSION['role'] != "ahli") {
    header("Location: index.php");
    exit;
}

// Get user data
$nama_ahli = htmlspecialchars($_SESSION['nama'] ?? 'Ahli Berdaftar');
$id_ahli = $_SESSION['id'] ?? 'M001';

// Get profile image
$profile_image = 'default-avatar.png';
require_once __DIR__ . '/config.php';
$conn_check = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
if (!$conn_check->connect_error) {
    $profile_query = $conn_check->query("SELECT gambar_profil FROM ahli WHERE id_ahli='$id_ahli'");
    if ($profile_query && $profile_row = $profile_query->fetch_assoc()) {
        if (!empty($profile_row['gambar_profil']) && file_exists($profile_row['gambar_profil'])) {
            $profile_image = $profile_row['gambar_profil'];
        }
    }
    $conn_check->close();
}

// Get unread notification count
$unread_count = 0;
$conn_notif = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
if (!$conn_notif->connect_error) {
    // Count bayaran gagal (last 30 days)
    $count_query = "
        SELECT COUNT(*) as total FROM (
            SELECT id_bayaran FROM bayaran 
            WHERE id_ahli = '$id_ahli' AND status = 'gagal'
            AND DATE(tarikh_bayaran) >= DATE_SUB(NOW(), INTERVAL 30 DAY)
            
            UNION ALL
            
            SELECT id_tuntutan FROM tuntutan 
            WHERE id_ahli = '$id_ahli' AND status_tuntutan IN ('Ditolak', 'Diluluskan')
            AND DATE(tarikh_keputusan) >= DATE_SUB(NOW(), INTERVAL 30 DAY)
        ) as notifications
    ";
    
    $result = $conn_notif->query($count_query);
    if ($result) {
        $row = $result->fetch_assoc();
        $unread_count = $row['total'] ?? 0;
    }
    $conn_notif->close();
}

// Tentukan halaman aktif
$current_page = basename($_SERVER['PHP_SELF']);
?>

<!DOCTYPE html>
<style>
    /* Sidebar Styles - KONSISTEN UNTUK SEMUA HALAMAN */
    :root {
        --primary: #2c5f2d;
        --secondary: #97be5a;
        --gold: #d4af37;
        --blue: #1e3a5f;
        --white: #ffffff;
        --danger: #ef4444;
        --sidebar-width: 280px;
    }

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
        transition: transform 0.3s ease;
        overflow-y: auto;
        overflow-x: hidden;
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
        overflow-y: auto;
    }

    .nav-item {
        margin-bottom: 5px;
    }

    .nav-item a {
        display: flex;
        align-items: center;
        padding: 14px 18px;
        color: rgba(255,255,255,0.85);
        text-decoration: none;
        transition: all 0.3s;
        font-size: 0.95rem;
        font-weight: 500;
        border-radius: 12px;
        gap: 12px;
        white-space: nowrap;
        position: relative;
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

    .notification-badge {
        position: absolute;
        top: 8px;
        right: 15px;
        background: var(--danger);
        color: var(--white);
        font-size: 0.7rem;
        font-weight: 700;
        padding: 3px 7px;
        border-radius: 10px;
        min-width: 20px;
        text-align: center;
        animation: pulse 2s infinite;
    }

    @keyframes pulse {
        0%, 100% { transform: scale(1); }
        50% { transform: scale(1.1); }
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

    /* Mobile Menu */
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
        font-size: 1.2rem;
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
</style>

<!-- Mobile Menu Toggle -->
<button class="menu-toggle" onclick="toggleSidebar()">
    <i class="fas fa-bars"></i>
</button>

<!-- Sidebar Overlay -->
<div class="sidebar-overlay" onclick="toggleSidebar()"></div>

<!-- Sidebar -->
<div class="sidebar" id="sidebar">
    <div class="sidebar-header">
        <img src="assets/images/logo masjid.png" alt="Logo" onerror="this.style.display='none'">
        <h2>e-Khairat</h2>
    </div>
    
    <div class="user-profile" onclick="window.location.href='profil.php'">
        <div class="user-avatar">
            <?php if (file_exists($profile_image) && $profile_image != 'default-avatar.png'): ?>
                <img src="<?= htmlspecialchars($profile_image) ?>?t=<?= time() ?>" alt="Profile" id="sidebar-profile-img">
            <?php else: ?>
                <?= strtoupper(substr($nama_ahli, 0, 1)) ?>
            <?php endif; ?>
        </div>
        <div class="user-info">
            <div class="user-greeting">Assalamualaikum</div>
            <div class="user-name"><?= $nama_ahli ?></div>
        </div>
    </div>
    
    <ul class="nav-menu">
        <li class="nav-item <?= ($current_page == 'dashboardahli.php') ? 'active' : '' ?>">
            <a href="dashboardahli.php">
                <i class="fas fa-tachometer-alt"></i> Dashboard
            </a>
        </li>
        <li class="nav-item <?= ($current_page == 'profil.php') ? 'active' : '' ?>">
            <a href="profil.php">
                <i class="fas fa-user-circle"></i> Profil & Kemaskini
            </a>
        </li>
        <li class="nav-item <?= ($current_page == 'sejarah_bayaran.php') ? 'active' : '' ?>">
            <a href="sejarah_bayaran.php">
                <i class="fas fa-history"></i> Sejarah Bayaran
            </a>
        </li>
        <li class="nav-item <?= ($current_page == 'bayar.php') ? 'active' : '' ?>">
            <a href="bayar.php">
                <i class="fas fa-wallet"></i> Buat Bayaran
            </a>
        </li>
        <li class="nav-item <?= ($current_page == 'permohonan_tuntutan.php') ? 'active' : '' ?>">
            <a href="permohonan_tuntutan.php">
                <i class="fas fa-hand-holding-usd"></i> Permohonan Tuntutan
            </a>
        </li>
        <li class="nav-item <?= ($current_page == 'Notifikasi.php') ? 'active' : '' ?>">
            <a href="Notifikasi.php">
                <i class="fas fa-bell"></i> Notifikasi
                <?php if ($unread_count > 0): ?>
                    <span class="notification-badge"><?= $unread_count ?></span>
                <?php endif; ?>
            </a>
        </li>
    </ul>

    <div class="sidebar-footer">
        <a href="logout.php"><i class="fas fa-sign-out-alt"></i> Log Keluar</a>
    </div>
</div>

<script>
// Toggle Sidebar Function
function toggleSidebar() {
    const sidebar = document.getElementById('sidebar');
    const overlay = document.querySelector('.sidebar-overlay');
    
    sidebar.classList.toggle('active');
    overlay.classList.toggle('active');
}

// Auto-refresh profile image
setInterval(function() {
    const profileImg = document.getElementById('sidebar-profile-img');
    if (profileImg) {
        const currentSrc = profileImg.src.split('?')[0];
        profileImg.src = currentSrc + '?t=' + new Date().getTime();
    }
}, 5000);

// Close sidebar when clicking outside on mobile
document.addEventListener('click', function(event) {
    const sidebar = document.getElementById('sidebar');
    const menuToggle = document.querySelector('.menu-toggle');
    
    if (window.innerWidth <= 768 && sidebar.classList.contains('active')) {
        if (!sidebar.contains(event.target) && !menuToggle.contains(event.target)) {
            toggleSidebar();
        }
    }
});
</script>