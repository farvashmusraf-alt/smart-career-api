
<!DOCTYPE html>
<html>
<head>
    <title>Registration API Test</title>
</head>
<body>

    <h2>Student Registration Test</h2>

    <form id="registerForm">
        <label>Student Name:</label><br>
        <input type="text" id="name" value="Test Student" required>
        <br><br>

        <label>Email:</label><br>
        <input type="email" id="email" required>
        <br><br>

        <label>Password:</label><br>
        <input type="password" id="password" value="Test@12345" required>
        <br><br>

        <button type="submit">Register Student</button>
    </form>

    <h3>API Response:</h3>
    <pre id="result">Waiting for registration...</pre>

    <script>
        document.getElementById("registerForm")
        .addEventListener("submit", async function(event) {

            event.preventDefault();

            const data = {
                student_name: document.getElementById("name").value,
                email: document.getElementById("email").value,
                password: document.getElementById("password").value
            };

            try {
                const response = await fetch(
                    "api/student/register.php",
                    {
                        method: "POST",
                        headers: {
                            "Content-Type": "application/json"
                        },
                        body: JSON.stringify(data)
                    }
                );

                const result = await response.json();

                document.getElementById("result").textContent =
                    JSON.stringify(result, null, 4);

            } catch (error) {
                document.getElementById("result").textContent =
                    "Error: " + error.message;
            }
        });
    </script>

</body>
</html>
