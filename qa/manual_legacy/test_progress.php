<!DOCTYPE html>
<html>
<head>
    <title>Student Progress API Test</title>
</head>
<body>

    <h2>Student Progress API Test</h2>

    <label>Student ID:</label>
    <input type="number" id="student_id" value="1">

    <button onclick="getProgress()">Get Student Progress</button>

    <pre id="output"></pre>

    <script>
    function getProgress() {

        const student_id =
            document.getElementById("student_id").value;

        fetch("api/student/progress.php", {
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
            document.getElementById("output").textContent =
                "Error: " + error;
        });
    }
    </script>

</body>
</html>
