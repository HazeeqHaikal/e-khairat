<?php
/**
 * SMS & WhatsApp Helper Functions
 * Integration dengan SMS Gateway dan WhatsApp API
 */

require_once __DIR__ . '/config.php';

// Configuration
define('SMS_API_URL', 'https://api.smsgateway.example.com/send'); // Replace with actual SMS gateway
define('SMS_API_KEY', 'your_api_key_here'); // Replace with your API key
define('WHATSAPP_API_URL', 'https://api.whatsapp.example.com/send'); // Replace with actual WhatsApp API
define('WHATSAPP_API_TOKEN', 'your_token_here'); // Replace with your token

/**
 * Send SMS
 * @param string $phone_number - Format: 0123456789 or 60123456789
 * @param string $message - SMS message content
 * @return bool - Success status
 */
function sendSMS($phone_number, $message) {
    // Format phone number - remove dashes and ensure Malaysia format
    $phone = preg_replace('/[^0-9]/', '', $phone_number);
    
    // Add Malaysia country code if not present
    if (substr($phone, 0, 1) === '0') {
        $phone = '6' . $phone; // 0123456789 -> 60123456789
    }
    
    // Prepare SMS data
    $data = [
        'to' => $phone,
        'message' => $message,
        'api_key' => SMS_API_KEY
    ];
    
    // Send SMS via API (example using cURL)
    try {
        $ch = curl_init(SMS_API_URL);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($data));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        
        $response = curl_exec($ch);
        $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        
        // Log SMS send attempt
        logSMSAttempt($phone, $message, $http_code, $response);
        
        return $http_code === 200;
    } catch (Exception $e) {
        error_log("SMS Error: " . $e->getMessage());
        return false;
    }
}

/**
 * Send WhatsApp Message
 * @param string $phone_number - Format: 0123456789 or 60123456789
 * @param string $message - WhatsApp message content
 * @return bool - Success status
 */
function sendWhatsApp($phone_number, $message) {
    // Format phone number
    $phone = preg_replace('/[^0-9]/', '', $phone_number);
    
    if (substr($phone, 0, 1) === '0') {
        $phone = '6' . $phone;
    }
    
    // Prepare WhatsApp data
    $data = [
        'phone' => $phone,
        'body' => $message,
        'token' => WHATSAPP_API_TOKEN
    ];
    
    // Send WhatsApp via API
    try {
        $ch = curl_init(WHATSAPP_API_URL);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Content-Type: application/json',
            'Authorization: Bearer ' . WHATSAPP_API_TOKEN
        ]);
        
        $response = curl_exec($ch);
        $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        
        // Log WhatsApp send attempt
        logWhatsAppAttempt($phone, $message, $http_code, $response);
        
        return $http_code === 200;
    } catch (Exception $e) {
        error_log("WhatsApp Error: " . $e->getMessage());
        return false;
    }
}

/**
 * Log SMS attempt to database
 */
function logSMSAttempt($phone, $message, $http_code, $response) {
    global $conn;
    
    if (!isset($conn)) {
        $conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
    }
    
    // Create log table if not exists
    $conn->query("CREATE TABLE IF NOT EXISTS sms_log (
        id INT AUTO_INCREMENT PRIMARY KEY,
        phone_number VARCHAR(20),
        message TEXT,
        http_code INT,
        response TEXT,
        status VARCHAR(20),
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )");
    
    $status = ($http_code === 200) ? 'success' : 'failed';
    $stmt = $conn->prepare("INSERT INTO sms_log (phone_number, message, http_code, response, status) VALUES (?, ?, ?, ?, ?)");
    $stmt->bind_param("sssss", $phone, $message, $http_code, $response, $status);
    $stmt->execute();
}

/**
 * Log WhatsApp attempt to database
 */
function logWhatsAppAttempt($phone, $message, $http_code, $response) {
    global $conn;
    
    if (!isset($conn)) {
        $conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
    }
    
    // Create log table if not exists
    $conn->query("CREATE TABLE IF NOT EXISTS whatsapp_log (
        id INT AUTO_INCREMENT PRIMARY KEY,
        phone_number VARCHAR(20),
        message TEXT,
        http_code INT,
        response TEXT,
        status VARCHAR(20),
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )");
    
    $status = ($http_code === 200) ? 'success' : 'failed';
    $stmt = $conn->prepare("INSERT INTO whatsapp_log (phone_number, message, http_code, response, status) VALUES (?, ?, ?, ?, ?)");
    $stmt->bind_param("sssss", $phone, $message, $http_code, $response, $status);
    $stmt->execute();
}

/**
 * Send notification with auto SMS/WhatsApp
 * @param int $user_id - User ID
 * @param string $tajuk - Notification title
 * @param string $mesej - Notification message
 * @param string $jenis - Notification type (bayaran, tuntutan, sistem, umum)
 * @param bool $send_sms - Send SMS (default: true for bayaran & umum)
 * @param bool $send_whatsapp - Send WhatsApp (default: true for bayaran & umum)
 */
function sendNotificationWithSMS($user_id, $tajuk, $mesej, $jenis = 'umum', $send_sms = null, $send_whatsapp = null) {
    global $conn;
    
    if (!isset($conn)) {
        $conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
    }
    
    // Insert notification to database
    $stmt = $conn->prepare("INSERT INTO notifikasi (id_user, tajuk, mesej, jenis, status) VALUES (?, ?, ?, ?, 'belum_baca')");
    $stmt->bind_param("isss", $user_id, $tajuk, $mesej, $jenis);
    $stmt->execute();
    
    // Auto-determine if should send SMS/WhatsApp
    if ($send_sms === null) {
        $send_sms = ($jenis === 'bayaran' || $jenis === 'umum');
    }
    
    if ($send_whatsapp === null) {
        $send_whatsapp = ($jenis === 'bayaran' || $jenis === 'umum');
    }
    
    // Get user phone number
    $result = $conn->query("SELECT a.no_telefon FROM ahli a WHERE a.id_ahli = $user_id");
    if ($result && $result->num_rows > 0) {
        $user = $result->fetch_assoc();
        $phone = $user['no_telefon'];
        
        if (!empty($phone)) {
            // Format message for SMS/WhatsApp
            $sms_message = "e-Khairat: $tajuk - $mesej";
            
            if ($send_sms) {
                sendSMS($phone, $sms_message);
            }
            
            if ($send_whatsapp) {
                sendWhatsApp($phone, $sms_message);
            }
        }
    }
}

/**
 * TESTING MODE - For development without actual SMS gateway
 * Uncomment these functions to simulate SMS/WhatsApp sending
 */
/*
function sendSMS($phone_number, $message) {
    error_log("SIMULATION - SMS to $phone_number: $message");
    return true;
}

function sendWhatsApp($phone_number, $message) {
    error_log("SIMULATION - WhatsApp to $phone_number: $message");
    return true;
}
*/
?>