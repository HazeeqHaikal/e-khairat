<?php
session_start();

require_once __DIR__ . '/config.php';

$error = "";
$success = "";
$login_modal_open = false;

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

// ================== FUNGSI VALIDASI (Login only) ==================
function validateICIndex($ic, $conn) {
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

// ================== HANDLE LOGIN ==================
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['login_submit'])) {
    $identifier_input = trim($_POST['identifier_input']); 
    $kata_laluan = trim($_POST['kata_laluan']);
    $role_selected = $_POST['role'];

    $error = "";
    $success = "";
    $login_modal_open = true;

    if ($role_selected == "ahli") {
        if (!preg_match("/^\d{6}-\d{2}-\d{4}$/", $identifier_input)) {
            $error = "Format No. Kad Pengenalan tidak sah";
            goto skip_login;
        }
        
        $query = "SELECT u.id_user, u.nama, u.kata_laluan, u.role, u.status_keahlian, a.id_ahli 
                  FROM users u LEFT JOIN ahli a ON u.id_user = a.id_ahli 
                  WHERE u.no_kp = ? AND u.role = 'ahli'";
        $stmt = $conn->prepare($query);
        $stmt->bind_param("s", $identifier_input);
        $redirect_url = "dashboardahli.php";
    } else {
        if (!filter_var($identifier_input, FILTER_VALIDATE_EMAIL)) {
            $error = "Format emel tidak sah";
            goto skip_login;
        }
        
        $query = "SELECT id_user, nama, emel, kata_laluan, role, status_keahlian 
                  FROM users WHERE emel = ? AND role = 'admin'";
        $stmt = $conn->prepare($query);
        $stmt->bind_param("s", $identifier_input);
        $redirect_url = "dashboard_admin.php";
    }
    
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result && $result->num_rows == 1) {
        $user = $result->fetch_assoc();
        $hashed_input = hash('sha256', $kata_laluan);
        
        if ($hashed_input === $user['kata_laluan']) {
            if ($user['role'] == 'ahli' && $user['status_keahlian'] !== 'Aktif') {
                $error = "Akaun tidak aktif. Sila hubungi pentadbir.";
            } else {
                $_SESSION['id'] = $user['id_user'];
                $_SESSION['id_ahli'] = isset($user['id_ahli']) ? $user['id_ahli'] : $user['id_user'];
                $_SESSION['nama'] = $user['nama'];
                $_SESSION['role'] = $user['role'];
                $_SESSION['no_kp'] = $identifier_input;
                $_SESSION['login_time'] = time();
                
                header("Location: $redirect_url");
                exit();
            }
        } else {
            $error = "Kata laluan salah!";
        }
    } else {
        $error = $role_selected == "ahli" ? "No. Kad Pengenalan tidak dijumpai" : "Email admin tidak dijumpai";
    }
    $stmt->close();
    skip_login:
}

// Fetch berita
$news_query = "SELECT * FROM berita_terkini WHERE status='aktif' ORDER BY created_at DESC LIMIT 10";
$news_result = $conn->query($news_query);
$news_items = [];
if ($news_result && $news_result->num_rows > 0) {
    while($row = $news_result->fetch_assoc()) {
        $news_items[] = $row;
    }
}
?>

<!DOCTYPE html>
<html lang="ms">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>e-Khairat Masjid Shuhada Felda Bersia</title>

    <!-- Fonts & Icons -->
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&family=Scheherazade+New:wght@400;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://cdn.tailwindcss.com"></script>

    <script>
        tailwind.config = {
            theme: {
                extend: {
                    fontFamily: {
                        sans: ['Inter', 'sans-serif'],
                        arabic: ['Scheherazade New', 'serif'],
                    },
                    colors: {
                        brand: {
                            50: '#f0fdf4',
                            100: '#dcfce7',
                            500: '#22c55e',
                            600: '#16a34a',
                            700: '#15803d',
                            800: '#166534',
                            900: '#14532d',
                        },
                        gold: '#d4af37'
                    },
                    animation: {
                        'marquee': 'marquee 25s linear infinite',
                    },
                    keyframes: {
                        marquee: {
                            '0%': { transform: 'translateX(0%)' },
                            '100%': { transform: 'translateX(-100%)' },
                        }
                    }
                }
            }
        }
    </script>

    <style>
        /* Smooth scrolling and hidden scrollbars */
        html { scroll-behavior: smooth; }
        .no-scrollbar::-webkit-scrollbar { display: none; }
        .no-scrollbar { -ms-overflow-style: none; scrollbar-width: none; }
        
        /* Modal Transitions */
        .modal {
            opacity: 0;
            visibility: hidden;
            transition: all 0.3s ease-in-out;
        }
        .modal.active {
            opacity: 1;
            visibility: visible;
        }
        .modal-content {
            transform: scale(0.95) translateY(10px);
            transition: all 0.3s ease-in-out;
        }
        .modal.active .modal-content {
            transform: scale(1) translateY(0);
        }
    </style>
</head>

<body class="font-sans text-gray-800 bg-gray-50 antialiased selection:bg-brand-500 selection:text-white">

<!-- Quick Action FAB (Floating Action Button) -->
<button onclick="openModal('modalDermaWakaf')" class="fixed bottom-6 left-6 z-40 bg-brand-600 hover:bg-brand-700 text-white w-14 h-14 rounded-full shadow-lg flex items-center justify-center transition-transform hover:scale-105 focus:outline-none focus:ring-4 focus:ring-brand-500/30">
    <i class="fas fa-qrcode text-xl"></i>
</button>

<!-- Header Top Bar -->
<div class="bg-brand-900 text-white py-3">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 flex flex-col md:flex-row justify-between items-center gap-4">
        <!-- Logo & Branding -->
        <div class="flex items-center gap-4">
            <img src="assets/images/logo masjid.png" alt="Logo" class="w-16 h-16 object-contain bg-white rounded-full p-1" onerror="this.src='https://ui-avatars.com/api/?name=Masjid+Shuhada&background=fff&color=14532d'">
            <div>
                <h1 class="font-arabic text-3xl text-gold mb-1">مَسْجِدُ شُهَدَاءَ</h1>
                <p class="text-sm font-semibold tracking-wide uppercase">Masjid Shuhada Felda Bersia</p>
                <p class="text-xs text-brand-100/80 uppercase tracking-wider">Badan Khairat Kematian</p>
            </div>
        </div>
        <!-- Contact & Socials -->
        <div class="flex flex-col md:flex-row items-center gap-4 md:gap-8">
            <div class="flex flex-col text-sm text-brand-100 gap-1 text-center md:text-left border-l border-white/20 pl-6 hidden md:flex">
                <span class="flex items-center gap-2"><i class="fas fa-phone-alt w-4"></i> 09-3335 6665</span>
                <span class="flex items-center gap-2"><i class="fas fa-envelope w-4"></i> ekhairat@masjidshuhada.com</span>
            </div>
            <div class="flex gap-3">
                <a href="#" class="w-10 h-10 rounded-full bg-white/10 flex items-center justify-center hover:bg-brand-600 transition-colors"><i class="fab fa-facebook-f"></i></a>
                <a href="#" class="w-10 h-10 rounded-full bg-white/10 flex items-center justify-center hover:bg-brand-600 transition-colors"><i class="fab fa-instagram"></i></a>
                <a href="#" class="w-10 h-10 rounded-full bg-white/10 flex items-center justify-center hover:bg-brand-600 transition-colors"><i class="fab fa-telegram"></i></a>
            </div>
        </div>
    </div>
</div>

<!-- Main Navigation -->
<nav class="bg-white shadow-sm sticky top-0 z-30">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="flex justify-between h-16">
            <!-- Mobile menu button -->
            <div class="flex items-center lg:hidden w-full justify-end">
                <button onclick="toggleMobileMenu()" class="text-gray-500 hover:text-gray-700 focus:outline-none p-2">
                    <i class="fas fa-bars text-2xl"></i>
                </button>
            </div>

            <!-- Desktop Menu -->
            <div class="hidden lg:flex w-full justify-between">
                <a href="index.php" class="inline-flex items-center px-4 py-2 border-b-2 border-brand-600 text-sm font-medium text-brand-900 bg-brand-50">
                    <i class="fas fa-home mr-2"></i> Utama
                </a>
                
                <div class="relative group inline-flex items-center">
                    <button class="inline-flex items-center px-4 py-5 border-b-2 border-transparent text-sm font-medium text-gray-600 hover:text-brand-700 hover:border-brand-300">
                        <i class="fas fa-building mr-2"></i> Info Korporat <i class="fas fa-chevron-down ml-1 text-xs"></i>
                    </button>
                    <div class="absolute left-0 top-full w-56 rounded-md shadow-lg bg-white ring-1 ring-black ring-opacity-5 opacity-0 invisible group-hover:opacity-100 group-hover:visible transition-all duration-200 z-50 transform origin-top-left">
                        <div class="py-1">
                            <a href="#" onclick="openModal('modalMengenai')" class="block px-4 py-2 text-sm text-gray-700 hover:bg-brand-50 hover:text-brand-700"><i class="fas fa-info-circle w-5"></i> Mengenai Kami</a>
                            <a href="#" onclick="openModal('modalOrganisasi')" class="block px-4 py-2 text-sm text-gray-700 hover:bg-brand-50 hover:text-brand-700"><i class="fas fa-sitemap w-5"></i> Carta Organisasi</a>
                            <a href="#" onclick="openModal('modalVisiMisi')" class="block px-4 py-2 text-sm text-gray-700 hover:bg-brand-50 hover:text-brand-700"><i class="fas fa-bullseye w-5"></i> Visi & Misi</a>
                        </div>
                    </div>
                </div>

                <button onclick="openModal('modalAktiviti')" class="inline-flex items-center px-4 py-5 border-b-2 border-transparent text-sm font-medium text-gray-600 hover:text-brand-700 hover:border-brand-300">
                    <i class="fas fa-calendar-alt mr-2"></i> Aktiviti
                </button>

                <div class="relative group inline-flex items-center">
                    <button class="inline-flex items-center px-4 py-5 border-b-2 border-transparent text-sm font-medium text-gray-600 hover:text-brand-700 hover:border-brand-300">
                        <i class="fas fa-download mr-2"></i> Muat Turun <i class="fas fa-chevron-down ml-1 text-xs"></i>
                    </button>
                    <div class="absolute left-0 top-full w-56 rounded-md shadow-lg bg-white ring-1 ring-black ring-opacity-5 opacity-0 invisible group-hover:opacity-100 group-hover:visible transition-all duration-200 z-50">
                        <div class="py-1">
                            <a href="#" onclick="openModal('modalManualPendaftaran')" class="block px-4 py-2 text-sm text-gray-700 hover:bg-brand-50 hover:text-brand-700"><i class="fas fa-file-pdf w-5"></i> Manual Pendaftaran</a>
                            <a href="#" onclick="openModal('modalManualTuntutan')" class="block px-4 py-2 text-sm text-gray-700 hover:bg-brand-50 hover:text-brand-700"><i class="fas fa-file-alt w-5"></i> Manual Tuntutan</a>
                        </div>
                    </div>
                </div>

                <div class="relative group inline-flex items-center">
                    <button class="inline-flex items-center px-4 py-5 border-b-2 border-transparent text-sm font-medium text-gray-600 hover:text-brand-700 hover:border-brand-300">
                        <i class="fas fa-users mr-2"></i> Ahli <i class="fas fa-chevron-down ml-1 text-xs"></i>
                    </button>
                    <div class="absolute left-0 top-full w-56 rounded-md shadow-lg bg-white ring-1 ring-black ring-opacity-5 opacity-0 invisible group-hover:opacity-100 group-hover:visible transition-all duration-200 z-50">
                        <div class="py-1">
                            <a href="daftar.php" class="block px-4 py-2 text-sm text-gray-700 hover:bg-brand-50 hover:text-brand-700"><i class="fas fa-user-plus w-5"></i> Pendaftaran Baru</a>
                            <a href="#" onclick="openModal('modalSistemEkhairat')" class="block px-4 py-2 text-sm text-gray-700 hover:bg-brand-50 hover:text-brand-700"><i class="fas fa-laptop w-5"></i> Sistem e-Khairat</a>
                            <a href="#" onclick="openModal('modalDermaWakaf')" class="block px-4 py-2 text-sm text-gray-700 hover:bg-brand-50 hover:text-brand-700"><i class="fas fa-hand-holding-heart w-5"></i> Derma & Wakaf</a>
                            <a href="login.php" class="block px-4 py-2 text-sm text-gray-700 hover:bg-brand-50 hover:text-brand-700 border-t mt-1 pt-2 font-medium"><i class="fas fa-sign-in-alt w-5"></i> Log Masuk Portal</a>
                        </div>
                    </div>
                </div>

                <button onclick="openModal('modalHubungiKami')" class="inline-flex items-center px-4 py-5 border-b-2 border-transparent text-sm font-medium text-gray-600 hover:text-brand-700 hover:border-brand-300">
                    <i class="fas fa-envelope mr-2"></i> Hubungi Kami
                </button>
            </div>
        </div>
    </div>
    
    <!-- Mobile Menu Panel -->
    <div id="mobileMenu" class="hidden lg:hidden border-t border-gray-200 bg-white">
        <div class="pt-2 pb-4 space-y-1 px-4">
            <a href="index.php" class="block px-3 py-2 rounded-md text-base font-medium text-brand-700 bg-brand-50"><i class="fas fa-home w-6"></i> Utama</a>
            <a href="#" onclick="openModal('modalMengenai')" class="block px-3 py-2 rounded-md text-base font-medium text-gray-700 hover:text-brand-700 hover:bg-gray-50"><i class="fas fa-building w-6"></i> Info Korporat</a>
            <a href="#" onclick="openModal('modalAktiviti')" class="block px-3 py-2 rounded-md text-base font-medium text-gray-700 hover:text-brand-700 hover:bg-gray-50"><i class="fas fa-calendar-alt w-6"></i> Aktiviti & Program</a>
            <a href="daftar.php" class="block px-3 py-2 rounded-md text-base font-medium text-gray-700 hover:text-brand-700 hover:bg-gray-50"><i class="fas fa-user-plus w-6"></i> Daftar Ahli</a>
            <a href="login.php" class="block px-3 py-2 rounded-md text-base font-medium text-gray-700 hover:text-brand-700 hover:bg-gray-50"><i class="fas fa-sign-in-alt w-6"></i> Log Masuk</a>
            <a href="#" onclick="openModal('modalHubungiKami')" class="block px-3 py-2 rounded-md text-base font-medium text-gray-700 hover:text-brand-700 hover:bg-gray-50"><i class="fas fa-envelope w-6"></i> Hubungi Kami</a>
        </div>
    </div>
</nav>

<!-- Hero Section -->
<div class="relative bg-brand-900 h-[500px] lg:h-[600px] flex items-center overflow-hidden">
    <!-- Video/Image Background -->
    <div class="absolute inset-0 w-full h-full">
        <video class="w-full h-full object-cover opacity-30" autoplay muted loop playsinline>
            <source src="assets/video/masjid.mp4" type="video/mp4">
        </video>
        <div class="absolute inset-0 bg-gradient-to-r from-brand-900 to-brand-900/50 mix-blend-multiply"></div>
    </div>

    <div class="relative max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 z-10 w-full text-center lg:text-left flex flex-col lg:flex-row items-center justify-between">
        <div class="max-w-2xl">
            <span class="inline-block py-1 px-3 rounded-full bg-brand-800 text-brand-100 text-sm font-semibold tracking-wider mb-4 border border-brand-700">Sistem Pengurusan Digital</span>
            <h1 class="text-4xl sm:text-5xl lg:text-6xl font-bold text-white tracking-tight mb-4">
                Sistem e-Khairat <span class="text-gold block mt-2">Felda Bersia</span>
            </h1>
            <p class="mt-4 text-lg sm:text-xl text-gray-300 mb-8 font-light">
                Platform pengurusan khairat kematian yang telus, selamat, dan mudah diakses oleh ahli kariah Masjid Shuhada.
            </p>
            <div class="flex flex-col sm:flex-row gap-4 justify-center lg:justify-start">
                <a href="daftar.php" class="inline-flex justify-center items-center px-6 py-3 border border-transparent text-base font-medium rounded-lg text-brand-900 bg-gold hover:bg-yellow-500 shadow-md transition-colors">
                    Daftar Ahli Baru
                </a>
                <button onclick="openModal('modalLogin')" class="inline-flex justify-center items-center px-6 py-3 border-2 border-white text-base font-medium rounded-lg text-white hover:bg-white hover:text-brand-900 transition-colors">
                    Log Masuk Portal
                </button>
            </div>
        </div>
        
        <!-- Info Widget on Hero -->
        <div class="hidden lg:block bg-white/10 backdrop-blur-md border border-white/20 p-6 rounded-2xl w-80 text-white shadow-2xl">
            <h3 class="font-semibold text-lg border-b border-white/20 pb-3 mb-4"><i class="fas fa-bullhorn text-gold mr-2"></i> Status Terkini</h3>
            <ul class="space-y-4 text-sm">
                <li class="flex justify-between items-center"><span class="text-gray-300">Yuran Pendaftaran:</span> <span class="font-bold text-gold">RM 20</span></li>
                <li class="flex justify-between items-center"><span class="text-gray-300">Yuran Tahunan:</span> <span class="font-bold text-gold">RM 120</span></li>
                <li class="flex justify-between items-center"><span class="text-gray-300">Bantuan Khairat:</span> <span class="font-bold text-gold">RM 3,000</span></li>
            </ul>
        </div>
    </div>
</div>

<!-- News Ticker -->
<div class="bg-gray-900 border-b-4 border-brand-600 text-gray-200 overflow-hidden flex items-center">
    <div class="bg-brand-700 text-white font-bold px-4 md:px-6 py-3 text-sm md:text-base shrink-0 z-10 shadow-lg">
        INFO TERKINI
    </div>
    <div class="relative w-full flex overflow-hidden">
        <div class="animate-marquee whitespace-nowrap flex items-center gap-8 py-3">
            <?php
            // Clean up old news automatically
            $conn->query("UPDATE berita_terkini SET status = 'tidak_aktif' WHERE status = 'aktif' AND created_at < DATE_SUB(NOW(), INTERVAL 7 DAY)");
            
            $berita_query = "SELECT k.nama_simati, k.tarikh_kematian, b.created_at 
                            FROM kematian k JOIN berita_terkini b ON k.id_kematian = b.id_kematian
                            WHERE k.hebahkan = 1 AND k.status_tuntutan = 'selesai' AND b.status = 'aktif'
                            ORDER BY b.created_at DESC LIMIT 5";
            $berita_result = $conn->query($berita_query);
            
            if ($berita_result && $berita_result->num_rows > 0) {
                while($row = $berita_result->fetch_assoc()):
                    $tarikh = date('d/m/Y', strtotime($row['tarikh_kematian']));
            ?>
                <span class="inline-flex items-center gap-3">
                    <i class="fas fa-praying-hands text-brand-400"></i>
                    <span class="font-semibold text-white"><?= htmlspecialchars($row['nama_simati']) ?></span>
                    <span class="text-gray-400 text-sm">(Meninggal: <?= $tarikh ?>)</span>
                    <span class="text-brand-300 text-sm italic">إِنَّا لِلَّٰهِ وَإِنَّا إِلَيْهِ رَاجِعُونَ</span>
                </span>
                <span class="text-gray-600 px-4">|</span>
            <?php 
                endwhile;
            } else {
                echo '<span class="inline-flex items-center text-gray-400"><i class="fas fa-info-circle mr-2"></i> Tiada pengumuman kematian terkini.</span>';
            }
            ?>
        </div>
    </div>
</div>

<!-- Services Grid Section -->
<div class="py-16 bg-white">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="text-center max-w-3xl mx-auto mb-12">
            <h2 class="text-3xl font-bold text-gray-900 mb-4">Kemudahan e-Khairat</h2>
            <p class="text-gray-600 text-lg">Platform sehenti untuk semua urusan berkaitan badan khairat kematian.</p>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-8">
            <!-- Card 1 -->
            <div onclick="openModal('modalKeahlian')" class="bg-gray-50 rounded-2xl p-8 text-center cursor-pointer hover:bg-brand-50 border border-gray-100 hover:border-brand-200 transition-all group">
                <div class="w-16 h-16 mx-auto bg-brand-100 text-brand-600 rounded-2xl flex items-center justify-center mb-6 group-hover:scale-110 transition-transform">
                    <i class="fas fa-users text-2xl"></i>
                </div>
                <h3 class="text-lg font-bold text-gray-900 mb-2">Pendaftaran Ahli</h3>
                <p class="text-gray-600 text-sm leading-relaxed">Daftar secara dalam talian dengan pantas dan selamat. Khusus untuk warga Felda Bersia.</p>
            </div>

            <!-- Card 2 -->
            <div onclick="openModal('modalBayaran')" class="bg-gray-50 rounded-2xl p-8 text-center cursor-pointer hover:bg-brand-50 border border-gray-100 hover:border-brand-200 transition-all group">
                <div class="w-16 h-16 mx-auto bg-blue-100 text-blue-600 rounded-2xl flex items-center justify-center mb-6 group-hover:scale-110 transition-transform">
                    <i class="fas fa-credit-card text-2xl"></i>
                </div>
                <h3 class="text-lg font-bold text-gray-900 mb-2">Pembayaran Yuran</h3>
                <p class="text-gray-600 text-sm leading-relaxed">Urus yuran pendaftaran dan tahunan anda melalui pelbagai saluran yang disediakan.</p>
            </div>

            <!-- Card 3 -->
            <div onclick="openModal('modalTuntutan')" class="bg-gray-50 rounded-2xl p-8 text-center cursor-pointer hover:bg-brand-50 border border-gray-100 hover:border-brand-200 transition-all group">
                <div class="w-16 h-16 mx-auto bg-orange-100 text-orange-600 rounded-2xl flex items-center justify-center mb-6 group-hover:scale-110 transition-transform">
                    <i class="fas fa-hand-holding-heart text-2xl"></i>
                </div>
                <h3 class="text-lg font-bold text-gray-900 mb-2">Tuntutan Khairat</h3>
                <p class="text-gray-600 text-sm leading-relaxed">Proses tuntutan yang dipermudahkan bernilai RM3,000 untuk meringankan beban waris.</p>
            </div>

            <!-- Card 4 -->
            <div onclick="openModal('modalLaporan')" class="bg-gray-50 rounded-2xl p-8 text-center cursor-pointer hover:bg-brand-50 border border-gray-100 hover:border-brand-200 transition-all group">
                <div class="w-16 h-16 mx-auto bg-purple-100 text-purple-600 rounded-2xl flex items-center justify-center mb-6 group-hover:scale-110 transition-transform">
                    <i class="fas fa-chart-bar text-2xl"></i>
                </div>
                <h3 class="text-lg font-bold text-gray-900 mb-2">Semakan Rekod</h3>
                <p class="text-gray-600 text-sm leading-relaxed">Akses ke portal peribadi untuk menyemak status keahlian, resit dan rekod pembayaran.</p>
            </div>
        </div>
    </div>
</div>

<!-- Features Section -->
<div class="py-16 bg-brand-50 border-y border-brand-100">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="text-center mb-12">
            <h2 class="text-3xl font-bold text-brand-900">Kenapa Pilih e-Khairat?</h2>
        </div>
        
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
            <div class="flex items-start gap-4 p-6 bg-white rounded-xl shadow-sm">
                <i class="fas fa-shield-alt text-2xl text-brand-500 mt-1"></i>
                <div>
                    <h4 class="font-bold text-gray-900">Data Selamat</h4>
                    <p class="text-gray-600 text-sm mt-1">Maklumat ahli disimpan dalam pangkalan data yang disulitkan dan dijamin kerahsiaannya.</p>
                </div>
            </div>
            <div class="flex items-start gap-4 p-6 bg-white rounded-xl shadow-sm">
                <i class="fas fa-bolt text-2xl text-brand-500 mt-1"></i>
                <div>
                    <h4 class="font-bold text-gray-900">Proses Pantas</h4>
                    <p class="text-gray-600 text-sm mt-1">Pengesahan keahlian dan proses tuntutan menjadi lebih cepat secara digital.</p>
                </div>
            </div>
            <div class="flex items-start gap-4 p-6 bg-white rounded-xl shadow-sm">
                <i class="fas fa-mobile-alt text-2xl text-brand-500 mt-1"></i>
                <div>
                    <h4 class="font-bold text-gray-900">Mesra Peranti Pintar</h4>
                    <p class="text-gray-600 text-sm mt-1">Akses portal bila-bila masa menggunakan telefon bimbit anda.</p>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Footer -->
<footer class="bg-gray-900 text-gray-300 py-12">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="grid grid-cols-1 md:grid-cols-3 gap-8">
            <div>
                <div class="flex items-center gap-3 mb-4">
                    <img src="assets/images/logo masjid.png" class="w-10 h-10 rounded-full bg-white p-1" alt="Logo" onerror="this.src='https://ui-avatars.com/api/?name=MS&background=fff&color=14532d'">
                    <span class="text-xl font-bold text-white">e-Khairat Masjid Shuhada</span>
                </div>
                <p class="text-sm text-gray-400">Sistem Pengurusan Badan Khairat Kematian Felda Bersia, 33320 Gerik, Perak Darul Ridzuan.</p>
            </div>
            <div>
                <h3 class="text-white font-bold mb-4">Pautan Pantas</h3>
                <ul class="space-y-2 text-sm">
                    <li><a href="daftar.php" class="hover:text-brand-400 transition-colors">Pendaftaran Baru</a></li>
                    <li><a href="login.php" class="hover:text-brand-400 transition-colors">Log Masuk Ahli</a></li>
                    <li><a href="#" onclick="openModal('modalAktiviti')" class="hover:text-brand-400 transition-colors">Aktiviti & Program</a></li>
                    <li><a href="#" onclick="openModal('modalHubungiKami')" class="hover:text-brand-400 transition-colors">Hubungi Kami</a></li>
                </ul>
            </div>
            <div>
                <h3 class="text-white font-bold mb-4">Hubungi Kami</h3>
                <ul class="space-y-2 text-sm">
                    <li class="flex items-center gap-2"><i class="fas fa-phone w-4"></i> 09-3335 6665</li>
                    <li class="flex items-center gap-2"><i class="fas fa-envelope w-4"></i> ekhairat@masjidshuhada.com</li>
                </ul>
                <div class="flex gap-4 mt-4">
                    <a href="#" class="text-gray-400 hover:text-white transition-colors"><i class="fab fa-facebook text-xl"></i></a>
                    <a href="#" class="text-gray-400 hover:text-white transition-colors"><i class="fab fa-instagram text-xl"></i></a>
                </div>
            </div>
        </div>
        <div class="border-t border-gray-800 mt-12 pt-8 text-sm text-center text-gray-500">
            &copy; 2025 Masjid Shuhada Felda Bersia. Hak Cipta Terpelihara.
        </div>
    </div>
</footer>

<!-- ========================================== MODALS ========================================== -->

<!-- Modal Login -->
<div id="modalLogin" class="modal fixed inset-0 z-50 flex items-center justify-center bg-gray-900/60 backdrop-blur-sm">
    <div class="modal-content bg-white w-full max-w-md mx-4 rounded-2xl shadow-2xl overflow-hidden relative">
        <button onclick="closeModal('modalLogin')" class="absolute top-4 right-4 text-gray-400 hover:text-gray-600 bg-gray-100 hover:bg-gray-200 rounded-full w-8 h-8 flex items-center justify-center transition-colors">
            <i class="fas fa-times"></i>
        </button>
        
        <div class="p-8">
            <div class="text-center mb-6">
                <div class="w-16 h-16 bg-brand-100 text-brand-600 rounded-full flex items-center justify-center mx-auto mb-4">
                    <i class="fas fa-user-circle text-3xl"></i>
                </div>
                <h2 class="text-2xl font-bold text-gray-900">Log Masuk</h2>
                <p class="text-gray-500 text-sm mt-1">Sistem e-Khairat Masjid Shuhada</p>
            </div>

            <?php if($error && $login_modal_open): ?>
            <div class="bg-red-50 text-red-600 p-3 rounded-lg text-sm mb-4 border border-red-100 flex items-center gap-2">
                <i class="fas fa-exclamation-circle"></i> <?= htmlspecialchars($error) ?>
            </div>
            <?php endif; ?>

            <form method="POST" action="index.php">
                <div class="mb-4">
                    <label class="block text-sm font-medium text-gray-700 mb-1">Peranan</label>
                    <select name="role" id="roleSelect" onchange="toggleLoginType()" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-brand-500 focus:border-brand-500 outline-none transition-all">
                        <option value="ahli" <?= (isset($_POST['role']) && $_POST['role'] == 'ahli') ? 'selected' : '' ?>>Ahli / Pengguna</option>
                        <option value="admin" <?= (isset($_POST['role']) && $_POST['role'] == 'admin') ? 'selected' : '' ?>>Pentadbir (Admin)</option>
                    </select>
                </div>

                <div class="mb-4">
                    <label id="labelIdentifier" class="block text-sm font-medium text-gray-700 mb-1">No. Kad Pengenalan</label>
                    <div class="relative">
                        <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-gray-400">
                            <i id="iconIdentifier" class="fas fa-id-card"></i>
                        </div>
                        <input type="text" name="identifier_input" id="inputIdentifier" placeholder="900101-08-1234" required class="w-full pl-10 pr-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-brand-500 focus:border-brand-500 outline-none transition-all" value="<?= isset($_POST['identifier_input']) ? htmlspecialchars($_POST['identifier_input']) : '' ?>">
                    </div>
                </div>

                <div class="mb-6">
                    <label class="block text-sm font-medium text-gray-700 mb-1">Kata Laluan</label>
                    <div class="relative">
                        <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-gray-400">
                            <i class="fas fa-lock"></i>
                        </div>
                        <input type="password" name="kata_laluan" id="inputPassword" placeholder="••••••••" required class="w-full pl-10 pr-10 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-brand-500 focus:border-brand-500 outline-none transition-all">
                        <button type="button" onclick="togglePassword('inputPassword', 'eyeIcon')" class="absolute inset-y-0 right-0 pr-3 flex items-center text-gray-400 hover:text-gray-600">
                            <i id="eyeIcon" class="fas fa-eye"></i>
                        </button>
                    </div>
                </div>

                <input type="hidden" name="login_submit" value="1">
                <button type="submit" class="w-full bg-brand-600 text-white font-medium py-2.5 rounded-lg hover:bg-brand-700 transition-colors shadow-sm">
                    Log Masuk
                </button>
            </form>

            <div class="mt-6 text-center text-sm border-t pt-4">
                <a href="#" onclick="closeModal('modalLogin'); openModal('modalLupaKatalaluan');" class="text-brand-600 hover:text-brand-800 font-medium">Lupa Kata Laluan?</a>
                <p class="text-gray-500 mt-2">Belum mendaftar? <a href="daftar.php" class="text-brand-600 hover:text-brand-800 font-medium">Daftar Akaun Baru</a></p>
            </div>
        </div>
    </div>
</div>

<!-- Modal Lupa Kata Laluan -->
<div id="modalLupaKatalaluan" class="modal fixed inset-0 z-50 flex items-center justify-center bg-gray-900/60 backdrop-blur-sm">
    <div class="modal-content bg-white w-full max-w-md mx-4 rounded-2xl shadow-2xl overflow-hidden relative p-8 text-center">
        <button onclick="closeModal('modalLupaKatalaluan')" class="absolute top-4 right-4 text-gray-400 hover:text-gray-600 bg-gray-100 hover:bg-gray-200 rounded-full w-8 h-8 flex items-center justify-center transition-colors"><i class="fas fa-times"></i></button>
        <div class="w-16 h-16 bg-yellow-100 text-yellow-600 rounded-full flex items-center justify-center mx-auto mb-4"><i class="fas fa-key text-3xl"></i></div>
        <h2 class="text-2xl font-bold text-gray-900 mb-2">Lupa Kata Laluan</h2>
        <p class="text-gray-600 text-sm mb-6">Sila hubungi pentadbir masjid untuk menetapkan semula kata laluan anda.</p>
        <div class="bg-gray-50 p-4 rounded-xl border border-gray-200 text-left mb-6 text-sm text-gray-700">
            <p class="flex items-center gap-2 mb-2"><i class="fas fa-phone text-brand-600"></i> 09-3335 6665</p>
            <p class="flex items-center gap-2"><i class="fas fa-envelope text-brand-600"></i> admin@masjidshuhada.com</p>
        </div>
        <button onclick="closeModal('modalLupaKatalaluan')" class="w-full bg-gray-900 text-white font-medium py-2.5 rounded-lg hover:bg-gray-800 transition-colors">Tutup</button>
    </div>
</div>

<!-- Modal Mengenai Kami -->
<div id="modalMengenai" class="modal fixed inset-0 z-50 flex items-center justify-center bg-gray-900/60 backdrop-blur-sm">
    <div class="modal-content bg-white w-full max-w-2xl mx-4 rounded-2xl shadow-2xl overflow-hidden relative max-h-[90vh] flex flex-col">
        <div class="bg-brand-50 px-6 py-4 border-b border-brand-100 flex justify-between items-center shrink-0">
            <h2 class="text-xl font-bold text-brand-900 flex items-center gap-2"><i class="fas fa-building text-brand-500"></i> Mengenai Kami</h2>
            <button onclick="closeModal('modalMengenai')" class="text-gray-400 hover:text-gray-600"><i class="fas fa-times text-xl"></i></button>
        </div>
        <div class="p-6 overflow-y-auto">
            <div class="prose prose-brand max-w-none text-gray-600 text-sm md:text-base leading-relaxed">
                <p class="mb-4"><strong>Badan Khairat Kematian Felda Bersia</strong> ditubuhkan di bawah pentadbiran Masjid Shuhada sebagai inisiatif kebajikan masyarakat bagi membantu melancarkan urusan pengurusan jenazah ahli kariah dan penduduk Felda Bersia.</p>
                <p class="mb-4">Fokus utama badan ini adalah untuk meringankan beban kewangan, emosi, dan teknikal yang sering dihadapi oleh keluarga atau waris apabila berlaku kematian.</p>
                <div class="bg-brand-50 p-4 rounded-xl mt-6 border border-brand-100">
                    <h4 class="font-bold text-brand-900 mb-2">Peranan Kami:</h4>
                    <ul class="list-disc pl-5 space-y-1">
                        <li>Menguruskan proses pengurusan jenazah dari mandi hingga pengebumian.</li>
                        <li>Menyediakan sumbangan khairat kewangan asas kepada waris.</li>
                        <li>Memupuk semangat ukhuwah dan gotong-royong dalam komuniti.</li>
                    </ul>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Modal Visi & Misi -->
<div id="modalVisiMisi" class="modal fixed inset-0 z-50 flex items-center justify-center bg-gray-900/60 backdrop-blur-sm">
    <div class="modal-content bg-white w-full max-w-2xl mx-4 rounded-2xl shadow-2xl overflow-hidden relative max-h-[90vh] flex flex-col">
        <div class="bg-brand-50 px-6 py-4 border-b border-brand-100 flex justify-between items-center shrink-0">
            <h2 class="text-xl font-bold text-brand-900 flex items-center gap-2"><i class="fas fa-bullseye text-brand-500"></i> Visi & Misi</h2>
            <button onclick="closeModal('modalVisiMisi')" class="text-gray-400 hover:text-gray-600"><i class="fas fa-times text-xl"></i></button>
        </div>
        <div class="p-6 overflow-y-auto">
            <div class="mb-8">
                <div class="flex items-center gap-3 mb-3">
                    <div class="bg-brand-100 text-brand-600 w-10 h-10 rounded-lg flex items-center justify-center"><i class="fas fa-eye"></i></div>
                    <h3 class="text-lg font-bold text-gray-900">Visi</h3>
                </div>
                <p class="text-gray-600 pl-13 italic border-l-4 border-brand-500 pl-4 py-2 bg-gray-50">"Menjadi sebuah badan khairat kematian yang cekap, beramanah dan berteraskan syariat Islam dalam menyantuni kebajikan ahli kariah Felda Bersia."</p>
            </div>
            <div>
                <div class="flex items-center gap-3 mb-3">
                    <div class="bg-blue-100 text-blue-600 w-10 h-10 rounded-lg flex items-center justify-center"><i class="fas fa-flag"></i></div>
                    <h3 class="text-lg font-bold text-gray-900">Misi</h3>
                </div>
                <ul class="space-y-3 text-gray-600 pl-2">
                    <li class="flex items-start gap-3"><i class="fas fa-check-circle text-brand-500 mt-1 shrink-0"></i> Menyediakan perkhidmatan pengurusan jenazah yang lengkap, tersusun dan patuh syariat.</li>
                    <li class="flex items-start gap-3"><i class="fas fa-check-circle text-brand-500 mt-1 shrink-0"></i> Meringankan beban kewangan dan emosi waris ahli yang ditimpa musibah.</li>
                    <li class="flex items-start gap-3"><i class="fas fa-check-circle text-brand-500 mt-1 shrink-0"></i> Mengurus dana khairat dengan telus, berintegriti dan bertanggungjawab.</li>
                </ul>
            </div>
        </div>
    </div>
</div>

<!-- Reusable Simple Alert/Info Modals (Reduced Code Duplication) -->
<!-- These handle smaller content like Payment Info, Membership, System Info -->
<div id="modalInfoBox" class="modal fixed inset-0 z-50 flex items-center justify-center bg-gray-900/60 backdrop-blur-sm">
    <div class="modal-content bg-white w-full max-w-lg mx-4 rounded-2xl shadow-2xl overflow-hidden relative">
        <div class="px-6 py-4 border-b border-gray-100 flex justify-between items-center">
            <h2 id="infoBoxTitle" class="text-xl font-bold text-gray-900">Title</h2>
            <button onclick="closeModal('modalInfoBox')" class="text-gray-400 hover:text-gray-600"><i class="fas fa-times text-xl"></i></button>
        </div>
        <div id="infoBoxContent" class="p-6 text-gray-600 text-sm md:text-base leading-relaxed">
            Content
        </div>
        <div id="infoBoxFooter" class="px-6 py-4 bg-gray-50 border-t border-gray-100 flex justify-end hidden">
            <!-- Optional buttons added via JS -->
        </div>
    </div>
</div>

<!-- Quick QR Modal -->
<div id="modalDermaWakaf" class="modal fixed inset-0 z-50 flex items-center justify-center bg-gray-900/80 backdrop-blur-sm">
    <div class="modal-content relative text-center">
        <button onclick="closeModal('modalDermaWakaf')" class="absolute -top-10 right-0 text-white hover:text-gray-300 text-2xl"><i class="fas fa-times"></i></button>
        <div class="bg-white p-4 rounded-2xl shadow-2xl max-w-sm w-full mx-4">
            <h2 class="text-xl font-bold text-gray-900 mb-2">Tabung Masjid</h2>
            <p class="text-gray-500 text-sm mb-4">Sumbangan Derma & Wakaf</p>
            <div class="aspect-square bg-gray-100 rounded-xl mb-4 flex items-center justify-center border-2 border-dashed border-gray-300 overflow-hidden">
                 <!-- Replace with actual QR image -->
                 <img src="assets/images/Derma_wakaf.png" alt="QR Code" class="w-full h-full object-cover" onerror="this.innerHTML='<i class=\'fas fa-qrcode text-6xl text-gray-400\'></i><p class=\'mt-2 text-sm text-gray-500\'>QR Code Akan Datang</p>'">
            </div>
            <p class="text-xs text-gray-400">Imbas kod QR di atas menggunakan aplikasi perbankan anda (DuitNow/MAE/dll).</p>
        </div>
    </div>
</div>

<!-- ================= CHATBOT TANYA USTAZ ================= -->
<div class="fixed bottom-6 right-6 z-40">
    <button onclick="toggleChatbot()" class="bg-brand-600 hover:bg-brand-700 text-white w-14 h-14 rounded-full shadow-xl flex items-center justify-center transition-transform hover:scale-105 relative group">
        <i class="fas fa-comment-dots text-2xl"></i>
        <span class="absolute -top-1 -right-1 flex h-4 w-4">
            <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-red-400 opacity-75"></span>
            <span class="relative inline-flex rounded-full h-4 w-4 bg-red-500 text-[10px] items-center justify-center font-bold">1</span>
        </span>
    </button>

    <!-- Chat Window -->
    <div id="chatWindow" class="absolute bottom-20 right-0 w-80 sm:w-96 bg-white rounded-2xl shadow-2xl border border-gray-100 overflow-hidden transition-all duration-300 origin-bottom-right scale-0 opacity-0 invisible">
        <!-- Header -->
        <div class="bg-brand-600 p-4 flex items-center justify-between text-white">
            <div class="flex items-center gap-3">
                <div class="w-10 h-10 bg-white rounded-full flex items-center justify-center overflow-hidden border-2 border-white/20">
                    <i class="fas fa-user-tie text-brand-600"></i>
                </div>
                <div>
                    <h3 class="font-bold text-sm">Ustaz Mahmud</h3>
                    <p class="text-xs text-brand-100 flex items-center gap-1"><span class="w-2 h-2 rounded-full bg-green-400"></span> Online</p>
                </div>
            </div>
            <button onclick="toggleChatbot()" class="text-white/80 hover:text-white"><i class="fas fa-times"></i></button>
        </div>
        
        <!-- Chat Area -->
        <div id="chatMessages" class="h-80 p-4 overflow-y-auto bg-gray-50 flex flex-col gap-4">
            <div class="flex gap-2 max-w-[85%]">
                <div class="w-6 h-6 rounded-full bg-brand-100 flex items-center justify-center shrink-0 mt-1"><i class="fas fa-robot text-xs text-brand-600"></i></div>
                <div class="bg-white p-3 rounded-2xl rounded-tl-none shadow-sm text-sm text-gray-700 border border-gray-100">
                    Assalamualaikum. Saya pembantu maya e-Khairat. Ada apa-apa yang boleh saya bantu mengenai pendaftaran atau khairat kematian?
                </div>
            </div>
        </div>
        
        <!-- Quick Actions -->
        <div class="px-4 py-2 bg-white border-t border-gray-100 flex gap-2 overflow-x-auto no-scrollbar">
            <button onclick="sendQuickMessage('Syarat Keahlian?')" class="whitespace-nowrap px-3 py-1 bg-brand-50 text-brand-700 rounded-full text-xs hover:bg-brand-100 border border-brand-200 transition-colors">Syarat Keahlian?</button>
            <button onclick="sendQuickMessage('Berapa Yuran?')" class="whitespace-nowrap px-3 py-1 bg-brand-50 text-brand-700 rounded-full text-xs hover:bg-brand-100 border border-brand-200 transition-colors">Berapa Yuran?</button>
        </div>

        <!-- Input Box -->
        <div class="p-3 bg-white border-t border-gray-100 flex gap-2">
            <input type="text" id="chatInput" placeholder="Tulis mesej..." class="flex-1 px-4 py-2 bg-gray-100 rounded-full text-sm outline-none focus:ring-2 focus:ring-brand-500 transition-shadow" onkeypress="if(event.key === 'Enter') handleChatSubmit()">
            <button onclick="handleChatSubmit()" class="w-10 h-10 bg-brand-600 hover:bg-brand-700 text-white rounded-full flex items-center justify-center shrink-0 transition-colors">
                <i class="fas fa-paper-plane text-sm"></i>
            </button>
        </div>
    </div>
</div>

<script>
    // Show login modal if redirected back with error
    <?php if($login_modal_open): ?>
        document.addEventListener("DOMContentLoaded", () => openModal('modalLogin'));
    <?php endif; ?>

    // Mobile Menu Toggle
    function toggleMobileMenu() {
        const menu = document.getElementById('mobileMenu');
        menu.classList.toggle('hidden');
    }

    // Prevent default anchor behavior for empty hashes to avoid page jumping
    document.addEventListener('click', function(e) {
        const target = e.target.closest('a');
        if (target && target.getAttribute('href') === '#' && target.hasAttribute('onclick')) {
            e.preventDefault();
        }
    });

    // Modal Logic
    const modals = ['modalLogin', 'modalLupaKatalaluan', 'modalMengenai', 'modalVisiMisi', 'modalInfoBox', 'modalDermaWakaf'];

    function openModal(id) {
        // Close all OTHER modals first
        modals.forEach(m => {
            if (m !== id) {
                const el = document.getElementById(m);
                if(el && el.classList.contains('active')) {
                    el.classList.remove('active');
                    setTimeout(() => {
                        // Only hide if it hasn't been quickly reopened
                        if (!el.classList.contains('active')) {
                            el.style.display = 'none';
                        }
                    }, 300); // Wait for transition
                }
            }
        });
        
        const modal = document.getElementById(id);
        if(modal) {
            modal.style.display = 'flex';
            // slight delay to allow display:flex to apply before adding opacity class
            setTimeout(() => modal.classList.add('active'), 10);
            document.body.style.overflow = 'hidden';
        }
    }

    function closeModal(id) {
        const modal = document.getElementById(id);
        if(modal) {
            modal.classList.remove('active');
            setTimeout(() => {
                modal.style.display = 'none';
                document.body.style.overflow = '';
            }, 300);
        }
    }

    // Close on outside click
    window.onclick = function(event) {
        modals.forEach(m => {
            const modal = document.getElementById(m);
            if(event.target == modal && modal.classList.contains('active')) {
                closeModal(m);
            }
        });
    }

    // Info Box Reusable Function
    function showInfoBox(title, contentHTML) {
        document.getElementById('infoBoxTitle').innerText = title;
        document.getElementById('infoBoxContent').innerHTML = contentHTML;
        openModal('modalInfoBox');
    }

    // Wiring up simple informational modals to InfoBox
    const infoContent = {
        modalAktiviti: {
            title: "Aktiviti & Program",
            content: `
                <div class="space-y-4">
                    <div class="bg-gray-50 p-4 rounded-lg border border-gray-200">
                        <h4 class="font-bold text-gray-900"><i class="fas fa-users text-brand-500 mr-2"></i>Mesyuarat Berkala</h4>
                        <p class="text-sm text-gray-600 mt-1">Setiap hujung bulan bagi membincangkan hal ehwal pengurusan dan kebajikan ahli.</p>
                    </div>
                    <div class="bg-gray-50 p-4 rounded-lg border border-gray-200">
                        <h4 class="font-bold text-gray-900"><i class="fas fa-hands-helping text-brand-500 mr-2"></i>Gotong-Royong Perdana</h4>
                        <p class="text-sm text-gray-600 mt-1">Minggu kedua setiap bulan (Jumaat, 5:30 ptg) bertempat di Kawasan Perkuburan Felda Bersia.</p>
                    </div>
                </div>
            `
        },
        modalOrganisasi: {
            title: "Carta Organisasi",
            content: `
                <div class="text-center">
                    <p class="mb-4">Jawatankuasa Badan Khairat Kematian Masjid Shuhada Sesi 2024-2025.</p>
                    <div class="grid grid-cols-1 gap-3 text-sm">
                        <div class="bg-gray-50 p-3 rounded border"><strong class="block text-brand-700">Pengerusi</strong> En Mohd Ameyroll Haneyzal</div>
                        <div class="bg-gray-50 p-3 rounded border"><strong class="block text-brand-700">Setiausaha</strong> En Khalid bin Mohd Yusof</div>
                        <div class="bg-gray-50 p-3 rounded border"><strong class="block text-brand-700">Bendahari</strong> Hj Mohd Nizam bin Hj Abdullah</div>
                    </div>
                </div>
            `
        },
        modalKeahlian: {
            title: "Syarat Keahlian",
            content: `
                <ul class="list-disc pl-5 space-y-2 mb-4">
                    <li>Beragama Islam dan bermastautin/berkaitan dengan Felda Bersia.</li>
                    <li>Berumur <strong>18 hingga 60 tahun</strong> ketika pendaftaran.</li>
                    <li>Bayaran pendaftaran RM20 dan Yuran Tahunan RM120.</li>
                </ul>
                <a href="daftar.php" class="inline-block bg-brand-600 text-white px-4 py-2 rounded text-sm hover:bg-brand-700 transition">Daftar Sekarang</a>
            `
        },
        modalBayaran: {
            title: "Pembayaran Yuran",
            content: `
                <p class="mb-3">Yuran boleh dijelaskan melalui kaedah berikut:</p>
                <ul class="list-disc pl-5 space-y-2">
                    <li>Pemindahan Bank (Bank Transfer / DuitNow)</li>
                    <li>Bayaran Tunai di pejabat pengurusan masjid.</li>
                </ul>
                <p class="mt-4 text-xs text-gray-500 italic">*Pembayaran Online Gateway sedang dalam pembinaan.</p>
            `
        },
        modalTuntutan: {
            title: "Tuntutan Khairat",
            content: `
                <p class="mb-2">Dokumen yang diperlukan semasa tuntutan:</p>
                <ul class="list-disc pl-5 space-y-1 mb-4 text-sm">
                    <li>Salinan Sijil Kematian</li>
                    <li>Salinan Kad Pengenalan Si Mati</li>
                    <li>Salinan Kad Pengenalan Waris</li>
                    <li>Borang Tuntutan (disediakan di pejabat)</li>
                </ul>
                <div class="bg-brand-50 text-brand-800 p-3 rounded-lg border border-brand-100 font-medium text-center">
                    Jumlah Bantuan: RM 3,000.00
                </div>
            `
        },
        modalHubungiKami: {
            title: "Hubungi Kami",
            content: `
                <div class="space-y-4 text-sm">
                    <p><strong>Alamat:</strong><br>Masjid Shuhada, Felda Bersia, Jalan Merbuk, 33320 Gerik, Perak.</p>
                    <p><strong>Telefon:</strong> 09-3335 6665</p>
                    <p><strong>Emel:</strong> ekhairat@masjidshuhada.com</p>
                    <div class="bg-gray-50 p-3 rounded mt-4">
                        <strong>Waktu Operasi Pejabat:</strong><br>Isnin - Jumaat (8:00 Pagi - 5:00 Petang)
                    </div>
                </div>
            `
        },
        modalLaporan: {
            title: "Semakan Rekod",
            content: `
                 <p class="mb-4">Ahli berdaftar boleh menyemak rekod yuran, status tanggungan dan mencetak sijil keahlian melalui Portal Ahli.</p>
                 <button onclick="closeModal('modalInfoBox'); openModal('modalLogin')" class="bg-gray-900 text-white px-4 py-2 rounded text-sm hover:bg-gray-800 w-full transition">Log Masuk Portal</button>
            `
        },
        modalSistemEkhairat: {
            title: "Sistem e-Khairat",
            content: `
                <p class="mb-3">Sistem e-Khairat adalah inisiatif digitalisasi Masjid Shuhada bagi merekod data, mengurus pembayaran yuran, dan mempercepatkan proses bantuan kepada waris.</p>
                <p>Platform ini menjamin ketelusan data, mengurangkan kesilapan manusia, dan memastikan kebajikan ahli sentiasa terjaga secara efisien.</p>
            `
        },
        modalManualPendaftaran: {
            title: "Manual Pendaftaran",
            content: `
                <div class="text-center py-6">
                    <i class="fas fa-file-pdf text-4xl text-red-500 mb-4"></i>
                    <p class="mb-4">Muat turun manual panduan PDF untuk cara mendaftar keahlian baru secara terperinci.</p>
                    <a href="#" class="inline-block bg-red-600 text-white px-4 py-2 rounded text-sm hover:bg-red-700 transition">Muat Turun PDF (Contoh)</a>
                </div>
            `
        },
        modalManualTuntutan: {
            title: "Manual Tuntutan",
            content: `
                <div class="text-center py-6">
                    <i class="fas fa-file-pdf text-4xl text-red-500 mb-4"></i>
                    <p class="mb-4">Muat turun manual panduan PDF untuk proses tuntutan bantuan khairat kematian.</p>
                    <a href="#" class="inline-block bg-red-600 text-white px-4 py-2 rounded text-sm hover:bg-red-700 transition">Muat Turun PDF (Contoh)</a>
                </div>
            `
        }
    };

    // Override original hardcoded openModal for specific buttons to use the dynamic infoBox
    const originalOpenModal = openModal;
    window.openModal = function(id) {
        if(infoContent[id]) {
            showInfoBox(infoContent[id].title, infoContent[id].content);
        } else {
            originalOpenModal(id);
        }
    }

    // Login Form logic
    function toggleLoginType() {
        const type = document.getElementById('roleSelect').value;
        const label = document.getElementById('labelIdentifier');
        const input = document.getElementById('inputIdentifier');
        const icon = document.getElementById('iconIdentifier');

        input.value = '';

        if(type === 'admin') {
            label.innerText = 'Emel Pentadbir';
            input.placeholder = 'admin@ekhairat.com';
            input.type = 'email';
            icon.className = 'fas fa-envelope';
        } else {
            label.innerText = 'No. Kad Pengenalan';
            input.placeholder = '900101-08-1234';
            input.type = 'text';
            icon.className = 'fas fa-id-card';
        }
    }

    function togglePassword(inputId, iconId) {
        const input = document.getElementById(inputId);
        const icon = document.getElementById(iconId);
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

    // Basic Chatbot logic
    let chatOpen = false;
    function toggleChatbot() {
        const window = document.getElementById('chatWindow');
        if(!chatOpen) {
            window.classList.remove('scale-0', 'opacity-0', 'invisible');
            window.classList.add('scale-100', 'opacity-100', 'visible');
            chatOpen = true;
        } else {
            window.classList.remove('scale-100', 'opacity-100', 'visible');
            window.classList.add('scale-0', 'opacity-0', 'invisible');
            chatOpen = false;
        }
    }

    function sendQuickMessage(text) {
        document.getElementById('chatInput').value = text;
        handleChatSubmit();
    }

    function handleChatSubmit() {
        const input = document.getElementById('chatInput');
        const msg = input.value.trim();
        if(!msg) return;

        const chatBox = document.getElementById('chatMessages');
        
        // Add User MSG
        chatBox.innerHTML += `
            <div class="flex gap-2 max-w-[85%] self-end">
                <div class="bg-brand-600 p-3 rounded-2xl rounded-tr-none shadow-sm text-sm text-white">
                    ${msg}
                </div>
            </div>
        `;
        
        input.value = '';
        chatBox.scrollTop = chatBox.scrollHeight;

        // Simulate Bot Reply
        setTimeout(() => {
            let reply = "Maaf, sistem AI sedang dikemaskini. Sila hubungi pihak pentadbir di talian 09-3335 6665 untuk bantuan lanjut.";
            
            if(msg.toLowerCase().includes("syarat")) {
                reply = "Syarat utama: Beragama Islam, warganegara berumur 18-60 tahun, dan berkaitan dengan Felda Bersia.";
            } else if (msg.toLowerCase().includes("yuran")) {
                reply = "Yuran pendaftaran ialah RM 20 (sekali sahaja) dan Yuran Tahunan ialah RM 120 setiap tahun.";
            } else if (msg.toLowerCase().includes("salam")) {
                 reply = "Waalaikumussalam. Boleh saya bantu?";
            }

            chatBox.innerHTML += `
                <div class="flex gap-2 max-w-[85%]">
                    <div class="w-6 h-6 rounded-full bg-brand-100 flex items-center justify-center shrink-0 mt-1"><i class="fas fa-robot text-xs text-brand-600"></i></div>
                    <div class="bg-white p-3 rounded-2xl rounded-tl-none shadow-sm text-sm text-gray-700 border border-gray-100">
                        ${reply}
                    </div>
                </div>
            `;
            chatBox.scrollTop = chatBox.scrollHeight;
        }, 1000);
    }
</script>

</body>
</html>

