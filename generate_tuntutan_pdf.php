<?php
session_start();
if (!isset($_SESSION['id']) || ($_SESSION['role'] != "ahli" && $_SESSION['role'] != "admin")) {
    header("Location: index.php");
    exit;
}

require_once __DIR__ . '/config.php'; 
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

$id_tuntutan = isset($_GET['id']) ? intval($_GET['id']) : 0;
$id_user = $_SESSION['id'];

// ============================================
// QUERY: Fetch ALL columns including kategori_bantuan, sebab_kematian, surat_kematian, bank info
// ============================================
if ($_SESSION['role'] == "ahli") {
    $query = $conn->prepare("SELECT t.*, u.nama as nama_ahli, u.no_kp as no_kp_ahli 
                            FROM tuntutan t 
                            JOIN users u ON t.id_user = u.id_user 
                            WHERE t.id_tuntutan = ? AND t.id_user = ?");
    $query->bind_param("ii", $id_tuntutan, $id_user);
} else {
    $query = $conn->prepare("SELECT t.*, u.nama as nama_ahli, u.no_kp as no_kp_ahli 
                            FROM tuntutan t 
                            JOIN users u ON t.id_user = u.id_user 
                            WHERE t.id_tuntutan = ?");
    $query->bind_param("i", $id_tuntutan);
}

$query->execute();
$result = $query->get_result();

if ($result->num_rows == 0) {
    die("Rekod tidak ditemui atau anda tidak mempunyai akses.");
}

$tuntutan = $result->fetch_assoc();
$query->close();
$conn->close();

// Format dates
$tarikh_kematian = date('d/m/Y', strtotime($tuntutan['tarikh_kematian']));
$tarikh_mohon = date('d/m/Y H:i', strtotime($tuntutan['tarikh_mohon']));
$jumlah_format = number_format($tuntutan['jumlah_tuntutan'], 2);

// Kategori label
$kategori_label = '';
switch($tuntutan['kategori_bantuan'] ?? '') {
    case 'dewasa':    $kategori_label = 'Dewasa'; break;
    case 'kanak':     $kategori_label = 'Kanak-kanak'; break;
    case 'keguguran': $kategori_label = 'Keguguran (5-9 bulan)'; break;
    default:          $kategori_label = $tuntutan['kategori_bantuan'] ?? 'Tidak Dinyatakan';
}

// Surat kematian exists?
$has_surat = !empty($tuntutan['surat_kematian']) && file_exists($tuntutan['surat_kematian']);

// Determine if Kemaskini button should show:
// - role = ahli AND status = pending OR ditolak
$show_kemaskini = ($_SESSION['role'] == 'ahli' && in_array($tuntutan['status'], ['pending', 'ditolak']));
?>
<!DOCTYPE html>
<html lang="ms">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Lihat Permohonan Tuntutan - TUNT-<?php echo $tuntutan['id_tuntutan']; ?></title>
    <style>
        /* ============ BASE ============ */
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            margin: 0;
            padding: 20px;
            background: #e9ecef;
            color: #343a40;
        }
        .container {
            max-width: 1000px;
            margin: 0 auto;
            background: white;
            padding: 30px;
            border-radius: 12px;
            box-shadow: 0 4px 12px rgba(0,0,0,0.1);
        }

        /* ============ HEADER ============ */
        .header {
            text-align: center;
            margin-bottom: 40px;
            border-bottom: 3px solid #007bff;
            padding-bottom: 20px;
        }
        .logo-container {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding-top: 10px;
        }
        .logo { width: 80px; height: auto; margin-right: 20px; }
        .title-group { flex-grow: 1; text-align: center; }
        .title { font-size: 28px; color: #007bff; font-weight: 700; margin: 0; line-height: 1.2; }
        .subtitle { color: #6c757d; font-size: 14px; margin-top: 5px; }
        .header .space-filler { width: 80px; margin-left: 20px; }

        /* ============ SECTIONS ============ */
        .section {
            margin: 25px 0;
            padding: 20px;
            background: #f8f9fa;
            border-radius: 8px;
            border-left: 5px solid #28a745;
            box-shadow: 0 2px 4px rgba(0,0,0,0.05);
        }
        .section-title {
            font-size: 19px;
            color: #28a745;
            margin-bottom: 15px;
            font-weight: bold;
            padding-bottom: 5px;
            border-bottom: 1px dashed #ced4da;
        }

        /* ============ INFO GRID ============ */
        .info-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 20px;
        }
        @media (max-width: 600px) { .info-grid { grid-template-columns: 1fr; } }

        .info-item { margin-bottom: 0; }
        .info-label { color: #495057; font-weight: 600; margin-bottom: 4px; font-size: 14px; }
        .info-value {
            padding: 10px;
            background: white;
            border-radius: 6px;
            border: 1px solid #dee2e6;
            font-size: 15px;
            word-wrap: break-word;
            min-height: 20px;
            display: flex;
            align-items: center;
        }
        .info-item.full-width { grid-column: 1 / -1; }

        /* ============ STATUS BADGES ============ */
        .status-badge { padding: 5px 10px; border-radius: 5px; font-weight: bold; display: inline-block; }
        .status-pending    { background-color: #ffc107; color: #343a40; }
        .status-diluluskan { background-color: #28a745; color: white; }
        .status-ditolak    { background-color: #dc3545; color: white; }

        /* ============ AMOUNT BOX ============ */
        .amount-box {
            color: white;
            padding: 25px;
            border-radius: 10px;
            text-align: center;
            margin: 30px 0;
            font-size: 30px;
            font-weight: 800;
            position: relative;
            overflow: hidden;
        }
        .amount-box::before {
            content: '';
            position: absolute;
            top: -50%; left: -50%;
            width: 200%; height: 200%;
            background: radial-gradient(circle, rgba(255,255,255,0.1) 0%, transparent 70%);
            animation: rotate 20s linear infinite;
        }
        @keyframes rotate { 0%{transform:rotate(0deg)} 100%{transform:rotate(360deg)} }
        .amount-box > * { position: relative; z-index: 1; }

        .amount-box.amount-pending  { background: linear-gradient(135deg,#28a745,#20c997); box-shadow:0 6px 20px rgba(40,167,69,0.4); border:3px solid #1e7e34; }
        .amount-box.amount-approved { background: linear-gradient(135deg,#007bff,#0056b3); box-shadow:0 6px 20px rgba(0,123,255,0.4); border:3px solid #004085; }
        .amount-box.amount-rejected { background: linear-gradient(135deg,#dc3545,#c82333); box-shadow:0 6px 20px rgba(220,53,69,0.4); border:3px solid #bd2130; }

        .amount-box:hover { transform: translateY(-3px); }

        /* ============ STATUS NOTES ============ */
        .status-note { padding:15px 20px; border-radius:8px; margin:20px 0; text-align:center; font-size:16px; border-left:5px solid; }
        .status-note p { margin: 0; }
        .status-note-pending  { background:#d1f4e0; color:#155724; border-color:#28a745; }
        .status-note-approved { background:#d1ecf1; color:#004085; border-color:#007bff; }
        .status-note-rejected { background:#f8d7da; color:#721c24; border-color:#dc3545; }

        /* ============ CATATAN ============ */
        .catatan-value { padding:15px; background:white; border-radius:6px; border:1px solid #dee2e6; white-space:pre-wrap; }

        /* ============ SURAT KEMATIAN PREVIEW ============ */
        .surat-preview-box {
            margin-top: 12px;
            border: 2px solid #28a745;
            border-radius: 8px;
            overflow: hidden;
            background: #fff;
        }
        .surat-preview-header {
            background: #28a745;
            color: white;
            padding: 10px 16px;
            font-weight: 600;
            font-size: 14px;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }
        .surat-preview-header a {
            color: white;
            font-size: 13px;
            text-decoration: underline;
        }
        .surat-preview-body {
            padding: 15px;
            text-align: center;
        }
        .surat-preview-body img {
            max-width: 100%;
            max-height: 350px;
            border-radius: 6px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
        }
        .surat-preview-body embed {
            width: 100%;
            height: 300px;
            border-radius: 6px;
        }
        .surat-no-file {
            color: #dc3545;
            font-style: italic;
            font-size: 14px;
            padding: 10px 0;
        }

        /* ============ BUTTONS ============ */
        .buttons { text-align: center; margin: 40px 0 20px; }
        .btn {
            padding: 12px 25px;
            margin: 0 8px 8px;
            border: none;
            border-radius: 6px;
            cursor: pointer;
            text-decoration: none;
            display: inline-block;
            font-weight: 600;
            font-size: 15px;
            transition: background-color 0.3s, transform 0.2s;
        }
        .btn:hover { transform: translateY(-2px); }

        .btn-print  { background:#6c757d; color:white; }
        .btn-print:hover  { background:#5a6268; }
        .btn-back   { background:#007bff; color:white; }
        .btn-back:hover   { background:#0056b3; }

        /* KEMASKINI BUTTON */
        .btn-kemaskini {
            background: linear-gradient(135deg, #f59e0b, #d97706);
            color: white;
            box-shadow: 0 4px 12px rgba(245,158,11,0.4);
        }
        .btn-kemaskini:hover {
            background: linear-gradient(135deg, #d97706, #b45309);
            box-shadow: 0 6px 18px rgba(245,158,11,0.5);
        }

        /* ============ FOOTER ============ */
        .footer { text-align:center; margin-top:40px; color:#6c757d; font-size:12px; padding-top:15px; border-top:1px solid #dee2e6; }

        /* ============ PRINT ============ */
        @media print {
            body { background:white; padding:0; }
            .container { box-shadow:none; padding:0; }
            .buttons, .footer div:last-child { display:none; }
            .header { border-bottom:3px solid #000; }
            .section { border:1px solid #dee2e6; border-left:5px solid #28a745; page-break-inside:avoid; }
            .info-value { border:1px solid #ccc; }
            .amount-box::before { display:none; }
            .surat-preview-box { page-break-inside: avoid; }
        }
    </style>
</head>
<body>
<div class="container">

    <!-- ========== HEADER ========== -->
    <div class="header">
        <div class="logo-container">
            <img src="assets/images/logo masjid.png" alt="Logo Masjid" class="logo">
            <div class="title-group">
                <div class="title">MAKLUMAT PERMOHONAN TUNTUTAN KHAIRAT</div>
                <div class="subtitle">E-KHAIRAT MASJID SHUHADA | No. Rujukan: TUNT-<?php echo $tuntutan['id_tuntutan']; ?></div>
            </div>
            <div class="space-filler"></div>
        </div>
    </div>

    <!-- ========== 1. MAKLUMAT LAPORAN ========== -->
    <div class="section">
        <div class="section-title">📝 MAKLUMAT LAPORAN</div>
        <div class="info-grid">
            <div class="info-item">
                <div class="info-label">No. Rujukan</div>
                <div class="info-value">TUNT-<?php echo $tuntutan['id_tuntutan']; ?></div>
            </div>
            <div class="info-item">
                <div class="info-label">Tarikh Laporan Dijana</div>
                <div class="info-value"><?php echo date('d/m/Y H:i:s'); ?></div>
            </div>
            <div class="info-item">
                <div class="info-label">Status Permohonan</div>
                <div class="info-value">
                    <?php 
                    $status_class = $tuntutan['status'] == 'diluluskan' ? 'status-diluluskan' : 
                                    ($tuntutan['status'] == 'ditolak' ? 'status-ditolak' : 'status-pending');
                    $status_text  = $tuntutan['status'] == 'pending' ? 'Dalam Proses Semakan' : 
                                    ($tuntutan['status'] == 'diluluskan' ? 'Diluluskan' : 'Ditolak');
                    ?>
                    <span class="status-badge <?php echo $status_class; ?>">
                        <?php echo $status_text; ?>
                    </span>
                </div>
            </div>
            <div class="info-item">
                <div class="info-label">Tarikh Permohonan Dihantar</div>
                <div class="info-value"><?php echo $tarikh_mohon; ?></div>
            </div>
        </div>
    </div>

    <!-- ========== 2. KATEGORI BANTUAN ========== -->
    <div class="section">
        <div class="section-title">📋 KATEGORI BANTUAN</div>
        <div class="info-grid">
            <div class="info-item">
                <div class="info-label">Kategori</div>
                <div class="info-value"><strong><?php echo htmlspecialchars($kategori_label); ?></strong></div>
            </div>
            <div class="info-item">
                <div class="info-label">Jumlah Bantuan</div>
                <div class="info-value"><strong style="color:#28a745; font-size:18px;">RM <?php echo $jumlah_format; ?></strong></div>
            </div>
        </div>
    </div>

    <!-- ========== 3. MAKLUMAT AHLI PEMOHON ========== -->
    <div class="section">
        <div class="section-title">👤 MAKLUMAT AHLI PEMOHON</div>
        <div class="info-grid">
            <div class="info-item">
                <div class="info-label">Nama Ahli</div>
                <div class="info-value"><?php echo htmlspecialchars($tuntutan['nama_ahli']); ?></div>
            </div>
            <div class="info-item">
                <div class="info-label">ID Ahli</div>
                <div class="info-value">AH<?php echo str_pad($tuntutan['id_user'], 4, '0', STR_PAD_LEFT); ?></div>
            </div>
            <div class="info-item">
                <div class="info-label">No. Kad Pengenalan Ahli</div>
                <div class="info-value"><?php echo htmlspecialchars($tuntutan['no_kp_ahli'] ?? 'Tiada'); ?></div>
            </div>
            <div class="info-item">
                <div class="info-label" style="height:0;"></div>
                <div class="info-value" style="border:none; background:#f8f9fa;"></div>
            </div>
        </div>
    </div>

    <!-- ========== 4. MAKLUMAT SI MATI ========== -->
    <div class="section">
        <div class="section-title">☠️ MAKLUMAT SI MATI</div>
        <div class="info-grid">
            <div class="info-item">
                <div class="info-label">Nama Penuh</div>
                <div class="info-value"><?php echo htmlspecialchars($tuntutan['nama_si_mati']); ?></div>
            </div>
            <div class="info-item">
                <div class="info-label">No. Kad Pengenalan</div>
                <div class="info-value"><?php echo htmlspecialchars($tuntutan['no_kp_si_mati']); ?></div>
            </div>
            <div class="info-item">
                <div class="info-label">Tarikh Kematian</div>
                <div class="info-value"><?php echo $tarikh_kematian; ?></div>
            </div>
            <div class="info-item">
                <div class="info-label">Sebab Kematian</div>
                <div class="info-value"><?php echo htmlspecialchars($tuntutan['sebab_kematian'] ?? 'Tidak Dinyatakan'); ?></div>
            </div>
        </div>
    </div>

    <!-- ========== 5. MAKLUMAT WARIS ========== -->
    <div class="section">
        <div class="section-title">👨‍👩‍👧 MAKLUMAT WARIS</div>
        <div class="info-grid">
            <div class="info-item">
                <div class="info-label">Nama Waris</div>
                <div class="info-value"><?php echo htmlspecialchars($tuntutan['nama_waris']); ?></div>
            </div>
            <div class="info-item">
                <div class="info-label">Hubungan dengan Si Mati</div>
                <div class="info-value"><?php echo htmlspecialchars($tuntutan['hubungan']); ?></div>
            </div>
            <div class="info-item">
                <div class="info-label">No. Kad Pengenalan Waris</div>
                <div class="info-value"><?php echo htmlspecialchars($tuntutan['no_kp_waris'] ?? 'Tiada'); ?></div>
            </div>
            <div class="info-item">
                <div class="info-label">No. Telefon Waris</div>
                <div class="info-value"><?php echo htmlspecialchars($tuntutan['no_telefon_waris']); ?></div>
            </div>
        </div>
    </div>

    <!-- ========== 6. MAKLUMAT BANK UNTUK BAYARAN ========== -->
    <div class="section">
        <div class="section-title">🏦 MAKLUMAT BANK UNTUK BAYARAN</div>
        <div class="info-grid">
            <div class="info-item">
                <div class="info-label">Nama Bank</div>
                <div class="info-value"><?php echo htmlspecialchars($tuntutan['nama_bank'] ?? 'Tiada'); ?></div>
            </div>
            <div class="info-item">
                <div class="info-label">No. Akaun Bank</div>
                <div class="info-value"><?php echo htmlspecialchars($tuntutan['no_akaun_bank'] ?? 'Tiada'); ?></div>
            </div>
        </div>
    </div>

    <!-- ========== 7. SURAT PENGESAHAN KEMATIAN ========== -->
    <div class="section">
        <div class="section-title">📄 SURAT PENGESAHAN KEMATIAN</div>
        <?php if ($has_surat): ?>
            <?php
            $ext = strtolower(pathinfo($tuntutan['surat_kematian'], PATHINFO_EXTENSION));
            $is_pdf = ($ext === 'pdf');
            ?>
            <div class="surat-preview-box">
                <div class="surat-preview-header">
                    <span>📎 <?php echo htmlspecialchars(basename($tuntutan['surat_kematian'])); ?></span>
                    <a href="<?php echo htmlspecialchars($tuntutan['surat_kematian']); ?>" target="_blank">🔗 Buka Dalam Tab Baru</a>
                </div>
                <div class="surat-preview-body">
                    <?php if ($is_pdf): ?>
                        <embed src="<?php echo htmlspecialchars($tuntutan['surat_kematian']); ?>" type="application/pdf" title="Surat Kematian">
                    <?php else: ?>
                        <img src="<?php echo htmlspecialchars($tuntutan['surat_kematian']); ?>" alt="Surat Pengesahan Kematian">
                    <?php endif; ?>
                </div>
            </div>
        <?php else: ?>
            <div class="surat-no-file">⚠️ Surat pengesahan kematian tidak tersedia atau belum dimuat naik.</div>
        <?php endif; ?>
    </div>

    <!-- ========== 8. AMOUNT + STATUS ========== -->
    <?php if ($tuntutan['status'] == 'pending'): ?>
        <div class="amount-box amount-pending">💰 JUMLAH YANG DIMOHON: RM <?php echo $jumlah_format; ?></div>
        <div class="status-note status-note-pending">
            <p>⏳ <strong>Permohonan sedang dalam proses semakan.</strong> Sila tunggu keputusan daripada pihak pentadbir. Anda boleh kemaskini permohonan ini jika diperlukan.</p>
        </div>
    <?php elseif ($tuntutan['status'] == 'diluluskan'): ?>
        <div class="amount-box amount-approved">✅ JUMLAH YANG TELAH DILULUSKAN: RM <?php echo $jumlah_format; ?></div>
        <div class="status-note status-note-approved">
            <p>🎉 <strong>Tahniah! Permohonan anda telah diluluskan.</strong> Bayaran akan diproses dalam masa terdekat.</p>
        </div>
    <?php elseif ($tuntutan['status'] == 'ditolak'): ?>
        <div class="amount-box amount-rejected">❌ PERMOHONAN DITOLAK: RM <?php echo $jumlah_format; ?></div>
        <div class="status-note status-note-rejected">
            <p>😔 <strong>Maaf, permohonan anda telah ditolak.</strong> Sila semak catatan di bawah untuk maklumat lanjut. Anda boleh kemaskini dan hantar semula permohonan.</p>
        </div>
    <?php endif; ?>

    <!-- ========== 9. CATATAN ========== -->
    <?php if (!empty($tuntutan['catatan'])): ?>
    <div class="section">
        <div class="section-title">💬 CATATAN / SEBAB PENOLAKAN</div>
        <div class="catatan-value"><?php echo nl2br(htmlspecialchars($tuntutan['catatan'])); ?></div>
    </div>
    <?php endif; ?>

    <!-- ========== 10. BUTTONS ========== -->
    <div class="buttons">
        <button onclick="window.print()" class="btn btn-print">🖨️ Cetak Laporan</button>

        <?php if ($show_kemaskini): ?>
            <!-- KEMASKINI BUTTON: aktif apabila pending atau ditolak dan user = ahli -->
            <a href="permohonan_tuntutan.php?kemaskini=<?php echo intval($tuntutan['id_tuntutan']); ?>" class="btn btn-kemaskini">
                ✏️ Kemaskini &amp; Hantar Semula
            </a>
        <?php endif; ?>

        <a href="permohonan_tuntutan.php" class="btn btn-back">← Kembali ke Senarai</a>
    </div>

    <!-- ========== FOOTER ========== -->
    <div class="footer">
        <div>Laporan ini dijana secara automatik oleh Sistem e-Khairat Masjid Shuhada.</div>
        <div>Tarikh dan Masa Dijana: <?php echo date('d/m/Y H:i:s'); ?></div>
    </div>
</div>
</body>
</html>