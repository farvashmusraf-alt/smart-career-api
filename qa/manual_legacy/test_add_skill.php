
<!DOCTYPE html>
<html>
<head>
    <title>Add Skill API Test</title>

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
            overflow-wrap: anywhere;
        }
    </style>
</head>

<body>

<div class="container">

    <h2>Add Skill API</h2>

    <label>Admin Authentication Token:</label>
    <input
        type="password"
        id="token"
        placeholder="Paste fresh admin token"
    >

    <label>Career Role ID:</label>
    <input type="number" id="role_id" placeholder="Enter role ID">

    <label>Skill Name:</label>
    <input type="text" id="skill_name" placeholder="Enter skill name">

    <label>Description:</label>
    <textarea id="description" placeholder="Enter skill description"></textarea>

    <button onclick="addSkill()">Add Skill</button>

    <h3>API Response:</h3>
    <pre id="output">Response will appear here...</pre>

</div>

<script>

async function addSkill() {

    const token = document.getElementById("token").value.trim();
    const role_id = document.getElementById("role_id").value;
    const skill_name = document.getElementById("skill_name").value.trim();
    const description = document.getElementById("description").value.trim();

    const output = document.getElementById("output");

    if (token === "") {
        output.textContent = "Please enter Admin Authentication Token";
        return;
    }

    if (role_id === "" || Number(role_id) <= 0 || skill_name === "") {
        output.textContent = "Please enter a valid role ID and skill name";
        return;
    }

    try {

        const response = await fetch(
            "api/admin/add_skill.php",
            {
                method: "POST",
                headers: {
                    "Content-Type": "application/json",
                    "Authorization": "Bearer " + token,
                    "Accept": "application/json"
                },
                body: JSON.stringify({
                    role_id: Number(role_id),
                    skill_name: skill_name,
                    description: description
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
