
<?php

header("Content-Type: application/json");
header("Access-Control-Allow-Methods: POST");

require_once "../../config/dbconnect.php";
require_once "auth.php";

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

// Verify current admin token
$admin = requireAdminAuth($conn);

// Revoke current token
$sql = "UPDATE admin_tokens
        SET revoked_at = NOW()
        WHERE token_id = ?
          AND revoked_at IS NULL";

$stmt = $conn->prepare($sql);

if (!$stmt) {

    http_response_code(500);

    echo json_encode([
        "status" => false,
        "message" => "Unable to process admin logout"
    ]);

    $conn->close();
    exit;
}

$stmt->bind_param("i", $admin["token_id"]);

if (!$stmt->execute()) {

    http_response_code(500);

    echo json_encode([
        "status" => false,
        "message" => "Unable to logout admin"
    ]);

    $stmt->close();
    $conn->close();
    exit;
}

if ($stmt->affected_rows !== 1) {

    http_response_code(400);

    echo json_encode([
        "status" => false,
        "message" => "Token could not be revoked"
    ]);

    $stmt->close();
    $conn->close();
    exit;
}

$stmt->close();

http_response_code(200);

echo json_encode([
    "status" => true,
    "message" => "Admin logout successful",
    "admin_id" => $admin["admin_id"],
    "username" => $admin["username"],
    "message_detail" => "Authentication token has been revoked"
], JSON_PRETTY_PRINT);

$conn->close();

?>
