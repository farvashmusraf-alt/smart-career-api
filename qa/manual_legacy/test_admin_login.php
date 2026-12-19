<!DOCTYPE html>
<html>
<head>
    <title>Test Admin Login</title>
    <meta charset="UTF-8">

    <style>
        body {
            font-family: Arial, sans-serif;
            background: #f2f4f7;
            padding: 25px;
        }

        .container {
            max-width: 450px;
            margin: 40px auto;
            background: white;
            padding: 25px;
            border-radius: 10px;
        }

        input {
            width: 100%;
            padding: 11px;
            margin: 8px 0 18px;
            box-sizing: border-box;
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

    <h2>Admin Login Test</h2>

    <label>Username</label>
    <input type="text" id="username" value="admin">

    <label>Password</label>
    <input type="password" id="password" value="Admin@123">

    <button onclick="adminLogin()">Login</button>

    <h3>API Response</h3>
    <pre id="output">Waiting for login...</pre>

</div>

<script>

async function adminLogin() {

    const username = document.getElementById("username").value.trim();
    const password = document.getElementById("password").value;

    const output = document.getElementById("output");

    if (!username || !password) {
        output.textContent = "Enter username and password";
        return;
    }

    output.textContent = "Checking admin login...";

    try {

        const response = await fetch(
            "api/admin/login.php",
            {
                method: "POST",
                headers: {
                    "Content-Type": "application/json"
                },
                body: JSON.stringify({
                    username: username,
                    password: password
                })
            }
        );

        const data = await response.json();

        output.textContent = JSON.stringify(data, null, 4);

    } catch (error) {

        output.textContent = "Error: " + error.message;

    }
}

</script>

</body>
</html>