<!DOCTYPE html>
<html>
<head>
    <title>Test Career Recommendation</title>
</head>
<body>

<h2>Career Recommendation API Test</h2>

<label>Attempt ID:</label>
<input type="number" id="attempt_id" value="2">

<button onclick="getRecommendation()">Get Recommendation</button>

<pre id="output"></pre>

<script>
function getRecommendation() {

    const attempt_id = document.getElementById("attempt_id").value;

    fetch("api/career/get_recommendation.php", {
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
