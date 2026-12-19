
<!DOCTYPE html>
<html>
<head>
    <title>Admin Logout Test</title>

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

        textarea {
            width: 100%;
            height: 100px;
            padding: 10px;
            box-sizing: border-box;
        }

        button {
            padding: 12px 20px;
            background: #dc3545;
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

    <h2>Admin Logout</h2>

    <form id="logoutForm">

        <label>Admin Bearer Token</label>

        <br><br>

        <textarea
            id="token"
            placeholder="Paste valid admin token"
            required></textarea>

        <br><br>

        <button type="submit">Logout Admin</button>

    </form>

    <h3>Logout Response</h3>

    <pre id="output">Enter token and click Logout Admin.</pre>

</div>

<script>

const form = document.getElementById("logoutForm");
const output = document.getElementById("output");

form.addEventListener("submit", async function(event) {

    event.preventDefault();

    const token =
        document.getElementById("token").value.trim();

    output.textContent = "Logging out...";

    try {

        const response = await fetch(
            "api/admin/logout.php",
            {
                method: "POST",

                headers: {
                    "Authorization": "Bearer " + token
                }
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
