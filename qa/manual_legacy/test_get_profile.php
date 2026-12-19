<!DOCTYPE html>
<html>
<head>
    <title>Test Student Profile API</title>
</head>
<body>

<h2>Student Profile API Test</h2>

<label>Student ID:</label>
<input type="number" id="student_id" value="1">

<button onclick="getProfile()">Get Profile</button>

<pre id="output"></pre>

<script>
function getProfile() {

    const student_id = document.getElementById("student_id").value;

    fetch("api/student/get_profile.php", {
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
