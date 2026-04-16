<?php
require_once 'config.php';

if(!isLoggedIn()) {
    header('Location: index.php');
    exit();
}

$currentUser = $_SESSION['username'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Video Call - Dashboard</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link rel="stylesheet" href="style.css">
</head>
<body>
    <nav class="navbar navbar-dark bg-gradient">
        <div class="container">
            <a class="navbar-brand" href="#">
                <i class="fas fa-video"></i> VideoCall Pro
            </a>
            <div class="d-flex align-items-center">
                <span class="text-white me-3">
                    <i class="fas fa-user-circle"></i> <?php echo htmlspecialchars($currentUser); ?>
                </span>
                <button class="btn btn-danger btn-sm" onclick="logout()">
                    <i class="fas fa-sign-out-alt"></i> Logout
                </button>
            </div>
        </div>
    </nav>

    <div class="container mt-4">
        <!-- Status Bar -->
        <div class="row mb-4">
            <div class="col-md-12">
                <div class="status-card">
                    <div class="row align-items-center">
                        <div class="col-md-6">
                            <h5 class="mb-0">
                                <i class="fas fa-users"></i> Online Users 
                                <span class="badge bg-success" id="userCount">0</span>
                            </h5>
                        </div>
                        <div class="col-md-6 text-md-end mt-2 mt-md-0">
                            <div class="btn-group">
                                <button class="btn btn-sm btn-outline-primary" onclick="setStatus('online')">
                                    <i class="fas fa-circle text-success"></i> Online
                                </button>
                                <button class="btn btn-sm btn-outline-warning" onclick="setStatus('away')">
                                    <i class="fas fa-clock text-warning"></i> Away
                                </button>
                                <button class="btn btn-sm btn-outline-danger" onclick="setStatus('busy')">
                                    <i class="fas fa-ban text-danger"></i> Busy
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Users Grid -->
        <div class="row" id="usersGrid">
            <div class="col-12 text-center">
                <div class="spinner-border text-primary" role="status">
                    <span class="visually-hidden">Loading users...</span>
                </div>
            </div>
        </div>
    </div>

    <!-- Call Request Modal -->
    <div class="modal fade" id="callModal" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header bg-success text-white">
                    <h5 class="modal-title">
                        <i class="fas fa-phone-alt"></i> Incoming Call
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body text-center">
                    <i class="fas fa-user-circle fa-4x mb-3" style="color: #667eea"></i>
                    <h4 id="callerName">Unknown</h4>
                    <p>is calling you...</p>
                    <div class="ringing-animation">
                        <i class="fas fa-phone-volume"></i>
                    </div>
                </div>
                <div class="modal-footer justify-content-center">
                    <button class="btn btn-success btn-lg" onclick="acceptCall()">
                        <i class="fas fa-check"></i> Accept
                    </button>
                    <button class="btn btn-danger btn-lg" onclick="rejectCall()">
                        <i class="fas fa-times"></i> Reject
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Toast Notifications -->
    <div class="position-fixed bottom-0 end-0 p-3" style="z-index: 11">
        <div id="liveToast" class="toast hide" role="alert" aria-live="assertive" aria-atomic="true">
            <div class="toast-header">
                <strong class="me-auto"><i class="fas fa-bell"></i> Notification</strong>
                <button type="button" class="btn-close" data-bs-dismiss="toast"></button>
            </div>
            <div class="toast-body" id="toastMessage"></div>
        </div>
    </div>

    <script>
        let currentUser = '<?php echo $currentUser; ?>';
        let pendingCaller = null;
        let callInterval = null;
        
        // Load users
        async function loadUsers() {
            try {
                const response = await fetch(`signaling.php?action=get_users&current_user=${currentUser}`);
                const data = await response.json();
                
                const usersGrid = document.getElementById('usersGrid');
                const userCount = document.getElementById('userCount');
                
                if (data.users.length === 0) {
                    usersGrid.innerHTML = `
                        <div class="col-12">
                            <div class="empty-state">
                                <i class="fas fa-user-friends fa-4x mb-3"></i>
                                <h5>No users online</h5>
                                <p>Share this link with friends to start calling</p>
                            </div>
                        </div>
                    `;
                    userCount.textContent = '0';
                    return;
                }
                
                userCount.textContent = data.users.length;
                
                usersGrid.innerHTML = data.users.map(user => `
                    <div class="col-md-3 col-sm-6 mb-3">
                        <div class="user-card">
                            <div class="user-status ${user.status || 'online'}"></div>
                            <div class="user-avatar">
                                <i class="fas fa-user-circle fa-4x"></i>
                            </div>
                            <h5 class="user-name">${escapeHtml(user.username)}</h5>
                            <span class="user-status-text">${user.status || 'online'}</span>
                            <div class="user-actions">
                                <button class="btn btn-primary btn-sm" onclick="startCall('${escapeHtml(user.username)}', 'video')">
                                    <i class="fas fa-video"></i> Video
                                </button>
                                <button class="btn btn-secondary btn-sm" onclick="startCall('${escapeHtml(user.username)}', 'audio')">
                                    <i class="fas fa-phone"></i> Audio
                                </button>
                            </div>
                        </div>
                    </div>
                `).join('');
            } catch (error) {
                console.error('Error loading users:', error);
            }
        }
        
        // Start call
        function startCall(targetUser, type) {
            window.location.href = `call.php?with=${encodeURIComponent(targetUser)}&type=${type}`;
        }
        
        // Check for incoming calls
        async function checkIncomingCalls() {
            try {
                const response = await fetch(`signaling.php?action=get_calls&username=${currentUser}`);
                const data = await response.json();
                
                if (data.call && !pendingCaller) {
                    pendingCaller = data.call.from;
                    document.getElementById('callerName').innerText = data.call.from;
                    new bootstrap.Modal(document.getElementById('callModal')).show();
                    
                    // Play ringtone
                    playRingtone();
                }
            } catch (error) {
                console.error('Error checking calls:', error);
            }
        }
        
        function acceptCall() {
            const modal = bootstrap.Modal.getInstance(document.getElementById('callModal'));
            modal.hide();
            window.location.href = `call.php?with=${pendingCaller}&accept=true`;
        }
        
        function rejectCall() {
            pendingCaller = null;
            stopRingtone();
        }
        
        function playRingtone() {
            // Simple beep using Web Audio API
            const audioContext = new (window.AudioContext || window.webkitAudioContext)();
            const oscillator = audioContext.createOscillator();
            const gainNode = audioContext.createGain();
            oscillator.connect(gainNode);
            gainNode.connect(audioContext.destination);
            oscillator.frequency.value = 440;
            gainNode.gain.value = 0.5;
            oscillator.start();
            setTimeout(() => oscillator.stop(), 1000);
        }
        
        function stopRingtone() {
            // Stop ringtone logic
        }
        
        async function setStatus(status) {
            await fetch(`signaling.php?action=set_status&username=${currentUser}&status=${status}`);
            showToast(`Status changed to ${status}`);
        }
        
        function showToast(message) {
            document.getElementById('toastMessage').innerText = message;
            const toast = new bootstrap.Toast(document.getElementById('liveToast'));
            toast.show();
        }
        
        function logout() {
            if (confirm('Are you sure you want to logout?')) {
                fetch(`signaling.php?action=logout&username=${currentUser}`);
                localStorage.removeItem('video_username');
                window.location.href = 'index.php';
            }
        }
        
        function escapeHtml(str) {
            const div = document.createElement('div');
            div.appendChild(document.createTextNode(str));
            return div.innerHTML;
        }
        
        // Load users every 3 seconds
        loadUsers();
        setInterval(loadUsers, 3000);
        setInterval(checkIncomingCalls, 2000);
    </script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>