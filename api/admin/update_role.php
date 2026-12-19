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

$role_id = isset($data["role_id"])
    ? intval($data["role_id"]) : 0;

if ($role_id <= 0) {
    echo json_encode([
        "status" => false,
        "message" => "Valid role ID is required"
    ]);
    exit;
}

$has_role_name = array_key_exists("role_name", $data);
$has_description = array_key_exists("description", $data);

if (!$has_role_name && !$has_description) {
    echo json_encode([
        "status" => false,
        "message" => "Provide role name or description to update"
    ]);
    exit;
}

$check = $conn->prepare(
    "SELECT role_id FROM career_roles WHERE role_id = ?"
);
$check->bind_param("i", $role_id);
$check->execute();

$existing = $check->get_result();

if ($existing->num_rows === 0) {
    echo json_encode([
        "status" => false,
        "message" => "Career role not found"
    ]);
    $check->close();
    $conn->close();
    exit;
}

$check->close();

// Update only the supplied fields
$fields = [];
$values = [];
$types = "";

if ($has_role_name) {

    $role_name = trim((string)$data["role_name"]);

    if ($role_name === "" || strlen($role_name) > 100) {
        echo json_encode([
            "status" => false,
            "message" => "Role name is required and must not exceed 100 characters"
        ]);
        $conn->close();
        exit;
    }

    $fields[] = "role_name = ?";
    $values[] = $role_name;
    $types .= "s";
}

if ($has_description) {

    $description = trim((string)$data["description"]);

    $fields[] = "description = ?";
    $values[] = $description;
    $types .= "s";
}

$types .= "i";
$values[] = $role_id;

$sql = "UPDATE career_roles SET " .
       implode(", ", $fields) .
       " WHERE role_id = ?";

$stmt = $conn->prepare($sql);

// Bind parameters dynamically
$stmt->bind_param($types, ...$values);

try {

    if (!$stmt->execute()) {
        throw new Exception("Unable to update career role");
    }

    // Retrieve updated role
    $get_role = $conn->prepare(
        "SELECT role_id, role_name, description, created_at
         FROM career_roles
         WHERE role_id = ?"
    );

    $get_role->bind_param("i", $role_id);
    $get_role->execute();

    $result = $get_role->get_result();
    $role = $result->fetch_assoc();

    echo json_encode([
        "status" => true,
        "message" => "Career role updated successfully",
        "role" => [
            "role_id" => intval($role["role_id"]),
            "role_name" => $role["role_name"],
            "description" => $role["description"],
            "created_at" => $role["created_at"]
        ]
    ], JSON_PRETTY_PRINT);

    $get_role->close();

} catch (mysqli_sql_exception $e) {

    if ($e->getCode() == 1062) {
        echo json_encode([
            "status" => false,
            "message" => "This career role name already exists"
        ]);
    } else {
        echo json_encode([
            "status" => false,
            "message" => "Failed to update career role"
        ]);
    }

} catch (Exception $e) {

    echo json_encode([
        "status" => false,
        "message" => $e->getMessage()
    ]);
}

$stmt->close();
$conn->close();
?>