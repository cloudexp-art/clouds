<?php
// =================================================================
// FILE: api.php
// Updates: Added getRates, CORS headers, and full history fetching
// =================================================================

// 1. Start session (MUST BE AT THE VERY TOP)
session_start();

// 2. Set response header to JSON and allow CORS
// Critical for Node.js (port 8080) to communicate with PHP (port 80)
header('Content-Type: application/json');
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type");

// 3. Set your local timezone
date_default_timezone_set('Asia/Manila');

// 4. Include your database connection
require 'db.php'; 

// 5. Get the action from the URL query string
$action = $_GET['action'] ?? null;

// 6. Get POST data (if any)
$data = json_decode(file_get_contents('php://input'), true);

try {
    // 7. Main router for actions
    switch ($action) {
        
        // =============================================
        // === NEW: GET RATES (Required for server.js)
        // =============================================
        case 'getRates':
            // Try to fetch rates from a 'rates' table if you have one.
            // If not, this returns standard defaults so server.js doesn't crash.
            try {
                // Check if table exists first to prevent error logs
                // This assumes you have a table named 'rates' with columns like 'afternoon_rate', etc.
                // If you don't, it will fall to catch block and send defaults.
                $stmt = $pdo->query("SELECT * FROM rates LIMIT 1");
                $rates = $stmt->fetch(PDO::FETCH_ASSOC);
                
                if ($rates) {
                    echo json_encode(['success' => true, 'rates' => $rates]);
                } else {
                    throw new Exception("No rates found");
                }
            } catch (Exception $e) {
                // Fallback defaults
                echo json_encode(['success' => true, 'rates' => [
                    'afternoon_rate' => 100,
                    'night_rate' => 120,
                    'graveyard_rate' => 150,
                    'graveyard_rate_2' => 200
                ]]);
            }
            break;

        // =============================================
        // === GET ALL RECORDS & TOTALS
        // =============================================
        case 'getAllRecords':
            // Removed "WHERE DATE(created_at) = ?" to show ALL history
            // Added LIMIT 1000 to prevent browser lag with too much data
            $recordsQuery = $pdo->query(
                "SELECT * FROM session_records ORDER BY id DESC LIMIT 1000"
            );
            $records = $recordsQuery->fetchAll(PDO::FETCH_ASSOC);

            // Calculate Grand Totals for ALL TIME
            $totalsQuery = $pdo->query(
                "SELECT
                    SUM(CASE WHEN tableName = 'V3' THEN bill ELSE 0 END) as v3_total,
                    SUM(CASE WHEN tableName = 'Maxima' THEN bill ELSE 0 END) as maxima_total,
                    SUM(CASE WHEN tableName = 'V2' THEN bill ELSE 0 END) as v2_total,
                    SUM(bill) as grand_total,
                    SUM(CASE
                        WHEN paymentMethod = 'Cash' THEN bill
                        WHEN paymentMethod = 'Mix' THEN cashAmount
                        ELSE 0
                    END) as total_cash,
                    SUM(CASE
                        WHEN paymentMethod = 'Gcash' THEN bill
                        WHEN paymentMethod = 'Mix' THEN gcashAmount
                        ELSE 0
                    END) as total_gcash
                FROM session_records"
            );
            $totals = $totalsQuery->fetch(PDO::FETCH_ASSOC);

            // Send the combined response
            echo json_encode([
                'success' => true,
                'currentDate' => "All History", // Changed label since it's not just today
                'records' => $records,
                'tableTotals' => [
                    'v3_total' => (float)($totals['v3_total'] ?? 0),
                    'maxima_total' => (float)($totals['maxima_total'] ?? 0),
                    'v2_total' => (float)($totals['v2_total'] ?? 0)
                ],
                'grandTotal' => (float)($totals['grand_total'] ?? 0),
                'totalCash' => (float)($totals['total_cash'] ?? 0),
                'totalGcash' => (float)($totals['total_gcash'] ?? 0)
            ]);
            break;

        // =============================================
        // === ADD A NEW RECORD
        // =============================================
        case 'addRecord':
            $sql = "INSERT INTO session_records (tableName, startTime, endTime, hours, bill, paymentMethod, cashAmount, gcashAmount) 
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?)";
            
            $stmt = $pdo->prepare($sql);
            $stmt->execute([
                $data['tableName'] ?? 'Unknown',
                $data['startTime'] ?? '00:00',
                $data['endTime'] ?? '00:00',
                $data['hours'] ?? 0,
                $data['bill'] ?? 0,
                $data['paymentMethod'] ?? 'Cash', 
                $data['cashAmount'] ?? 0,
                $data['gcashAmount'] ?? 0
            ]);
            
            echo json_encode(['success' => true, 'id' => $pdo->lastInsertId()]);
            break;

        // =============================================
        // === EDIT AN EXISTING RECORD
        // =============================================
        case 'editRecord':
            $sql = "UPDATE session_records 
                    SET tableName = ?, startTime = ?, endTime = ?, hours = ?, bill = ?, paymentMethod = ?, cashAmount = ?, gcashAmount = ?
                    WHERE id = ?";
            
            $stmt = $pdo->prepare($sql);
            $stmt->execute([
                $data['tableName'] ?? 'Unknown',
                $data['startTime'] ?? '00:00',
                $data['endTime'] ?? '00:00',
                $data['hours'] ?? 0,
                $data['bill'] ?? 0,
                $data['paymentMethod'] ?? 'Cash',
                $data['cashAmount'] ?? 0,
                $data['gcashAmount'] ?? 0,
                $data['id']
            ]);
            
            echo json_encode(['success' => true]);
            break;

        // =============================================
        // === DELETE A SINGLE RECORD
        // =============================================
        case 'deleteRecord':
            $sql = "DELETE FROM session_records WHERE id = ?";
            $stmt = $pdo->prepare($sql);
            $stmt->execute([$data['id'] ?? null]);
            
            echo json_encode(['success' => true]);
            break;

        // =============================================
        // === CLEAR RECORDS (Modified)
        // =============================================
        case 'clearRecords':
            // CAUTION: Deletes EVERYTHING. 
            $sql = "DELETE FROM session_records";
            $stmt = $pdo->prepare($sql);
            $stmt->execute();
            
            echo json_encode(['success' => true]);
            break;

        // =============================================
        // === SEND A NEW CHAT MESSAGE
        // =============================================
        case 'sendMessage':
            $sender_name = $_SESSION['username'] ?? 'Guest'; 
            $message = $data['message_text'] ?? '';

            if (empty(trim($message))) {
                throw new Exception('Message cannot be empty.');
            }

            $sql = "INSERT INTO messages (sender_name, message_text) VALUES (?, ?)";
            $stmt = $pdo->prepare($sql);
            $stmt->execute([$sender_name, $message]);

            echo json_encode(['success' => true]);
            break;

        // =============================================
        // === GET NEW CHAT MESSAGES
        // =============================================
        case 'getMessages':
            $since = $_GET['since'] ?? '2000-01-01 00:00:00'; 
            
            $sql = "SELECT m.id, m.sender_name, m.message_text, m.timestamp 
                    FROM messages m
                    WHERE m.timestamp > ?
                    ORDER BY m.timestamp ASC
                    LIMIT 50";
            
            $stmt = $pdo->prepare($sql);
            $stmt->execute([$since]);
            $messages = $stmt->fetchAll(PDO::FETCH_ASSOC);

            echo json_encode(['success' => true, 'messages' => $messages]);
            break;

        // =============================================
        // === CREATE A NEW USER
        // =============================================
        case 'createUser':
            $username = $data['username'] ?? null;
            $password = $data['password'] ?? null;

            if (empty($username) || empty($password)) {
                echo json_encode(['error' => 'Username and password are required.']);
                exit;
            }

            // Check if username already exists
            $checkSql = "SELECT id FROM users WHERE username = ?";
            $checkStmt = $pdo->prepare($checkSql);
            $checkStmt->execute([$username]);
            if ($checkStmt->fetch()) {
                echo json_encode(['error' => 'Username already exists. Please choose a different one.']);
                exit;
            }

            // Hash the password securely
            $password_hash = password_hash($password, PASSWORD_DEFAULT);

            // Insert new user
            $sql = "INSERT INTO users (username, password_hash) VALUES (?, ?)";
            $stmt = $pdo->prepare($sql);
            $stmt->execute([$username, $password_hash]);

            // Send back a success message
            echo json_encode(['success' => true, 'message' => 'User created successfully!']);
            break;

        default:
            echo json_encode(['error' => 'Invalid action']);
            break;
    }

} catch (PDOException $e) {
    // 8. Catch any database errors
    echo json_encode([
        'error' => 'Database error: ' . $e->getMessage(),
        'trace' => $e->getTraceAsString() 
    ]);
} catch (Exception $e) {
    // 9. Catch any other errors
    echo json_encode(['error' => 'Server error: ' . $e->getMessage()]);
}
?>