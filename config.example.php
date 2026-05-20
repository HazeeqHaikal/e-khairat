<?php
// ─────────────────────────────────────────────────────────────
// Database Configuration — TEMPLATE
// Copy this file to config.php and fill in your credentials.
// config.php is gitignored and must NEVER be committed.
// ─────────────────────────────────────────────────────────────

define('DB_HOST', 'localhost');       // e.g. localhost or 127.0.0.1
define('DB_USER', 'root');            // your MySQL username
define('DB_PASS', 'your_password');   // your MySQL password
define('DB_NAME', 'khairat');         // database name

$conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);

if ($conn->connect_error) {
    die("Sambungan ke pangkalan data gagal: " . $conn->connect_error);
}
