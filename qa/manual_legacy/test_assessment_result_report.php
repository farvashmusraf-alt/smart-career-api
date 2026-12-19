
<!DOCTYPE html>
<html>
<head>
    <title>Assessment Result Report Test</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            margin: 30px;
            background: #f4f6f9;
        }

        .container {
            max-width: 850px;
            margin: auto;
            background: white;
            padding: 25px;
            border-radius: 10px;
        }

        input {
            padding: 10px;
            margin: 6px;
            width: 150px;
        }

        button {
            padding: 10px 18px;
            background: #198754;
            color: white;
            border: none;
            cursor: pointer;
            border-radius: 5px;
        }

        pre {
            background: #eeeeee;
            padding: 15px;
            white-space: pre-wrap;
            overflow-wrap: anywhere;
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



<div class="container">

    <h2>Assessment Result Report API Test</h2>

    <form id="reportForm">

        <input type="number"
               id="student_id"
               placeholder="Student ID">

        <input type="number"
               id="assessment_id"
               placeholder="Assessment ID">

        <input type="number"
               id="role_id"
               placeholder="Role ID">

        <input type="number"
               id="limit"
               placeholder="Limit"
               value="100">

        <br><br>

        <button type="submit">Get Reports</button>
        <button type="button" onclick="clearFilters()">
            Clear Filters
        </button>

    </form>

    <h3>API Response</h3>

    <pre id="output">Click Get Reports to view data.</pre>

</div>

<script>

const form = document.getElementById("reportForm");
const output = document.getElementById("output");

form.addEventListener("submit", async function(event) {

    event.preventDefault();

    const params = new URLSearchParams();

    const studentId =
        document.getElementById("student_id").value;

    const assessmentId =
        document.getElementById("assessment_id").value;

    const roleId =
        document.getElementById("role_id").value;

    const limit =
        document.getElementById("limit").value;

    if (studentId) {
        params.append("student_id", studentId);
    }

    if (assessmentId) {
        params.append("assessment_id", assessmentId);
    }

    if (roleId) {
        params.append("role_id", roleId);
    }

    if (limit) {
        params.append("limit", limit);
    }

    const url =
        "api/admin/assessment_result_report.php?" +
        params.toString();

    output.textContent = "Loading...";

    try {

        const response = await fetch(url);
        const data = await response.json();

        output.textContent =
            JSON.stringify(data, null, 4);

    } catch (error) {

        output.textContent =
            "Error: " + error.message;

    }

});

function clearFilters() {

    document.getElementById("student_id").value = "";
    document.getElementById("assessment_id").value = "";
    document.getElementById("role_id").value = "";
    document.getElementById("limit").value = "100";

    output.textContent = "Filters cleared.";

}

</script>

</body>
</html>
