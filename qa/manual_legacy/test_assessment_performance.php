
<!DOCTYPE html>
<html>
<head>
    <title>Assessment Performance API Test</title>

    <style>
        body {
            font-family: Arial;
            margin: 30px;
        }

        table {
            border-collapse: collapse;
            width: 100%;
            margin-top: 20px;
        }

        th, td {
            border: 1px solid #ccc;
            padding: 10px;
            text-align: left;
        }

        th {
            background: #e8e8e8;
        }

        button {
            padding: 10px 20px;
            cursor: pointer;
        }
    </style>
</head>

<body>

<div id="adminTokenPanel" style="
    max-width: 900px;
    margin: 18px auto;
    padding: 16px;
    background: #fff8e1;
    border: 1px solid #f0d58a;
    border-radius: 8px;
    box-sizing: border-box;
">
    <label for="admin_api_token" style="display:block;font-weight:bold;margin-bottom:8px;">
        Admin Authentication Token (Bearer)
    </label>
    <input
        type="password"
        id="admin_api_token"
        autocomplete="off"
        placeholder="Paste a fresh admin token from test_admin_token_login.php"
        style="width:100%;padding:11px;box-sizing:border-box;"
    >
    <small style="display:block;margin-top:7px;color:#665b36;">
        This page automatically adds the token to protected api/admin requests.
        Do not share your token or include it in screenshots.
    </small>
</div>

<script>
(function () {
    const originalFetch = window.fetch.bind(window);

    window.fetch = function (resource, options) {
        const requestUrl =
            typeof resource === "string"
                ? resource
                : (resource && resource.url ? resource.url : "");

        const isProtectedAdminApi =
            /(?:^|\/)api\/admin\/(?!login\.php(?:[?#]|$))/i.test(requestUrl);

        if (!isProtectedAdminApi) {
            return originalFetch(resource, options);
        }

        const tokenInput = document.getElementById("admin_api_token");
        const token = tokenInput ? tokenInput.value.trim() : "";

        if (!token) {
            const output =
                document.querySelector("#output") ||
                document.querySelector("#result") ||
                document.querySelector("pre");

            const message = "Please enter the Admin Authentication Token before calling this API.";

            if (output) {
                output.textContent = message;
            } else {
                alert(message);
            }

            return Promise.reject(new Error("Admin authentication token is required."));
        }

        const init = options ? { ...options } : {};
        const inheritedHeaders =
            init.headers ||
            (resource && typeof resource === "object" && resource.headers
                ? resource.headers
                : undefined);

        const headers = new Headers(inheritedHeaders || {});
        headers.set("Authorization", "Bearer " + token);
        headers.set("Accept", "application/json");
        init.headers = headers;

        return originalFetch(resource, init);
    };
})();
</script>



<h2>Assessment-wise Performance API Test</h2>

<button onclick="getPerformance()">
    Load Assessment Performance
</button>

<h3>Assessment Performance Details</h3>

<div id="performanceTable"></div>

<h3>API Response</h3>

<pre id="result"></pre>

<script>

async function getPerformance() {

    try {

        const response = await fetch(
            "api/admin/assessment_performance.php"
        );

        const result = await response.json();

        document.getElementById("result").textContent =
            JSON.stringify(result, null, 4);

        if (result.status === true) {

            if (result.assessment_performance.length === 0) {
                document.getElementById("performanceTable").textContent =
                    "No assessments found.";
                return;
            }

            const safe = value => {
                const element = document.createElement("span");
                element.textContent = value ?? "-";
                return element.innerHTML;
            };

            let html = `
                <table>
                    <tr>
                        <th>ID</th>
                        <th>Assessment</th>
                        <th>Career Role</th>
                        <th>Total Attempts</th>
                        <th>Completed</th>
                        <th>In Progress</th>
                        <th>Timed Out</th>
                        <th>Average Score</th>
                        <th>Average %</th>
                        <th>Highest %</th>
                    </tr>
            `;

            result.assessment_performance.forEach(item => {

                html += `
                    <tr>
                        <td>${safe(item.assessment_id)}</td>
                        <td>${safe(item.assessment_name)}</td>
                        <td>${safe(item.career_role)}</td>
                        <td>${safe(item.total_attempts)}</td>
                        <td>${safe(item.completed_attempts)}</td>
                        <td>${safe(item.in_progress_attempts)}</td>
                        <td>${safe(item.timed_out_attempts)}</td>
                        <td>${safe(item.average_score)}</td>
                        <td>${safe(item.average_percentage)}%</td>
                        <td>${safe(item.highest_percentage)}%</td>
                    </tr>
                `;
            });

            html += "</table>";

            document.getElementById("performanceTable").innerHTML =
                html;

        } else {

            document.getElementById("performanceTable").textContent =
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
