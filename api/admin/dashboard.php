
<?php
header("Content-Type: application/json");
require_once "../../config/dbconnect.php";
require_once "auth.php";
$admin = requireAdminAuth($conn);
function respond($status, $message, $data = null) {
    echo json_encode([
        "status" => $status,
        "message" => $message,
        "dashboard" => $data
    ]);
    exit;
}

if ($_SERVER["REQUEST_METHOD"] !== "GET") {
    respond(false, "GET method required");
}

try {

    $queries = [
        "total_students" =>
            "SELECT COUNT(*) AS total FROM students",

        "total_career_roles" =>
            "SELECT COUNT(*) AS total FROM career_roles",

        "total_skills" =>
            "SELECT COUNT(*) AS total FROM skills",

        "total_assessments" =>
            "SELECT COUNT(*) AS total FROM assessments",

        "total_questions" =>
            "SELECT COUNT(*) AS total FROM questions",

        "total_attempts" =>
            "SELECT COUNT(*) AS total FROM assessment_attempts",

        "completed_assessments" =>
            "SELECT COUNT(*) AS total
             FROM assessment_attempts
             WHERE status = 'completed'",

        "in_progress_assessments" =>
            "SELECT COUNT(*) AS total
             FROM assessment_attempts
             WHERE status = 'in_progress'",

        "total_results" =>
            "SELECT COUNT(*) AS total FROM assessment_results"
    ];

    $dashboard = [];

    foreach ($queries as $key => $sql) {

        $result = $conn->query($sql);

        if (!$result) {
            throw new Exception("Failed to fetch " . $key);
        }

        $row = $result->fetch_assoc();

        $dashboard[$key] = (int)$row["total"];
    }

    respond(
        true,
        "Admin dashboard data retrieved successfully",
        $dashboard
    );

} catch (Exception $e) {

    respond(false, $e->getMessage());

}
?>
