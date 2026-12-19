<?php

header("Content-Type: application/json");

// Allow only GET method
if ($_SERVER["REQUEST_METHOD"] !== "GET") {
    http_response_code(405);

    echo json_encode([
        "status" => false,
        "message" => "Only GET method is allowed"
    ]);
    exit;
}

header("Access-Control-Allow-Methods: GET");

require_once "../../config/dbconnect.php";
require_once "auth.php";

// Verify admin authentication
$admin = requireAdminAuth($conn);

// Optional filters
$student_id = isset($_GET['student_id'])
    ? intval($_GET['student_id']) : 0;

$role_id = isset($_GET['role_id'])
    ? intval($_GET['role_id']) : 0;

$assessment_id = isset($_GET['assessment_id'])
    ? intval($_GET['assessment_id']) : 0;

// Base query
$sql = "
    SELECT
        st.student_id,
        st.student_name,
        st.email,
        cr.role_id,
        cr.role_name,
        s.skill_id,
        s.skill_name,
        COUNT(sa.answer_id) AS total_questions,
        SUM(
            CASE WHEN sa.is_correct = 1 THEN 1 ELSE 0 END
        ) AS correct_answers,
        SUM(
            CASE WHEN sa.is_correct = 0 THEN 1 ELSE 0 END
        ) AS wrong_answers,
        COUNT(DISTINCT aa.attempt_id) AS total_attempts

    FROM student_answers sa

    INNER JOIN assessment_attempts aa
        ON sa.attempt_id = aa.attempt_id

    INNER JOIN assessment_results ar
        ON aa.attempt_id = ar.attempt_id

    INNER JOIN students st
        ON aa.student_id = st.student_id

    INNER JOIN questions q
        ON sa.question_id = q.question_id

    INNER JOIN skills s
        ON q.skill_id = s.skill_id

    INNER JOIN career_roles cr
        ON s.role_id = cr.role_id

    WHERE aa.status = 'completed'
";

$types = "";
$params = [];

// Student filter
if ($student_id > 0) {
    $sql .= " AND st.student_id = ?";
    $types .= "i";
    $params[] = $student_id;
}

// Career role filter
if ($role_id > 0) {
    $sql .= " AND cr.role_id = ?";
    $types .= "i";
    $params[] = $role_id;
}

// Assessment filter
if ($assessment_id > 0) {
    $sql .= " AND aa.assessment_id = ?";
    $types .= "i";
    $params[] = $assessment_id;
}

// Grouping and ordering
$sql .= "
    GROUP BY
        st.student_id,
        st.student_name,
        st.email,
        cr.role_id,
        cr.role_name,
        s.skill_id,
        s.skill_name

    ORDER BY
        st.student_name ASC,
        s.skill_name ASC
";

// Prepare query
$stmt = $conn->prepare($sql);

if (!$stmt) {
    http_response_code(500);

    echo json_encode([
        "status" => false,
        "message" => "Query preparation failed"
    ]);

    $conn->close();
    exit;
}

// Bind optional filters
if (!empty($params)) {
    if (!$stmt->bind_param($types, ...$params)) {
        http_response_code(500);

        echo json_encode([
            "status" => false,
            "message" => "Failed to bind query parameters"
        ]);

        $stmt->close();
        $conn->close();
        exit;
    }
}

// Execute query
if (!$stmt->execute()) {
    http_response_code(500);

    echo json_encode([
        "status" => false,
        "message" => "Failed to retrieve skill gap reports"
    ]);

    $stmt->close();
    $conn->close();
    exit;
}

// Retrieve results
$result = $stmt->get_result();

$reports = [];

$total_skill_records = 0;
$total_correct = 0;
$total_wrong = 0;

while ($row = $result->fetch_assoc()) {

    $total_questions = (int)$row['total_questions'];
    $correct = (int)$row['correct_answers'];
    $wrong = (int)$row['wrong_answers'];

    $percentage = $total_questions > 0
        ? round(($correct / $total_questions) * 100, 2)
        : 0;

    if ($total_questions == 0) {
        $skill_level = "Not Assessed";
    } elseif ($percentage >= 70) {
        $skill_level = "Strong";
    } elseif ($percentage >= 40) {
        $skill_level = "Moderate";
    } else {
        $skill_level = "Needs Improvement";
    }

    $reports[] = [
        "student_id" => (int)$row['student_id'],
        "student_name" => $row['student_name'],
        "email" => $row['email'],

        "role_id" => (int)$row['role_id'],
        "role_name" => $row['role_name'],

        "skill_id" => (int)$row['skill_id'],
        "skill_name" => $row['skill_name'],

        "total_questions" => $total_questions,
        "correct_answers" => $correct,
        "wrong_answers" => $wrong,

        "percentage" => $percentage,
        "skill_level" => $skill_level,
        "total_attempts" => (int)$row['total_attempts']
    ];

    $total_skill_records++;
    $total_correct += $correct;
    $total_wrong += $wrong;
}

$stmt->close();

// Summary
$summary = [
    "total_skill_records" => $total_skill_records,
    "total_correct_answers" => $total_correct,
    "total_wrong_answers" => $total_wrong
];

// Final response
echo json_encode([
    "status" => true,
    "message" => "Skill gap reports retrieved successfully",
    "summary" => $summary,
    "reports" => $reports
], JSON_PRETTY_PRINT);

$conn->close();

?>