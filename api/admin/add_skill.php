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

if (!is_array($data)) {
    echo json_encode([
        "status" => false,
        "message" => "Invalid JSON input"
    ]);
    exit;
}

$role_id = isset($data["role_id"])
    ? intval($data["role_id"]) : 0;

$skill_name = isset($data["skill_name"])
    ? trim($data["skill_name"]) : "";

$description = isset($data["description"])
    ? trim($data["description"]) : "";

// Validate role ID
if ($role_id <= 0) {
    echo json_encode([
        "status" => false,
        "message" => "Valid career role ID is required"
    ]);
    exit;
}

// Validate skill name
if ($skill_name === "" || strlen($skill_name) > 100) {
    echo json_encode([
        "status" => false,
        "message" => "Skill name is required and must not exceed 100 characters"
    ]);
    exit;
}

// Check whether career role exists
$check_role = $conn->prepare(
    "SELECT role_id FROM career_roles WHERE role_id = ?"
);

$check_role->bind_param("i", $role_id);
$check_role->execute();

$role_result = $check_role->get_result();

if ($role_result->num_rows === 0) {
    echo json_encode([
        "status" => false,
        "message" => "Career role not found"
    ]);

    $check_role->close();
    $conn->close();
    exit;
}

$check_role->close();

// Check duplicate skill within the same role
$check_skill = $conn->prepare(
    "SELECT skill_id
     FROM skills
     WHERE role_id = ? AND skill_name = ?"
);

$check_skill->bind_param("is", $role_id, $skill_name);
$check_skill->execute();

$duplicate = $check_skill->get_result();

if ($duplicate->num_rows > 0) {
    echo json_encode([
        "status" => false,
        "message" => "This skill already exists for the selected career role"
    ]);

    $check_skill->close();
    $conn->close();
    exit;
}

$check_skill->close();

// Insert skill
$stmt = $conn->prepare(
    "INSERT INTO skills (role_id, skill_name, description)
     VALUES (?, ?, ?)"
);

$stmt->bind_param(
    "iss",
    $role_id,
    $skill_name,
    $description
);

try {

    if ($stmt->execute()) {

        $skill_id = $conn->insert_id;

        echo json_encode([
            "status" => true,
            "message" => "Skill added successfully",
            "skill" => [
                "skill_id" => $skill_id,
                "role_id" => $role_id,
                "skill_name" => $skill_name,
                "description" => $description
            ]
        ], JSON_PRETTY_PRINT);

    } else {

        echo json_encode([
            "status" => false,
            "message" => "Unable to add skill"
        ]);
    }

} catch (mysqli_sql_exception $e) {

    echo json_encode([
        "status" => false,
        "message" => "Failed to add skill"
    ]);
}

$stmt->close();
$conn->close();
?>
