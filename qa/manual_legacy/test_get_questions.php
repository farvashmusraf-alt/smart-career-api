<!DOCTYPE html>
<html>
<head>
    <title>Get Assigned Questions API Test</title>
</head>
<body>

<h2>Get Assigned Assessment Questions API Test</h2>

<label>Student ID:</label>
<input type="number" id="student_id" value="1">
<br><br>

<label>Attempt ID:</label>
<input type="number" id="attempt_id" placeholder="Enter attempt ID">
<br><br>

<button onclick="getQuestions()">Get Assigned Questions</button>

<pre id="output"></pre>

<script>
function getQuestions() {

    const student_id =
        Number(document.getElementById("student_id").value);

    const attempt_id =
        Number(document.getElementById("attempt_id").value);

    fetch("api/assessment/get_questions.php", {
        method: "POST",
        headers: {
            "Content-Type": "application/json"
        },
        body: JSON.stringify({
            student_id: student_id,
            attempt_id: attempt_id
        })
    })
    .then(response => response.json())
    .then(data => {
        document.getElementById("output").textContent =
            JSON.stringify(data, null, 4);
    })
    .catch(error => {
        document.getElementById("output").textContent =
            "Error: " + error;
    });
}
</script>

</body>
</html>
