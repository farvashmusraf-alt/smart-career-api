
<?php

header("Content-Type: application/json");

require_once "../../config/dbconnect.php";

// Allow POST only
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    http_response_code(405);

    echo json_encode([
        "status" => false,
        "message" => "Only POST method is allowed"
    ]);

    exit;
}

// Read JSON input
$data = json_decode(file_get_contents("php://input"), true);

if (!is_array($data)) {
    http_response_code(400);

    echo json_encode([
        "status" => false,
        "message" => "Invalid JSON input"
    ]);

    exit;
}

$email = trim($data["email"] ?? "");
$password = $data["password"] ?? "";

// Validate fields
if ($email === "" || $password === "") {
    http_response_code(400);

    echo json_encode([
        "status" => false,
        "message" => "Email and password are required"
    ]);

    exit;
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    http_response_code(400);

    echo json_encode([
        "status" => false,
        "message" => "Invalid email address"
    ]);

    exit;
}

// Find student
$stmt = $conn->prepare(
    "SELECT
        student_id,
        student_name,
        email,
        password,
        account_status
     FROM students
     WHERE email = ?
     LIMIT 1"
);

if (!$stmt) {
    http_response_code(500);

    echo json_encode([
        "status" => false,
        "message" => "Login service error"
    ]);

    exit;
}

$stmt->bind_param("s", $email);
$stmt->execute();

$result = $stmt->get_result();
$student = $result->fetch_assoc();

$stmt->close();

// Check credentials and account status
if (
    !$student ||
    !password_verify($password, $student["password"]) ||
    $student["account_status"] !== "active"
) {
    http_response_code(401);

    echo json_encode([
        "status" => false,
        "message" => "Invalid email or password, or account inactive"
    ]);

    $conn->close();
    exit;
}

// Generate secure random token
$token = bin2hex(random_bytes(32));

// Store only SHA-256 hash
$tokenHash = hash("sha256", $token);

// Token validity: 8 hours
$expiresAt = date(
    "Y-m-d H:i:s",
    time() + (8 * 60 * 60)
);

// Save token in database
$tokenStmt = $conn->prepare(
    "INSERT INTO student_tokens
        (student_id, token_hash, expires_at)
     VALUES (?, ?, ?)"
);

if (!$tokenStmt) {
    http_response_code(500);

    echo json_encode([
        "status" => false,
        "message" => "Unable to create authentication session"
    ]);

    $conn->close();
    exit;
}

$tokenStmt->bind_param(
    "iss",
    $student["student_id"],
    $tokenHash,
    $expiresAt
);

if (!$tokenStmt->execute()) {
    http_response_code(500);

    echo json_encode([
        "status" => false,
        "message" => "Login session creation failed"
    ]);

    $tokenStmt->close();
    $conn->close();
    exit;
}

$tokenStmt->close();

// Login success
http_response_code(200);

echo json_encode([
    "status" => true,
    "message" => "Login successful",

    "token_type" => "Bearer",
    "access_token" => $token,
    "expires_in" => 28800,

    "student" => [
        "student_id" => $student["student_id"],
        "student_name" => $student["student_name"],
        "email" => $student["email"]
    ]
]);

$conn->close();

?>
