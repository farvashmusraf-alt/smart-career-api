<!DOCTYPE html>
<html>
<head>
    <title>Career Selection Test</title>
</head>
<body>

    <h2>Student Career Selection</h2>

    <form id="careerForm">

        <label>Student ID:</label><br>
        <input type="number" id="student_id" value="1" required>
        <br><br>

        <label>Select Career:</label><br>

        <select id="role_id">
            <option value="1">Software Developer</option>
            <option value="2">Web Developer</option>
            <option value="3">Python Developer</option>
            <option value="4">Data Analyst</option>
        </select>

        <br><br>

        <button type="submit">Save Career</button>

    </form>

    <h3>API Response:</h3>
    <pre id="result">Waiting...</pre>

    <script>
        document.getElementById("careerForm")
        .addEventListener("submit", async function(event) {

            event.preventDefault();

            const data = {
                student_id: Number(
                    document.getElementById("student_id").value
                ),
                role_id: Number(
                    document.getElementById("role_id").value
                )
            };

            try {

                const response = await fetch(
                    "api/career/select_role.php",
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
