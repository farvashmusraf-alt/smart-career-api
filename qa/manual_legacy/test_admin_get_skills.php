
<!DOCTYPE html>
<html>
<head>
    <title>View All Skills API Test</title>

    <style>
        body {
            font-family: Arial;
            margin: 40px;
            background: #f4f4f4;
        }

        .container {
            background: white;
            padding: 25px;
            max-width: 900px;
            border-radius: 10px;
        }

        input, button {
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
            overflow-x: auto;
        }
    </style>
</head>

<body>

<div class="container">

    <h2>View All Skills API</h2>

    <label>Admin Authentication Token:</label>
    <input
        type="password"
        id="token"
        placeholder="Paste fresh admin token"
    >

    <button onclick="getSkills()">View All Skills</button>

    <h3>API Response:</h3>

    <pre id="output">Enter token and click the button...</pre>

</div>

<script>

async function getSkills() {

    const token = document.getElementById("token").value.trim();
    const output = document.getElementById("output");

    if (token === "") {
        output.textContent = "Please enter Admin Authentication Token";
        return;
    }

    try {

        const response = await fetch(
            "api/admin/get_skills.php",
            {
                method: "GET",
                headers: {
                    "Authorization": "Bearer " + token,
                    "Accept": "application/json"
                }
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
