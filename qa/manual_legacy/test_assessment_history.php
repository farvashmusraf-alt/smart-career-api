<!DOCTYPE html>
<html>
<head>
    <title>Assessment History Test</title>
</head>
<body>

<h2>Assessment History API Test</h2>

<label>Student ID:</label>
<input type="number" id="student_id" value="1">

<button onclick="getHistory()">Get Assessment History</button>

<pre id="output"></pre>

<script>
function getHistory() {

    const student_id =
        document.getElementById("student_id").value;

    fetch("api/assessment/assessment_history.php", {
        method: "POST",
        headers: {
            "Content-Type": "application/json"
        },
        body: JSON.stringify({
            student_id: Number(student_id)
        })
    })
    .then(response => response.json())
    .then(data => {
        document.getElementById("output").textContent =
            JSON.stringify(data, null, 4);
    })
    .catch(error => {
        document.getElementById("output").textContent = error;
    });
}
</script>

</body>
</html>
