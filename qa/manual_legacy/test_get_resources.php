<!DOCTYPE html>
<html>
<head>
    <title>Test Learning Resources API</title>
</head>
<body>

<h2>Learning Resources API Test</h2>

<label>Skill ID:</label>
<input type="number" id="skill_id" value="1">

<button onclick="getResources()">Get Resources</button>

<pre id="output"></pre>

<script>
function getResources() {

    const skill_id = document.getElementById("skill_id").value;

    fetch("api/resources/get_resources.php", {
        method: "POST",
        headers: {
            "Content-Type": "application/json"
        },
        body: JSON.stringify({
            skill_id: Number(skill_id)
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
