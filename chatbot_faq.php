<?php
// chatbot_faq.php
header("Content-Type: application/json");

// Senarai FAQ Khairat Kematian dengan keyword matching yang lebih baik
$faqs = [
    // Definisi & Konsep
    [
        "keywords" => ["apa itu khairat", "apakah khairat", "definisi khairat", "maksud khairat", "pengertian khairat"],
        "answer" => "Persatuan Khairat Kematian Felda Bersia ialah badan kebajikan yang memberi bantuan kewangan kepada ahli atau tanggungan ahli apabila berlaku kematian. 🕌"
    ],
    
    // Keahlian
    [
        "keywords" => ["siapa boleh jadi ahli", "siapa boleh menjadi ahli", "syarat keahlian", "syarat ahli", "kelayakan ahli", "boleh jadi ahli"],
        "answer" => "Penduduk Felda Bersia berumur 18 tahun ke atas serta anak peneroka yang telah berumahtangga, walaupun tinggal di luar kawasan Felda Bersia boleh menjadi ahli. 👥"
    ],
    
    // Pendaftaran
    [
        "keywords" => ["bagaimana cara daftar", "bagaimana cara mendaftar", "cara daftar", "cara mendaftar", "proses pendaftaran", "daftar ahli", "mendaftar ahli"],
        "answer" => "Permohonan boleh dibuat dengan mengisi borang pendaftaran dan menyerahkan kepada setiausaha persatuan. Yuran kemasukan RM20 (sekali sahaja). 📝"
    ],
    
    // Bayaran & Yuran
    [
        "keywords" => ["berapa bayaran", "bayaran ahli", "yuran ahli", "kos keahlian", "yuran bulanan", "yuran kemasukan", "harga ahli"],
        "answer" => "Yuran kemasukan RM20 (sekali sahaja) dan yuran bulanan RM10. Bayaran perlu dibuat secara konsisten untuk layak menerima bantuan. 💰"
    ],
    
    // Tunggakan
    [
        "keywords" => ["tak bayar yuran", "tidak bayar yuran", "tunggakan", "lewat bayar", "tertunggak", "tidak membayar"],
        "answer" => "Ahli yang tidak membayar yuran lebih 3 bulan tidak layak menerima bantuan khairat kematian. Keahlian boleh dibatalkan jika tunggakan berterusan. ⚠️"
    ],
    
    // Penerima Bantuan
    [
        "keywords" => ["siapa layak", "siapa yang layak", "penerima bantuan", "tanggungan", "ahli keluarga", "terima bantuan"],
        "answer" => "Ahli, isteri pertama, ibu bapa, ibu bapa mertua, anak kandung/angkat/tiri berumur bawah 25 tahun (kecuali OKU), dan musafir yang meninggal di rumah ahli layak menerima bantuan. 👨‍👩‍👧‍👦"
    ],
    
    // Jumlah Bantuan
    [
        "keywords" => ["berapa jumlah bantuan", "jumlah bantuan", "bantuan berapa", "wang bantuan", "rm berapa", "jumlah wang"],
        "answer" => "RM1,000 bagi si mati yang mempunyai IC, RM500 tanpa IC atau kanak-kanak, dan RM250 bagi kes keguguran 5–9 bulan. 💵"
    ],
    
    // Waris Sambung
    [
        "keywords" => ["waris sambung", "sambung keahlian", "teruskan keahlian", "ahli meninggal", "ganti ahli"],
        "answer" => "Ya, isteri atau anak boleh menyambung keahlian ahli yang meninggal dunia dengan membayar yuran seperti biasa. ✅"
    ],
    
    // Hukum Islam
    [
        "keywords" => ["hukum islam", "dibenarkan islam", "halal haram", "pandangan islam", "menurut islam", "syariat islam"],
        "answer" => "Ya, ia dibenarkan kerana termasuk dalam amalan kebajikan (ta'awun) seperti dianjurkan dalam Surah Al-Ma'idah ayat 2: 'Dan tolong-menolonglah kamu dalam (mengerjakan) kebajikan dan takwa.' ☪️"
    ],
    
    // Sedekah vs Insurans
    [
        "keywords" => ["sedekah atau insurans", "insurans atau sedekah", "jenis apa", "tabarru", "riba", "insurans"],
        "answer" => "Ia adalah sedekah kebajikan (tabarru'), bukan insurans komersial. Tiada unsur riba, gharar (ketidakpastian) atau maisir (pertaruhan). Wang dikumpul secara sukarela untuk membantu sesama. 🤲"
    ],
    
    // Pengurusan
    [
        "keywords" => ["siapa urus", "pengurusan", "jawatankuasa", "pentadbir", "pengurus persatuan"],
        "answer" => "Persatuan dikendalikan oleh Jawatankuasa Tadbir yang terdiri daripada Pengerusi, Setiausaha, Bendahari, AJK dan Pemeriksa Kira-kira yang dipilih dalam Mesyuarat Agung. 👔"
    ],
    
    // Mesyuarat Agung
    [
        "keywords" => ["mesyuarat agung", "agm", "bila mesyuarat", "tarikh mesyuarat", "meeting tahunan"],
        "answer" => "Mesyuarat Agung Tahunan diadakan sekali setahun, tidak lewat daripada bulan Februari setiap tahun. Semua ahli dijemput hadir. 📅"
    ],
    
    // Lokasi & Hubungi
    [
        "keywords" => ["pejabat", "lokasi", "alamat", "di mana", "hubungi", "telefon", "nombor telefon", "contact"],
        "answer" => "Pejabat Masjid Shuhada Felda Bersia, 33320 Gerik, Perak Darul Ridzuan. Anda boleh menghubungi kami di telefon 011-20727624 atau 014-3079047. 📍"
    ],
    
    // Pahala
    [
        "keywords" => ["pahala", "ganjaran", "sedekah jariah", "dapat pahala", "berkat"],
        "answer" => "Ya, insya-Allah. Sumbangan khairat termasuk dalam sedekah jariah kerana membantu mengurus jenazah dan meringankan beban waris. Pahalanya berterusan selagi persatuan beroperasi. 🌟"
    ]
];

// Dapatkan mesej pengguna
$input = strtolower(trim($_POST['message'] ?? ''));

// Buang tanda baca dan normalize
$input = preg_replace('/[^\p{L}\p{N}\s]/u', '', $input);

$response = "Maaf, saya tidak pasti tentang itu. Sila cuba soalan lain seperti:<br><br>• 'Apakah khairat kematian?'<br>• 'Berapa bayaran ahli?'<br>• 'Siapa layak terima bantuan?'<br>• 'Adakah dibenarkan dalam Islam?'<br><br>Atau anda boleh memilih soalan daripada senarai di bawah. 💬";

$foundMatch = false;
$bestMatch = null;
$highestScore = 0;

// Cari jawapan dengan scoring system
foreach ($faqs as $faq) {
    $score = 0;
    
    foreach ($faq['keywords'] as $keyword) {
        // Exact match - highest score
        if (strpos($input, $keyword) !== false) {
            $score += 10;
        }
        
        // Partial word match - medium score
        $words = explode(' ', $keyword);
        foreach ($words as $word) {
            if (strlen($word) > 3 && strpos($input, $word) !== false) {
                $score += 3;
            }
        }
    }
    
    // Update best match if current score is higher
    if ($score > $highestScore) {
        $highestScore = $score;
        $bestMatch = $faq['answer'];
        $foundMatch = true;
    }
}

// Jika ada match dengan confidence score > 5
if ($foundMatch && $highestScore >= 5) {
    $response = $bestMatch;
}

// Special handling untuk salam
if (preg_match('/(assalamualaikum|salam|السلام)/i', $_POST['message'] ?? '')) {
    $response = "وعليكم السلام ورحمة الله وبركاته<br><br>Selamat datang! Bagaimanakah saya boleh membantu anda pada hari ini? 🕌";
}

// Special handling untuk terima kasih
if (preg_match('/(terima kasih|thank|syukur|thanks)/i', $_POST['message'] ?? '')) {
    $response = "Sama-sama! Jika ada sebarang pertanyaan lain, jangan segan untuk bertanya. Saya sentiasa bersedia membantu. Semoga hari anda diberkati! 🤲";
}

echo json_encode([
    "reply" => $response,
    "confidence" => $highestScore,
    "debug" => false // Set true untuk debug
]);
exit;
?>