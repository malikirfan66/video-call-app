<?php
// signaling.php - Complete Backend API
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST');
header('Access-Control-Allow-Headers: Content-Type');

require_once 'config.php';

$action = $_GET['action'] ?? '';

try {
    switch($action) {
        case 'login':
            loginUser();
            break;
        case 'logout':
            logoutUser();
            break;
        case 'get_users':
            getUsers();
            break;
        case 'set_status':
            setUserStatus();
            break;
        case 'send_signal':
            sendSignal();
            break;
        case 'get_signals':
            getSignals();
            break;
        case 'get_calls':
            getIncomingCall();
            break;
        case 'get_offer':
            getOffer();
            break;
        default:
            echo json_encode(['error' => 'Invalid action']);
    }
} catch(Exception $e) {
    echo json_encode(['error' => $e->getMessage()]);
}

function loginUser() {
    global $pdo;
    $data = json_decode(file_get_contents('php://input'), true);
    $username = trim($data['username'] ?? '');
    $sessionId = session_id();
    $ipAddress = $_SERVER['REMOTE_ADDR'] ?? '';
    
    if (empty($username) || strlen($username) < 3) {
        echo json_encode(['success' => false, 'error' => 'Invalid username']);
        return;
    }
    
    // Check if username exists
    $stmt = $pdo->prepare("SELECT id FROM video_users WHERE username = ?");
    $stmt->execute([$username]);
    if ($stmt->fetch()) {
        echo json_encode(['success' => false, 'error' => 'Username already taken']);
        return;
    }
    
    // Clean old users (inactive for 15 seconds)
    $stmt = $pdo->prepare("DELETE FROM video_users WHERE last_activity < DATE_SUB(NOW(), INTERVAL 15 SECOND)");
    $stmt->execute();
    
    // Add user
    $stmt = $pdo->prepare("INSERT INTO video_users (username, session_id, ip_address, status, last_activity) VALUES (?, ?, ?, 'online', NOW())");
    $stmt->execute([$username, $sessionId, $ipAddress]);
    
    $_SESSION['username'] = $username;
    echo json_encode(['success' => true]);
}

function logoutUser() {
    global $pdo;
    $username = $_GET['username'] ?? '';
    
    if ($username) {
        $stmt = $pdo->prepare("DELETE FROM video_users WHERE username = ?");
        $stmt->execute([$username]);
    }
    session_destroy();
    echo json_encode(['success' => true]);
}

function getUsers() {
    global $pdo;
    $currentUser = $_GET['current_user'] ?? '';
    
    // Clean old users
    $stmt = $pdo->prepare("DELETE FROM video_users WHERE last_activity < DATE_SUB(NOW(), INTERVAL 15 SECOND)");
    $stmt->execute();
    
    // Get online users
    $stmt = $pdo->prepare("SELECT username, status FROM video_users WHERE username != ? ORDER BY username");
    $stmt->execute([$currentUser]);
    $users = $stmt->fetchAll();
    
    echo json_encode(['users' => $users]);
}

function setUserStatus() {
    global $pdo;
    $username = $_GET['username'] ?? '';
    $status = $_GET['status'] ?? 'online';
    
    $stmt = $pdo->prepare("UPDATE video_users SET status = ?, last_activity = NOW() WHERE username = ?");
    $stmt->execute([$status, $username]);
    
    echo json_encode(['success' => true]);
}

function sendSignal() {
    global $pdo;
    $data = json_decode(file_get_contents('php://input'), true);
    
    $stmt = $pdo->prepare("INSERT INTO video_signaling (from_user, to_user, message_type, message_data) VALUES (?, ?, ?, ?)");
    $stmt->execute([$data['from'], $data['to'], $data['type'], $data['data']]);
    
    echo json_encode(['success' => true]);
}

function getSignals() {
    global $pdo;
    $username = $_GET['username'] ?? '';
    $fromUser = $_GET['from'] ?? '';
    
    $stmt = $pdo->prepare("SELECT message_type, message_data FROM video_signaling WHERE to_user = ? AND from_user = ? ORDER BY id LIMIT 50");
    $stmt->execute([$username, $fromUser]);
    $signals = $stmt->fetchAll();
    
    // Delete retrieved signals
    $stmt = $pdo->prepare("DELETE FROM video_signaling WHERE to_user = ? AND from_user = ?");
    $stmt->execute([$username, $fromUser]);
    
    // Format signals
    $formatted = [];
    foreach($signals as $signal) {
        $formatted[] = [
            'type' => $signal['message_type'],
            'data' => $signal['message_data']
        ];
    }
    
    echo json_encode(['signals' => $formatted]);
}

function getIncomingCall() {
    global $pdo;
    $username = $_GET['username'] ?? '';
    
    $stmt = $pdo->prepare("SELECT from_user, message_data FROM video_signaling WHERE to_user = ? AND message_type = 'offer' ORDER BY id LIMIT 1");
    $stmt->execute([$username]);
    $call = $stmt->fetch();
    
    if($call) {
        echo json_encode(['call' => ['from' => $call['from_user']]]);
    } else {
        echo json_encode(['call' => null]);
    }
}

function getOffer() {
    global $pdo;
    $username = $_GET['username'] ?? '';
    $fromUser = $_GET['from'] ?? '';
    
    $stmt = $pdo->prepare("SELECT message_data FROM video_signaling WHERE to_user = ? AND from_user = ? AND message_type = 'offer' ORDER BY id LIMIT 1");
    $stmt->execute([$username, $fromUser]);
    $offer = $stmt->fetch();
    
    if($offer) {
        // Don't delete yet, will be used for answer
        echo json_encode(['offer' => $offer['message_data']]);
    } else {
        echo json_encode(['offer' => null]);
    }
}
?>