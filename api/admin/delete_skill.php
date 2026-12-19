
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

// Check whether skill exists
$check = $conn->prepare(
    "SELECT skill_id, role_id, skill_name
     FROM skills
     WHERE skill_id = ?"
);

$check->bind_param("i", $skill_id);
$check->execute();

$result = $check->get_result();

if ($result->num_rows === 0) {
    echo json_encode([
        "status" => false,
        "message" => "Skill not found"
    ]);

    $check->close();
    $conn->close();
    exit;
}

$skill = $result->fetch_assoc();
$check->close();

// Delete skill
$delete = $conn->prepare(
    "DELETE FROM skills WHERE skill_id = ?"
);

$delete->bind_param("i", $skill_id);

try {

    if ($delete->execute() && $delete->affected_rows > 0) {

        echo json_encode([
            "status" => true,
            "message" => "Skill deleted successfully",
            "deleted_skill" => [
                "skill_id" => intval($skill["skill_id"]),
                "role_id" => intval($skill["role_id"]),
                "skill_name" => $skill["skill_name"]
            ]
        ], JSON_PRETTY_PRINT);

    } else {

        echo json_encode([
            "status" => false,
            "message" => "Unable to delete skill"
        ]);
    }

} catch (mysqli_sql_exception $e) {

    if ($e->getCode() == 1451) {

        echo json_encode([
            "status" => false,
            "message" => "Cannot delete skill because it is used in related records"
        ]);

    } else {

        echo json_encode([
            "status" => false,
            "message" => "Failed to delete skill"
        ]);
    }
}

$delete->close();
$conn->close();
?>
