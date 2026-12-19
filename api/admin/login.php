
<?php

header("Content-Type: application/json");
header("Access-Control-Allow-Methods: POST");

require_once "../../config/dbconnect.php";

// Allow POST requests only
if ($_SERVER["REQUEST_METHOD"] !== "POST") {

    http_response_code(405);

    echo json_encode([
        "status" => false,
        "message" => "Only POST method is allowed"
    ]);

    $conn->close();
    exit;
}

// Read JSON input
$data = json_decode(file_get_contents("php://input"), true);

// Validate JSON
if (!is_array($data)) {

    http_response_code(400);

    echo json_encode([
        "status" => false,
        "message" => "Invalid JSON input"
    ]);

    $conn->close();
    exit;
}

// Get username and password
$username = isset($data["username"]) && is_string($data["username"])
    ? trim($data["username"]) : "";

$password = isset($data["password"]) && is_string($data["password"])
    ? $data["password"] : "";

// Validate input
if ($username === "" || $password === "") {

    http_response_code(400);

    echo json_encode([
        "status" => false,
        "message" => "Username and password are required"
    ]);

    $conn->close();
    exit;
}

// Find admin account
$sql = "SELECT
            admin_id,
            username,
            password,
            created_at
        FROM admins
        WHERE username = ?
        LIMIT 1";

$stmt = $conn->prepare($sql);

if (!$stmt) {

    http_response_code(500);

    echo json_encode([
        "status" => false,
        "message" => "Unable to process admin login"
    ]);

    $conn->close();
    exit;
}

$stmt->bind_param("s", $username);

if (!$stmt->execute()) {

    http_response_code(500);

    echo json_encode([
        "status" => false,
        "message" => "Admin login failed"
    ]);

    $stmt->close();
    $conn->close();
    exit;
}

$result = $stmt->get_result();

// Check admin account
if ($result->num_rows !== 1) {

    http_response_code(401);

    echo json_encode([
        "status" => false,
        "message" => "Invalid username or password"
    ]);

    $stmt->close();
    $conn->close();
    exit;
}

$admin = $result->fetch_assoc();

$stmt->close();

// Verify password
if (!password_verify($password, $admin["password"])) {

    http_response_code(401);

    echo json_encode([
        "status" => false,
        "message" => "Invalid username or password"
    ]);

    $conn->close();
    exit;
}

// Generate secure random token
try {

    $token = bin2hex(random_bytes(32));

} catch (Exception $e) {

    http_response_code(500);

    echo json_encode([
        "status" => false,
        "message" => "Unable to generate authentication token"
    ]);

    $conn->close();
    exit;
}

// Store only SHA-256 token hash
$token_hash = hash("sha256", $token);

// Token validity: 8 hours
$expires_at = date(
    "Y-m-d H:i:s",
    time() + (8 * 60 * 60)
);

// Insert token into database
$insert = $conn->prepare(
    "INSERT INTO admin_tokens
     (admin_id, token_hash, expires_at)
     VALUES (?, ?, ?)"
);

if (!$insert) {

    http_response_code(500);

    echo json_encode([
        "status" => false,
        "message" => "Unable to create authentication token"
    ]);

    $conn->close();
    exit;
}

$insert->bind_param(
    "iss",
    $admin["admin_id"],
    $token_hash,
    $expires_at
);

if (!$insert->execute()) {

    http_response_code(500);

    echo json_encode([
        "status" => false,
        "message" => "Unable to save authentication token"
    ]);

    $insert->close();
    $conn->close();
    exit;
}

$insert->close();

// Successful login response
http_response_code(200);

echo json_encode([
    "status" => true,
    "message" => "Admin login successful",

    "admin" => [
        "admin_id" => intval($admin["admin_id"]),
        "username" => $admin["username"],
        "created_at" => $admin["created_at"]
    ],

    "authentication" => [
        "token" => $token,
        "token_type" => "Bearer",
        "expires_at" => $expires_at,
        "validity_hours" => 8
    ]

], JSON_PRETTY_PRINT);

$conn->close();

?>
