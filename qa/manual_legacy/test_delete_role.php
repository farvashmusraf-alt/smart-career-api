
<!DOCTYPE html>
<html>
<head>
    <title>Delete Career Role API Test</title>
    <style>
        body {
            font-family: Arial;
            margin: 40px;
            background: #f4f4f4;
        }

        .container {
            background: white;
            padding: 25px;
            max-width: 500px;
            border-radius: 10px;
        }

        input, button {
            width: 100%;
            padding: 12px;
            margin-top: 12px;
            box-sizing: border-box;
        }

        button {
            background: #c62828;
            color: white;
            border: none;
            cursor: pointer;
        }

        pre {
            background: #eee;
            padding: 15px;
            white-space: pre-wrap;
            overflow-wrap: anywhere;
        }
    </style>
</head>
<body>

<div class="container">

    <h2>Delete Career Role API</h2>

    <label>Admin Authentication Token:</label>
    <input
        type="password"
        id="token"
        placeholder="Paste fresh admin token"
    >

    <label>Enter Role ID:</label>

    <input
        type="number"
        id="role_id"
        placeholder="Enter role ID"
    >

    <button onclick="deleteRole()">
        Delete Role
    </button>

    <h3>API Response:</h3>

    <pre id="output">Response will appear here...</pre>

</div>

<script>

async function deleteRole() {

    const token = document.getElementById("token").value.trim();

    const role_id = document.getElementById("role_id").value;

    const output = document.getElementById("output");

    if (token === "") {
        output.textContent = "Please enter Admin Authentication Token";
        return;
    }

    if (role_id === "" || Number(role_id) <= 0) {
        output.textContent = "Please enter a valid role ID";
        return;
    }

    if (!confirm("Are you sure you want to delete this career role?")) {
        output.textContent = "Deletion cancelled.";
        return;
    }

    try {

        const response = await fetch(
            "api/admin/delete_role.php",
            {
                method: "POST",
                headers: {
                    "Content-Type": "application/json",
                    "Authorization": "Bearer " + token,
                    "Accept": "application/json"
                },
                body: JSON.stringify({
                    role_id: Number(role_id)
                })
            }
        );

        const result = await response.json();

        output.textContent =
            "HTTP Status: " + response.status +
            "\n\n" + JSON.stringify(result, null, 4);

    } catch (error) {

        output.textContent = "Error: " + error.message;

    }
}

</script>

</body>
</html>
