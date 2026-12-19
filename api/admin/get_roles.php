<?php
header("Content-Type: application/json");

require_once "../../config/dbconnect.php";
require_once "auth.php";
$admin = requireAdminAuth($conn);
if ($_SERVER["REQUEST_METHOD"] !== "GET") {
    echo json_encode([
        "status" => false,
        "message" => "Only GET method is allowed"
    ]);
    exit;
}

$sql = "SELECT role_id, role_name, description, created_at
        FROM career_roles
        ORDER BY role_id ASC";

$result = $conn->query($sql);

if (!$result) {
    echo json_encode([
        "status" => false,
        "message" => "Failed to retrieve career roles"
    ]);
    $conn->close();
    exit;
}

$roles = [];

while ($row = $result->fetch_assoc()) {
    $roles[] = [
        "role_id" => intval($row["role_id"]),
        "role_name" => $row["role_name"],
        "description" => $row["description"],
        "created_at" => $row["created_at"]
    ];
}

echo json_encode([
    "status" => true,
    "message" => "Career roles retrieved successfully",
    "total_roles" => count($roles),
    "roles" => $roles
], JSON_PRETTY_PRINT);

$conn->close();
?>