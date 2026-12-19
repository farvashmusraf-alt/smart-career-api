
<?php
header("Content-Type: application/json");

require_once "../../config/dbconnect.php";
require_once "../../config/student_auth.php";

// Only POST method allowed
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    http_response_code(405);

    echo json_encode([
        "status" => false,
        "message" => "Only POST method is allowed"
    ]);
    exit;
}

// Authenticate student using access token
$authStudent = requireStudentAuth($conn);
$student_id = intval($authStudent["student_id"]);

// Read JSON input
$data = json_decode(file_get_contents("php://input"), true);

if (!is_array($data)) {
    http_response_code(400);

    echo json_encode([
        "status" => false,
        "message" => "Invalid JSON data"
    ]);
    exit;
}

$attempt_id = isset($data["attempt_id"])
    ? intval($data["attempt_id"]) : 0;

if ($attempt_id <= 0) {
    http_response_code(400);

    echo json_encode([
        "status" => false,
        "message" => "Valid attempt ID is required"
    ]);
    exit;
}

// Get completed assessment result belonging to authenticated student
$sql = "SELECT
            aa.attempt_id,
            s.student_name,
            cr.role_id,
            cr.role_name,
            cr.description,
            r.percentage
        FROM assessment_attempts aa
        INNER JOIN students s
            ON aa.student_id = s.student_id
        INNER JOIN assessments a
            ON aa.assessment_id = a.assessment_id
        INNER JOIN career_roles cr
            ON a.role_id = cr.role_id
        INNER JOIN assessment_results r
            ON aa.attempt_id = r.attempt_id
        WHERE aa.attempt_id = ?
          AND aa.student_id = ?
          AND aa.status = 'completed'
        LIMIT 1";

$stmt = $conn->prepare($sql);

if (!$stmt) {
    http_response_code(500);

    echo json_encode([
        "status" => false,
        "message" => "Database query preparation failed"
    ]);
    exit;
}

$stmt->bind_param("ii", $attempt_id, $student_id);
$stmt->execute();

$result = $stmt->get_result();

if ($result->num_rows === 0) {
    http_response_code(404);

    echo json_encode([
        "status" => false,
        "message" => "Completed assessment result not found"
    ]);

    $stmt->close();
    $conn->close();
    exit;
}

$student = $result->fetch_assoc();

// Calculate skills using only questions assigned to this attempt
$skill_sql = "SELECT
                  s.skill_name,
                  COUNT(aq.question_id) AS attempted,
                  SUM(
                      CASE
                          WHEN sa.is_correct = 1 THEN 1
                          ELSE 0
                      END
                  ) AS correct,
                  SUM(
                      CASE
                          WHEN sa.is_correct = 0 THEN 1
                          ELSE 0
                      END
                  ) AS wrong
              FROM assessments a
              INNER JOIN skills s
                  ON s.role_id = a.role_id
              INNER JOIN attempt_questions aq
                  ON aq.attempt_id = ?
              INNER JOIN questions q
                  ON q.question_id = aq.question_id
                  AND q.skill_id = s.skill_id
                  AND q.assessment_id = a.assessment_id
              LEFT JOIN student_answers sa
                  ON sa.question_id = q.question_id
                  AND sa.attempt_id = aq.attempt_id
              WHERE a.assessment_id = (
                  SELECT assessment_id
                  FROM assessment_attempts
                  WHERE attempt_id = ?
                    AND student_id = ?
              )
              GROUP BY s.skill_id, s.skill_name
              ORDER BY s.skill_name";

$skill_stmt = $conn->prepare($skill_sql);

if (!$skill_stmt) {
    http_response_code(500);

    echo json_encode([
        "status" => false,
        "message" => "Skill analysis query preparation failed"
    ]);

    $stmt->close();
    $conn->close();
    exit;
}

$skill_stmt->bind_param(
    "iii",
    $attempt_id,
    $attempt_id,
    $student_id
);

$skill_stmt->execute();

$skill_result = $skill_stmt->get_result();

$strong_skills = [];
$improvement_skills = [];

while ($skill = $skill_result->fetch_assoc()) {

    $attempted = intval($skill["attempted"]);
    $correct = intval($skill["correct"]);

    if ($attempted === 0) {
        continue;
    }

    $percentage = ($correct / $attempted) * 100;

    if ($percentage >= 70) {
        $strong_skills[] = $skill["skill_name"];
    } else {
        $improvement_skills[] = $skill["skill_name"];
    }
}

// Generate career recommendation based on overall percentage
$overall_percentage = floatval($student["percentage"]);

if ($overall_percentage >= 70) {

    $recommendation =
        "Good performance. Continue developing your skills in this career path.";

} elseif ($overall_percentage >= 40) {

    $recommendation =
        "Moderate performance. Improve your technical skills through regular practice.";

} else {

    $recommendation =
        "More practice is recommended. Focus on fundamental concepts and learning resources.";
}

// Send response
echo json_encode([
    "status" => true,
    "message" => "Career recommendation generated successfully",
    "student_name" => $student["student_name"],

    "career_recommendation" => [
        "role_id" => intval($student["role_id"]),
        "role_name" => $student["role_name"],
        "description" => $student["description"],
        "assessment_percentage" => $overall_percentage,
        "strong_skills" => $strong_skills,
        "skills_to_improve" => $improvement_skills,
        "suggestion" => $recommendation
    ]

], JSON_PRETTY_PRINT);

$stmt->close();
$skill_stmt->close();
$conn->close();
?>
