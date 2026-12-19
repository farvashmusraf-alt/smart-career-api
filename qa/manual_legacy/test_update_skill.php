
<!DOCTYPE html>
<html>
<head>
    <title>Update Skill API Test</title>

    <style>
        body {
            font-family: Arial;
            margin: 40px;
            background: #f4f4f4;
        }

        .container {
            background: white;
            padding: 25px;
            max-width: 600px;
            border-radius: 10px;
        }

        input, textarea, button {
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

    <h2>Update Skill API</h2>

    <label>Skill ID:</label>
    <input type="number" id="skill_id" placeholder="Enter skill ID">

    <label>New Career Role ID (optional):</label>
    <input type="number" id="role_id" placeholder="Leave blank to keep existing role">

    <label>New Skill Name (optional):</label>
    <input type="text" id="skill_name" placeholder="Enter new skill name">

    <label>New Description (optional):</label>
    <textarea id="description" placeholder="Enter new description"></textarea>

    <button onclick="updateSkill()">Update Skill</button>

    <h3>API Response:</h3>
    <pre id="output">Response will appear here...</pre>

</div>

<script>

async function updateSkill() {

    const skill_id = document.getElementById("skill_id").value;
    const role_id = document.getElementById("role_id").value;
    const skill_name = document.getElementById("skill_name").value;
    const description = document.getElementById("description").value;

    if (skill_id === "") {
        document.getElementById("output").textContent =
            "Please enter skill ID";
        return;
    }

    const data = {
        skill_id: Number(skill_id)
    };

    if (role_id !== "") {
        data.role_id = Number(role_id);
    }

    if (skill_name.trim() !== "") {
        data.skill_name = skill_name;
    }

    if (description.trim() !== "") {
        data.description = description;
    }

    if (
        role_id === "" &&
        skill_name.trim() === "" &&
        description.trim() === ""
    ) {
        document.getElementById("output").textContent =
            "Enter a new role ID, skill name or description";
        return;
    }

    try {

        const response = await fetch(
            "api/admin/update_skill.php",
            {
                method: "POST",
                headers: {
                    "Content-Type": "application/json"
                },
                body: JSON.stringify(data)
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
