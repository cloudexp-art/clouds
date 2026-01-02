<?php
// 1. Start the session
session_start();

// 2. Check if the user is logged in
if (!isset($_SESSION['user_id']) || empty($_SESSION['user_id'])) {
    header("Location: index.html"); 
    exit; 
}

// Store username in session after login
$current_username = $_SESSION['username'] ?? 'User';

// 3. Permission Logic: Only 'marc' and 'admin' can access records
$authorized_users = ['marc', 'admin'];
$can_access_records = in_array(strtolower($current_username), $authorized_users);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Cloud Billiards</title>
    <link rel="stylesheet" href="style.css?v=1.6"> 
    <style>
        
        /* --- PROGRESS BAR STYLES --- */
        :root {
            --progress-green: #28a745;
            --progress-orange: #fd7e14;
            --progress-red: #dc3545;
            --green: #28a745;
            --text-color-dark: #333;
            --chat-blue: #007bff;
        }
        
        /* --- MODAL VISIBILITY STYLES --- */
        .modal-overlay {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0, 0, 0, 0.7);
            display: flex; /* Use flex to center */
            justify-content: center;
            align-items: center;
            z-index: 9999; /* Stay on top */
            opacity: 0;
            visibility: hidden;
            transition: opacity 0.3s ease, visibility 0.3s ease;
        }

        .modal-overlay.visible {
            opacity: 1;
            visibility: visible;
        }

        .modal-content {
            background: #fff;
            padding: 2rem;
            border-radius: 8px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.3);
            width: 90%;
            max-width: 500px;
            color: #333;
            position: relative;
        }

        .progress-container {
            width: 100%;
            height: 8px; /* Thin line style */
            background-color: rgba(0, 0, 0, 0.1);
            border-radius: 4px;
            overflow: hidden;
            margin-bottom: 1rem; 
            margin-top: 0.5rem;
            box-shadow: inset 0 1px 2px rgba(0,0,0,0.1);
        }
        .progress-bar {
            height: 100%;
            width: 100%; 
            transition: width 1s linear, background-color 0.5s ease;
            background-color: var(--progress-green); 
        }

        /* --- STATUS DOT CSS --- */
        .status-dot {
            width: 12px;
            height: 12px;
            border-radius: 50%;
            background-color: var(--progress-red); 
            margin-left: 8px;
            margin-right: 12px;
            display: inline-block;
            transition: all 0.3s ease;
            box-shadow: 0 0 5px rgba(220, 53, 69, 0.6);
            cursor: help;
        }
        .status-dot.connected {
            background-color: var(--progress-green); 
            box-shadow: 0 0 8px rgba(40, 167, 69, 0.8);
        }

        /* --- TOGGLE SWITCH CSS --- */
        .toggle-group {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1.5rem;
        }
        .toggle-switch {
            position: relative;
            display: inline-block;
            width: 50px;
            height: 26px;
        }
        .toggle-switch input { 
            opacity: 0; 
            width: 0; 
            height: 0; 
        }
        .toggle-slider {
            position: absolute;
            cursor: pointer;
            top: 0; left: 0; right: 0; bottom: 0;
            background-color: #ccc;
            transition: .4s;
            border-radius: 34px;
        }
        .toggle-slider:before {
            position: absolute;
            content: "";
            height: 18px;
            width: 18px;
            left: 4px;
            bottom: 4px;
            background-color: white;
            transition: .4s;
            border-radius: 50%;
        }
        input:checked + .toggle-slider {
            background-color: var(--progress-green);
        }
        input:checked + .toggle-slider:before {
            transform: translateX(24px);
        }
        
        /* --- LOGS MODAL CSS --- */
        #logs-container {
            background-color: #1e1e1e;
            color: #dcdcdc;
            font-family: 'Courier New', Courier, monospace;
            padding: 1rem;
            border-radius: 8px;
            height: 300px;
            overflow-y: auto;
            font-size: 0.9rem;
            margin-bottom: 1rem;
            border: 1px solid #333;
        }
        .log-entry {
            margin-bottom: 4px;
            border-bottom: 1px solid #333;
            padding-bottom: 2px;
        }
        
        /* --- LOCKED BUTTON STYLE --- */
        .btn-locked {
            opacity: 0.5;
            pointer-events: none;
            cursor: not-allowed;
            filter: grayscale(100%);
        }
    </style>
</head>
<body>
<div class="page-container">

    <nav class="main-nav">
        <div class="nav-logo" href="records.html"><img src="res/header.png" alt="Cloud Billiards Logo" width="150" height="35"></div>
        
        <div class="nav-table-status-group">
            <a href="#" class="nav-table-link" id="nav-table-v3">V3 <span>Available</span></a>
            <a href="#" class="nav-table-link" id="nav-table-maxima">Maxima <span>Available</span></a>
            <a href="#" class="nav-table-link" id="nav-table-v2">V2 <span>Available</span></a>
        </div>

        <div class="nav-group-right">
            <div id="live-clock">--:----</div>
            <div id="server-status-dot" class="status-dot" title="Server Connection Status"></div>

            <a id="records-btn" href="#" 
               class="<?php echo $can_access_records ? '' : 'btn-locked'; ?>"
               title="<?php echo $can_access_records ? 'View Records' : 'Access Restricted to Admin/Marc'; ?>">
               Records<span id="records-badge" class="nav-badge">0</span>
            </a>
            
            <div class="reserve-dropdown" id="reserve-dropdown">
                <a id="reserve-btn" href="#">Reserve</a>
                <div class="staging-area-wrapper" id="staging-area">
                    <h2 class="column-title" style="font-size: 1.5rem; margin-bottom: 0.5rem;">Reservation Staging</h2>
                    <div class="timer-column" id="floating-column" data-table-name="Floating">
                        <div class="card-container" id="floating-card-container">
                            </div>
                    </div>
                    <button class="btn-add-new" id="add-reservation-btn" style="margin-top: 1rem;"></button>
                </div>
            </div>
            
            <a id="options-btn" href="#">Options</a>
            <span id="user-display"><?php echo htmlspecialchars($current_username, ENT_QUOTES, 'UTF-8'); ?></span>
            <a id="logout-btn" href="index.html" style="color: #ffcdd2; border: 1px solid #ffcdd2; background-color: rgba(255, 0, 0, 0.1);">Logout</a>
        </div>
    </nav>

    <div class="main-content-wrapper">
        <div class="timer-wrapper" id="timerWrapper">
            <div class="timer-column" data-table-name="V3">
                <h2 class="column-title">V3</h2>
                <div class="card-container"></div>
            </div>
            <div class="timer-column" data-table-name="Maxima">
                <h2 class="column-title">Maxima</h2>
                <div class="card-container"></div>
            </div>
            <div class="timer-column" data-table-name="V2">
                <h2 class="column-title">V2</h2>
                <div class="card-container"></div>
            </div>
           </div>
    </div>
</div>

<div id="records-modal" class="modal-overlay">
    <div class="modal-content">
        <div class="modal-header">
            <h2>Session Records</h2>
            <p id="records-date">All History</p>
        </div>
        <div class="records-column-wrapper">
            <div class="records-column">
                <h3 class="records-table-title">V3 <span class="table-summary-chip">Total: <span id="v3-total">₱0</span></span></h3>
                <div class="records-table-container">
                    <table class="records-table">
                        <thead><tr><th>ID</th><th>Start</th><th>End</th><th>Hrs</th><th>Gcash</th><th>Cash</th><th style="text-align: right;">Bill</th><th>Actions</th></tr></thead>
                        <tbody id="records-table-body-V3"></tbody>
                    </table>
                </div>
            </div>
            <div class="records-column">
                <h3 class="records-table-title">Maxima <span class="table-summary-chip">Total: <span id="maxima-total">₱0</span></span></h3>
                <div class="records-table-container">
                    <table class="records-table">
                        <thead><tr><th>ID</th><th>Start</th><th>End</th><th>Hrs</th><th>Gcash</th><th>Cash</th><th style="text-align: right;">Bill</th><th>Actions</th></tr></thead>
                        <tbody id="records-table-body-Maxima"></tbody>
                    </table>
                </div>
            </div>
            <div class="records-column">
                <h3 class="records-table-title">V2 <span class="table-summary-chip">Total: <span id="v2-total">₱0</span></span></h3>
                <div class="records-table-container">
                    <table class="records-table">
                        <thead><tr><th>ID</th><th>Start</th><th>End</th><th>Hrs</th><th>Gcash</th><th>Cash</th><th style="text-align: right;">Bill</th><th>Actions</th></tr></thead>
                        <tbody id="records-table-body-V2"></tbody>
                    </table>
                </div>
            </div>
        </div>
        <div class="records-summary">
            <div class="summary-item">
                <h4>Total Earned (All)</h4>
                <span id="grand-total-earned" class="grand-total">₱0</span>
                <small>Cash: <span id="total-cash-earned">₱0</span> | Gcash: <span id="total-gcash-earned">₱0</span></small>
            </div>
        </div>
        <div class="modal-footer">
            <button class="btn" id="add-record-btn">Add Manual Record</button>
            <button class="btn btn-clear" id="clear-records-btn">Clear All Records</button>
            <button class="btn close-modal-btn">Close</button>
        </div>
    </div>
</div>

<div id="finished-modal" class="modal-overlay">
    <div class="modal-content" style="max-width: 450px; text-align: center; border: 2px solid var(--green);">
        <div class="modal-header">
            <h2 style="color: var(--green); font-size: 2rem; margin-bottom: 0.5rem;">Session Finished!</h2>
            <p>Table <strong id="finished-table-name" style="font-size: 1.4rem; color: var(--text-color-dark);">...</strong> is now free.</p>
            <hr style="margin: 1rem 0; border: 0; border-top: 1px solid #eee;">
            <p style="font-size: 1rem; color: #555;">Final Bill Amount</p>
            <p style="font-size: 3rem; font-weight: 700; color: var(--green); margin: 0.5rem 0;" id="finished-final-bill">₱0</p>
        </div>
        <div class="modal-footer" style="margin-top: 2rem;">
            <button class="btn close-modal-btn" style="width: 100%; background-color: var(--green); color: white; padding: 1rem; font-size: 1.1rem;">OK, Close</button>
        </div>
    </div>
</div>

<div id="chat-modal" class="modal-overlay">
    <div class="modal-content" style="max-width: 500px; border: 2px solid var(--chat-blue);">
        <div class="modal-header">
            <h2 style="color: var(--chat-blue); margin-bottom: 0.5rem;">New Message 💬</h2>
            <p style="font-size: 0.9rem; color: #666;">From: <strong id="chat-modal-sender">...</strong></p>
        </div>
        <div style="background: #f8f9fa; padding: 1.5rem; border-radius: 8px; margin: 1rem 0 0.5rem 0; font-size: 1.2rem; line-height: 1.5; color: #333; text-align: left; max-height: 300px; overflow-y: auto;">
            <span id="chat-modal-message">...</span>
        </div>
        <div style="margin-bottom: 1rem;">
            <textarea id="chat-modal-reply-input" placeholder="Type your reply here..." rows="2" 
                      style="width: 100%; padding: 10px; border-radius: 8px; border: 1px solid #ccc; font-family: inherit; resize: none; box-sizing: border-box; font-size: 1rem;"></textarea>
        </div>
        <div class="modal-footer" style="display: flex; gap: 10px;">
            <button id="btn-chat-modal-reply" class="btn" style="background-color: var(--chat-blue); color: white; flex: 1;">Reply & Close</button>
            <button class="btn close-modal-btn" style="background-color: #6c757d; color: white; flex: 1;">Close</button>
        </div>
    </div>
</div>

<div id="options-modal" class="modal-overlay">
    <div class="modal-content" style="max-width: 500px;">
        <div class="modal-header">
            <h2>Options</h2>
            <p>V1.24</p>
        </div>
        <hr style="border: none; border-top: 1px solid #eee; margin: 1.5rem 0 1rem 0;">
        
        <div class="form-group toggle-group">
            <label for="toggle-auto-start" style="margin:0; font-size: 1.1rem; font-weight: 500;">Auto-Start Queue</label>
            <label class="toggle-switch">
                <input type="checkbox" id="toggle-auto-start" checked>
                <span class="toggle-slider"></span>
            </label>
        </div>
        
        <h3 style="margin-bottom: 0.5rem; font-size: 1.2rem;">Sound Tests</h3>
        <p style="margin-bottom: 1rem; font-size: 0.9rem; color: #666;">Test the audio alerts for your devices.</p>
        <div style="display: flex; gap: 10px;">
            <button class="btn" id="btn-test-finish-sound" style="flex: 1;">Finish (Beep)</button>
            <button class="btn" id="btn-test-warning-sound" style="flex: 1;">10-Min (WAV)</button>
            <button class="btn" id="btn-test-chat-sound" style="flex: 1;">Chat (Bing)</button>
        </div>
        <hr style="border: none; border-top: 1px solid #eee; margin: 1.5rem 0 1rem 0;">
        <h3 style="margin-bottom: 0.5rem; font-size: 1.2rem;">User Management</h3>
        <p style="margin-bottom: 1rem; font-size: 0.9rem; color: #666;">Add a new staff member to the system.</p>
        <button class="btn" id="btn-show-create-user">Create New User</button>
        
        <button class="btn" id="btn-show-logs" style="margin-top: 10px; background-color: #6c757d; color: white;">Logs</button>

        <div class="modal-footer" style="margin-top: 2rem;">
            <button class="btn" id="btn-save-rates" style="background-color: var(--green); color: white;">Save Rates</button>
            <button class="btn close-modal-btn">Close</button>
        </div>
    </div>
</div>

<div id="logs-modal" class="modal-overlay">
    <div class="modal-content" style="max-width: 600px;">
        <div class="modal-header">
            <h2>Server Logs</h2>
            <p>Recent activity from the timer server.</p>
        </div>
        <div id="logs-container">Loading logs...</div>
        <div class="modal-footer">
            <button class="btn" id="btn-refresh-logs">Refresh</button>
            <button class="btn close-modal-btn">Close</button>
        </div>
    </div>
</div>

<div id="edit-record-modal" class="modal-overlay">
    <div class="modal-content" style="max-width: 500px;">
        <div class="modal-header">
            <h2>Edit Record</h2>
            <p>Manually override a past session record.</p>
        </div>
        <form class="edit-record-form">
            <input type="hidden" id="edit-record-id">
            <div class="form-group">
                <label for="edit-table-name">Table Name</label>
                <input type="text" id="edit-table-name">
            </div>
            <div class="form-group">
                <label for="edit-start-time">Start Time (e.g., "01:30 PM")</label>
                <input type="text" id="edit-start-time">
            </div>
            <div class="form-group">
                <label for="edit-end-time">End Time (e.g., "03:30 PM")</label>
                <input type="text" id="edit-end-time">
            </div>
            <div class="form-group">
                <label for="edit-hours">Hours</label>
                <input type="number" id="edit-hours">
            </div>
            <div class="form-group">
                <label for="edit-bill">Total Bill (₱)</label>
                <input type="number" id="edit-bill">
            </div>
            <div class="radio-group">
                <label><input type="radio" name="edit-payment" value="Cash"> Cash</label>
                <label><input type="radio" name="edit-payment" value="Gcash"> Gcash</label>
                <label><input type="radio" name="edit-payment" value="Mix"> Mix</label>
            </div>
            <div class="form-group-split" id="edit-mix-inputs" style="display: none; flex-direction: row; gap: 1rem;">
                <div class="form-group" style="flex: 1;">
                    <label for="edit-cash-amount">Cash Amount (₱)</label>
                    <input type="number" id="edit-cash-amount" value="0">
                </div>
                <div class="form-group" style="flex: 1;">
                    <label for="edit-gcash-amount">GCash Amount (₱)</label>
                    <input type="number" id="edit-gcash-amount" value="0">
                </div>
            </div>
            </form>
        <div class="modal-footer">
            <button class="btn" id="btn-save-edit-record" style="background-color: var(--green); color: white;">Save Changes</button>
            <button class="btn close-modal-btn">Cancel</button>
        </div>
    </div>
</div>

<div id="add-record-modal" class="modal-overlay">
    <div class="modal-content" style="max-width: 500px;">
        <div class="modal-header">
            <h2>Add Manual Record</h2>
            <p>Add a new record, e.g., for walk-ins not using the timer.</p>
        </div>
        <form class="add-record-form">
            <div class="form-group">
                <label for="add-table-name">Table Name (V3, Maxima, or V2)</label>
                <input type="text" id="add-table-name" value="V3">
            </div>
            <div class="form-group">
                <label for="add-start-time">Start Time (e.g., "01:30 PM")</label>
                <input type="text" id="add-start-time" placeholder="01:30 PM">
            </div>
            <div class="form-group">
                <label for="add-end-time">End Time (e.g., "03:30 PM")</label>
                <input type="text" id="add-end-time" placeholder="03:30 PM">
            </div>
            <div class="form-group">
                <label for="add-hours">Hours</label>
                <input type="number" id="add-hours" value="1">
            </div>
            <div class="form-group">
                <label for="add-bill">Total Bill (₱)</label>
                <input type="number" id="add-bill" value="120">
            </div>
            <div class="radio-group">
                <label><input type="radio" name="add-payment" value="Cash" checked> Cash</label>
                <label><input type="radio" name="add-payment" value="Gcash"> Gcash</label>
                <label><input type="radio" name="add-payment" value="Mix"> Mix</label>
            </div>
            <div class="form-group-split" id="add-mix-inputs" style="display: none; flex-direction: row; gap: 1rem;">
                <div class="form-group" style="flex: 1;">
                    <label for="add-cash-amount">Cash Amount (₱)</label>
                    <input type="number" id="add-cash-amount" value="0">
                </div>
                <div class="form-group" style="flex: 1;">
                    <label for="add-gcash-amount">GCash Amount (₱)</label>
                    <input type="number" id="add-gcash-amount" value="0">
                </div>
            </div>
            </form>
        <div class="modal-footer">
            <button class="btn" id="btn-save-add-record" style="background-color: var(--green); color: white;">Save Record</button>
            <button class="btn close-modal-btn">Cancel</button>
        </div>
    </div>
</div>

<div id="mix-payment-modal" class="modal-overlay">
    <div class="modal-content" style="max-width: 500px;">
        <div class="modal-header">
            <h2>Mix Payment</h2>
            <p>Split the total bill between Cash and GCash.</p>
        </div>
        
        <div style="text-align: center; margin: 1rem 0;">
            <h3 style="font-weight: 300; font-size: 1.5rem; margin-bottom: 0.5rem;">:</h3>
            <span id="mix-modal-total-bill" style="font-size: 3rem; font-weight: 600; color: var(--green);"></span>
        </div>

        <form class="mix-payment-form">
            <input type="hidden" id="mix-modal-timer-id">
            
            <div class="form-group-split" style="flex-direction: row; gap: 1rem;">
                <div class="form-group" style="flex: 1;">
                    <label for="mix-modal-cash-amount">Cash Amount (₱)</label>
                    <input type="number" id="mix-modal-cash-amount" value="0">
                </div>
                <div class="form-group" style="flex: 1;">
                    <label for="mix-modal-gcash-amount">GCash Amount (₱)</label>
                    <input type="number" id="mix-modal-gcash-amount" value="0">
                </div>
            </div>
            
            <div id="mix-modal-remaining" style="text-align: right; margin-top: -10px; font-weight: 600;">
                Remaining: ₱0
            </div>
        </form>
        
        <div class="modal-footer">
            <button class="btn" id="btn-save-mix-payment" style="background-color: var(--green); color: white;">Save Payment</button>
            <button class="btn close-modal-btn" id="btn-cancel-mix-payment">Cancel</button>
        </div>
    </div>
</div>
<div id="warning-alert" class="alert-popup bottom-left">
    <span id="warning-alert-text">Timer has 10 minutes left!</span>
    <button id="warning-alert-close" class="close-btn">&times;</button>
</div>

<div id="chat-widget" class="chat-widget">
    <div id="chat-toggle-btn" class="chat-toggle-btn">
        Chat 💬 <span id="chat-badge" class="nav-badge">0</span>
    </div>
    <div id="chat-window" class="chat-window">
        <div class="chat-header">
            Staff Chat
            <button id="chat-minimize-btn" class="chat-minimize-btn" title="Minimize">－</button>
        </div>
        <div id="chat-messages" class="chat-messages">
            </div>
        <form id="chat-form" class="chat-form">
            <input type="text" id="chat-input" placeholder="Type a message..." autocomplete="off">
            <button type="submit" id="chat-send-btn">Send</button>
        </form>
    </div>
</div>

<div id="create-user-modal" class="modal-overlay">
    <div class="modal-content" style="max-width: 400px;">
        <div class="modal-header">
            <h2>Create New User</h2>
            <p>Add a new staff member to the system.</p>
        </div>
        <form id="create-user-form">
            <div class="form-group">
                <label for="new-username">Username</label>
                <input type="text" id="new-username" autocomplete="off">
            </div>
            <div class="form-group">
                <label for="new-password">Password</label>
                <input type="password" id="new-password" autocomplete="off">
            </div>
        </form>
        <div class="modal-footer">
            <button class="btn" id="btn-save-new-user" style="background-color: var(--green); color: white;">Save User</button>
            <button class="btn close-modal-btn">Cancel</button>
        </div>
    </div>
</div>


<script>
    // =============================================
    // === GLOBAL VARS ===
    // =============================================
    
    // Use dynamic hostname for flexibility
    const SERVER_HOST = window.location.hostname || 'localhost';
    const G_Server_IP = SERVER_HOST + ":8080"; 
    const WS_IP = "ws://" + SERVER_HOST + ":8081";

    let G_LAST_STATE = {};
    let G_AFTERNOON_RATE = 100; let G_NIGHT_RATE = 120; let G_GRAVEYARD_RATE = 150; let G_GRAVEYARD_RATE_2 = 200;
    
    const G_ALARM_SOUND = new Audio('res/time.wav'); 
    const G_WARNING_SOUND = new Audio('res/minutes.wav'); 
    const G_BING_SOUND = new Audio('res/chat.wav'); 

    const G_CURRENT_USER = "<?php echo htmlspecialchars($current_username, ENT_QUOTES, 'UTF-8'); ?>";
    
    // === PERMISSION FLAG FROM PHP ===
    const G_CAN_ACCESS_RECORDS = <?php echo $can_access_records ? 'true' : 'false'; ?>;

    // === NEW CHAT VARS ===
    let g_lastMessageTimestamp = '2000-01-01 00:00:00';
    let g_chatWindowOpen = false;
    let g_newMessages = 0;

    // =============================================
    // === WEBSOCKET CLIENT (FIX FOR ACROSS DEVICES)
    // =============================================
    function connectWebSocket() {
        console.log("Connecting to WebSocket:", WS_IP);
        const ws = new WebSocket(WS_IP);
        const statusDot = document.getElementById('server-status-dot');

        ws.onopen = () => { 
            console.log("WebSocket Connected"); 
            if(statusDot) statusDot.classList.add('connected');
            
            // === NEW: Tell the server who we are when connected ===
            // This is required so other login screens can lock this user
            ws.send(JSON.stringify({
                type: 'REGISTER_USER', 
                username: G_CURRENT_USER
            }));
        };

        ws.onmessage = (event) => {
            try {
                const data = JSON.parse(event.data);
                
                // --- BROADCAST HANDLER ---
                if (data.type === 'TIMER_FINISHED') {
                    console.log("Timer Finished Broadcast Received:", data.payload);
                    showFinishedModal(data.payload.tableName, data.payload.bill);
                    G_ALARM_SOUND.play().catch(e => console.warn("Audio autoplay blocked by browser:", e));
                    fetchStatus(); 
                    if(G_CAN_ACCESS_RECORDS) fetchRecords(); // Only fetch if allowed
                }
                else if (data.type === 'TIMER_WARNING') {
                    const alertEl = document.getElementById('warning-alert');
                    const alertTextEl = document.getElementById('warning-alert-text');
                    if(alertEl && alertTextEl) {
                        alertTextEl.textContent = `Table ${data.payload.tableName} has 10 minutes left!`;
                        alertEl.classList.add('visible');
                    }
                    G_WARNING_SOUND.play().catch(e => console.warn(e));
                }
                else if (data.type === 'CHAT_NEW') {
                    const sender = data.payload.sender;
                    const msg = data.payload.message;
                    
                    if (sender !== G_CURRENT_USER) {
                        const modal = document.getElementById('chat-modal');
                        const msgEl = document.getElementById('chat-modal-message');
                        const senderEl = document.getElementById('chat-modal-sender');
                        
                        if (modal && msgEl && senderEl) {
                            senderEl.textContent = sender;
                            msgEl.textContent = msg;
                            modal.classList.add('visible');
                            modal.style.visibility = 'visible';
                            modal.style.opacity = '1';
                            
                            G_BING_SOUND.play().catch(e => console.warn("Audio error:", e));
                        }
                    }
                    fetchMessages();
                }
                else if (data.type === 'update') {
                    fetchStatus(); 
                }
            } catch (e) {
                console.error("WS Parse Error:", e);
            }
        };

        ws.onclose = () => {
            console.log("WS Disconnected. Reconnecting in 3s...");
            if(statusDot) statusDot.classList.remove('connected');
            setTimeout(connectWebSocket, 3000);
        };
    }

    // =============================================
    // === sendPHPCommand Function ===
    // =============================================
    function sendPHPCommand(action, bodyParams = {}, skipFetchRecords = false) {
        const url = `api.php?action=${action}`;
        
        console.log("Sending to PHP:", url, bodyParams);
        
        fetch(url, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json'
            },
            body: JSON.stringify(bodyParams)
        })
        .then(r => r.ok ? r.json() : Promise.reject(new Error(`HTTP error ${r.status}`)))
        .then(response => {
            if (response.error) {
                alert("PHP Error: " + response.error); 
            } else {
                if (response.message) alert(response.message);
                if (!skipFetchRecords && G_CAN_ACCESS_RECORDS) fetchRecords(); 
            }
        })
        .catch(e => {
            console.error('PHP Fetch err:', e);
            alert("A network error occurred.");
        });
    }

    // =============================================
    // === sendCommand (for Node.js Server) ===
    // =============================================
    function sendCommand(path, params = {}) { 
        const url = new URL(path, `http://${G_Server_IP}`);
        Object.keys(params).forEach(key => url.searchParams.append(key, params[key])); 
        fetch(url).catch(e => console.error('Cmd err:', e)); 
    }
    
    // =============================================
    // === fetchRecords (from PHP/MySQL) ===
    // =============================================
    function fetchRecords() {
        // SECURITY CHECK: Do not fetch if unauthorized
        if (!G_CAN_ACCESS_RECORDS) return;

        const url = `api.php?action=getAllRecords`;

        fetch(url, { method: 'GET' }) 
            .then(r => r.ok ? r.json() : Promise.reject(new Error(`HTTP error ${r.status}`)))
            .then(data => {
                if (data.error) { console.error("PHP Error:", data.error); return; }
                
                const rTbV3 = document.getElementById('records-table-body-V3');
                const rTbMaxima = document.getElementById('records-table-body-Maxima');
                const rTbV2 = document.getElementById('records-table-body-V2');

                if (rTbV3 && rTbMaxima && rTbV2) {
                    rTbV3.innerHTML = '';
                    rTbMaxima.innerHTML = '';
                    rTbV2.innerHTML = '';

                    const createRecordRowHTML = (r) => {
                        let gcash = 0;
                        let cash = 0;
                        const bill = r.bill != null ? Number(r.bill) : 0;

                        if (r.paymentMethod === 'Gcash') {
                            gcash = bill;
                        } else if (r.paymentMethod === 'Cash') {
                            cash = bill;
                        } else if (r.paymentMethod === 'Mix') {
                            gcash = r.gcashAmount != null ? Number(r.gcashAmount) : 0;
                            cash = r.cashAmount != null ? Number(r.cashAmount) : 0;
                        } else {
                            cash = bill; // Default to cash
                        }

                        return `<td>${r.id}</td>` +
                                `<td>${r.startTime}</td>` +
                                `<td>${r.endTime}</td>` +
                                `<td>${r.hours}</td>` +
                                `<td style="text-align: right;">₱${gcash.toFixed(2)}</td>` +
                                `<td style="text-align: right;">₱${cash.toFixed(2)}</td>` +
                                `<td style="text-align: right;">₱${bill.toFixed(2)}</td>` +
                                `<td>` +
                                `<button class="btn btn-edit-record" data-id="${r.id}" style="padding: 4px 8px; font-size: 0.8rem;">Edit</button>` +
                                `<button class="btn btn-delete-record" data-id="${r.id}" style="padding: 4px 8px; font-size: 0.8rem; background-color: #dc3545; color: white; margin-left: 4px;">Del</button>` +
                                `</td>`;
                    };

                    if (data.records) {
                        G_LAST_STATE.records = data.records; 

                        data.records.forEach(r => {
                            const rowHTML = createRecordRowHTML(r);
                            let row;
                            
                            if (r.tableName === 'V3') row = rTbV3.insertRow();
                            else if (r.tableName === 'Maxima') row = rTbMaxima.insertRow();
                            else if (r.tableName === 'V2') row = rTbV2.insertRow();
                            
                            if (row) row.innerHTML = rowHTML;
                        });
                    }
                }

                if (data.tableTotals) {
                    const v3t = document.getElementById('v3-total');
                    const mt = document.getElementById('maxima-total');
                    const v2t = document.getElementById('v2-total');
                    
                    if (v3t) v3t.textContent = '₱' + (data.tableTotals.v3_total || 0).toFixed(2);
                    if (mt) mt.textContent = '₱' + (data.tableTotals.maxima_total || 0).toFixed(2);
                    if (v2t) v2t.textContent = '₱' + (data.tableTotals.v2_total || 0).toFixed(2);
                }

                const rD = document.getElementById('records-date');
                const gTE = document.getElementById('grand-total-earned');
                const tCE = document.getElementById('total-cash-earned');
                const tGE = document.getElementById('total-gcash-earned');

                if(rD) rD.textContent = data.currentDate || 'All Records';
                if(gTE) gTE.textContent = '₱' + (data.grandTotal || 0).toFixed(2);
                if(tCE) tCE.textContent = '₱' + (data.totalCash || 0).toFixed(2);
                if(tGE) tGE.textContent = '₱' + (data.totalGcash || 0).toFixed(2);

                const rB = document.getElementById('records-badge');
                if(rB) {
                    const c = data.records ? data.records.length : 0;
                    rB.textContent = c;
                    if(c > 0) rB.classList.add('visible');
                    else rB.classList.remove('visible');
                }
            })
            .catch(e => {
                console.error('Record Fetch err:', e);
            });
    }
    
    // =============================================
    // === fetchBillBreakdown (from ESP32) ===
    // =============================================
    function fetchBillBreakdown(id) {
        const url = new URL('/billBreakdown', `http://${G_Server_IP}`); 
        url.searchParams.append('id', id);

        const totalEl = document.getElementById(`breakdown-total-${id}`);
        const startEl = document.getElementById(`summary-start-${id}`);
        const endEl = document.getElementById(`summary-end-${id}`);
        const hoursEl = document.getElementById(`summary-hours-${id}`);
        const paymentEl = document.getElementById(`summary-payment-${id}`);

        if (!totalEl) return;

        totalEl.innerHTML = '<span>Total:</span> ₱--';

        fetch(url)
            .then(r => r.ok ? r.json() : Promise.reject(new Error(`HTTP error ${r.status}`)))
            .then(data => {
                if (data && data.total != null) {
                    totalEl.innerHTML = `<span>Total:</span> ₱${data.total.toFixed(2)}`;
                    startEl.textContent = data.startTime || ''; 
                    endEl.textContent = data.projectedEndTime || ''; 
                    hoursEl.textContent = data.totalHours != null ? data.totalHours.toFixed(2) : '0.00';
                    
                    if (data.paymentMethod === 'Mix') {
                        paymentEl.textContent = `Mix (C: ₱${data.cashAmount || 0} G: ₱${data.gcashAmount || 0})`;
                    } else {
                        paymentEl.textContent = data.paymentMethod || 'Cash';
                    }

                } else {
                    throw new Error("Invalid bill data received");
                }
            })
            .catch(e => {
                console.error('Breakdown fetch err:', e);
            });

    }

    // =============================================
    // === Card HTML & UI Functions ===
    // =============================================
    function createTimerCardHTML(ts) {
        const iW = ts.status === 'Waiting';
        const pCls = ts.paymentMethod === 'Gcash' ? 'payment-Gcash' : (ts.paymentMethod === 'Mix' ? 'payment-Mix' : '');
        const pDis = ts.isRunning ? 'disabled' : '';
        const cDis = ts.isRunning ? 'disabled' : '';
        const eDis = (ts.status === 'Idle' && ts.totalSeconds <= 0) || ts.status === 'Waiting';
        const isFloating = ts.tableName === 'Floating';
        
        const isWarning = ts.isRunning && ts.totalSeconds > 0 && ts.totalSeconds <= 600; 
        
        if (isFloating) {
            return `<div class="timer-card is-floating ${pCls}" data-id="${ts.id}" data-table-name="${ts.tableName}" draggable="true">
                                <button class="btn-close-timer" title="Remove" ${cDis}>×</button>
                                <div class="timer-id-badge">ID: ${ts.id}</div>
                                <div class="status-badge status-${ts.status}">Staged</div>
                                
                                <div class="progress-container">
                                    <div class="progress-bar" style="width: 0%; background-color: var(--progress-green);"></div>
                                </div>
                                
                                <div class="timer-display">${formatTime(ts.totalSeconds)}</div>
                                <div class="reservation-inputs">
                                    <label for="res-start-${ts.id}">Start:</label>
                                    <input type="time" class="res-time-input res-input" id="res-start-${ts.id}" data-type="start" value="${ts.rawStartTime || ''}">
                                    <label for="res-hours-${ts.id}">Hours:</label>
                                    <input type="number" class="res-hours-input res-input" id="res-hours-${ts.id}" data-type="hours" value="${ts.addedHours}" min="1" max="24">
                                </div>
                                <div class="reservation-bill-display">
                                    Bill: <span>₱${ts.finalBill}</span>
                                </div>
                                <div class="session-info-bar" style="border-top: 1px solid #f1f3f5; margin-top: 0.5rem;">
                                    <div class="payment-options">
                                            <label><input type="radio" name="payment-${ts.id}" value="Cash" ${ts.paymentMethod==='Cash'?'checked':''} ${pDis}> Cash</label>
                                            <label><input type="radio" name="payment-${ts.id}" value="Gcash" ${ts.paymentMethod==='Gcash'?'checked':''} ${pDis}> Gcash</label>
                                            <label><input type="radio" name="payment-${ts.id}" value="Mix" ${ts.paymentMethod==='Mix'?'checked':''} ${pDis}> Mix</label>
                                    </div>
                                </div>
                            </div>`;
        }

        let projectedEndTime = ts.endTime || ""; 

        return `<div class="timer-card ${iW?'is-waiting':''} ${pCls} ${isWarning ? 'is-warning' : ''}" data-id="${ts.id}" data-table-name="${ts.tableName}" draggable="true">
            <div class="timer-card-inner">
                <div class="card-face card-face-front">
                    <button class="btn-close-timer" title="Remove" ${cDis}>×</button>
                    <div class="timer-id-badge">ID: ${ts.id}</div>
                    <div class="status-badge status-${ts.status}">${ts.status}</div>
                    ${iW?`<div class="projected-time-badge">Starts: ${ts.projectedStartTime}</div>`:''}
                    
                    <div class="timer-display">${formatTime(ts.totalSeconds)}</div>

                    <div class="progress-container">
                        <div class="progress-bar" style="width: 100%;"></div>
                    </div>

                    <div class="front-summary-display" id="front-summary-${ts.id}">
                        <div class="summary-line">Start: <span id="front-start-${ts.id}">${ts.startTime || ''}</span></div>
                        <div class="summary-line">End: <span id="front-end-${ts.id}">${projectedEndTime}</span></div>
                        <div class="summary-line hours-line">Hours: <span id="front-hours-${ts.id}">${ts.addedHours}</span></div>
                        <div class="summary-line bill-line">Bill: <span id="front-bill-${ts.id}">₱${ts.finalBill || 0}</span></div>
                    </div>
                    <div class="controls">
                        <button class="btn btn-add" ${!ts.canAddTime?'disabled':''}>+</button>
                        <button class="btn btn-start" ${(ts.totalSeconds<=0||iW)?'disabled':''}>${ts.isRunning?'Pause':'Start'}</button>
                        <button class="btn btn-end" ${eDis?'disabled':''}>End</button>
                    </div>
                    <button class="btn-info btn-flip-front" data-id="${ts.id}">i</button>
                    <div class="session-info-bar">
                        <div class="payment-options">
                            <label><input type="radio" name="payment-${ts.id}" value="Cash" ${ts.paymentMethod==='Cash'?'checked':''} ${pDis}> Cash</label>
                            <label><input type="radio" name="payment-${ts.id}" value="Gcash" ${ts.paymentMethod==='Gcash'?'checked':''} ${pDis}> Gcash</label>
                            <label><input type="radio" name="payment-${ts.id}" value="Mix" ${ts.paymentMethod==='Mix'?'checked':''} ${pDis}> Mix</label>
                        </div>
                    </div>
                </div>
                <div class="card-face card-face-back">
                    <div class="bill-breakdown-back">
                        <div class="back-controls-wrapper">
                            <button class="btn btn-time-adjust" data-id="${ts.id}" data-action="minus5" ${!ts.canAddTime?'disabled':''}>-5</button>
                            <div class="timer-display-back">${formatTime(ts.totalSeconds)}</div>
                            <button class="btn btn-time-adjust" data-id="${ts.id}" data-action="plus5" ${!ts.canAddTime?'disabled':''}>+5</button>
                        </div>
                        <ul class="bill-summary-list"></ul>
                        <ul class="bill-breakdown-list" id="breakdown-list-${ts.id}"></ul>
                    </div>
                    <button class="btn-flip-back">Back</button>
                </div>
            </div>
        </div>`;
    }
    
    // === NEW HELPER: Update Progress Bar ===
    function updateProgressBar(card, timer) {
        const bar = card.querySelector('.progress-bar');
        if(!bar) return;

        const totalDuration = (timer.addedHours || 1) * 3600;
        let percentage = (timer.totalSeconds / totalDuration) * 100;
        if (percentage > 100) percentage = 100;
        
        let color = 'var(--progress-green)';
        const timeRemaining = timer.totalSeconds;

        if (timeRemaining <= 600) { // 10 minutes
            color = 'var(--progress-red)';
        } else if (timeRemaining <= 900) { // 15 minutes
            color = 'var(--progress-orange)';
        } 

        bar.style.width = `${percentage}%`;
        bar.style.backgroundColor = color;
    }

    function updateExistingCard(card, ts) {
        const focusedElement = document.activeElement;
        const isCardFocused = card.contains(focusedElement) && (focusedElement.tagName === 'INPUT' || focusedElement.tagName === 'SELECT');

        const pCls = ts.paymentMethod === 'Gcash' ? 'payment-Gcash' : (ts.paymentMethod === 'Mix' ? 'payment-Mix' : '');
        const isWarning = ts.isRunning && ts.totalSeconds > 0 && ts.totalSeconds <= 600; 
        const iW = ts.status === 'Waiting';
        
        card.classList.remove('payment-Gcash', 'payment-Mix');
        if(pCls) card.classList.add(pCls);
        
        if (isWarning) card.classList.add('is-warning');
        else card.classList.remove('is-warning');
        
        if (iW) card.classList.add('is-waiting');
        else card.classList.remove('is-waiting');

        // --- UPDATE PROGRESS BAR ---
        const bar = card.querySelector('.progress-bar');
        if(bar && ts.tableName !== 'Floating') {
            const totalDuration = (ts.addedHours || 1) * 3600;
            let percentage = (ts.totalSeconds / totalDuration) * 100;
            if (percentage > 100) percentage = 100;
            
            // Color Logic
            let color = 'var(--progress-green)'; // Green
            if (ts.totalSeconds <= 600) color = 'var(--progress-red)'; // Red (10 mins)
            else if (ts.totalSeconds <= 900) color = 'var(--progress-orange)'; // Orange (15 mins)
            
            bar.style.width = `${percentage}%`;
            bar.style.backgroundColor = color;
        }

        if (ts.tableName === 'Floating') {
            const timerDisplay = card.querySelector('.timer-display');
            if (timerDisplay) timerDisplay.textContent = formatTime(ts.totalSeconds);

            const billDisplay = card.querySelector('.reservation-bill-display span');
            if (billDisplay) billDisplay.textContent = `₱${ts.finalBill}`;

            if (!isCardFocused) {
                const resTime = card.querySelector('.res-time-input');
                if (resTime) resTime.value = ts.rawStartTime || '';
                const resHours = card.querySelector('.res-hours-input');
                if (resHours) resHours.value = ts.addedHours;
                const pay = card.querySelector(`input[name^="payment-"][value="${ts.paymentMethod}"]`);
                if(pay) pay.checked = true;
            }
            const dis = ts.isRunning ? 'disabled' : '';
            card.querySelector('.btn-close-timer').disabled = (dis === 'disabled');
            card.querySelectorAll('input[name^="payment-"]').forEach(r => r.disabled = dis);
            return; 
        }

        card.querySelector('.timer-display').textContent = formatTime(ts.totalSeconds);
        const startEl = card.querySelector(`#front-start-${ts.id}`);
        if (startEl && !isCardFocused && ts.startTime) startEl.textContent = ts.startTime;

        // --- FIX: Use Server's End Time Directly ---
        card.querySelector(`#front-end-${ts.id}`).textContent = ts.endTime || "";
        
        card.querySelector(`#front-hours-${ts.id}`).textContent = ts.addedHours; 
        card.querySelector(`#front-bill-${ts.id}`).textContent = `₱${ts.finalBill || 0}`;
        
        const backDisplay = card.querySelector('.timer-display-back');
        if(backDisplay) backDisplay.textContent = formatTime(ts.totalSeconds);

        const statusBadge = card.querySelector('.status-badge');
        if (statusBadge) {
            statusBadge.textContent = ts.status;
            statusBadge.className = `status-badge status-${ts.status}`; 
            if(ts.status === 'Playing' || ts.status === 'Paused' || ts.status === 'Waiting') {
                statusBadge.style.display = 'block';
            } else {
                statusBadge.style.display = 'none';
            }
        }
        
        const pDis = ts.isRunning ? 'disabled' : '';
        const cDis = ts.isRunning ? 'disabled' : '';
        const eDis = (ts.status === 'Idle' && ts.totalSeconds <= 0) || ts.status === 'Waiting';

        const closeBtn = card.querySelector('.btn-close-timer');
        if (closeBtn) closeBtn.disabled = cDis;

        const addBtn = card.querySelector('.btn-add');
        if (addBtn) addBtn.disabled = !ts.canAddTime;

        card.querySelectorAll('.btn-time-adjust').forEach(btn => {
            btn.disabled = !ts.canAddTime;
        });

        const startBtn = card.querySelector('.btn-start');
        if (startBtn) {
            startBtn.disabled = (ts.totalSeconds <= 0 || iW);
            startBtn.textContent = ts.isRunning ? 'Pause' : 'Start';
        }

        const endBtn = card.querySelector('.btn-end');
        if (endBtn) endBtn.disabled = eDis;

        if (!isCardFocused) {
            const payCash = card.querySelector('input[name^="payment-"][value="Cash"]');
            if (payCash) payCash.checked = ts.paymentMethod === 'Cash';
            const payGcash = card.querySelector('input[name^="payment-"][value="Gcash"]');
            if (payGcash) payGcash.checked = ts.paymentMethod === 'Gcash';
            
            const payMix = card.querySelector('input[name^="payment-"][value="Mix"]');
            if (payMix) payMix.checked = ts.paymentMethod === 'Mix';
        }
        card.querySelectorAll('input[name^="payment-"]').forEach(radio => radio.disabled = pDis);
    }
    
    function updateUI_TimersOnly(state) {
        // FIX: PAUSE UI UPDATES WHILE DRAGGING TO PREVENT GLITCHES
        if (document.querySelector('.dragging')) return;

        const tables = {
            V3: document.querySelector('.timer-column[data-table-name="V3"] .card-container'),
            Maxima: document.querySelector('.timer-column[data-table-name="Maxima"] .card-container'),
            V2: document.querySelector('.timer-column[data-table-name="V2"] .card-container'),
            Floating: document.getElementById('floating-card-container')
        };
        
        if (!tables.V3 || !tables.Maxima || !tables.V2 || !tables.Floating) {
            // Rebuild structure if missing
            document.getElementById('timerWrapper').innerHTML = `
                <div class="timer-column" data-table-name="V3"><h2 class="column-title">V3</h2><div class="card-container"></div></div>
                <div class="timer-column" data-table-name="Maxima"><h2 class="column-title">Maxima</h2><div class="card-container"></div></div>
                <div class="timer-column" data-table-name="V2"><h2 class="column-title">V2</h2><div class="card-container"></div></div>`;
            tables.V3 = document.querySelector('.timer-column[data-table-name="V3"] .card-container');
            tables.Maxima = document.querySelector('.timer-column[data-table-name="Maxima"] .card-container');
            tables.V2 = document.querySelector('.timer-column[data-table-name="V2"] .card-container');
        }

        const allTimers = (state.activeTimers || []).sort((a, b) => a.id - b.id);
        const newStateTimerIds = new Set(allTimers.map(t => t.id.toString())); 
        const allCurrentCards = document.querySelectorAll('.timer-card');

        allCurrentCards.forEach(card => {
            if (!newStateTimerIds.has(card.dataset.id)) card.remove();
        });

        allTimers.forEach(ts => {
            const cardId = ts.id.toString();
            const targetContainer = tables[ts.tableName];
            if (!targetContainer) return;

            let cardElement = document.querySelector(`.timer-card[data-id="${cardId}"]`);
            let isCurrentlyFloating = cardElement ? cardElement.classList.contains('is-floating') : false;
            let shouldBeFloating = ts.tableName === 'Floating';

            if (!cardElement || (isCurrentlyFloating !== shouldBeFloating)) {
                if(cardElement) cardElement.remove();
                targetContainer.insertAdjacentHTML('beforeend', createTimerCardHTML(ts));
                // Initialize progress bar for new card
                const newCard = targetContainer.lastElementChild;
                if (newCard) updateProgressBar(newCard, ts);
            } else {
                updateExistingCard(cardElement, ts);
                let currentContainer = cardElement.closest('#floating-card-container') || cardElement.closest('.card-container');
                if (currentContainer !== targetContainer) {
                    targetContainer.appendChild(cardElement);
                    const inner = cardElement.querySelector('.timer-card-inner');
                    if (inner && inner.classList.contains('is-flipped')) fetchBillBreakdown(cardId);
                }
            }
        });
        
        const reserveDropdown = document.getElementById('reserve-dropdown');
        if (reserveDropdown) {
            if (allTimers.filter(t => t.tableName === 'Floating').length === 0) {
                 reserveDropdown.classList.remove('active');
            }
        }
        
        // === FIX: SYNC TOGGLE SWITCH STATE ===
        const autoStartToggle = document.getElementById('toggle-auto-start');
        if (autoStartToggle && state.autoStart !== undefined) {
            if (autoStartToggle.checked !== state.autoStart) {
                autoStartToggle.checked = state.autoStart;
            }
        }

        if (state.tableEndTimes) {
            const v3 = document.querySelector('#nav-table-v3 span');
            const mx = document.querySelector('#nav-table-maxima span');
            const v2 = document.querySelector('#nav-table-v2 span');
            if (v3) v3.textContent = state.tableEndTimes.V3 || 'Available';
            if (mx) mx.textContent = state.tableEndTimes.Maxima || 'Available';
            if (v2) v2.textContent = state.tableEndTimes.V2 || 'Available';
        }
    }

    function showFinishedModal(tableName, bill) { 
        console.log("Showing Finished Modal:", tableName, bill);
        const nEl = document.getElementById('finished-table-name'); 
        const bEl = document.getElementById('finished-final-bill'); 
        const mEl = document.getElementById('finished-modal'); 
        
        if (nEl) nEl.textContent = tableName || 'Unknown Table'; 
        if (bEl) bEl.textContent = `₱${bill || 0}`; 
        
        if (mEl) {
            mEl.classList.add('visible'); 
            // Force display in case CSS is tricky
            mEl.style.visibility = 'visible';
            mEl.style.opacity = '1';
        }
    }
    
    let fetchTimeout; 
    
    function fetchStatus() {
        clearTimeout(fetchTimeout);
        const url = `http://${G_Server_IP}/status`; 
        fetch(url).then(r => r.ok ? r.json() : Promise.reject(r))
            .then(s => {
                G_LAST_STATE.activeTimers = s.activeTimers;
                updateUI_TimersOnly(s); 
            })
            .catch(e => console.error('Fetch err:', e))
            .finally(() => {
                fetchTimeout = setTimeout(fetchStatus, 1500);
            });
    }
    
    // === NEW LOGS FETCHER ===
    function fetchLogs() {
        const url = `http://${G_Server_IP}/logs`;
        const container = document.getElementById('logs-container');
        container.innerHTML = "Fetching...";
        
        fetch(url)
            .then(r => r.json())
            .then(data => {
                if(data.logs && data.logs.length > 0) {
                    container.innerHTML = data.logs.map(l => `<div class="log-entry">${l}</div>`).join('');
                } else {
                    container.innerHTML = "No logs available.";
                }
            })
            .catch(e => {
                container.innerHTML = "Error fetching logs. Is server running?";
            });
    }

    const formatTime=s=>{if(s<0||s==null)s=0; const h=String(Math.floor(s/3600)).padStart(2,'0'); const m=String(Math.floor((s%3600)/60)).padStart(2,'0'); const sec=String(Math.round(s%60)).padStart(2,'0'); return `${h}:${m}:${sec}`;};

    function setupEventListeners() {
        const rB = document.getElementById('records-btn');
        const cRB = document.getElementById('clear-records-btn');
        const rM = document.getElementById('records-modal');
        const oB = document.getElementById('options-btn');
        const oM = document.getElementById('options-modal');
        const sRB = document.getElementById('btn-save-rates');
        const resBtn = document.getElementById('reserve-btn'); 
        const resDropdown = document.getElementById('reserve-dropdown'); 
        const addResBtn = document.getElementById('add-reservation-btn'); 
        const erM = document.getElementById('edit-record-modal');
        const sERB = document.getElementById('btn-save-edit-record');
        const rM_content = rM ? rM.querySelector('.modal-content') : null;
        const arM = document.getElementById('add-record-modal');
        const sARB = document.getElementById('btn-save-add-record');
        const arB = document.getElementById('add-record-btn');
        const showCreateUserBtn = document.getElementById('btn-show-create-user');
        const createUserModal = document.getElementById('create-user-modal');
        const saveUserBtn = document.getElementById('btn-save-new-user');
        const btnTestFinish = document.getElementById('btn-test-finish-sound');
        const btnTestWarning = document.getElementById('btn-test-warning-sound');
        const btnTestChat = document.getElementById('btn-test-chat-sound');
        
        // --- LOGS MODAL LISTENERS ---
        const logsBtn = document.getElementById('btn-show-logs');
        const logsModal = document.getElementById('logs-modal');
        const refreshLogsBtn = document.getElementById('btn-refresh-logs');
        
        if(logsBtn && logsModal) {
            logsBtn.addEventListener('click', () => {
                logsModal.classList.add('visible');
                fetchLogs();
            });
        }
        if(refreshLogsBtn) {
            refreshLogsBtn.addEventListener('click', fetchLogs);
        }
        
        // === NEW LISTENER: AUTO-START TOGGLE ===
        document.getElementById('toggle-auto-start').addEventListener('change', (e) => {
            sendCommand('/setAutoStart', { enabled: e.target.checked });
        });

        // === NEW: Modal Reply Logic ===
        const modalReplyBtn = document.getElementById('btn-chat-modal-reply');
        const modalReplyInput = document.getElementById('chat-modal-reply-input');

        if (modalReplyBtn && modalReplyInput) {
            modalReplyBtn.addEventListener('click', () => {
                const replyText = modalReplyInput.value.trim();

                if (replyText) {
                    // 1. Send to Database
                    sendPHPCommand('sendMessage', { message_text: replyText }, true);
                    
                    // 2. Broadcast to other devices
                    sendCommand('/broadcastChat', { sender: G_CURRENT_USER, message: replyText });

                    // 3. Clear input
                    modalReplyInput.value = '';

                    // 4. Close the modal
                    document.getElementById('chat-modal').classList.remove('visible');
                } else {
                    alert("Please type a message to reply.");
                }
            });
        }

        function openMixPaymentModal(id, totalBill, cashAmount, gcashAmount) {
            const modal = document.getElementById('mix-payment-modal');
            if (!modal) return;
            const ts = (G_LAST_STATE.activeTimers || []).find(t => t.id == id);
            const prevMethod = (ts && ts.paymentMethod !== 'Mix') ? ts.paymentMethod : 'Cash';
            modal.dataset.prevMethod = prevMethod; 
            modal.querySelector('#mix-modal-timer-id').value = id;
            modal.querySelector('#mix-modal-total-bill').textContent = `₱${totalBill.toFixed(2)}`;
            modal.dataset.totalBill = totalBill; 
            const cashInput = modal.querySelector('#mix-modal-cash-amount');
            const gcashInput = modal.querySelector('#mix-modal-gcash-amount');
            cashInput.value = cashAmount;
            gcashInput.value = gcashAmount;
            cashInput.dispatchEvent(new Event('input'));
            modal.classList.add('visible');
            cashInput.focus();
        }

        document.body.addEventListener('click', e => {
            if (e.target.matches('.modal-overlay,.close-modal-btn')) {
                if(e.target.id === 'btn-cancel-mix-payment') {
                    const modal = e.target.closest('#mix-payment-modal');
                    const timerId = modal.querySelector('#mix-modal-timer-id').value;
                    const prevMethod = modal.dataset.prevMethod || 'Cash';
                    const timerCard = document.querySelector(`.timer-card[data-id="${timerId}"]`);
                    if (timerCard) {
                        const prevRadio = timerCard.querySelector(`input[value="${prevMethod}"]`);
                        if (prevRadio) prevRadio.checked = true;
                    }
                }
                const overlay = e.target.closest('.modal-overlay');
                if (overlay) {
                    overlay.classList.remove('visible');
                    // Reset custom style overrides if any
                    overlay.style.visibility = '';
                    overlay.style.opacity = '';
                }
                return;
            }
            if (resDropdown && !resDropdown.contains(e.target)) resDropdown.classList.remove('active');
            if (e.target.matches('#warning-alert-close')) {
                e.target.closest('.alert-popup').classList.remove('visible'); return;
            }
            const link = e.target.closest('.nav-table-link');
            if (link) {
                e.preventDefault();
                const tableId = link.id;
                let tableName; 
                if (tableId === 'nav-table-v3') tableName = 'V3';
                else if (tableId === 'nav-table-maxima') tableName = 'Maxima';
                else if (tableId === 'nav-table-v2') tableName = 'V2';
                if (tableName) sendCommand('/addTimer', { table: tableName });
                return;
            }
            const card = e.target.closest('.timer-card');
            if (card) {
                const id = card.dataset.id;
                if (!id) return;
                if (e.target.matches('.btn-close-timer')) {
                    if (e.target.disabled) return;
                    if (confirm(`Remove timer ${id}?`)) sendCommand('/removeTimer', { id: id });
                    return;
                }
                if (e.target.matches('.btn-add')) { sendCommand('/addHour', { id: id }); return; }
                if (e.target.matches('.btn-start')) { sendCommand('/startPause', { id: id }); return; }
                if (e.target.matches('.btn-end')) {
                    if (e.target.disabled) return;
                    if (confirm(`End session ${id}?`)) sendCommand('/endSession', { id: id });
                    return;
                }
            }
            const flipFrontBtn = e.target.closest('.btn-flip-front');
            if (flipFrontBtn) {
                const id = flipFrontBtn.dataset.id;
                const innerCard = flipFrontBtn.closest('.timer-card-inner');
                if (id && innerCard) {
                    innerCard.classList.add('is-flipped');
                    fetchBillBreakdown(id); 
                }
                return;
            }
            const flipBackBtn = e.target.closest('.btn-flip-back');
            if (flipBackBtn) {
                const innerCard = flipBackBtn.closest('.timer-card-inner');
                if (innerCard) innerCard.classList.remove('is-flipped');
                return;
            }
            const timeAdjustBtn = e.target.closest('.btn-time-adjust');
            if (timeAdjustBtn) {
                const id = timeAdjustBtn.dataset.id;
                const action = timeAdjustBtn.dataset.action;
                if (id && action === 'plus5') sendCommand('/addMinutes', { id: id, minutes: 5 });
                else if (id && action === 'minus5') sendCommand('/addMinutes', { id: id, minutes: -5 });
                return;
            }
            if (e.target.matches('#btn-save-mix-payment')) {
                const modal = e.target.closest('#mix-payment-modal');
                const timerId = modal.querySelector('#mix-modal-timer-id').value;
                const cash = modal.querySelector('#mix-modal-cash-amount').value || 0;
                const gcash = modal.querySelector('#mix-modal-gcash-amount').value || 0;
                const totalBill = parseFloat(modal.dataset.totalBill || 0);
                const sum = parseFloat(cash) + parseFloat(gcash);
                if (sum !== totalBill && !confirm(`Amounts (₱${sum}) do not match total bill (₱${totalBill}). Save anyway?`)) return; 
                sendCommand('/setPayment', { id: timerId, payment: 'Mix', cashAmount: cash, gcashAmount: gcash });
                modal.classList.remove('visible');
                return;
            }
        });

        document.body.addEventListener('change', e => {
            if (e.target.matches('input[type="radio"][name^="payment-"]')) {
                const c = e.target.closest('.timer-card');
                const id = c?.dataset.id;
                const v = e.target.value;
                if (!id) return;
                if (v === 'Mix') {
                    const ts = (G_LAST_STATE.activeTimers || []).find(t => t.id == id);
                    if (ts) openMixPaymentModal(id, ts.finalBill, ts.cashAmount || 0, ts.gcashAmount || 0);
                } else {
                    sendCommand('/setPayment', { id: id, payment: v });
                }
                return;
            }
            if (e.target.matches('.res-input')) { 
                const card = e.target.closest('.timer-card');
                if (!card) return;
                const id = card.dataset.id;
                const startTimeEl = card.querySelector('.res-time-input[data-type="start"]');
                const hoursEl = card.querySelector('.res-hours-input[data-type="hours"]');
                const start = startTimeEl ? startTimeEl.value : '';
                const hours = hoursEl ? hoursEl.value : '';
                if (id && start && hours && parseInt(hours, 10) > 0) {
                    console.log(`Setting reservation for ${id}: Start ${start}, Hours ${hours}`);
                    sendCommand('/setReservation', { id: id, start: start, hours: hours });
                }
                return;
            }
            if (e.target.matches('input[name="edit-payment"]')) {
                const mixInputs = erM.querySelector('#edit-mix-inputs'); 
                mixInputs.style.display = (e.target.value === 'Mix') ? 'flex' : 'none';
            }
            if (e.target.matches('input[name="add-payment"]')) {
                const mixInputs = arM.querySelector('#add-mix-inputs'); 
                mixInputs.style.display = (e.target.value === 'Mix') ? 'flex' : 'none';
            }
        });
        
        document.body.addEventListener('input', e => {
            if (e.target.matches('#mix-modal-cash-amount, #mix-modal-gcash-amount')) {
                const modal = e.target.closest('#mix-payment-modal');
                const totalBill = parseFloat(modal.dataset.totalBill || 0);
                const cashInput = modal.querySelector('#mix-modal-cash-amount');
                const gcashInput = modal.querySelector('#mix-modal-gcash-amount');
                const remainingEl = modal.querySelector('#mix-modal-remaining');
                let cash = 0, gcash = 0;
                if (document.activeElement === cashInput) {
                    cash = parseFloat(cashInput.value) || 0;
                    let remainingForGcash = Math.max(0, totalBill - cash);
                    gcashInput.value = remainingForGcash.toFixed(2);
                    gcash = remainingForGcash; 
                } else if (document.activeElement === gcashInput) {
                    gcash = parseFloat(gcashInput.value) || 0;
                    let remainingForCash = Math.max(0, totalBill - gcash);
                    cashInput.value = remainingForCash.toFixed(2);
                    cash = remainingForCash; 
                }
                const finalRemaining = totalBill - (cash + gcash);
                remainingEl.textContent = `Remaining: ₱${finalRemaining.toFixed(2)}`;
                remainingEl.style.color = (finalRemaining < -0.01) ? 'var(--red)' : 'var(--green)';
            }
        });

        let dragSrcCard = null;
        document.body.addEventListener('dragstart', e => {
            const card = e.target.closest('.timer-card');
            if (card) {
                const id = card.dataset.id;
                const timerState = (G_LAST_STATE.activeTimers || []).find(t => t.id == id);
                if (timerState && timerState.isRunning) { e.preventDefault(); return; }
                dragSrcCard = card;
                e.dataTransfer.setData('text/plain', id);
                e.dataTransfer.effectAllowed = 'move';
                setTimeout(() => card.classList.add('dragging'), 0);
            }
        });
        document.body.addEventListener('dragend', e => {
            if(dragSrcCard) dragSrcCard.classList.remove('dragging');
            document.querySelectorAll('.timer-column.drag-over').forEach(col => col.classList.remove('drag-over'));
            dragSrcCard = null;
        });
        document.body.addEventListener('dragover', e => e.preventDefault());
        document.body.addEventListener('dragenter', e => {
            const col = e.target.closest('.timer-column');
            if (col && dragSrcCard) col.classList.add('drag-over');
        });
        document.body.addEventListener('dragleave', e => {
            const col = e.target.closest('.timer-column');
            if (col && !col.contains(e.relatedTarget)) col.classList.remove('drag-over');
        });
        document.body.addEventListener('drop', e => {
            e.preventDefault();
            const dropColumn = e.target.closest('.timer-column');
            document.querySelectorAll('.timer-column.drag-over').forEach(col => col.classList.remove('drag-over'));
            if (dropColumn && dragSrcCard) {
                const id = e.dataTransfer.getData('text/plain');
                const newTableName = dropColumn.dataset.tableName;
                const oldTableName = dragSrcCard.dataset.tableName;
                if (newTableName && oldTableName && newTableName !== oldTableName) {
                    if (oldTableName === 'Floating') {
                        const timerState = (G_LAST_STATE.activeTimers || []).find(t => t.id == id);
                        if (!timerState || !timerState.startTime) {
                            alert("Please set a valid Start time and Hours before dragging the reservation to a table.");
                            return; 
                        }
                    }
                    sendCommand('/changeTable', { id: id, newTable: newTableName });
                }
            }
        });

        if(rM_content && erM) {
            rM_content.addEventListener('click', e => {
                if (e.target.matches('.btn-delete-record')) {
                    const id = e.target.dataset.id; 
                    if (id && confirm(`Delete record ID ${id}?`)) sendPHPCommand('deleteRecord', { id: id });
                } else if (e.target.matches('.btn-edit-record')) {
                    const id = parseInt(e.target.dataset.id, 10);
                    const record = G_LAST_STATE.records.find(r => r.id == id); 
                    if (record) {
                        erM.querySelector('#edit-record-id').value = record.id; 
                        erM.querySelector('#edit-table-name').value = record.tableName; 
                        erM.querySelector('#edit-start-time').value = record.startTime; 
                        erM.querySelector('#edit-end-time').value = record.endTime; 
                        erM.querySelector('#edit-hours').value = record.hours; 
                        erM.querySelector('#edit-bill').value = record.bill;
                        erM.querySelector('#edit-cash-amount').value = record.cashAmount || 0;
                        erM.querySelector('#edit-gcash-amount').value = record.gcashAmount || 0;
                        const paymentEl = erM.querySelector(`input[name="edit-payment"][value="${record.paymentMethod}"]`); 
                        if(paymentEl) paymentEl.checked = true; else erM.querySelector(`input[name="edit-payment"][value="Cash"]`).checked = true;
                        erM.querySelector('#edit-mix-inputs').style.display = (record.paymentMethod === 'Mix') ? 'flex' : 'none';
                        erM.classList.add('visible');
                    }
                }
            });
        }
        if(sERB && erM) {
            sERB.addEventListener('click', () => {
                const id = erM.querySelector('#edit-record-id').value; 
                const tableName = erM.querySelector('#edit-table-name').value; 
                const startTime = erM.querySelector('#edit-start-time').value; 
                const endTime = erM.querySelector('#edit-end-time').value; 
                const hours = erM.querySelector('#edit-hours').value; 
                const bill = erM.querySelector('#edit-bill').value; 
                const paymentEl = erM.querySelector('input[name="edit-payment"]:checked'); 
                const cashAmount = erM.querySelector('#edit-cash-amount').value;
                const gcashAmount = erM.querySelector('#edit-gcash-amount').value;
                if (!id || !tableName || !startTime || !endTime) { alert("Missing fields."); return; }
                sendPHPCommand('editRecord', { id, tableName, startTime, endTime, hours, paymentMethod: paymentEl?paymentEl.value:'Cash', bill, cashAmount, gcashAmount });
                erM.classList.remove('visible');
            });
        }
        if(arB && arM) {
            arB.addEventListener('click', () => {
                arM.querySelector('#add-table-name').value = 'V3'; 
                arM.querySelector('#add-start-time').value = ''; 
                arM.querySelector('#add-end-time').value = ''; 
                arM.querySelector('#add-hours').value = '1'; 
                arM.querySelector('#add-bill').value = '0'; 
                arM.querySelector('input[name="add-payment"][value="Cash"]').checked = true;
                arM.querySelector('#add-mix-inputs').style.display = 'none';
                arM.querySelector('#add-cash-amount').value = '0';
                arM.querySelector('#add-gcash-amount').value = '0';
                arM.classList.add('visible');
            });
        }
        if(sARB && arM) {
            sARB.addEventListener('click', () => {
                const tableName = arM.querySelector('#add-table-name').value; 
                const startTime = arM.querySelector('#add-start-time').value; 
                const endTime = arM.querySelector('#add-end-time').value; 
                const hours = arM.querySelector('#add-hours').value; 
                const bill = arM.querySelector('#add-bill').value; 
                const paymentEl = arM.querySelector('input[name="add-payment"]:checked'); 
                const cashAmount = arM.querySelector('#add-cash-amount').value;
                const gcashAmount = arM.querySelector('#add-gcash-amount').value;
                if (!tableName || !startTime || !endTime) { alert("Missing fields."); return; }
                sendPHPCommand('addRecord', { tableName, startTime, endTime, hours, paymentMethod: paymentEl?paymentEl.value:'Cash', bill, cashAmount, gcashAmount });
                arM.classList.remove('visible');
            });
        }

        // --- Other Modal Listeners ---
        if(rB&&rM)rB.addEventListener('click',e=>{
            // SECURITY CHECK: Do not open if unauthorized
            if (!G_CAN_ACCESS_RECORDS) {
                e.preventDefault();
                return;
            }
            e.preventDefault(); 
            rM.classList.add('visible'); 
            fetchRecords();
        }); 
        if(oB&&oM)oB.addEventListener('click',e=>{e.preventDefault(); oM.classList.add('visible');});
        if(cRB)cRB.addEventListener('click',()=>{if(confirm('Delete all records for today?'))sendPHPCommand('clearRecords', {});}); 

        if(sRB){
            sRB.addEventListener('click',()=>{ 
                const ar=document.getElementById('input-afternoon-rate').value; 
                const nr=document.getElementById('input-night-rate').value; 
                const gr=document.getElementById('input-graveyard-rate').value; 
                const gr2=document.getElementById('input-graveyard2-rate').value; 
                if(ar>0 && nr>0 && gr>0 && gr2>0){ 
                    sendCommand('/setRates',{afternoon:ar, night:nr, graveyard:gr, graveyard2:gr2}); 
                    if(oM)oM.classList.remove('visible'); 
                } else {
                    alert("Rates must be greater than 0."); 
                } 
            });
        }

        if(resBtn && resDropdown) {
            resBtn.addEventListener('click', (e) => {
                e.preventDefault();
                e.stopPropagation(); 
                resDropdown.classList.toggle('active');
                
                if (resDropdown.classList.contains('active')) {
                    const floatingContainer = document.getElementById('floating-card-container');
                    if (floatingContainer && floatingContainer.children.length === 0) {
                        sendCommand('/addFloatingReservation');
                    }
                }
            });
        }
        
        if (addResBtn) {
            addResBtn.addEventListener('click', (e) => {
                e.preventDefault();
                sendCommand('/addFloatingReservation');
            });
        }
        
        if (showCreateUserBtn && createUserModal) {
            showCreateUserBtn.addEventListener('click', () => {
                createUserModal.classList.add('visible');
            });
        }

        if (saveUserBtn && createUserModal) {
            saveUserBtn.addEventListener('click', () => {
                const usernameEl = document.getElementById('new-username');
                const passwordEl = document.getElementById('new-password');

                const username = usernameEl.value.trim();
                const password = passwordEl.value.trim();

                if (!username || !password) {
                    alert('Please enter both a username and a password.');
                    return;
                }
                
                if (password.length < 4) { // Simple validation
                    alert('Password must be at least 4 characters long.');
                    return;
                }

                sendPHPCommand('createUser', { username: username, password: password }, true);
                
                usernameEl.value = '';
                passwordEl.value = '';
                createUserModal.classList.remove('visible');
            });
        }
        
        // === NEW: Add listeners for Sound Test Buttons ===
        if(btnTestFinish) {
            btnTestFinish.addEventListener('click', () => {
                console.log("Testing Finish Sound");
                G_ALARM_SOUND.play().catch(e => {
                    console.error("Finish Sound play failed", e);
                    alert("Error playing sound. Check console (F12).");
                });
            });
        }
        if(btnTestWarning) {
            btnTestWarning.addEventListener('click', () => {
                console.log("Testing Warning Sound");
                G_WARNING_SOUND.play().catch(e => {
                    console.error("Warning Sound play failed", e);
                    alert("Error playing sound. Is 'warning-bing.wav' in the correct folder? Check console (F12).");
                });
            });
        }
        if(btnTestChat) {
            btnTestChat.addEventListener('click', () => {
                console.log("Testing Chat Sound");
                G_BING_SOUND.play().catch(e => {
                    console.error("Chat Sound play failed", e);
                    alert("Error playing sound. Check console (F12).");
                });
            });
        }
        // === END NEW ===

    }
    // *** END setupEventListeners ***


    // =============================================
    // === CHAT FUNCTIONS (WITH MINIMIZE) ===
    // =============================================

    /**
     * Fetches new messages from the server
     */
    function fetchMessages() {
        const url = `api.php?action=getMessages&since=${encodeURIComponent(g_lastMessageTimestamp)}`;

        fetch(url)
            .then(r => r.ok ? r.json() : Promise.reject(new Error(`HTTP error ${r.status}`)))
            .then(data => {
                if (data.success && data.messages.length > 0) {
                    console.log(`Fetched ${data.messages.length} new messages.`);
                    updateChatUI(data.messages);
                    
                    g_lastMessageTimestamp = data.messages[data.messages.length - 1].timestamp;

                    // === Play sound logic ===
                    if (!g_chatWindowOpen) {
                        g_newMessages += data.messages.length;
                        const badge = document.getElementById('chat-badge');
                        badge.textContent = g_newMessages;
                        badge.classList.add('visible');
                        
                        // We do NOT play sound here if it was already played by the WebSocket event
                        // But since fetchMessages is polling backup, it's fine.
                    }
                }
            })
            .catch(e => {
                console.error('Chat fetch err:', e);
            })
            .finally(() => {
                setTimeout(fetchMessages, 5000); 
            });
    }

    /**
     * Adds new messages to the chat window
     */
    function updateChatUI(messages) {
        const chatBox = document.getElementById('chat-messages');
        if (!chatBox) return;

        messages.forEach(msg => {
            const msgEl = document.createElement('div');
            msgEl.classList.add('chat-message');
            
            // Check if message is from the current user
            if (msg.sender_name === G_CURRENT_USER) {
                msgEl.classList.add('self');
            } else {
                msgEl.classList.add('other');
            }
            
            const time = new Date(msg.timestamp).toLocaleTimeString('en-US', { hour: '2-digit', minute: '2-digit' });

            msgEl.innerHTML = `
                <strong>${msg.sender_name}</strong>
                <span>${msg.message_text}</span>
                <small>${time}</small>
            `;
            chatBox.appendChild(msgEl);
        });

        chatBox.scrollTop = chatBox.scrollHeight;
    }

    /**
     * === THIS IS THE UPDATED FUNCTION ===
     * Sets up all listeners for the chat widget
     */
    function setupChatListeners() {
        const chatWidget = document.getElementById('chat-widget');
        const toggleBtn = document.getElementById('chat-toggle-btn');
        const chatForm = document.getElementById('chat-form');
        const chatInput = document.getElementById('chat-input');
        const badge = document.getElementById('chat-badge');
        
        // Get the minimize button (which now acts as a close button)
        const minimizeBtn = document.getElementById('chat-minimize-btn');

        // Toggle chat window (Open/Close)
        toggleBtn.addEventListener('click', () => {
            chatWidget.classList.toggle('open');
            g_chatWindowOpen = chatWidget.classList.contains('open');

            if (g_chatWindowOpen) {
                // Reset badge
                g_newMessages = 0;
                badge.classList.remove('visible');
                document.getElementById('chat-messages').scrollTop = document.getElementById('chat-messages').scrollHeight;
                chatInput.focus();
            }
        });

        // Send message
        chatForm.addEventListener('submit', (e) => {
            e.preventDefault();
            const messageText = chatInput.value.trim();

            if (messageText) {
                // 1. Send to PHP (Database)
                sendPHPCommand('sendMessage', { message_text: messageText }, true); 
                
                // 2. Trigger Broadcast (Node.js) to show Modal on OTHER devices
                // Note: We fire this immediately. PHP save is fast enough that by the time 
                // other clients fetchMessages, it will be there.
                sendCommand('/broadcastChat', { sender: G_CURRENT_USER, message: messageText });

                chatInput.value = '';
            }
        });
        
        // === THIS IS THE MODIFIED PART ===
        // Add listener for the minimize button to act as a CLOSE button
        if (minimizeBtn) {
            minimizeBtn.addEventListener('click', () => {
                // Just trigger a click on the main toggle button to close it
                toggleBtn.click();
            });
        }
        // === END MODIFICATION ===
    }


    // =============================================
    // === ON PAGE LOAD ===
    // =============================================
    window.addEventListener('load',()=>{const lCE=document.getElementById('live-clock'); const rBE=document.getElementById('current-rate-badge'); if(lCE){setInterval(()=>{const n=new Date(); const tS=n.toLocaleTimeString('en-US',{hour:'2-digit',minute:'2-digit',hour12:true}); lCE.textContent=tS; if(rBE){const cH=n.getHours(); rBE.classList.remove('rate-afternoon','rate-graveyard', 'rate-graveyard2'); if (cH >= 1 && cH < 10) { rBE.textContent=`P${G_GRAVEYARD_RATE_2}`; rBE.classList.add('rate-graveyard2'); } else if (cH >= 10 && cH < 15) { rBE.textContent=`P${G_AFTERNOON_RATE}`; rBE.classList.add('rate-afternoon'); } else if (cH >= 15 && cH < 23) { rBE.textContent=`P${G_NIGHT_RATE}`; } else { rBE.textContent=`P${G_GRAVEYARD_RATE}`; rBE.classList.add('rate-graveyard'); } }},1000);}
    
        updateUI_TimersOnly({ activeTimers: [] }); 
        if(G_CAN_ACCESS_RECORDS) fetchRecords(); // Only fetch if allowed
        fetchStatus(); 
        connectWebSocket(); // Ensure connection starts
        setupEventListeners(); 
        
        // Setup Chat
        setupChatListeners(); 
        fetchMessages();     
    });
</script>
</body>
</html>