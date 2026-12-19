<!DOCTYPE html>
<html>
<head>
    <title>Test Submit Answers</title>
    <meta charset="UTF-8">
    <style>
        body {
            font-family: Arial, sans-serif;
            background: #f2f4f7;
            padding: 25px;
        }

        .container {
            max-width: 700px;
            margin: auto;
            background: white;
            padding: 25px;
            border-radius: 10px;
        }

        input {
            width: 100%;
            padding: 10px;
            margin: 8px 0 15px;
            box-sizing: border-box;
        }

        button {
            padding: 12px 18px;
            background: #1769aa;
            color: white;
            border: none;
            border-radius: 5px;
            cursor: pointer;
        }

        pre {
            background: #eeeeee;
            padding: 15px;
            white-space: pre-wrap;
            overflow-wrap: anywhere;
        }
    </style>
</head>
<body>

<div class="container">

    <h2>Submit Assessment Answers</h2>

    <label>Student ID</label>
    <input type="number" id="student_id" value="1">

    <label>Attempt ID</label>
    <input type="number" id="attempt_id" value="3">

    <button onclick="submitAssessment()">
        Fetch Questions and Submit All Answers
    </button>

    <h3>API Response</h3>
    <pre id="output">Waiting for submission...</pre>

</div>

<script>

async function submitAssessment() {

    const studentId = parseInt(
        document.getElementById("student_id").value
    );

    const attemptId = parseInt(
        document.getElementById("attempt_id").value
    );

    const output = document.getElementById("output");

    if (!studentId || !attemptId) {
        output.textContent = "Enter valid Student ID and Attempt ID";
        return;
    }

    output.textContent = "Fetching assigned questions...";

    try {

        // Step 1: Fetch questions assigned to this attempt
        const questionResponse = await fetch(
            "api/assessment/get_questions.php",
            {
                method: "POST",
                headers: {
                    "Content-Type": "application/json"
                },
                body: JSON.stringify({
                    student_id: studentId,
                    attempt_id: attemptId
                })
            }
        );

        const questionData = await questionResponse.json();

        if (!questionData.status) {
            output.textContent = JSON.stringify(
                questionData, null, 4
            );
            return;
        }

        const questions = questionData.questions;

        if (!Array.isArray(questions) || questions.length === 0) {
            output.textContent = "No assigned questions found";
            return;
        }

        // Step 2: Create test answers.
        // Option A is selected for every question only for API testing.
        const answers = questions.map(question => ({
            question_id: parseInt(question.question_id),
            selected_answer: "A"
        }));

        output.textContent =
            "Fetched " + questions.length +
            " assigned questions.\nSubmitting answers...";

        // Step 3: Submit all assigned answers
        const submitResponse = await fetch(
            "api/assessment/submit_answers.php",
            {
                method: "POST",
                headers: {
                    "Content-Type": "application/json"
                },
                body: JSON.stringify({
                    attempt_id: attemptId,
                    answers: answers
                })
            }
        );

        const resultData = await submitResponse.json();

        output.textContent = JSON.stringify(
            resultData, null, 4
        );

    } catch (error) {

        output.textContent = "Error: " + error.message;

    }
}

</script>

</body>
</html>