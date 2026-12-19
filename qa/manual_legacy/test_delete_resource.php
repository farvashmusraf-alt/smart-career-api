
<!DOCTYPE html>
<html>
<head>
    <title>Test Delete Resource API</title>

    <style>
        body {
            font-family: Arial;
            margin: 30px;
            background: #f4f4f4;
        }

        input, button {
            padding: 10px;
            margin: 8px 0;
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



<h2>Admin - Delete Learning Resource</h2>

<label>Resource ID:</label>

<input
    type="number"
    id="resource_id"
    value="1"
    min="1"
>

<br>

<button onclick="deleteResource()">
    Delete Resource
</button>

<h3>API Response:</h3>

<pre id="result">Enter Resource ID and click Delete Resource.</pre>

<script>

function deleteResource() {

    const resourceId =
        document.getElementById("resource_id").value;

    if (!resourceId || Number(resourceId) <= 0) {
        document.getElementById("result").textContent =
            "Please enter a valid Resource ID.";
        return;
    }

    if (!confirm("Are you sure you want to delete this resource?")) {
        return;
    }

    fetch("api/admin/delete_resource.php", {

        method: "POST",

        headers: {
            "Content-Type": "application/json"
        },

        body: JSON.stringify({
            resource_id: Number(resourceId)
        })

    })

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
