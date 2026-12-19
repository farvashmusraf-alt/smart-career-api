
<?php

header("Content-Type: application/json");

require_once "../../config/dbconnect.php";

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

// Fetch career roles
$sql = "SELECT
            role_id,
            role_name,
            description
        FROM career_roles
        ORDER BY role_id ASC";

$result = $conn->query($sql);

if (!$result) {

    http_response_code(500);

    echo json_encode([
        "status" => false,
        "message" => "Failed to fetch career roles"
    ]);

    $conn->close();
    exit;
}

$roles = [];

while ($row = $result->fetch_assoc()) {

    $roles[] = [
        "role_id" => intval($row["role_id"]),
        "role_name" => $row["role_name"],
        "description" => $row["description"]
    ];
}

http_response_code(200);

echo json_encode([
    "status" => true,
    "message" => "Career roles fetched successfully",
    "total_roles" => count($roles),
    "roles" => $roles
], JSON_PRETTY_PRINT);

$result->free();
$conn->close();

?>
