<?php
// --- 1. Database Credentials ---
$db_host = 'localhost';
$db_name = 'cloud_billiards_db'; // <-- FIX 1: Removed '/users'
$db_user = 'billiards_app'; // Use the database user
$db_pass = 'YourStrongPassword123!'; // Use the password for 'billiards_app'

// --- 2. Start a Session ---
// This allows us to "remember" the user is logged in
session_start();

// --- 3. Get Data from Frontend ---
// Get the JSON data sent from our JavaScript 'fetch'
$input = json_decode(file_get_contents('php://input'), true);

// Make sure username and password were provided
// FIX 2: Added a check to prevent errors if 'username' or 'password' is missing
if (!isset($input['username']) || !isset($input['password'])) {
    echo json_encode([
        'success' => false,
        'message' => 'Username and password are required.'
    ]);
    exit; // Stop the script
}

$username = $input['username'];
$password = $input['password'];

// Set header to return JSON
header('Content-Type: application/json');

// --- 4. Connect to Database ---
try {
    $conn = new mysqli($db_host, $db_user, $db_pass, $db_name);

    // Check connection
    if ($conn->connect_error) {
        throw new Exception('Connection failed: '. $conn->connect_error);
    }

    // --- 5. Prepare & Execute Statement (Prevents SQL Injection) ---
    $stmt = $conn->prepare('SELECT password_hash FROM users WHERE username = ?');
    $stmt->bind_param('s', $username); // 's' means the variable is a string
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows === 1) {
        // --- 6. User Found, Verify Password ---
        $row = $result->fetch_assoc();
        $hashed_password = $row['password_hash'];

        if (password_verify($password, $hashed_password)) {
            // --- 7. SUCCESS! ---
            // Password is correct! Store user info in session
            $_SESSION['user_id'] = $username; 
            $_SESSION['username'] = $username; // <-- FIX: Store the username for the chat
            
            // Send success response
            echo json_encode([
                'success' => true,
                'redirect' => 'dashboard.php' // Simplified redirect
            ]);
            
        } else {
            // --- 8. FAILED (Wrong Password) ---
            echo json_encode([
                'success' => false,
                'message' => 'Invalid username or password.'
            ]);
        }
    } else {
        // --- 9. FAILED (User Not Found) ---
        echo json_encode([
            'success' => false,
            'message' => 'Invalid username or password.'
        ]);
    }

    $stmt->close();
    $conn->close();

} catch (Exception $e) {
    // --- 10. FAILED (Database or other error) ---
    http_response_code(500); // Send a server error status
    echo json_encode([
        'success' => false,
        'message' => 'A server error occurred: ' . $e->getMessage()
    ]);
}
?>