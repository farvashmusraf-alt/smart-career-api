<!DOCTYPE html>
<html>
<head>
    <title>Student Login Test</title>
</head>
<body>

    <h2>Student Login Test</h2>

    <form id="loginForm">

        <label>Email:</label><br>
        <input type="email" id="email"
               value="teststudent01@gmail.com" required>
        <br><br>

        <label>Password:</label><br>
        <input type="password" id="password"
               value="Test@12345" required>
        <br><br>

        <button type="submit">Login</button>

    </form>

    <h3>API Response:</h3>
    <pre id="result">Waiting for login...</pre>

    <script>
        document.getElementById("loginForm")
        .addEventListener("submit", async function(event) {

            event.preventDefault();

            const data = {
                email: document.getElementById("email").value,
                password: document.getElementById("password").value
            };

            try {

                const response = await fetch(
                    "api/student/login.php",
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
