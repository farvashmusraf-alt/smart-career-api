<!DOCTYPE html>
<html>
<head>
    <title>Update Student Profile</title>
</head>
<body>

<h2>Update Student Profile API Test</h2>

<label>Student ID:</label>
<input type="number" id="student_id" value="1"><br><br>

<label>Student Name:</label>
<input type="text" id="student_name" value="Test Student"><br><br>

<label>Phone:</label>
<input type="text" id="phone" value="9876543210"><br><br>

<label>Department:</label>
<input type="text" id="department" value="MCA"><br><br>

<label>Year of Study:</label>
<input type="number" id="year_of_study" value="2"><br><br>

<button onclick="updateProfile()">Update Profile</button>

<pre id="output"></pre>

<script>
function updateProfile() {

    const data = {
        student_id: Number(document.getElementById("student_id").value),
        student_name: document.getElementById("student_name").value,
        phone: document.getElementById("phone").value,
        department: document.getElementById("department").value,
        year_of_study: Number(document.getElementById("year_of_study").value)
    };

    fetch("api/student/update_profile.php", {
        method: "POST",
        headers: {
            "Content-Type": "application/json"
        },
        body: JSON.stringify(data)
    })
    .then(response => response.json())
    .then(data => {
        document.getElementById("output").textContent =
            JSON.stringify(data, null, 4);
    })
    .catch(error => {
        document.getElementById("output").textContent = error;
    });
}
</script>

</body>
</html>
