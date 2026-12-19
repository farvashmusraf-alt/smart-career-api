
<!DOCTYPE html>
<html>
<head>
    <title>Test Get Learning Resources API</title>

    <style>
        body {
            font-family: Arial;
            margin: 30px;
            background: #f4f4f4;
        }

        input, button {
            padding: 10px;
            margin: 5px;
        }

        pre {
            background: white;
            padding: 15px;
            border-radius: 5px;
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



<h2>Admin - View Learning Resources</h2>

<label>Skill ID (optional):</label>

<input
    type="number"
    id="skill_id"
    placeholder="Leave empty to view all"
    min="1"
>

<button onclick="getResources(false)">
    Get All Resources
</button>

<button onclick="getResources(true)">
    Filter by Skill
</button>

<h3>API Response:</h3>

<pre id="result">Click a button to view resources.</pre>

<script>

function getResources(filterBySkill) {

    const skillId =
        document.getElementById("skill_id").value.trim();

    let url = "api/admin/get_resources.php";

    if (filterBySkill) {

        if (skillId === "" || Number(skillId) <= 0) {
            document.getElementById("result").textContent =
                "Please enter a valid Skill ID.";
            return;
        }

        url += "?skill_id=" + encodeURIComponent(skillId);
    }

    fetch(url)
    .then(response => response.json())
    .then(data => {

        document.getElementById("result").textContent =
            JSON.stringify(data, null, 4);

    })
    .catch(error => {

        document.getElementById("result").textContent =
            "Error: " + error.message;

    });
}

</script>

</body>
</html>
