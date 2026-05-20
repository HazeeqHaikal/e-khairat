<?php
session_start();

require_once __DIR__ . '/config.php';

header('Content-Type: application/json');

$action = $_POST['action'] ?? '';

// Action 1: Check IC
if ($action === 'check_ic') {
    $ic = trim($_POST['ic']);
    
    if (!preg_match("/^\d{6}-\d{2}-\d{4}$/", $ic)) {
        echo json_encode(['success' => false, 'message' => 'Format IC tidak sah']);
        exit;
    }
    
    $stmt = $conn->prepare("SELECT id_user, nama, no_kp FROM users WHERE no_kp = ? AND role = 'ahli'");
    $stmt->bind_param("s", $ic);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows > 0) {
        $user = $result->fetch_assoc();
        echo json_encode([
            'success' => true,
            'user_id' => $user['id_user'],
            'nama' => $user['nama'],
            'ic' => $user['no_kp']
        ]);
    } else {
        echo json_encode(['success' => false, 'message' => 'No. Kad Pengenalan tidak dijumpai!']);
    }
    
    $stmt->close();
}

// Action 2: Reset Password
elseif ($action === 'reset_password') {
    $userId = intval($_POST['user_id']);
    $password = $_POST['password'];
    
    $hashedPassword = hash('sha256', $password);
    
    $stmt = $conn->prepare("UPDATE users SET kata_laluan = ? WHERE id_user = ?");
    $stmt->bind_param("si", $hashedPassword, $userId);
    
    if ($stmt->execute()) {
        echo json_encode(['success' => true, 'message' => 'Kata laluan berjaya ditukar!']);
    } else {
        echo json_encode(['success' => false, 'message' => 'Ralat berlaku. Sila cuba lagi.']);
    }
    
    $stmt->close();
}

$conn->close();
?>