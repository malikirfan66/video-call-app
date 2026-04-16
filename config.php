<?php
// config.php - ڈیٹابیس کنفیگریشن
session_start();

$host = 'localhost';
$dbname = 'u647395583_audiocalling';
$username = 'u647395583_audiocalling';
$password = 'your_password_here';

// Error reporting
error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);

try {
    $pdo = new PDO(
        "mysql:host=$host;dbname=$dbname;charset=utf8mb4",
        $username,
        $password,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_TIMEOUT => 5
        ]
    );
} catch(PDOException $e) {
    die(json_encode(['error' => 'Database connection failed']));
}

// Function to check if user is logged in
function isLoggedIn() {
    return isset($_SESSION['username']);
}

// Function to logout
function logout() {
    if(isset($_SESSION['username'])) {
        global $pdo;
        $stmt = $pdo->prepare("UPDATE video_users SET status = 'away', last_activity = NOW() WHERE username = ?");
        $stmt->execute([$_SESSION['username']]);
    }
    session_destroy();
}
?>