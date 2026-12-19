
<!DOCTYPE html>
<html>
<head>
    <title>Test View Career Roles</title>
    <meta charset="UTF-8">

    <style>
        body {
            font-family: Arial, sans-serif;
            background: #f2f4f7;
            padding: 25px;
        }

        .container {
            max-width: 700px;
            margin: 40px auto;
            background: white;
            padding: 25px;
            border-radius: 10px;
        }

        input {
            width: 100%;
            padding: 12px;
            box-sizing: border-box;
            margin-bottom: 15px;
        }

        button {
            padding: 12px 18px;
            background: #1769aa;
            color: white;
            border: none;
            border-radius: 5px;
            cursor: pointer;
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

<div class="container">

    <h2>View All Career Roles</h2>

    <label>Admin Authentication Token:</label>

    <input
        type="password"
        id="token"
        placeholder="Paste fresh admin token"
    >

    <p>Click the button to retrieve all career roles.</p>

    <button onclick="getRoles()">View Career Roles</button>

    <h3>API Response</h3>

    <pre id="output">Waiting for request...</pre>

</div>

<script>

async function getRoles() {

    const output = document.getElementById("output");

    const token = document.getElementById("token").value.trim();

    if (!token) {
        output.textContent = "Please enter Admin Authentication Token.";
        return;
    }

    output.textContent = "Loading career roles...";

    try {

        const response = await fetch(
            "api/admin/get_roles.php",
            {
                method: "GET",
                headers: {
                    "Authorization": "Bearer " + token,
                    "Accept": "application/json"
                }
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
