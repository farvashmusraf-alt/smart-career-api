<!DOCTYPE html>
<html>
<head>
    <title>Start Assessment API Test</title>
</head>
<body>

<h2>Start / Resume Assessment API Test</h2>

<label>Student ID:</label>
<input type="number" id="student_id" value="1">
<br><br>

<label>Assessment ID:</label>
<input type="number" id="assessment_id" value="1">
<br><br>

<button onclick="startAssessment()">Start / Resume Assessment</button>

<pre id="output"></pre>

<script>
function startAssessment() {

    const student_id =
        Number(document.getElementById("student_id").value);

    const assessment_id =
        Number(document.getElementById("assessment_id").value);

    fetch("api/assessment/start_assessment.php", {
        method: "POST",
        headers: {
            "Content-Type": "application/json"
        },
        body: JSON.stringify({
            student_id: student_id,
            assessment_id: assessment_id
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
