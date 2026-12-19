<!DOCTYPE html>
<html>
<head>
    <title>Test Skill Gap Analysis</title>
</head>
<body>

<h2>Skill Gap Analysis API Test</h2>

<label>Attempt ID:</label>
<input type="number" id="attempt_id" value="2">

<button onclick="analyzeSkills()">Analyze Skills</button>

<pre id="output"></pre>

<script>
function analyzeSkills() {

    const attempt_id = document.getElementById("attempt_id").value;

    fetch("api/assessment/skill_gap_analysis.php", {
        method: "POST",
        headers: {
            "Content-Type": "application/json"
        },
        body: JSON.stringify({
            attempt_id: Number(attempt_id)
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
