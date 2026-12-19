
<!DOCTYPE html>
<html>
<head>
    <title>Recent Students API Test</title>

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



<h2>Recent Students API Test</h2>

<label>Number of Students:</label>

<input type="number" id="limit" value="10" min="1" max="100">

<button onclick="getRecentStudents()">
    Load Recent Students
</button>

<h3>Student Details</h3>

<div id="studentTable"></div>

<h3>API Response</h3>

<pre id="result"></pre>

<script>

async function getRecentStudents() {

    const limit = Number(document.getElementById("limit").value);

    if (!Number.isInteger(limit) || limit < 1 || limit > 100) {
        document.getElementById("result").textContent =
            "Enter a limit between 1 and 100";
        return;
    }

    try {

        const response = await fetch(
            "api/admin/recent_students.php?limit=" + limit
        );

        const result = await response.json();

        document.getElementById("result").textContent =
            JSON.stringify(result, null, 4);

        if (result.status === true) {

            if (result.recent_students.length === 0) {
                document.getElementById("studentTable").textContent =
                    "No students found.";
                return;
            }

            let html = `
                <table>
                    <tr>
                        <th>ID</th>
                        <th>Name</th>
                        <th>Email</th>
                        <th>Phone</th>
                        <th>Department</th>
                        <th>Year</th>
                        <th>Career</th>
                        <th>Registered At</th>
                    </tr>
            `;

            result.recent_students.forEach(student => {

                const safe = value => {
                    const element = document.createElement("span");
                    element.textContent = value ?? "-";
                    return element.innerHTML;
                };

                html += `
                    <tr>
                        <td>${safe(student.student_id)}</td>
                        <td>${safe(student.student_name)}</td>
                        <td>${safe(student.email)}</td>
                        <td>${safe(student.phone)}</td>
                        <td>${safe(student.department)}</td>
                        <td>${safe(student.year_of_study)}</td>
                        <td>${safe(student.selected_career)}</td>
                        <td>${safe(student.registered_at)}</td>
                    </tr>
                `;
            });

            html += "</table>";

            document.getElementById("studentTable").innerHTML = html;

        } else {

            document.getElementById("studentTable").textContent =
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
