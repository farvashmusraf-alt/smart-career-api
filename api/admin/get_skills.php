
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

$sql = "
    SELECT
        s.skill_id,
        s.role_id,
        cr.role_name,
        s.skill_name,
        s.description
    FROM skills s
    INNER JOIN career_roles cr
        ON s.role_id = cr.role_id
    ORDER BY s.skill_id ASC
";

$result = $conn->query($sql);

if (!$result) {
    echo json_encode([
        "status" => false,
        "message" => "Unable to retrieve skills"
    ]);
    $conn->close();
    exit;
}

$skills = [];

while ($row = $result->fetch_assoc()) {
    $skills[] = [
        "skill_id" => intval($row["skill_id"]),
        "role_id" => intval($row["role_id"]),
        "role_name" => $row["role_name"],
        "skill_name" => $row["skill_name"],
        "description" => $row["description"]
    ];
}

echo json_encode([
    "status" => true,
    "message" => "Skills retrieved successfully",
    "total_skills" => count($skills),
    "skills" => $skills
], JSON_PRETTY_PRINT);

$conn->close();
?>
