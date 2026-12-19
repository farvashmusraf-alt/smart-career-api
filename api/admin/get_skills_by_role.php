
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

$role_id = isset($_GET["role_id"])
    ? intval($_GET["role_id"]) : 0;

if ($role_id <= 0) {
    echo json_encode([
        "status" => false,
        "message" => "Valid career role ID is required"
    ]);
    exit;
}

// Check whether role exists
$check = $conn->prepare(
    "SELECT role_id, role_name
     FROM career_roles
     WHERE role_id = ?"
);

$check->bind_param("i", $role_id);
$check->execute();

$role_result = $check->get_result();

if ($role_result->num_rows === 0) {
    echo json_encode([
        "status" => false,
        "message" => "Career role not found"
    ]);

    $check->close();
    $conn->close();
    exit;
}

$role = $role_result->fetch_assoc();
$check->close();

// Retrieve skills for selected role
$stmt = $conn->prepare(
    "SELECT skill_id, role_id, skill_name, description
     FROM skills
     WHERE role_id = ?
     ORDER BY skill_id ASC"
);

$stmt->bind_param("i", $role_id);
$stmt->execute();

$result = $stmt->get_result();

$skills = [];

while ($row = $result->fetch_assoc()) {
    $skills[] = [
        "skill_id" => intval($row["skill_id"]),
        "role_id" => intval($row["role_id"]),
        "skill_name" => $row["skill_name"],
        "description" => $row["description"]
    ];
}

echo json_encode([
    "status" => true,
    "message" => "Skills retrieved successfully",
    "career_role" => [
        "role_id" => intval($role["role_id"]),
        "role_name" => $role["role_name"]
    ],
    "total_skills" => count($skills),
    "skills" => $skills
], JSON_PRETTY_PRINT);

$stmt->close();
$conn->close();
?>
