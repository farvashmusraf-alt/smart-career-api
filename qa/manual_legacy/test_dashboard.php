<!DOCTYPE html>
<html>
<head>
    <title>Student Dashboard API Test</title>
</head>
<body>

<h2>Student Dashboard API Test</h2>

<label>Student ID:</label>
<input type="number" id="student_id" value="1">

<button onclick="getDashboard()">Get Dashboard</button>

<pre id="output"></pre>

<script>
function getDashboard() {

    const student_id = document.getElementById("student_id").value;

    fetch("api/student/dashboard.php", {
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
