
<!DOCTYPE html>
<html>
<head>
    <title>Career Statistics API Test</title>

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
            padding: 12px;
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



<h2>Career-wise Student Statistics</h2>

<button onclick="getStatistics()">
    Load Career Statistics
</button>

<h3>Summary</h3>
<div id="summary"></div>

<h3>Career Details</h3>
<div id="careerTable"></div>

<h3>API Response</h3>
<pre id="result"></pre>

<script>

async function getStatistics() {

    try {

        const response = await fetch(
            "api/admin/career_statistics.php"
        );

        const result = await response.json();

        document.getElementById("result").textContent =
            JSON.stringify(result, null, 4);

        if (result.status === true) {

            const data = result.career_statistics;

            document.getElementById("summary").innerHTML = `
                <p>Total Career Roles: ${data.total_career_roles}</p>
                <p>Total Selected Students: ${data.total_selected_students}</p>
            `;

            let html = `
                <table>
                    <tr>
                        <th>Role ID</th>
                        <th>Career Role</th>
                        <th>Students Count</th>
                    </tr>
            `;

            data.careers.forEach(career => {

                const safe = value => {
                    const element = document.createElement("span");
                    element.textContent = value ?? "-";
                    return element.innerHTML;
                };

                html += `
                    <tr>
                        <td>${safe(career.role_id)}</td>
                        <td>${safe(career.role_name)}</td>
                        <td>${safe(career.total_students)}</td>
                    </tr>
                `;
            });

            html += "</table>";

            document.getElementById("careerTable").innerHTML = html;

        } else {

            document.getElementById("summary").textContent =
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
