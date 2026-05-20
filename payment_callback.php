<?php
session_start();
if (!isset($_SESSION['id']) || $_SESSION['role'] != "ahli") {
    header("Location: index.php");
    exit;
}

require_once __DIR__ . '/config.php';
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

$status = $_GET['status'] ?? 'unknown';
$transaction_ref = $_GET['ref'] ?? '';
$fpx_ref = $_GET['fpx'] ?? '';
$amount = $_GET['amount'] ?? 0;
$payment_type = $_GET['type'] ?? 'unknown';
$reason = $_GET['reason'] ?? '';

$id_ahli = $_SESSION['id'];

// Update database based on status
if($status === 'success') {
    // Update registration payment
    if($payment_type === 'registration') {
        $conn->query("UPDATE pembayaran SET status_bayaran='Dibayar', keterangan='Yuran Pendaftaran - Bayaran Berjaya - Ref: $transaction_ref' WHERE id_user='$id_ahli' AND jenis_bayaran='Yuran Pendaftaran' AND status_bayaran='Pending' LIMIT 1");
    }
    
    // Update monthly payments
    if($payment_type === 'monthly' || $payment_type === '6month' || $payment_type === '12month') {
        $conn->query("UPDATE bayaran SET status='berjaya' WHERE id_ahli='$id_ahli' AND status='pending'AND payment_code LIKE 'PAY%' ORDER BY id_bayaran DESC LIMIT 20");
    }
}

$conn->close();
?>
<!DOCTYPE html>
<html lang="ms">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $status === 'success' ? 'Bayaran Berjaya' : 'Bayaran Gagal' ?></title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        
        body {
            font-family: 'Poppins', sans-serif;
            background: <?= $status === 'success' ? 'linear-gradient(135deg, #10b981 0%, #059669 100%)' : 'linear-gradient(135deg, #ef4444 0%, #dc2626 100%)' ?>;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }

        .result-container {
            background: white;
            border-radius: 30px;
            max-width: 600px;
            width: 100%;
            padding: 50px;
            text-align: center;
            box-shadow: 0 25px 80px rgba(0,0,0,0.4);
            animation: scaleIn 0.6s cubic-bezier(0.34, 1.56, 0.64, 1);
        }

        @keyframes scaleIn {
            from { transform: scale(0.5) rotate(-5deg); opacity: 0; }
            to { transform: scale(1) rotate(0); opacity: 1; }
        }

        .icon-wrapper {
            width: 150px;
            height: 150px;
            background: <?= $status === 'success' ? 'linear-gradient(135deg, #10b981 0%, #059669 100%)' : 'linear-gradient(135deg, #ef4444 0%, #dc2626 100%)' ?>;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 30px;
            animation: iconPop 0.6s ease 0.3s both;
        }

        @keyframes iconPop {
            0%, 100% { transform: scale(1); }
            50% { transform: scale(1.2); }
        }

        .icon-wrapper i {
            font-size: 5rem;
            color: white;
        }

        h1 {
            font-size: 2.5rem;
            color: <?= $status === 'success' ? '#065f46' : '#991b1b' ?>;
            margin-bottom: 20px;
            font-weight: 900;
        }

        .amount {
            font-size: 3.5rem;
            font-weight: 900;
            color: #d4af37;
            margin: 30px 0;
            text-shadow: 2px 2px 4px rgba(212,175,55,0.3);
        }

        .details {
            background: #f8f9fa;
            padding: 30px;
            border-radius: 16px;
            margin: 30px 0;
            text-align: left;
        }

        .detail-row {
            display: flex;
            justify-content: space-between;
            padding: 12px 0;
            border-bottom: 1px solid #e2e8f0;
        }

        .detail-row:last-child {
            border-bottom: none;
        }

        .btn-home {
            padding: 18px 50px;
            background: linear-gradient(135deg, #2c5f2d 0%, #1e3a5f 100%);
            color: white;
            border: none;
            border-radius: 50px;
            font-weight: 700;
            cursor: pointer;
            font-size: 1.2rem;
            margin-top: 30px;
            transition: all 0.3s;
            display: inline-flex;
            align-items: center;
            gap: 10px;
            text-decoration: none;
        }

        .btn-home:hover {
            transform: translateY(-3px);
            box-shadow: 0 10px 30px rgba(44,95,45,0.4);
        }

        <?php if($status === 'success'): ?>
        /* Confetti */
        .confetti {
            position: fixed;
            width: 10px;
            height: 10px;
            background: #d4af37;
            animation: confetti-fall 3s linear forwards;
        }

        @keyframes confetti-fall {
            to {
                transform: translateY(100vh) rotate(360deg);
                opacity: 0;
            }
        }
        <?php endif; ?>
    </style>
</head>
<body>

<div class="result-container">
    <div class="icon-wrapper">
        <i class="fas fa-<?= $status === 'success' ? 'check' : 'times' ?>"></i>
    </div>

    <?php if($status === 'success'): ?>
        <h1>✅ Bayaran Berjaya!</h1>
        <p style="color: #2d3748; font-size: 1.2rem; margin-bottom: 20px;">
            Terima kasih atas pembayaran anda
        </p>
    <?php else: ?>
        <h1>❌ Bayaran Gagal</h1>
        <p style="color: #2d3748; font-size: 1.2rem; margin-bottom: 20px;">
            Maaf, bayaran anda tidak dapat diproses
        </p>
    <?php endif; ?>

    <div class="amount">RM<?= number_format($amount, 2) ?></div>

    <div class="details">
        <div class="detail-row">
            <strong>Rujukan Transaksi:</strong>
            <span><?= htmlspecialchars($transaction_ref) ?></span>
        </div>
        <div class="detail-row">
            <strong>Rujukan FPX:</strong>
            <span><?= htmlspecialchars($fpx_ref) ?></span>
        </div>
        <div class="detail-row">
            <strong>Tarikh & Masa:</strong>
            <span><?= date('d/m/Y h:i:s A') ?></span>
        </div>
        <div class="detail-row">
            <strong>Status:</strong>
            <span style="color: <?= $status === 'success' ? '#10b981' : '#ef4444' ?>; font-weight: 700;">
                <?= $status === 'success' ? 'BERJAYA' : 'GAGAL' ?>
            </span>
        </div>
        <?php if($reason): ?>
        <div class="detail-row">
            <strong>Sebab:</strong>
            <span style="color: #ef4444;"><?= ucfirst(str_replace('_', ' ', $reason)) ?></span>
        </div>
        <?php endif; ?>
    </div>

    <a href="<?= $status === 'success' ? 'dashboardahli.php' : 'bayar.php' ?>" class="btn-home">
        <i class="fas fa-<?= $status === 'success' ? 'home' : 'arrow-left' ?>"></i>
        <?= $status === 'success' ? 'Kembali ke Dashboard' : 'Cuba Lagi' ?>
    </a>
</div>

<?php if($status === 'success'): ?>
<script>
// Create confetti
const colors = ['#d4af37', '#2c5f2d', '#97be5a', '#1e3a5f', '#10b981'];
for(let i = 0; i < 100; i++) {
    setTimeout(() => {
        const confetti = document.createElement('div');
        confetti.className = 'confetti';
        confetti.style.left = Math.random() * 100 + '%';
        confetti.style.background = colors[Math.floor(Math.random() * colors.length)];
        confetti.style.animationDelay = Math.random() * 2 + 's';
        document.body.appendChild(confetti);
        setTimeout(() => confetti.remove(), 3000);
    }, i * 30);
}
</script>
<?php endif; ?>

</body>
</html>