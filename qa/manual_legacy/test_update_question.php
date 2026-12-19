
<!DOCTYPE html>
<html>
<head>
    <title>Update Question API Test</title>
</head>
<body>

<div id="adminTokenPanel" style="
    max-width: 900px;
    margin: 18px auto;
    padding: 16px;
    background: #fff8e1;
    border: 1px solid #f0d58a;
    border-radius: 8px;
    box-sizing: border-box;
">
    <label for="admin_api_token" style="display:block;font-weight:bold;margin-bottom:8px;">
        Admin Authentication Token (Bearer)
    </label>
    <input
        type="password"
        id="admin_api_token"
        autocomplete="off"
        placeholder="Paste a fresh admin token from test_admin_token_login.php"
        style="width:100%;padding:11px;box-sizing:border-box;"
    >
    <small style="display:block;margin-top:7px;color:#665b36;">
        This page automatically adds the token to protected api/admin requests.
        Do not share your token or include it in screenshots.
    </small>
</div>

<script>
(function () {
    const originalFetch = window.fetch.bind(window);

    window.fetch = function (resource, options) {
        const requestUrl =
            typeof resource === "string"
                ? resource
                : (resource && resource.url ? resource.url : "");

        const isProtectedAdminApi =
            /(?:^|\/)api\/admin\/(?!login\.php(?:[?#]|$))/i.test(requestUrl);

        if (!isProtectedAdminApi) {
            return originalFetch(resource, options);
        }

        const tokenInput = document.getElementById("admin_api_token");
        const token = tokenInput ? tokenInput.value.trim() : "";

        if (!token) {
            const output =
                document.querySelector("#output") ||
                document.querySelector("#result") ||
                document.querySelector("pre");

            const message = "Please enter the Admin Authentication Token before calling this API.";

            if (output) {
                output.textContent = message;
            } else {
                alert(message);
            }

            return Promise.reject(new Error("Admin authentication token is required."));
        }

        const init = options ? { ...options } : {};
        const inheritedHeaders =
            init.headers ||
            (resource && typeof resource === "object" && resource.headers
                ? resource.headers
                : undefined);

        const headers = new Headers(inheritedHeaders || {});
        headers.set("Authorization", "Bearer " + token);
        headers.set("Accept", "application/json");
        init.headers = headers;

        return originalFetch(resource, init);
    };
})();
</script>



<h2>Update Question API Test</h2>

<form id="updateForm">
    <label>Question ID:</label><br>
    <input type="number" id="question_id" value="201"><br><br>

    <label>Assessment ID:</label><br>
    <input type="number" id="assessment_id" value="2"><br><br>

    <label>Skill ID:</label><br>
    <input type="number" id="skill_id" value="10"><br><br>

    <label>Question:</label><br>
    <textarea id="question_text" rows="3" cols="50">Which HTML tag is used to create a hyperlink?</textarea><br><br>

    <label>Option A:</label><br>
    <input type="text" id="option_a" value="&lt;a&gt;"><br><br>

    <label>Option B:</label><br>
    <input type="text" id="option_b" value="&lt;p&gt;"><br><br>

    <label>Option C:</label><br>
    <input type="text" id="option_c" value="&lt;h1&gt;"><br><br>

    <label>Option D:</label><br>
    <input type="text" id="option_d" value="&lt;div&gt;"><br><br>

    <label>Correct Answer:</label><br>
    <select id="correct_answer">
        <option value="A">A</option>
        <option value="B">B</option>
        <option value="C">C</option>
        <option value="D">D</option>
    </select><br><br>

    <label>Difficulty:</label><br>
    <select id="difficulty_level">
        <option>Easy</option>
        <option>Medium</option>
        <option>Hard</option>
    </select><br><br>

    <label>Explanation:</label><br>
    <textarea id="explanation" rows="3" cols="50">The anchor tag is used to create hyperlinks.</textarea><br><br>

    <label>Marks:</label><br>
    <input type="number" id="marks" value="1"><br><br>

    <button type="submit">Update Question</button>
</form>

<h3>API Response:</h3>
<pre id="result"></pre>

<script>
document.getElementById("updateForm").addEventListener("submit", async function(e) {
    e.preventDefault();

    const data = {
        question_id: Number(document.getElementById("question_id").value),
        assessment_id: Number(document.getElementById("assessment_id").value),
        skill_id: Number(document.getElementById("skill_id").value),
        question_text: document.getElementById("question_text").value,
        option_a: document.getElementById("option_a").value,
        option_b: document.getElementById("option_b").value,
        option_c: document.getElementById("option_c").value,
        option_d: document.getElementById("option_d").value,
        correct_answer: document.getElementById("correct_answer").value,
        difficulty_level: document.getElementById("difficulty_level").value,
        explanation: document.getElementById("explanation").value,
        marks: Number(document.getElementById("marks").value)
    };

    try {
        const response = await fetch(
            "api/admin/update_question.php",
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
