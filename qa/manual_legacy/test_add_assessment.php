<!DOCTYPE html>
<html>
<head>
    <title>Add Assessment API Test</title>

    <style>
        body {
            font-family: Arial;
            margin: 40px;
            background: #f4f4f4;
        }

        .container {
            background: white;
            padding: 25px;
            max-width: 550px;
            border-radius: 10px;
        }

        input, button {
            width: 100%;
            padding: 12px;
            margin-top: 12px;
            box-sizing: border-box;
        }

        button {
            background: #1976d2;
            color: white;
            border: none;
            cursor: pointer;
        }

        pre {
            background: #eee;
            padding: 15px;
            white-space: pre-wrap;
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

    <h2>Add Assessment API</h2>

    <label>Career Role ID:</label>
    <input type="number" id="role_id" placeholder="Enter role ID">

    <label>Assessment Name:</label>
    <input type="text" id="assessment_name"
           placeholder="Enter assessment name">

    <label>Total Questions:</label>
    <input type="number" id="total_questions"
           value="20">

    <label>Duration (Minutes):</label>
    <input type="number" id="duration_minutes"
           value="30">

    <button onclick="addAssessment()">Add Assessment</button>

    <h3>API Response:</h3>

    <pre id="output">Response will appear here...</pre>

</div>

<script>

async function addAssessment() {

    const role_id = document.getElementById("role_id").value;
    const assessment_name =
        document.getElementById("assessment_name").value;

    const total_questions =
        document.getElementById("total_questions").value;

    const duration_minutes =
        document.getElementById("duration_minutes").value;

    if (role_id === "" || assessment_name.trim() === "") {
        document.getElementById("output").textContent =
            "Please enter role ID and assessment name";
        return;
    }

    try {

        const response = await fetch(
            "api/admin/add_assessment.php",
            {
                method: "POST",
                headers: {
                    "Content-Type": "application/json"
                },
                body: JSON.stringify({
                    role_id: Number(role_id),
                    assessment_name: assessment_name,
                    total_questions: Number(total_questions),
                    duration_minutes: Number(duration_minutes)
                })
            }
        );

        const result = await response.json();

        document.getElementById("output").textContent =
            JSON.stringify(result, null, 4);

    } catch (error) {

        document.getElementById("output").textContent =
            "Error: " + error.message;

    }
}

</script>

</body>
</html>
