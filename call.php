<?php
require_once 'config.php';

if(!isLoggedIn()) {
    header('Location: index.php');
    exit();
}

$currentUser = $_SESSION['username'];
$targetUser = $_GET['with'] ?? '';
$callType = $_GET['type'] ?? 'video';
$isAccepting = isset($_GET['accept']);

if(empty($targetUser)) {
    header('Location: dashboard.php');
    exit();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, user-scalable=no">
    <title>Video Call - <?php echo htmlspecialchars($currentUser); ?> with <?php echo htmlspecialchars($targetUser); ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            background: #1a1a1a;
            height: 100vh;
            overflow: hidden;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        
        .video-container {
            position: relative;
            width: 100%;
            height: 100vh;
            background: #000;
        }
        
        .remote-video {
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            object-fit: cover;
            background: #000;
        }
        
        .local-video {
            position: absolute;
            bottom: 20px;
            right: 20px;
            width: 200px;
            height: 150px;
            border-radius: 10px;
            object-fit: cover;
            border: 2px solid white;
            box-shadow: 0 5px 15px rgba(0,0,0,0.3);
            cursor: pointer;
            z-index: 10;
            background: #333;
        }
        
        .controls {
            position: absolute;
            bottom: 30px;
            left: 0;
            right: 0;
            display: flex;
            justify-content: center;
            gap: 15px;
            z-index: 20;
        }
        
        .control-btn {
            width: 60px;
            height: 60px;
            border-radius: 50%;
            border: none;
            background: rgba(0,0,0,0.7);
            color: white;
            font-size: 24px;
            cursor: pointer;
            transition: all 0.3s;
        }
        
        .control-btn:hover {
            transform: scale(1.1);
        }
        
        .control-btn.end-call {
            background: #dc3545;
        }
        
        .control-btn.end-call:hover {
            background: #c82333;
        }
        
        .control-btn.active {
            background: #28a745;
        }
        
        .call-info {
            position: absolute;
            top: 20px;
            left: 20px;
            background: rgba(0,0,0,0.6);
            padding: 10px 20px;
            border-radius: 10px;
            color: white;
            z-index: 20;
        }
        
        .timer {
            font-size: 14px;
            color: #ccc;
            margin-top: 5px;
        }
        
        @media (max-width: 768px) {
            .local-video {
                width: 120px;
                height: 90px;
                bottom: 80px;
            }
            
            .control-btn {
                width: 50px;
                height: 50px;
                font-size: 20px;
            }
        }
        
        .connecting {
            position: absolute;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
            text-align: center;
            color: white;
            z-index: 15;
        }
        
        .spinner {
            width: 50px;
            height: 50px;
            border: 4px solid rgba(255,255,255,0.3);
            border-top: 4px solid white;
            border-radius: 50%;
            animation: spin 1s linear infinite;
            margin: 0 auto 20px;
        }
        
        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }
    </style>
</head>
<body>
    <div class="video-container">
        <video id="remoteVideo" class="remote-video" autoplay playsinline></video>
        <video id="localVideo" class="local-video" autoplay playsinline muted></video>
        
        <div class="call-info">
            <div>
                <strong id="callStatus">Connecting...</strong>
                <div class="timer" id="timer">00:00</div>
            </div>
        </div>
        
        <div class="controls">
            <button class="control-btn" id="toggleMic" title="Microphone">
                <i class="fas fa-microphone"></i>
            </button>
            <button class="control-btn" id="toggleVideo" title="Camera">
                <i class="fas fa-video"></i>
            </button>
            <button class="control-btn end-call" id="endCall" title="End Call">
                <i class="fas fa-phone-slash"></i>
            </button>
        </div>
        
        <div class="connecting" id="connectingOverlay">
            <div class="spinner"></div>
            <h4>Connecting to <?php echo htmlspecialchars($targetUser); ?>...</h4>
        </div>
    </div>

    <script>
        const currentUser = '<?php echo $currentUser; ?>';
        const targetUser = '<?php echo $targetUser; ?>';
        const callType = '<?php echo $callType; ?>';
        const isAccepting = <?php echo $isAccepting ? 'true' : 'false'; ?>;
        
        let localStream = null;
        let peerConnection = null;
        let callStartTime = null;
        let timerInterval = null;
        let isMicEnabled = true;
        let isVideoEnabled = true;
        
        const configuration = {
            iceServers: [
                { urls: 'stun:stun.l.google.com:19302' },
                { urls: 'stun:stun1.l.google.com:19302' },
                { urls: 'stun:stun2.l.google.com:19302' }
            ]
        };
        
        // Initialize call
        async function init() {
            try {
                // Get user media
                localStream = await navigator.mediaDevices.getUserMedia({
                    video: callType === 'video',
                    audio: true
                });
                
                document.getElementById('localVideo').srcObject = localStream;
                
                // Create peer connection
                peerConnection = new RTCPeerConnection(configuration);
                
                // Add local stream tracks
                localStream.getTracks().forEach(track => {
                    peerConnection.addTrack(track, localStream);
                });
                
                // Handle remote stream
                peerConnection.ontrack = (event) => {
                    document.getElementById('remoteVideo').srcObject = event.streams[0];
                    document.getElementById('connectingOverlay').style.display = 'none';
                    document.getElementById('callStatus').innerText = 'Connected';
                    startTimer();
                };
                
                // Handle ICE candidates
                peerConnection.onicecandidate = (event) => {
                    if (event.candidate) {
                        sendSignaling('ice_candidate', JSON.stringify(event.candidate));
                    }
                };
                
                // Handle connection state
                peerConnection.onconnectionstatechange = () => {
                    if (peerConnection.connectionState === 'connected') {
                        document.getElementById('connectingOverlay').style.display = 'none';
                        document.getElementById('callStatus').innerText = 'Connected';
                    } else if (peerConnection.connectionState === 'disconnected') {
                        endCall();
                    }
                };
                
                if (isAccepting) {
                    // Accepting call - get offer from signaling
                    await acceptIncomingCall();
                } else {
                    // Making call - create offer
                    await makeCall();
                }
                
            } catch (error) {
                console.error('Error:', error);
                alert('Cannot access camera/microphone');
                window.location.href = 'dashboard.php';
            }
        }
        
        async function makeCall() {
            const offer = await peerConnection.createOffer();
            await peerConnection.setLocalDescription(offer);
            sendSignaling('offer', JSON.stringify(offer));
        }
        
        async function acceptIncomingCall() {
            // Poll for offer
            const checkOffer = setInterval(async () => {
                const response = await fetch(`signaling.php?action=get_offer&username=${currentUser}&from=${targetUser}`);
                const data = await response.json();
                
                if (data.offer) {
                    clearInterval(checkOffer);
                    await peerConnection.setRemoteDescription(new RTCSessionDescription(JSON.parse(data.offer)));
                    const answer = await peerConnection.createAnswer();
                    await peerConnection.setLocalDescription(answer);
                    sendSignaling('answer', JSON.stringify(answer));
                }
            }, 1000);
        }
        
        async function sendSignaling(type, data) {
            await fetch('signaling.php?action=send_signal', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    from: currentUser,
                    to: targetUser,
                    type: type,
                    data: data
                })
            });
        }
        
        // Poll for signaling messages
        setInterval(async () => {
            if (!peerConnection) return;
            
            const response = await fetch(`signaling.php?action=get_signals&username=${currentUser}&from=${targetUser}`);
            const data = await response.json();
            
            for (const signal of data.signals) {
                if (signal.type === 'answer' && peerConnection.signalingState !== 'stable') {
                    await peerConnection.setRemoteDescription(new RTCSessionDescription(JSON.parse(signal.data)));
                } else if (signal.type === 'ice_candidate') {
                    await peerConnection.addIceCandidate(new RTCIceCandidate(JSON.parse(signal.data)));
                }
            }
        }, 1500);
        
        // Timer functions
        function startTimer() {
            callStartTime = Date.now();
            timerInterval = setInterval(() => {
                const elapsed = Math.floor((Date.now() - callStartTime) / 1000);
                const minutes = Math.floor(elapsed / 60);
                const seconds = elapsed % 60;
                document.getElementById('timer').innerText = 
                    `${minutes.toString().padStart(2, '0')}:${seconds.toString().padStart(2, '0')}`;
            }, 1000);
        }
        
        // Control functions
        document.getElementById('toggleMic').onclick = () => {
            const audioTrack = localStream.getAudioTracks()[0];
            isMicEnabled = !isMicEnabled;
            audioTrack.enabled = isMicEnabled;
            document.getElementById('toggleMic').innerHTML = isMicEnabled ? 
                '<i class="fas fa-microphone"></i>' : '<i class="fas fa-microphone-slash"></i>';
        };
        
        document.getElementById('toggleVideo').onclick = () => {
            if (callType === 'video') {
                const videoTrack = localStream.getVideoTracks()[0];
                isVideoEnabled = !isVideoEnabled;
                videoTrack.enabled = isVideoEnabled;
                document.getElementById('toggleVideo').innerHTML = isVideoEnabled ? 
                    '<i class="fas fa-video"></i>' : '<i class="fas fa-video-slash"></i>';
            }
        };
        
        document.getElementById('endCall').onclick = endCall;
        
        function endCall() {
            if (peerConnection) {
                peerConnection.close();
            }
            if (localStream) {
                localStream.getTracks().forEach(track => track.stop());
            }
            if (timerInterval) {
                clearInterval(timerInterval);
            }
            window.location.href = 'dashboard.php';
        }
        
        // Start the call
        init();
        
        // Handle page unload
        window.onbeforeunload = () => {
            if (peerConnection) {
                peerConnection.close();
            }
        };
    </script>
</body>
</html>