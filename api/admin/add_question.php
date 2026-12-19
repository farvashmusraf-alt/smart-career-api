
<?php

header("Content-Type: application/json");

require_once "../../config/dbconnect.php";
require_once "auth.php";

// Allow only POST method
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    http_response_code(405);
    echo json_encode([
        "status" => false,
        "message" => "Only POST method is allowed"
    ]);
    exit;
}

// Verify admin authentication
$admin = requireAdminAuth($conn);

// Read JSON input
$data = json_decode(file_get_contents("php://input"), true);

if (!is_array($data)) {
    http_response_code(400);
    echo json_encode([
        "status" => false,
        "message" => "Invalid JSON input"
    ]);
    exit;
}

// Validate text fields
$text_fields = [
    "question_text",
    "option_a",
    "option_b",
    "option_c",
    "option_d",
    "correct_answer",
    "difficulty_level",
    "explanation"
];

foreach ($text_fields as $field) {
    if (isset($data[$field]) && !is_string($data[$field])) {
        http_response_code(400);
        echo json_encode([
            "status" => false,
            "message" => "Invalid input type for " . $field
        ]);
        exit;
    }
}

$assessment_id = (int)($data["assessment_id"] ?? 0);
$skill_id = (int)($data["skill_id"] ?? 0);

$question_text = trim($data["question_text"] ?? "");

$option_a = trim($data["option_a"] ?? "");
$option_b = trim($data["option_b"] ?? "");
$option_c = trim($data["option_c"] ?? "");
$option_d = trim($data["option_d"] ?? "");

$correct_answer = strtoupper(trim($data["correct_answer"] ?? ""));
$difficulty_level = trim($data["difficulty_level"] ?? "Medium");
$explanation = trim($data["explanation"] ?? "");

$marks = isset($data["marks"]) ? (int)$data["marks"] : 1;

// Basic validation
if ($assessment_id <= 0 || $skill_id <= 0) {
    http_response_code(400);
    echo json_encode([
        "status" => false,
        "message" => "Valid assessment ID and skill ID are required"
    ]);
    exit;
}

if ($question_text === "") {
    http_response_code(400);
    echo json_encode([
        "status" => false,
        "message" => "Question text is required"
    ]);
    exit;
}

$options = [
    "Option A" => $option_a,
    "Option B" => $option_b,
    "Option C" => $option_c,
    "Option D" => $option_d
];

foreach ($options as $name => $value) {
    if ($value === "") {
        http_response_code(400);
        echo json_encode([
            "status" => false,
            "message" => "$name is required"
        ]);
        exit;
    }

    if (strlen($value) > 255) {
        http_response_code(400);
        echo json_encode([
            "status" => false,
            "message" => "$name must not exceed 255 characters"
        ]);
        exit;
    }
}

if (!in_array($correct_answer, ["A", "B", "C", "D"], true)) {
    http_response_code(400);
    echo json_encode([
        "status" => false,
        "message" => "Correct answer must be A, B, C or D"
    ]);
    exit;
}

if (!in_array($difficulty_level, ["Easy", "Medium", "Hard"], true)) {
    http_response_code(400);
    echo json_encode([
        "status" => false,
        "message" => "Difficulty must be Easy, Medium or Hard"
    ]);
    exit;
}

if ($marks <= 0) {
    http_response_code(400);
    echo json_encode([
        "status" => false,
        "message" => "Marks must be greater than 0"
    ]);
    exit;
}

// Check assessment
$stmt = $conn->prepare(
    "SELECT assessment_id, role_id
     FROM assessments
     WHERE assessment_id = ?"
);

if (!$stmt) {
    http_response_code(500);
    echo json_encode(["status" => false, "message" => "Database query failed"]);
    $conn->close();
    exit;
}

$stmt->bind_param("i", $assessment_id);

if (!$stmt->execute()) {
    http_response_code(500);
    echo json_encode(["status" => false, "message" => "Database query failed"]);
    $stmt->close();
    $conn->close();
    exit;
}

$assessment_result = $stmt->get_result();

if ($assessment_result->num_rows === 0) {
    http_response_code(404);
    echo json_encode([
        "status" => false,
        "message" => "Assessment not found"
    ]);
    $stmt->close();
    $conn->close();
    exit;
}

$assessment = $assessment_result->fetch_assoc();
$stmt->close();

// Check skill
$stmt = $conn->prepare(
    "SELECT skill_id, skill_name, role_id
     FROM skills
     WHERE skill_id = ?"
);

if (!$stmt) {
    http_response_code(500);
    echo json_encode(["status" => false, "message" => "Database query failed"]);
    $conn->close();
    exit;
}

$stmt->bind_param("i", $skill_id);

if (!$stmt->execute()) {
    http_response_code(500);
    echo json_encode(["status" => false, "message" => "Database query failed"]);
    $stmt->close();
    $conn->close();
    exit;
}

$skill_result = $stmt->get_result();

if ($skill_result->num_rows === 0) {
    http_response_code(404);
    echo json_encode([
        "status" => false,
        "message" => "Skill not found"
    ]);
    $stmt->close();
    $conn->close();
    exit;
}

$skill = $skill_result->fetch_assoc();
$stmt->close();

// Check role compatibility
if ((int)$assessment["role_id"] !== (int)$skill["role_id"]) {
    http_response_code(400);
    echo json_encode([
        "status" => false,
        "message" => "Selected skill does not belong to this assessment's career role"
    ]);
    $conn->close();
    exit;
}

// Check duplicate question
$stmt = $conn->prepare(
    "SELECT question_id
     FROM questions
     WHERE assessment_id = ?
       AND question_text = ?"
);

if (!$stmt) {
    http_response_code(500);
    echo json_encode(["status" => false, "message" => "Database query failed"]);
    $conn->close();
    exit;
}

$stmt->bind_param("is", $assessment_id, $question_text);

if (!$stmt->execute()) {
    http_response_code(500);
    echo json_encode(["status" => false, "message" => "Database query failed"]);
    $stmt->close();
    $conn->close();
    exit;
}

$duplicate_result = $stmt->get_result();

if ($duplicate_result->num_rows > 0) {
    http_response_code(409);
    echo json_encode([
        "status" => false,
        "message" => "This question already exists in the selected assessment"
    ]);
    $stmt->close();
    $conn->close();
    exit;
}

$stmt->close();

// Insert question
$stmt = $conn->prepare(
    "INSERT INTO questions
    (
        assessment_id,
        skill_id,
        question_text,
        option_a,
        option_b,
        option_c,
        option_d,
        correct_answer,
        difficulty_level,
        explanation,
        marks
    )
    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
);

if (!$stmt) {
    http_response_code(500);
    echo json_encode(["status" => false, "message" => "Unable to prepare question insertion"]);
    $conn->close();
    exit;
}

$stmt->bind_param(
    "iissssssssi",
    $assessment_id,
    $skill_id,
    $question_text,
    $option_a,
    $option_b,
    $option_c,
    $option_d,
    $correct_answer,
    $difficulty_level,
    $explanation,
    $marks
);

if ($stmt->execute()) {
    http_response_code(201);

    echo json_encode([
        "status" => true,
        "message" => "Question added successfully",
        "question" => [
            "question_id" => $stmt->insert_id,
            "assessment_id" => $assessment_id,
            "skill_id" => $skill_id,
            "skill_name" => $skill["skill_name"],
            "question_text" => $question_text,
            "option_a" => $option_a,
            "option_b" => $option_b,
            "option_c" => $option_c,
            "option_d" => $option_d,
            "correct_answer" => $correct_answer,
            "difficulty_level" => $difficulty_level,
            "explanation" => $explanation,
            "marks" => $marks
        ]
    ]);
} else {
    http_response_code(500);
    echo json_encode([
        "status" => false,
        "message" => "Failed to add question"
    ]);
}

$stmt->close();
$conn->close();

?>
