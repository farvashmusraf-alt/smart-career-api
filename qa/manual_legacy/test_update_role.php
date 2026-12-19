
<!DOCTYPE html>
<html>
<head>
    <title>Test Update Career Role</title>
    <meta charset="UTF-8">

    <style>
        body {
            font-family: Arial, sans-serif;
            background: #f2f4f7;
            padding: 25px;
        }

        .container {
            max-width: 550px;
            margin: 40px auto;
            background: white;
            padding: 25px;
            border-radius: 10px;
        }

        input, textarea {
            width: 100%;
            padding: 11px;
            margin: 8px 0 18px;
            box-sizing: border-box;
        }

        textarea {
            height: 100px;
        }

        button {
            width: 100%;
            padding: 12px;
            background: #1769aa;
            color: white;
            border: none;
            border-radius: 5px;
            cursor: pointer;
        }

        pre {
            background: #eeeeee;
            padding: 12px;
            white-space: pre-wrap;
            overflow-wrap: anywhere;
        }
    </style>
</head>

<body>

<div class="container">

    <h2>Update Career Role</h2>

    <label>Admin Authentication Token *</label>
    <input type="password" id="token"
           placeholder="Paste fresh admin token">

    <label>Role ID *</label>
    <input type="number" id="role_id"
           placeholder="Enter existing role ID">

    <label>New Role Name (Optional)</label>
    <input type="text" id="role_name"
           placeholder="Enter new role name">

    <label>New Description (Optional)</label>
    <textarea id="description"
              placeholder="Enter new description"></textarea>

    <p>Leave a field blank if you do not want to change it.</p>

    <button onclick="updateRole()">Update Career Role</button>

    <h3>API Response</h3>
    <pre id="output">Waiting for request...</pre>

</div>

<script>

async function updateRole() {

    const token = document.getElementById("token").value.trim();

    const roleId = parseInt(
        document.getElementById("role_id").value
    );

    const roleName = document.getElementById("role_name").value.trim();

    const description = document.getElementById("description").value.trim();

    const output = document.getElementById("output");

    if (!token) {
        output.textContent = "Enter Admin Authentication Token";
        return;
    }

    if (!roleId || roleId <= 0) {
        output.textContent = "Enter a valid Role ID";
        return;
    }

    if (!roleName && !description) {
        output.textContent =
            "Enter a new role name or description";
        return;
    }

    const requestData = {
        role_id: roleId
    };

    if (roleName !== "") {
        requestData.role_name = roleName;
    }

    if (description !== "") {
        requestData.description = description;
    }

    output.textContent = "Updating career role...";

    try {

        const response = await fetch(
            "api/admin/update_role.php",
            {
                method: "POST",
                headers: {
                    "Content-Type": "application/json",
                    "Authorization": "Bearer " + token,
                    "Accept": "application/json"
                },
                body: JSON.stringify(requestData)
            }
        );

        const data = await response.json();

        output.textContent =
            "HTTP Status: " + response.status +
            "\n\n" + JSON.stringify(data, null, 4);

    } catch (error) {

        output.textContent = "Error: " + error.message;

    }
}

</script>

</body>
</html>
