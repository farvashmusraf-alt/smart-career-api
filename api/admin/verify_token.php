
<?php

header("Content-Type: application/json");
header("Access-Control-Allow-Methods: GET");

require_once "../../config/dbconnect.php";
require_once "auth.php";

// Allow GET requests only
if ($_SERVER["REQUEST_METHOD"] !== "GET") {

    http_response_code(405);

    echo json_encode([
        "status" => false,
        "message" => "Only GET method is allowed"
    ]);

    $conn->close();
    exit;
}

// Verify admin authentication token
$admin = requireAdminAuth($conn);

// Send successful verification response
http_response_code(200);

echo json_encode([
    "status" => true,
    "message" => "Admin authentication successful",

    "admin" => [
        "admin_id" => $admin["admin_id"],
        "username" => $admin["username"]
    ],

    "token" => [
        "status" => "valid",
        "expires_at" => $admin["expires_at"]
    ]

], JSON_PRETTY_PRINT);

$conn->close();

?>
