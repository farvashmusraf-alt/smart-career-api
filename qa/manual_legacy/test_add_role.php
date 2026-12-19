
<!DOCTYPE html>
<html>
<head>
    <title>Test Add Career Role</title>
    <meta charset="UTF-8">

    <style>
        body {
            font-family: Arial, sans-serif;
            background: #f2f4f7;
            padding: 25px;
        }

        .container {
            max-width: 500px;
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

    <h2>Add Career Role</h2>

    <label>Admin Authentication Token</label>
    <input
        type="password"
        id="token"
        placeholder="Paste fresh admin token"
    >

    <label>Career Role Name</label>
    <input
        type="text"
        id="role_name"
        placeholder="Example: Android Developer"
    >

    <label>Description</label>
    <textarea
        id="description"
        placeholder="Enter career role description"
    ></textarea>

    <button onclick="addRole()">Add Career Role</button>

    <h3>API Response</h3>
    <pre id="output">Waiting for submission...</pre>

</div>

<script>

async function addRole() {

    const token = document.getElementById("token").value.trim();

    const roleName = document.getElementById("role_name").value.trim();

    const description = document.getElementById("description").value.trim();

    const output = document.getElementById("output");

    if (!token) {
        output.textContent = "Please enter Admin Authentication Token.";
        return;
    }

    if (!roleName) {
        output.textContent = "Please enter Career Role Name.";
        return;
    }

    output.textContent = "Processing...";

    try {

        const response = await fetch(
            "api/admin/add_role.php",
            {
                method: "POST",
                headers: {
                    "Content-Type": "application/json",
                    "Authorization": "Bearer " + token,
                    "Accept": "application/json"
                },
                body: JSON.stringify({
                    role_name: roleName,
                    description: description
                })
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
