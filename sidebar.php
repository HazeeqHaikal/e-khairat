<?php
// sidebar.php - Komponen sidebar ahli (dipanggil dari halaman ahli)
// Pemboleh ubah diperlukan dari halaman induk:
//   $nama_ahli    - nama ahli yang log masuk
//   $current_page - nama fail semasa (basename($_SERVER['PHP_SELF']))
// Pemboleh ubah pilihan:
//   $profile_image  - laluan gambar profil (default: '')
//   $unread_count   - bilangan notifikasi belum baca (default: 0)

$profile_image  = $profile_image  ?? '';
$unread_count   = $unread_count   ?? 0;
$current_page   = $current_page   ?? basename($_SERVER['PHP_SELF']);
?>

<button class="menu-toggle" onclick="toggleSidebar()">
    <i class="fas fa-bars"></i>
</button>

<div class="sidebar-overlay" onclick="toggleSidebar()"></div>

<div class="sidebar" id="sidebar">
    <div class="sidebar-header">
        <img src="assets/images/logo masjid.png" alt="Logo" onerror="this.style.display='none'">
        <h2>e-Khairat</h2>
    </div>

    <div class="user-profile" onclick="window.location.href='profile.php'">
        <div class="user-avatar">
            <?php if (!empty($profile_image) && file_exists($profile_image) && $profile_image != 'assets/images/logo masjid.png'): ?>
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
            <a href="dashboardahli.php"><i class="fas fa-tachometer-alt"></i> Halaman Utama</a>
        </li>
        <li class="nav-item <?= ($current_page == 'profile.php') ? 'active' : '' ?>">
            <a href="profile.php"><i class="fas fa-user-circle"></i> Profil & Kemaskini</a>
        </li>
        <li class="nav-item <?= ($current_page == 'sejarah_bayaran.php') ? 'active' : '' ?>">
            <a href="sejarah_bayaran.php"><i class="fas fa-history"></i> Sejarah Bayaran</a>
        </li>
        <li class="nav-item <?= ($current_page == 'bayar.php') ? 'active' : '' ?>">
            <a href="bayar.php"><i class="fas fa-wallet"></i> Buat Bayaran</a>
        </li>
        <li class="nav-item <?= ($current_page == 'permohonan_tuntutan.php') ? 'active' : '' ?>">
            <a href="permohonan_tuntutan.php"><i class="fas fa-hand-holding-usd"></i> Permohonan Tuntutan</a>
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
