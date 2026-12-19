<!DOCTYPE html>
<html>
<head>
    <title>Test Update Assessment API</title>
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



<h2>Update Assessment API Test</h2>

<label>Assessment ID:</label><br>
<input type="number" id="assessment_id" value="5"><br><br>

<label>Career Role ID:</label><br>
<input type="number" id="role_id" value="1"><br><br>

<label>Assessment Name:</label><br>
<input type="text" id="assessment_name"
       value="Software Developer Updated Test"><br><br>

<label>Total Questions:</label><br>
<input type="number" id="total_questions" value="50"><br><br>

<label>Duration (Minutes):</label><br>
<input type="number" id="duration_minutes" value="60"><br><br>

<button onclick="updateAssessment()">Update Assessment</button>

<h3>API Response:</h3>
<pre id="result"></pre>

<script>
function updateAssessment() {

    const data = {
        assessment_id: Number(document.getElementById("assessment_id").value),
        role_id: Number(document.getElementById("role_id").value),
        assessment_name: document.getElementById("assessment_name").value,
        total_questions: Number(document.getElementById("total_questions").value),
        duration_minutes: Number(document.getElementById("duration_minutes").value)
    };

    fetch("api/admin/update_assessment.php", {
        method: "POST",
        headers: {
            "Content-Type": "application/json"
        },
        body: JSON.stringify(data)
    })
    .then(response => response.json())
    .then(data => {
        document.getElementById("result").textContent =
            JSON.stringify(data, null, 4);
    })
    .catch(error => {
        document.getElementById("result").textContent =
            "Error: " + error;
    });
}
</script>

</body>
</html>