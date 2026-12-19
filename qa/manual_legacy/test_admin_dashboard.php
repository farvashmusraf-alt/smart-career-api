
<!DOCTYPE html>
<html>
<head>
    <title>Admin Dashboard API Test</title>
</head>
<body>

<h2>Admin Dashboard API Test</h2>

<label>Admin Authentication Token:</label><br>
<input type="password" id="token" style="width:400px;"
       placeholder="Paste fresh admin token"><br><br>

<button onclick="getDashboard()">Load Dashboard</button>

<h3>Dashboard Statistics</h3>
<div id="dashboard"></div>

<h3>API Response</h3>
<pre id="result"></pre>

<script>
async function getDashboard() {

    const token = document.getElementById("token").value.trim();

    if (!token) {
        document.getElementById("result").textContent =
            "Please enter Admin Token";
        return;
    }

    try {

        const response = await fetch(
            "api/admin/dashboard.php",
            {
                method: "GET",
                headers: {
                    "Authorization": "Bearer " + token,
                    "Accept": "application/json"
                }
            }
        );

        const result = await response.json();

        document.getElementById("result").textContent =
            "HTTP Status: " + response.status +
            "\n\n" + JSON.stringify(result, null, 4);

        if (result.status === true) {

            const data = result.dashboard;

            document.getElementById("dashboard").innerHTML = `
                <p>Total Students: ${data.total_students}</p>
                <p>Career Roles: ${data.total_career_roles}</p>
                <p>Total Skills: ${data.total_skills}</p>
                <p>Total Assessments: ${data.total_assessments}</p>
                <p>Total Questions: ${data.total_questions}</p>
                <p>Total Attempts: ${data.total_attempts}</p>
                <p>Completed Assessments: ${data.completed_assessments}</p>
                <p>In Progress Assessments: ${data.in_progress_assessments}</p>
                <p>Total Results: ${data.total_results}</p>
            `;

        } else {

            document.getElementById("dashboard").textContent =
                result.message;

        }

    } catch (error) {

        document.getElementById("result").textContent =
            "Error: " + error.message;

    }
}
</script>

</body>
</html>
