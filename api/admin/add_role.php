<?php
header("Content-Type: application/json");

require_once "../../config/dbconnect.php";
require_once "auth.php";
$admin = requireAdminAuth($conn);
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    echo json_encode([
        "status" => false,
        "message" => "Only POST method is allowed"
    ]);
    exit;
}

$data = json_decode(file_get_contents("php://input"), true);

$role_name = isset($data["role_name"])
    ? trim($data["role_name"]) : "";

$description = isset($data["description"])
    ? trim($data["description"]) : "";

if ($role_name === "") {
    echo json_encode([
        "status" => false,
        "message" => "Career role name is required"
    ]);
    exit;
}

if (strlen($role_name) > 100) {
    echo json_encode([
        "status" => false,
        "message" => "Career role name must not exceed 100 characters"
    ]);
    exit;
}

// Check duplicate career role
$check = $conn->prepare(
    "SELECT role_id FROM career_roles WHERE role_name = ?"
);

$check->bind_param("s", $role_name);
$check->execute();

$result = $check->get_result();

if ($result->num_rows > 0) {
    echo json_encode([
        "status" => false,
        "message" => "This career role already exists"
    ]);
    $check->close();
    $conn->close();
    exit;
}

// Insert new career role
$sql = "INSERT INTO career_roles (role_name, description)
        VALUES (?, ?)";

$stmt = $conn->prepare($sql);
$stmt->bind_param("ss", $role_name, $description);

if ($stmt->execute()) {

    $role_id = $conn->insert_id;

    echo json_encode([
        "status" => true,
        "message" => "Career role added successfully",
        "role" => [
            "role_id" => $role_id,
            "role_name" => $role_name,
            "description" => $description
        ]
    ], JSON_PRETTY_PRINT);

} else {

    if ($conn->errno == 1062) {
        echo json_encode([
            "status" => false,
            "message" => "This career role already exists"
        ]);
    } else {
        echo json_encode([
            "status" => false,
            "message" => "Failed to add career role"
        ]);
    }
}

$check->close();
$stmt->close();
$conn->close();
?>