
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

$skill_id = isset($data["skill_id"])
    ? intval($data["skill_id"]) : 0;

if ($skill_id <= 0) {
    echo json_encode([
        "status" => false,
        "message" => "Valid skill ID is required"
    ]);
    exit;
}

$has_role_id = array_key_exists("role_id", $data);
$has_skill_name = array_key_exists("skill_name", $data);
$has_description = array_key_exists("description", $data);

if (!$has_role_id && !$has_skill_name && !$has_description) {
    echo json_encode([
        "status" => false,
        "message" => "Provide role ID, skill name or description to update"
    ]);
    exit;
}

// Check whether skill exists
$check = $conn->prepare(
    "SELECT skill_id, role_id
     FROM skills
     WHERE skill_id = ?"
);

$check->bind_param("i", $skill_id);
$check->execute();

$existing_result = $check->get_result();

if ($existing_result->num_rows === 0) {
    echo json_encode([
        "status" => false,
        "message" => "Skill not found"
    ]);

    $check->close();
    $conn->close();
    exit;
}

$existing = $existing_result->fetch_assoc();
$check->close();

// Use existing role ID if not provided
$role_id = $has_role_id
    ? intval($data["role_id"])
    : intval($existing["role_id"]);

if ($role_id <= 0) {
    echo json_encode([
        "status" => false,
        "message" => "Valid career role ID is required"
    ]);
    $conn->close();
    exit;
}

// Check whether target role exists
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

$fields = [];
$values = [];
$types = "";

if ($has_role_id) {
    $fields[] = "role_id = ?";
    $values[] = $role_id;
    $types .= "i";
}

if ($has_skill_name) {

    $skill_name = trim((string)$data["skill_name"]);

    if ($skill_name === "" || strlen($skill_name) > 100) {
        echo json_encode([
            "status" => false,
            "message" => "Skill name is required and must not exceed 100 characters"
        ]);
        $conn->close();
        exit;
    }

    $fields[] = "skill_name = ?";
    $values[] = $skill_name;
    $types .= "s";
}

if ($has_description) {

    $description = trim((string)$data["description"]);

    $fields[] = "description = ?";
    $values[] = $description;
    $types .= "s";
}

// Check duplicate skill in the target role
if ($has_skill_name || $has_role_id) {

    $check_duplicate = $conn->prepare(
        "SELECT skill_id
         FROM skills
         WHERE role_id = ?
         AND skill_name = ?
         AND skill_id != ?"
    );

    $duplicate_name = $has_skill_name
        ? $skill_name : "";

    if (!$has_skill_name) {

        $get_name = $conn->prepare(
            "SELECT skill_name FROM skills WHERE skill_id = ?"
        );

        $get_name->bind_param("i", $skill_id);
        $get_name->execute();

        $name_result = $get_name->get_result();
        $name_data = $name_result->fetch_assoc();

        $duplicate_name = $name_data["skill_name"];
        $get_name->close();
    }

    $check_duplicate->bind_param(
        "isi",
        $role_id,
        $duplicate_name,
        $skill_id
    );

    $check_duplicate->execute();

    $duplicate = $check_duplicate->get_result();

    if ($duplicate->num_rows > 0) {
        echo json_encode([
            "status" => false,
            "message" => "This skill already exists for the selected career role"
        ]);

        $check_duplicate->close();
        $conn->close();
        exit;
    }

    $check_duplicate->close();
}

$types .= "i";
$values[] = $skill_id;

$sql = "UPDATE skills SET " .
       implode(", ", $fields) .
       " WHERE skill_id = ?";

$stmt = $conn->prepare($sql);
$stmt->bind_param($types, ...$values);

try {

    if ($stmt->execute()) {

        $get_skill = $conn->prepare(
            "SELECT
                s.skill_id,
                s.role_id,
                cr.role_name,
                s.skill_name,
                s.description
             FROM skills s
             INNER JOIN career_roles cr
                ON s.role_id = cr.role_id
             WHERE s.skill_id = ?"
        );

        $get_skill->bind_param("i", $skill_id);
        $get_skill->execute();

        $result = $get_skill->get_result();
        $skill = $result->fetch_assoc();

        echo json_encode([
            "status" => true,
            "message" => "Skill updated successfully",
            "skill" => [
                "skill_id" => intval($skill["skill_id"]),
                "role_id" => intval($skill["role_id"]),
                "role_name" => $skill["role_name"],
                "skill_name" => $skill["skill_name"],
                "description" => $skill["description"]
            ]
        ], JSON_PRETTY_PRINT);

        $get_skill->close();

    } else {

        echo json_encode([
            "status" => false,
            "message" => "Unable to update skill"
        ]);
    }

} catch (mysqli_sql_exception $e) {

    echo json_encode([
        "status" => false,
        "message" => "Failed to update skill"
    ]);
}

$stmt->close();
$conn->close();
?>
