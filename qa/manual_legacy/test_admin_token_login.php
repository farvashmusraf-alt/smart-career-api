
<!DOCTYPE html>
<html>
<head>
    <title>Admin Token Login Test</title>

    <style>
        body {
            font-family: Arial, sans-serif;
            background: #f4f6f9;
            padding: 30px;
        }

        .container {
            max-width: 650px;
            margin: auto;
            background: white;
            padding: 25px;
            border-radius: 10px;
        }

        input {
            width: 95%;
            padding: 12px;
            margin: 8px 0;
            box-sizing: border-box;
        }

        button {
            padding: 12px 20px;
            background: #198754;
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

    <h2>Admin Token Login</h2>

    <form id="loginForm">

        <label>Username</label>
        <input
            type="text"
            id="username"
            value="admin"
            required>

        <label>Password</label>
        <input
            type="password"
            id="password"
            placeholder="Enter admin password"
            required>

        <br><br>

        <button type="submit">Login</button>

    </form>

    <h3>Login Response</h3>

    <pre id="output">Enter admin credentials and login.</pre>

</div>

<script>

const form = document.getElementById("loginForm");
const output = document.getElementById("output");

form.addEventListener("submit", async function(event) {

    event.preventDefault();

    const username =
        document.getElementById("username").value.trim();

    const password =
        document.getElementById("password").value;

    output.textContent = "Authenticating...";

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

        output.textContent =
            JSON.stringify(data, null, 4);

    } catch (error) {

        output.textContent =
            "Error: " + error.message;

    }

});

</script>

</body>
</html>
