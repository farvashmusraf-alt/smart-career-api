(() => {
"use strict";

const $ = (selector, scope = document) => scope.querySelector(selector);
const $$ = (selector, scope = document) => Array.from(scope.querySelectorAll(selector));
const state = {
    view: "dashboard",
    roles: [],
    skills: [],
    assessments: [],
    questions: [],
    resources: [],
    students: [],
    reports: { results: [], gaps: [], students: [] },
    reportTab: "results",
    reportFilters: { role_id: "", assessment_id: "" },
    searchTimer: null
};

const titles = {
    dashboard: ["Overview", "A clear view of activity across your Smart Career System."],
    careers: ["Career roles", "Create and maintain the career paths available to students."],
    skills: ["Skills", "Organise the skills connected to each career path."],
    assessments: ["Assessments", "Manage assessment settings for each career role."],
    questions: ["Question bank", "Build and maintain the questions used in assessments."],
    students: ["Students", "Review student profiles, activity and account access."],
    resources: ["Learning resources", "Share useful videos, PDFs and websites by skill."],
    reports: ["Reports & analytics", "Understand assessment outcomes, skill gaps and student progress."]
};

function esc(value) {
    return String(value ?? "").replace(/[&<>"']/g, ch => ({
        "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;"
    }[ch]));
}
function number(value) {
    return Number(value || 0).toLocaleString("en-IN");
}
function date(value) {
    if (!value) return "—";
    const d = new Date(String(value).replace(" ", "T"));
    return Number.isNaN(d.getTime()) ? esc(value) : d.toLocaleDateString("en-IN", { day: "2-digit", month: "short", year: "numeric" });
}
function timeAgo(value) {
    if (!value) return "—";
    const d = new Date(String(value).replace(" ", "T"));
    if (Number.isNaN(d.getTime())) return esc(value);
    const diff = Math.max(0, Date.now() - d.getTime());
    const mins = Math.floor(diff / 60000);
    if (mins < 60) return `${mins} min ago`;
    const hours = Math.floor(mins / 60);
    if (hours < 24) return `${hours} hr ago`;
    const days = Math.floor(hours / 24);
    return `${days} day${days === 1 ? "" : "s"} ago`;
}
function badge(value) {
    const key = String(value || "neutral").toLowerCase().replace(/\s+/g, "_");
    const cls = ["active","inactive","strong","moderate","completed","in_progress","timed_out","needs_improvement"].includes(key)
        ? key : "neutral";
    return `<span class="badge ${cls}">${esc(value || "—")}</span>`;
}
function toast(message, type = "success") {
    const root = $("#toastRoot");
    const el = document.createElement("div");
    el.className = `toast ${type}`;
    el.textContent = message;
    root.appendChild(el);
    setTimeout(() => el.remove(), 3600);
}
function setBusy(button, busy, label = "Saving…") {
    if (!button) return;
    if (busy) {
        button.dataset.original = button.innerHTML;
        button.disabled = true;
        button.innerHTML = `<span class="spinner"></span>${label}`;
    } else {
        button.disabled = false;
        if (button.dataset.original) button.innerHTML = button.dataset.original;
    }
}
async function api(endpoint, params = {}, body = null) {
    const url = new URL("api_proxy.php", window.location.href);
    url.searchParams.set("endpoint", endpoint);
    Object.entries(params || {}).forEach(([key, value]) => {
        if (value !== "" && value !== null && value !== undefined) url.searchParams.set(key, value);
    });
    const headers = {};
    const options = { method: body === null ? "GET" : "POST", credentials: "same-origin", headers };
    if (body !== null) {
        headers["Content-Type"] = "application/json";
        headers["X-CSRF-Token"] = window.ADMIN_CSRF || "";
        options.body = JSON.stringify(body);
    }
    let response;
    try {
        response = await fetch(url.toString(), options);
    } catch (error) {
        throw new Error("Could not reach the local server. Check that Apache and MySQL are running.");
    }
    let data;
    try { data = await response.json(); }
    catch (error) { throw new Error("The server returned an unreadable response. Check the PHP error log."); }
    if (response.status === 401) {
        window.location.href = "login.php?expired=1";
        throw new Error("Your admin session has expired.");
    }
    if (!response.ok || data.status === false) throw new Error(data.message || "The request could not be completed.");
    return data;
}
function emptyState(title, message) {
    return `<div class="empty-state"><strong>${esc(title)}</strong>${esc(message)}</div>`;
}
function pageHeading(title, subtitle, action = "") {
    return `<div class="page-heading"><div><span class="eyebrow">SMART CAREER SYSTEM</span><h1>${esc(title)}</h1><p>${esc(subtitle)}</p></div><div class="heading-actions">${action}</div></div>`;
}
function panel(title, subtitle, content, action = "") {
    return `<section class="panel"><div class="panel-head"><div><h3>${esc(title)}</h3>${subtitle ? `<p>${esc(subtitle)}</p>` : ""}</div>${action}</div><div class="panel-body">${content}</div></section>`;
}
function table(headers, rows, emptyTitle = "Nothing here yet", emptyText = "Records will appear here when they are available.") {
    if (!rows.length) return emptyState(emptyTitle, emptyText);
    return `<div class="table-wrap"><table class="data-table"><thead><tr>${headers.map(h => `<th>${h}</th>`).join("")}</tr></thead><tbody>${rows.join("")}</tbody></table></div>`;
}
function selectOptions(items, valueKey, labelKey, selected = "", placeholder = "Select an option") {
    return `<option value="">${esc(placeholder)}</option>` + items.map(item =>
        `<option value="${esc(item[valueKey])}" ${String(item[valueKey]) === String(selected) ? "selected" : ""}>${esc(item[labelKey])}</option>`
    ).join("");
}
function openModal(title, description, bodyHtml, onSubmit = null, wide = false) {
    const root = $("#modalRoot");
    root.innerHTML = `
      <div class="modal-backdrop" id="modalBackdrop">
        <div class="modal-card ${wide ? "wide" : ""}" role="dialog" aria-modal="true">
          <div class="modal-head"><div><h3>${esc(title)}</h3><p>${esc(description || "")}</p></div><button class="modal-close" type="button" id="modalClose" aria-label="Close">×</button></div>
          ${onSubmit ? `<form id="modalForm"><div class="modal-body">${bodyHtml}</div><div class="modal-foot"><button class="btn btn-secondary" type="button" id="modalCancel">Cancel</button><button class="btn btn-primary" type="submit" id="modalSubmit">Save changes</button></div></form>` : `<div class="modal-body">${bodyHtml}</div><div class="modal-foot"><button class="btn btn-secondary" type="button" id="modalCancel">Close</button></div>`}
        </div>
      </div>`;
    $("#modalClose").addEventListener("click", closeModal);
    $("#modalCancel").addEventListener("click", closeModal);
    $("#modalBackdrop").addEventListener("click", e => { if (e.target.id === "modalBackdrop") closeModal(); });
    if (onSubmit) {
        $("#modalForm").addEventListener("submit", async e => {
    e.preventDefault();

    const form = e.currentTarget;

    // Prevent duplicate form submissions
    if (form.dataset.submitting === "true") return;

    form.dataset.submitting = "true";

    const button = $("#modalSubmit");
    setBusy(button, true);

    try {
        const result = await onSubmit(new FormData(form));
        if (result !== false) closeModal();
    } catch (error) {
        toast(error.message, "error");
    } finally {
        if ($("#modalSubmit")) {
            setBusy($("#modalSubmit"), false);
        }
        if ($("#modalForm")) {
            $("#modalForm").dataset.submitting = "false";
        }
    }
});
    }
}
function closeModal() { $("#modalRoot").innerHTML = ""; }
function confirmDelete(message, action) {
    if (!window.confirm(message)) return;
    action().catch(error => toast(error.message, "error"));
}
function chartBars(items, labelKey, valueKey, teal = false) {
    if (!items || !items.length) return `<div class="chart-empty">No data available yet</div>`;
    const max = Math.max(1, ...items.map(x => Number(x[valueKey] || 0)));
    return `<div class="chart-list">${items.slice(0, 7).map(item => {
        const val = Number(item[valueKey] || 0);
        const width = Math.max(2, val / max * 100);
        return `<div class="chart-row"><span class="chart-label" title="${esc(item[labelKey])}">${esc(item[labelKey])}</span><div class="chart-track"><div class="chart-fill ${teal ? "teal" : ""}" style="width:${width}%"></div></div><span class="chart-value">${number(val)}</span></div>`;
    }).join("")}</div>`;
}
function statCard(label, value, icon, tone, foot) {
    return `<div class="stat-card"><div class="stat-top"><span class="stat-label">${esc(label)}</span><span class="stat-icon ${tone || ""}">${icon}</span></div><div class="stat-value">${number(value)}</div><div class="stat-foot">${esc(foot || "Live database count")}</div></div>`;
}
function renderShell(view) {
    state.view = view;
    const meta = titles[view] || titles.dashboard;
    $("#breadcrumbTitle").textContent = meta[0];
    $$(".nav-item").forEach(item => item.classList.toggle("active", item.dataset.view === view));
    $("#sidebar").classList.remove("open");
    $("#sidebarScrim").classList.remove("show");
}
function setView(view) {
    renderShell(view);
    $("#pageContent").innerHTML = `<div class="page-loading"><span class="spinner dark"></span> Loading ${esc((titles[view] || titles.dashboard)[0].toLowerCase())}…</div>`;
    const handlers = {
        dashboard: loadDashboard,
        careers: loadCareers,
        skills: loadSkills,
        assessments: loadAssessments,
        questions: loadQuestions,
        students: loadStudents,
        resources: loadResources,
        reports: loadReports
    };
    (handlers[view] || loadDashboard)().catch(error => {
        $("#pageContent").innerHTML = `<div class="panel">${emptyState("Unable to load this section", error.message)}</div>`;
    });
}

/* Dashboard */
async function loadDashboard() {
    const results = await Promise.all([
        api("dashboard.php"),
        api("career_statistics.php"),
        api("assessment_performance.php"),
        api("recent_students.php", { limit: 5 }),
        api("recent_assessment_activity.php", { limit: 6 })
    ]);
    const d = results[0].dashboard || {};
    const careers = results[1].career_statistics?.careers || [];
    const performance = results[2].assessment_performance || [];
    const students = results[3].recent_students || [];
    const activity = results[4].recent_activity || [];
    const actions = `<button class="btn btn-secondary" data-action="refresh"><span>↻</span> Refresh data</button>`;
    $("#pageContent").innerHTML = `
      ${pageHeading(`Good to see you, ${window.ADMIN_USERNAME || "Admin"}`, "Here’s what’s happening across your career assessment platform.", actions)}
      <div class="stat-grid">
        ${statCard("Total students", d.total_students, "♙", "", "Registered student accounts")}
        ${statCard("Career roles", d.total_career_roles, "◇", "teal", "Available career pathways")}
        ${statCard("Skills mapped", d.total_skills, "✳", "orange", "Skills across all roles")}
        ${statCard("Assessments", d.total_assessments, "▤", "pink", "Published assessment sets")}
        ${statCard("Question bank", d.total_questions, "☷", "", "Questions available")}
        ${statCard("Assessment attempts", d.total_attempts, "↗", "teal", `${number(d.completed_assessments)} completed · ${number(d.in_progress_assessments)} in progress`)}
      </div>
      <div class="dashboard-grid">
        ${panel("Career interest", "Students grouped by their selected career role", chartBars(careers, "role_name", "total_students"))}
        ${panel("Assessment performance", "Average percentage by assessment", performance.length ? chartBars(performance, "assessment_name", "average_percentage", true) : `<div class="chart-empty">No assessment results available yet</div>`)}
      </div>
      <div class="dashboard-grid equal">
        ${panel("Recently registered students", "Latest student accounts", students.length ? table(["Student","Career role","Registered"], students.map(s => `<tr><td class="primary-cell">${esc(s.student_name)}<span class="secondary-cell">${esc(s.email)}</span></td><td>${esc(s.selected_career || "Not selected")}</td><td>${date(s.registered_at)}</td></tr>`)) : emptyState("No students yet","New registrations will appear here."), `<button class="panel-link" data-view="students">View all →</button>`)}
        ${panel("Recent assessment activity", "Latest assessment attempts", activity.length ? table(["Student / assessment","Status","Score"], activity.map(a => `<tr><td class="primary-cell">${esc(a.student_name)}<span class="secondary-cell">${esc(a.assessment_name)}</span></td><td>${badge(a.status)}</td><td>${a.result ? `${Number(a.result.percentage).toFixed(1)}%` : "—"}</td></tr>`)) : emptyState("No assessment activity","Assessment attempts will appear here."), `<button class="panel-link" data-view="reports">Open reports →</button>`)}
      </div>`;
}

/* Career roles */
async function loadCareers() {
    const data = await api("get_roles.php");
    state.roles = data.roles || [];
    renderCareers();
}
function renderCareers() {
    const rows = state.roles.map(r => `<tr>
      <td class="id-text">#${number(r.role_id)}</td>
      <td class="primary-cell">${esc(r.role_name)}<span class="secondary-cell">${esc(r.description || "No description added")}</span></td>
      <td>${date(r.created_at)}</td>
      <td><div class="row-actions"><button class="icon-btn" title="Edit" data-action="editRole" data-id="${r.role_id}">✎</button><button class="icon-btn danger" title="Delete" data-action="deleteRole" data-id="${r.role_id}">⌫</button></div></td>
    </tr>`);
    $("#pageContent").innerHTML = `${pageHeading("Career roles","Define the career paths students can explore.",`<button class="btn btn-primary" data-action="addRole"><span class="plus">＋</span> Add career role</button>`)}
      <section class="panel"><div class="panel-head"><div><h3>All career roles</h3><p>${state.roles.length} career paths in your system</p></div><div class="table-tools"><div class="search-box"><span>⌕</span><input id="roleSearch" placeholder="Search career roles…"></div></div></div>
      <div id="careersTable">${table(["Role ID","Career role","Created","Actions"], rows, "No career roles yet", "Add a career role to start organising skills and assessments.")}</div>
      <div class="table-footer"><span id="careerCount">Showing ${state.roles.length} career role(s)</span><span>Changes are saved to the connected database</span></div></section>`;
}
function roleForm(item = null) {
    const isEdit = !!item;
    openModal(isEdit ? "Edit career role" : "Add career role", "Use a clear title and a short description students can understand.", `
      <div class="form-grid">
        <div class="field full"><label>Career role name *</label><input name="role_name" maxlength="100" required value="${esc(item?.role_name || "")}" placeholder="e.g. Software Developer"></div>
        <div class="field full"><label>Description</label><textarea name="description" placeholder="Briefly describe this career path…">${esc(item?.description || "")}</textarea></div>
      </div>`, async fd => {
        const payload = { role_name: fd.get("role_name").trim(), description: fd.get("description").trim() };
        await api(isEdit ? "update_role.php" : "add_role.php", {}, isEdit ? { ...payload, role_id: Number(item.role_id) } : payload);
        toast(isEdit ? "Career role updated." : "Career role created.");
        await loadCareers();
    });
}
async function deleteRole(id) {
    await api("delete_role.php", {}, { role_id: Number(id) });
    toast("Career role deleted.");
    await loadCareers();
}

/* Skills */
async function loadSkills() {
    const [skills, roles] = await Promise.all([api("get_skills.php"), api("get_roles.php")]);
    state.skills = skills.skills || [];
    state.roles = roles.roles || [];
    renderSkills();
}
function renderSkills() {
    const rows = state.skills.map(s => `<tr><td class="id-text">#${number(s.skill_id)}</td><td class="primary-cell">${esc(s.skill_name)}<span class="secondary-cell">${esc(s.description || "No description added")}</span></td><td>${esc(s.role_name)}</td><td><div class="row-actions"><button class="icon-btn" title="Edit" data-action="editSkill" data-id="${s.skill_id}">✎</button><button class="icon-btn danger" title="Delete" data-action="deleteSkill" data-id="${s.skill_id}">⌫</button></div></td></tr>` );
    $("#pageContent").innerHTML = `${pageHeading("Skills","Map the knowledge and tools required for each career.",`<button class="btn btn-primary" data-action="addSkill"><span class="plus">＋</span> Add skill</button>`)}
      <section class="panel"><div class="panel-head"><div><h3>Skill library</h3><p>${state.skills.length} skills mapped to career roles</p></div><div class="table-tools"><select class="filter-select" id="skillRoleFilter"><option value="">All career roles</option>${state.roles.map(r=>`<option value="${r.role_id}">${esc(r.role_name)}</option>`).join("")}</select><div class="search-box"><span>⌕</span><input id="skillSearch" placeholder="Search skills…"></div></div></div>
      <div id="skillsTable">${table(["Skill ID","Skill","Career role","Actions"], rows, "No skills found", "Add a skill or change the selected filter.")}</div>
      <div class="table-footer"><span>Showing ${state.skills.length} skill(s)</span><span>Skills are linked to one career role</span></div></section>`;
}
function filterSkills() {
    const role = $("#skillRoleFilter")?.value || "";
    const q = ($("#skillSearch")?.value || "").toLowerCase();
    const filtered = state.skills.filter(s => (!role || String(s.role_id) === role) &&
        (`${s.skill_name} ${s.role_name} ${s.description || ""}`).toLowerCase().includes(q));
    const rows = filtered.map(s => `<tr><td class="id-text">#${number(s.skill_id)}</td><td class="primary-cell">${esc(s.skill_name)}<span class="secondary-cell">${esc(s.description || "No description added")}</span></td><td>${esc(s.role_name)}</td><td><div class="row-actions"><button class="icon-btn" data-action="editSkill" data-id="${s.skill_id}">✎</button><button class="icon-btn danger" data-action="deleteSkill" data-id="${s.skill_id}">⌫</button></div></td></tr>`);
    $("#skillsTable").innerHTML = table(["Skill ID","Skill","Career role","Actions"], rows, "No matching skills", "Try another search or career role.");
}
function skillForm(item = null) {
    const isEdit = !!item;
    openModal(isEdit ? "Edit skill" : "Add skill", "Select the career role this skill belongs to.", `
      <div class="form-grid">
        <div class="field full"><label>Career role *</label><select name="role_id" required>${selectOptions(state.roles,"role_id","role_name",item?.role_id || "")}</select></div>
        <div class="field full"><label>Skill name *</label><input name="skill_name" maxlength="100" required value="${esc(item?.skill_name || "")}" placeholder="e.g. Java Programming"></div>
        <div class="field full"><label>Description</label><textarea name="description" placeholder="What does this skill cover?">${esc(item?.description || "")}</textarea></div>
      </div>`, async fd => {
        const payload = { role_id: Number(fd.get("role_id")), skill_name: fd.get("skill_name").trim(), description: fd.get("description").trim() };
        await api(isEdit ? "update_skill.php" : "add_skill.php", {}, isEdit ? { ...payload, skill_id: Number(item.skill_id) } : payload);
        toast(isEdit ? "Skill updated." : "Skill added.");
        await loadSkills();
    });
}
async function deleteSkill(id) {
    await api("delete_skill.php", {}, { skill_id: Number(id) });
    toast("Skill deleted.");
    await loadSkills();
}

/* Assessments */
async function loadAssessments() {
    const [a, r] = await Promise.all([api("get_assessments.php"), api("get_roles.php")]);
    state.assessments = a.assessments || [];
    state.roles = r.roles || [];
    renderAssessments();
}
function renderAssessments() {
    const rows = state.assessments.map(a => `<tr><td class="id-text">#${number(a.assessment_id)}</td><td class="primary-cell">${esc(a.assessment_name)}<span class="secondary-cell">${esc(a.role_name)}</span></td><td>${number(a.total_questions)} questions</td><td>${number(a.duration_minutes)} min</td><td><div class="row-actions"><button class="icon-btn" data-action="editAssessment" data-id="${a.assessment_id}" title="Edit">✎</button><button class="icon-btn danger" data-action="deleteAssessment" data-id="${a.assessment_id}" title="Delete">⌫</button></div></td></tr>`);
    $("#pageContent").innerHTML = `${pageHeading("Assessments","Configure the question count and time limit for each career assessment.",`<button class="btn btn-primary" data-action="addAssessment"><span class="plus">＋</span> Add assessment</button>`)}
      <section class="panel"><div class="panel-head"><div><h3>Assessment catalogue</h3><p>${state.assessments.length} assessment(s) configured</p></div><div class="search-box"><span>⌕</span><input id="assessmentSearch" placeholder="Search assessments…"></div></div>
      <div id="assessmentTable">${table(["ID","Assessment","Question count","Duration","Actions"],rows,"No assessments yet","Create an assessment for one of the career roles.")}</div>
      <div class="table-footer"><span>Existing assessments remain connected to their question banks and student attempts.</span></div></section>`;
}
function filterAssessments() {
    const q = ($("#assessmentSearch")?.value || "").toLowerCase();
    const list = state.assessments.filter(a => `${a.assessment_name} ${a.role_name}`.toLowerCase().includes(q));
    const rows = list.map(a => `<tr><td class="id-text">#${number(a.assessment_id)}</td><td class="primary-cell">${esc(a.assessment_name)}<span class="secondary-cell">${esc(a.role_name)}</span></td><td>${number(a.total_questions)} questions</td><td>${number(a.duration_minutes)} min</td><td><div class="row-actions"><button class="icon-btn" data-action="editAssessment" data-id="${a.assessment_id}">✎</button><button class="icon-btn danger" data-action="deleteAssessment" data-id="${a.assessment_id}">⌫</button></div></td></tr>`);
    $("#assessmentTable").innerHTML = table(["ID","Assessment","Question count","Duration","Actions"],rows,"No matching assessments","Try another search.");
}
function assessmentForm(item = null) {
    const isEdit = !!item;
    openModal(isEdit ? "Edit assessment" : "Create assessment", "Choose the career role and set the assessment structure.", `
      <div class="form-grid">
        <div class="field full"><label>Career role *</label><select name="role_id" required>${selectOptions(state.roles,"role_id","role_name",item?.role_id || "")}</select></div>
        <div class="field full"><label>Assessment name *</label><input name="assessment_name" maxlength="100" required value="${esc(item?.assessment_name || "")}" placeholder="e.g. Software Developer Assessment"></div>
        <div class="field"><label>Total questions *</label><input name="total_questions" type="number" min="1" required value="${esc(item?.total_questions ?? 50)}"></div>
        <div class="field"><label>Duration (minutes) *</label><input name="duration_minutes" type="number" min="1" required value="${esc(item?.duration_minutes ?? 60)}"></div>
      </div>`, async fd => {
        const payload = { role_id: Number(fd.get("role_id")), assessment_name: fd.get("assessment_name").trim(), total_questions: Number(fd.get("total_questions")), duration_minutes: Number(fd.get("duration_minutes")) };
        await api(isEdit ? "update_assessment.php" : "add_assessment.php", {}, isEdit ? { ...payload, assessment_id: Number(item.assessment_id) } : payload);
        toast(isEdit ? "Assessment updated." : "Assessment created.");
        await loadAssessments();
    });
}
async function deleteAssessment(id) {
    await api("delete_assessment.php", {}, { assessment_id: Number(id) });
    toast("Assessment deleted.");
    await loadAssessments();
}

/* Question bank */
async function loadQuestions() {
    const [q, a, s] = await Promise.all([api("get_questions.php"), api("get_assessments.php"), api("get_skills.php")]);
    state.questions = q.questions || [];
    state.assessments = a.assessments || [];
    state.skills = s.skills || [];
    renderQuestions();
}
function renderQuestions() {
    const list = state.questions;
    const rows = list.map(q => `<tr><td class="id-text">#${number(q.question_id)}</td><td class="primary-cell question-cell">${esc(q.question_text)}<span class="secondary-cell">${esc(q.assessment_name)} · ${esc(q.skill_name)}</span></td><td>${badge(q.difficulty_level)}</td><td>${esc(q.correct_answer)}</td><td><div class="row-actions"><button class="icon-btn" data-action="editQuestion" data-id="${q.question_id}" title="Edit">✎</button><button class="icon-btn danger" data-action="deleteQuestion" data-id="${q.question_id}" title="Delete">⌫</button></div></td></tr>` );
    $("#pageContent").innerHTML = `${pageHeading("Question bank","Create multiple-choice questions and map each one to the right skill.",`<button class="btn btn-primary" data-action="addQuestion"><span class="plus">＋</span> Add question</button>`)}
      <div class="inline-note">ⓘ Questions already assigned to a student attempt are protected by the API. If a question cannot be edited, moved or deleted, the system will explain why.</div>
      <section class="panel"><div class="panel-head"><div><h3>All questions</h3><p>${state.questions.length} question(s) in the bank</p></div><div class="table-tools"><select class="filter-select" id="questionAssessmentFilter"><option value="">All assessments</option>${state.assessments.map(a=>`<option value="${a.assessment_id}">${esc(a.assessment_name)}</option>`).join("")}</select><div class="search-box"><span>⌕</span><input id="questionSearch" placeholder="Search questions…"></div></div></div>
      <div id="questionsTable">${table(["Question ID","Question / mapping","Difficulty","Answer","Actions"],rows,"No questions found","Add questions to your assessment bank.")}</div>
      <div class="table-footer"><span>Question content and answer keys are only available in the admin workspace.</span></div></section>`;
}
function filterQuestions() {
    const assessment = $("#questionAssessmentFilter")?.value || "";
    const q = ($("#questionSearch")?.value || "").toLowerCase();
    const list = state.questions.filter(item => (!assessment || String(item.assessment_id) === assessment) &&
        (`${item.question_text} ${item.skill_name} ${item.assessment_name}`).toLowerCase().includes(q));
    const rows = list.map(item => `<tr><td class="id-text">#${number(item.question_id)}</td><td class="primary-cell question-cell">${esc(item.question_text)}<span class="secondary-cell">${esc(item.assessment_name)} · ${esc(item.skill_name)}</span></td><td>${badge(item.difficulty_level)}</td><td>${esc(item.correct_answer)}</td><td><div class="row-actions"><button class="icon-btn" data-action="editQuestion" data-id="${item.question_id}">✎</button><button class="icon-btn danger" data-action="deleteQuestion" data-id="${item.question_id}">⌫</button></div></td></tr>`);
    $("#questionsTable").innerHTML = table(["Question ID","Question / mapping","Difficulty","Answer","Actions"],rows,"No matching questions","Change the assessment filter or search term.");
}
function questionForm(item = null) {
    const isEdit = !!item;
    const selectedAssessment = item?.assessment_id || state.assessments[0]?.assessment_id || "";
    const roleId = state.assessments.find(a => String(a.assessment_id) === String(selectedAssessment))?.role_id;
    const skillList = state.skills.filter(s => String(s.role_id) === String(roleId));
    const formBody = `
      <div class="form-grid">
        <div class="field"><label>Assessment *</label><select name="assessment_id" id="qAssessment" required>${selectOptions(state.assessments,"assessment_id","assessment_name",selectedAssessment)}</select></div>
        <div class="field"><label>Skill *</label><select name="skill_id" id="qSkill" required>${selectOptions(skillList,"skill_id","skill_name",item?.skill_id || "")}</select></div>
        <div class="field full"><label>Question *</label><textarea name="question_text" required placeholder="Enter the complete question…">${esc(item?.question_text || "")}</textarea></div>
        <div class="field"><label>Option A *</label><input name="option_a" maxlength="255" required value="${esc(item?.option_a || "")}"></div>
        <div class="field"><label>Option B *</label><input name="option_b" maxlength="255" required value="${esc(item?.option_b || "")}"></div>
        <div class="field"><label>Option C *</label><input name="option_c" maxlength="255" required value="${esc(item?.option_c || "")}"></div>
        <div class="field"><label>Option D *</label><input name="option_d" maxlength="255" required value="${esc(item?.option_d || "")}"></div>
        <div class="field"><label>Correct answer *</label><select name="correct_answer" required>${["A","B","C","D"].map(x=>`<option value="${x}" ${String(item?.correct_answer || "A")===x?"selected":""}>Option ${x}</option>`).join("")}</select></div>
        <div class="field"><label>Difficulty *</label><select name="difficulty_level" required>${["Easy","Medium","Hard"].map(x=>`<option ${String(item?.difficulty_level || "Medium")===x?"selected":""}>${x}</option>`).join("")}</select></div>
        <div class="field"><label>Marks *</label><input name="marks" type="number" min="1" required value="${esc(item?.marks ?? 1)}"></div>
        <div class="field full"><label>Explanation</label><textarea name="explanation" placeholder="Explain why the correct answer is right…">${esc(item?.explanation || "")}</textarea></div>
      </div>`;
    openModal(isEdit ? "Edit question" : "Add question", "Each question must belong to an assessment and a skill from the same career role.", formBody, async fd => {
        const payload = {
            assessment_id: Number(fd.get("assessment_id")), skill_id: Number(fd.get("skill_id")),
            question_text: fd.get("question_text").trim(), option_a: fd.get("option_a").trim(),
            option_b: fd.get("option_b").trim(), option_c: fd.get("option_c").trim(),
            option_d: fd.get("option_d").trim(), correct_answer: fd.get("correct_answer"),
            difficulty_level: fd.get("difficulty_level"), explanation: fd.get("explanation").trim(),
            marks: Number(fd.get("marks"))
        };
        await api(isEdit ? "update_question.php" : "add_question.php", {}, isEdit ? { ...payload, question_id: Number(item.question_id) } : payload);
        toast(isEdit ? "Question updated." : "Question added.");
        await loadQuestions();
    }, true);
    $("#qAssessment").addEventListener("change", e => {
        const role = state.assessments.find(a => String(a.assessment_id) === e.target.value)?.role_id;
        const skills = state.skills.filter(s => String(s.role_id) === String(role));
        $("#qSkill").innerHTML = selectOptions(skills,"skill_id","skill_name");
    });
}
async function deleteQuestion(id) {
    await api("delete_question.php", {}, { question_id: Number(id) });
    toast("Question deleted.");
    await loadQuestions();
}

/* Students */
async function fetchStudents() {
    const [active, inactive] = await Promise.all([
        api("get_students_by_status.php", { account_status: "active" }),
        api("get_students_by_status.php", { account_status: "inactive" })
    ]);
    const map = new Map();
    [...(active.students || []), ...(inactive.students || [])].forEach(s => map.set(String(s.student_id), s));
    state.students = Array.from(map.values()).sort((a,b) => Number(b.student_id)-Number(a.student_id));
}
async function loadStudents() {
    await fetchStudents();
    renderStudents();
}
function updateStudentsTable(list = state.students) {
    const rows = list.map(s => `<tr>
      <td class="id-text">#${number(s.student_id)}</td>
      <td class="primary-cell">${esc(s.student_name)}<span class="secondary-cell">${esc(s.email)}</span></td>
      <td>${esc(s.selected_career || "Not selected")}</td>
      <td>${esc(s.department || "—")}<span class="secondary-cell">${esc(s.year_of_study || "")}</span></td>
      <td>${badge(s.account_status)}</td><td>${date(s.created_at)}</td>
      <td><div class="row-actions"><button class="icon-btn" title="View details" data-action="viewStudent" data-id="${s.student_id}">⌕</button><button class="icon-btn" title="${s.account_status === "active" ? "Deactivate" : "Activate"}" data-action="toggleStudent" data-id="${s.student_id}" data-status="${s.account_status}">${s.account_status === "active" ? "⏸" : "▶"}</button></div></td>
    </tr>`);
    const tableRoot = $("#studentsTable");
    if (tableRoot) tableRoot.innerHTML = table(["Student ID","Student","Selected career","Department / year","Status","Registered","Actions"],rows,"No students found","Try another search or account status.");
    const count = $("#studentCount");
    if (count) count.textContent = `Showing ${list.length} student(s)`;
}
function renderStudents(list = state.students) {
    $("#pageContent").innerHTML = `${pageHeading("Students","Review registered students and manage account access.",`<button class="btn btn-secondary" data-action="refresh"><span>↻</span> Refresh list</button>`)}
      <div class="stat-grid">
        ${statCard("Total students", state.students.length, "♙", "", "Across active and inactive accounts")}
        ${statCard("Active accounts", state.students.filter(s=>s.account_status==="active").length, "✓", "teal", "Students who can access the app")}
        ${statCard("Inactive accounts", state.students.filter(s=>s.account_status==="inactive").length, "Ⅱ", "orange", "Accounts currently disabled")}
      </div>
      <section class="panel"><div class="panel-head"><div><h3>Student directory</h3><p>Search by student name, email or department</p></div><div class="table-tools"><select class="filter-select" id="studentStatusFilter"><option value="">All accounts</option><option value="active">Active</option><option value="inactive">Inactive</option></select><div class="search-box"><span>⌕</span><input id="studentSearch" placeholder="Search students…"></div></div></div>
      <div id="studentsTable"></div>
      <div class="table-footer"><span id="studentCount">Showing ${list.length} student(s)</span><span>Account status changes are saved immediately</span></div></section>`;
    updateStudentsTable(list);
}
async function searchStudents() {
    const keyword = $("#studentSearch")?.value.trim() || "";
    const status = $("#studentStatusFilter")?.value || "";
    let list = state.students;
    if (keyword.length) {
        const data = await api("search_students.php", { keyword });
        const known = new Map(state.students.map(s => [String(s.student_id), s]));
        list = (data.students || []).map(s => ({ ...(known.get(String(s.student_id)) || {}), ...s }));
    }
    if (status) list = list.filter(s => s.account_status === status);
    updateStudentsTable(list);
}
async function showStudent(id) {
    const [detail, performance] = await Promise.all([
        api("student_details.php", { student_id: id }),
        api("student_performance.php", { student_id: id })
    ]);
    const s = detail.student || {};
    const p = performance.performance || {};
    const history = detail.assessment_history || [];
    const historyRows = history.map(h => `<tr><td class="primary-cell">${esc(h.assessment_name)}<span class="secondary-cell">${esc(h.role_name)}</span></td><td>${badge(h.status)}</td><td>${h.percentage !== null ? `${Number(h.percentage).toFixed(1)}%` : "—"}</td><td>${date(h.started_at)}</td></tr>`);
    openModal(s.student_name || "Student details", "Profile and assessment activity", `
      <div class="detail-grid">
        <div class="detail-stat"><span>Average score</span><strong>${Number(p.average_percentage || 0).toFixed(1)}%</strong></div>
        <div class="detail-stat"><span>Completed</span><strong>${number(p.completed_assessments)}</strong></div>
        <div class="detail-stat"><span>Total attempts</span><strong>${number(p.total_attempts)}</strong></div>
      </div>
      <div class="form-grid">
        <div class="field"><label>Email</label><div>${esc(s.email || "—")}</div></div>
        <div class="field"><label>Phone</label><div>${esc(s.phone || "—")}</div></div>
        <div class="field"><label>Department</label><div>${esc(s.department || "—")}</div></div>
        <div class="field"><label>Year of study</label><div>${esc(s.year_of_study || "—")}</div></div>
        <div class="field"><label>Selected career</label><div>${esc(s.role_name || "Not selected")}</div></div>
        <div class="field"><label>Registered</label><div>${date(s.created_at)}</div></div>
      </div>
      <h4 class="detail-section-title">Assessment history</h4>
      ${table(["Assessment","Status","Score","Started"],historyRows,"No assessment attempts","This student has not started an assessment yet.")}`, null, true);
}
async function toggleStudent(id, currentStatus) {
    const next = currentStatus === "active" ? "inactive" : "active";
    await api("update_student_status.php", {}, { student_id: Number(id), account_status: next });
    toast(`Student account ${next}.`);
    await loadStudents();
}

/* Learning resources */
async function loadResources() {
    const [r, s] = await Promise.all([api("get_resources.php"), api("get_skills.php")]);
    state.resources = r.resources || [];
    state.skills = s.skills || [];
    renderResources();
}
function renderResources() {
    const rows = state.resources.map(r => `<tr><td class="id-text">#${number(r.resource_id)}</td><td class="primary-cell">${esc(r.resource_title)}<span class="secondary-cell">${esc(r.description || "")}</span></td><td>${badge(r.resource_type)}</td><td>${esc(r.skill_name)}<span class="secondary-cell">${esc(r.role_name)}</span></td><td><a href="${esc(r.resource_url)}" target="_blank" rel="noopener noreferrer" class="panel-link">Open ↗</a></td><td><div class="row-actions"><button class="icon-btn" data-action="editResource" data-id="${r.resource_id}">✎</button><button class="icon-btn danger" data-action="deleteResource" data-id="${r.resource_id}">⌫</button></div></td></tr>`);
    $("#pageContent").innerHTML = `${pageHeading("Learning resources","Connect students with useful videos, PDFs and websites.",`<button class="btn btn-primary" data-action="addResource"><span class="plus">＋</span> Add resource</button>`)}
      <section class="panel"><div class="panel-head"><div><h3>Resource library</h3><p>${state.resources.length} learning resource(s) linked to skills</p></div><div class="search-box"><span>⌕</span><input id="resourceSearch" placeholder="Search resources…"></div></div>
      <div id="resourcesTable">${table(["ID","Resource","Type","Skill mapping","Link","Actions"],rows,"No resources yet","Add a learning resource for a skill.")}</div>
      <div class="table-footer"><span>Only valid HTTP and HTTPS links are accepted by the API.</span></div></section>`;
}
function filterResources() {
    const q = ($("#resourceSearch")?.value || "").toLowerCase();
    const list = state.resources.filter(r => `${r.resource_title} ${r.resource_type} ${r.skill_name} ${r.role_name}`.toLowerCase().includes(q));
    const rows = list.map(r => `<tr><td class="id-text">#${number(r.resource_id)}</td><td class="primary-cell">${esc(r.resource_title)}<span class="secondary-cell">${esc(r.description || "")}</span></td><td>${badge(r.resource_type)}</td><td>${esc(r.skill_name)}<span class="secondary-cell">${esc(r.role_name)}</span></td><td><a href="${esc(r.resource_url)}" target="_blank" rel="noopener noreferrer" class="panel-link">Open ↗</a></td><td><div class="row-actions"><button class="icon-btn" data-action="editResource" data-id="${r.resource_id}">✎</button><button class="icon-btn danger" data-action="deleteResource" data-id="${r.resource_id}">⌫</button></div></td></tr>`);
    $("#resourcesTable").innerHTML = table(["ID","Resource","Type","Skill mapping","Link","Actions"],rows,"No matching resources","Try another search.");
}
function resourceForm(item = null) {
    const isEdit = !!item;
    openModal(isEdit ? "Edit learning resource" : "Add learning resource", "Attach a high-quality learning link to a specific skill.", `
      <div class="form-grid">
        <div class="field full"><label>Skill *</label><select name="skill_id" required>${selectOptions(state.skills,"skill_id","skill_name",item?.skill_id || "")}</select></div>
        <div class="field full"><label>Resource title *</label><input name="resource_title" maxlength="150" required value="${esc(item?.resource_title || "")}" placeholder="e.g. Java fundamentals video course"></div>
        <div class="field"><label>Resource type *</label><select name="resource_type" required>${["Video","PDF","Website"].map(t=>`<option ${String(item?.resource_type || "Video")===t?"selected":""}>${t}</option>`).join("")}</select></div>
        <div class="field"><label>Resource URL *</label><input name="resource_url" type="url" required value="${esc(item?.resource_url || "")}" placeholder="https://…"></div>
        <div class="field full"><label>Description</label><textarea name="description" placeholder="What will the student learn from this resource?">${esc(item?.description || "")}</textarea></div>
      </div>`, async fd => {
        const payload = { skill_id: Number(fd.get("skill_id")), resource_title: fd.get("resource_title").trim(), resource_type: fd.get("resource_type"), resource_url: fd.get("resource_url").trim(), description: fd.get("description").trim() };
        await api(isEdit ? "update_resource.php" : "add_resource.php", {}, isEdit ? { ...payload, resource_id: Number(item.resource_id) } : payload);
        toast(isEdit ? "Learning resource updated." : "Learning resource added.");
        await loadResources();
    });
}
async function deleteResource(id) {
    await api("delete_resource.php", {}, { resource_id: Number(id) });
    toast("Learning resource deleted.");
    await loadResources();
}

/* Reports and analytics */
async function loadReports() {
    const role_id = state.reportFilters.role_id;
    const assessment_id = state.reportFilters.assessment_id;
    const [roles, assessments, results, gaps, students] = await Promise.all([
        api("get_roles.php"),
        api("get_assessments.php"),
        api("assessment_result_report.php", { role_id, assessment_id, limit: 500 }),
        api("skill_gap_report.php", { role_id, assessment_id }),
        api("student_performance_report.php", { role_id })
    ]);
    state.roles = roles.roles || [];
    state.assessments = assessments.assessments || [];
    state.reports.results = results.reports || [];
    state.reports.resultSummary = results.summary || {};
    state.reports.gaps = gaps.reports || [];
    state.reports.gapSummary = gaps.summary || {};
    state.reports.students = students.students || [];
    renderReports();
}
function renderReports() {
    const tab = state.reportTab;
    let content = "";
    if (tab === "results") {
        const s = state.reports.resultSummary || {};
        const rows = state.reports.results.map(r => `<tr><td class="id-text">#${number(r.result_id)}</td><td class="primary-cell">${esc(r.student_name)}<span class="secondary-cell">${esc(r.email)}</span></td><td>${esc(r.assessment_name)}<span class="secondary-cell">${esc(r.role_name)}</span></td><td>${number(r.correct_answers)} / ${number(r.total_questions)}</td><td><strong>${Number(r.percentage || 0).toFixed(1)}%</strong></td><td>${date(r.completed_at)}</td></tr>`);
        content = `<div class="report-summary"><div class="detail-stat"><span>Results found</span><strong>${number(s.total_results)}</strong></div><div class="detail-stat"><span>Average percentage</span><strong>${Number(s.average_percentage || 0).toFixed(1)}%</strong></div><div class="detail-stat"><span>Average score</span><strong>${Number(s.average_score || 0).toFixed(1)}</strong></div></div>${table(["Result ID","Student","Assessment","Correct answers","Percentage","Completed"],rows,"No assessment results","Completed assessment results will appear here.")}`;
    } else if (tab === "gaps") {
        const rows = state.reports.gaps.map(r => `<tr><td class="primary-cell">${esc(r.student_name)}<span class="secondary-cell">${esc(r.email)}</span></td><td>${esc(r.role_name)}</td><td>${esc(r.skill_name)}</td><td>${number(r.correct_answers)} / ${number(r.total_questions)}</td><td><div class="progress-track"><span style="width:${Math.min(100,Number(r.percentage||0))}%"></span></div><span class="secondary-cell">${Number(r.percentage||0).toFixed(1)}%</span></td><td>${badge(r.skill_level)}</td></tr>`);
        content = `<div class="report-summary"><div class="detail-stat"><span>Skill records</span><strong>${number(state.reports.gapSummary?.total_skill_records)}</strong></div><div class="detail-stat"><span>Correct answers</span><strong>${number(state.reports.gapSummary?.total_correct_answers)}</strong></div><div class="detail-stat"><span>Wrong answers</span><strong>${number(state.reports.gapSummary?.total_wrong_answers)}</strong></div></div>${table(["Student","Career role","Skill","Correct answers","Performance","Skill level"],rows,"No skill-gap data","Skill-gap records are created after completed assessments.")}`;
    } else {
        const rows = state.reports.students.map(r => `<tr><td class="id-text">#${number(r.student_id)}</td><td class="primary-cell">${esc(r.student_name)}<span class="secondary-cell">${esc(r.email)}</span></td><td>${esc(r.selected_career?.role_name || "Not selected")}</td><td>${number(r.performance?.total_attempts)}</td><td>${Number(r.performance?.average_percentage || 0).toFixed(1)}%</td><td>${Number(r.performance?.highest_percentage || 0).toFixed(1)}%</td><td>${badge(r.account_status)}</td></tr>`);
        content = table(["Student ID","Student","Career role","Attempts","Average","Highest","Status"],rows,"No student performance data","Student performance will appear here as assessments are completed.");
    }
    $("#pageContent").innerHTML = `${pageHeading("Reports & analytics","Explore assessment outcomes, skill gaps and individual student performance.",`<button class="btn btn-secondary" data-action="exportReport">↓ Export CSV</button>`)}
      <section class="panel">
        <div class="panel-head"><div><h3>Performance reports</h3><p>Use filters to narrow the data before exporting.</p></div><div class="table-tools"><select class="filter-select" id="reportRoleFilter"><option value="">All career roles</option>${state.roles.map(r=>`<option value="${r.role_id}" ${String(state.reportFilters.role_id)===String(r.role_id)?"selected":""}>${esc(r.role_name)}</option>`).join("")}</select><select class="filter-select" id="reportAssessmentFilter"><option value="">All assessments</option>${state.assessments.map(a=>`<option value="${a.assessment_id}" ${String(state.reportFilters.assessment_id)===String(a.assessment_id)?"selected":""}>${esc(a.assessment_name)}</option>`).join("")}</select></div></div>
        <div class="panel-body"><div class="report-tabs"><button class="report-tab ${tab==="results"?"active":""}" data-reporttab="results">Assessment results</button><button class="report-tab ${tab==="gaps"?"active":""}" data-reporttab="gaps">Skill gaps</button><button class="report-tab ${tab==="students"?"active":""}" data-reporttab="students">Student performance</button></div>
        <div id="reportContent">${content}</div></div>
      </section>`;
}
function exportCurrentReport() {
    let rows = [], filename = "smart-career-report.csv";
    if (state.reportTab === "results") {
        filename = "assessment-results.csv";
        rows = [["Result ID","Student","Email","Career Role","Assessment","Total Questions","Correct","Wrong","Score","Percentage","Completed At"],
            ...state.reports.results.map(r => [r.result_id,r.student_name,r.email,r.role_name,r.assessment_name,r.total_questions,r.correct_answers,r.wrong_answers,r.total_score,r.percentage,r.completed_at])];
    } else if (state.reportTab === "gaps") {
        filename = "skill-gap-report.csv";
        rows = [["Student","Email","Career Role","Skill","Questions","Correct","Wrong","Percentage","Skill Level"],
            ...state.reports.gaps.map(r => [r.student_name,r.email,r.role_name,r.skill_name,r.total_questions,r.correct_answers,r.wrong_answers,r.percentage,r.skill_level])];
    } else {
        filename = "student-performance.csv";
        rows = [["Student ID","Student","Email","Career Role","Total Attempts","Completed","Average Percentage","Highest Percentage","Account Status"],
            ...state.reports.students.map(r => [r.student_id,r.student_name,r.email,r.selected_career?.role_name,r.performance?.total_attempts,r.performance?.completed_attempts,r.performance?.average_percentage,r.performance?.highest_percentage,r.account_status])];
    }
    const csv = rows.map(row => row.map(v => `"${String(v ?? "").replace(/"/g,'""')}"`).join(",")).join("\r\n");
    const blob = new Blob(["\uFEFF" + csv], { type: "text/csv;charset=utf-8;" });
    const url = URL.createObjectURL(blob);
    const a = document.createElement("a");
    a.href = url; a.download = filename; a.click();
    URL.revokeObjectURL(url);
    toast("CSV report exported.");
}

/* Navigation and event delegation */
document.addEventListener("click", async event => {
    const nav = event.target.closest("[data-view]");
    if (nav) {
        const view = nav.dataset.view;
        if (view && titles[view]) setView(view);
        return;
    }
    const action = event.target.closest("[data-action]");
    if (action) {
        const id = action.dataset.id;
        try {
            switch (action.dataset.action) {
                case "refresh": setView(state.view); break;
                case "addRole": roleForm(); break;
                case "editRole": roleForm(state.roles.find(x=>String(x.role_id)===String(id))); break;
                case "deleteRole": confirmDelete("Delete this career role? The database may reject deletion if skills, assessments or student selections still depend on it.",()=>deleteRole(id)); break;
                case "addSkill": skillForm(); break;
                case "editSkill": skillForm(state.skills.find(x=>String(x.skill_id)===String(id))); break;
                case "deleteSkill": confirmDelete("Delete this skill? Linked questions or learning resources may prevent deletion.",()=>deleteSkill(id)); break;
                case "addAssessment": assessmentForm(); break;
                case "editAssessment": assessmentForm(state.assessments.find(x=>String(x.assessment_id)===String(id))); break;
                case "deleteAssessment": confirmDelete("Delete this assessment? It cannot be deleted while linked questions or student attempts exist.",()=>deleteAssessment(id)); break;
                case "addQuestion": questionForm(); break;
                case "editQuestion": questionForm(state.questions.find(x=>String(x.question_id)===String(id))); break;
                case "deleteQuestion": confirmDelete("Delete this question? Questions already assigned to attempts or with recorded answers are protected.",()=>deleteQuestion(id)); break;
                case "viewStudent": await showStudent(id); break;
                case "toggleStudent": {
                    const status = action.dataset.status;
                    confirmDelete(`Change this student account from ${status} to ${status==="active"?"inactive":"active"}?`,()=>toggleStudent(id,status));
                    break;
                }
                case "addResource": resourceForm(); break;
                case "editResource": resourceForm(state.resources.find(x=>String(x.resource_id)===String(id))); break;
                case "deleteResource": confirmDelete("Delete this learning resource?",()=>deleteResource(id)); break;
                case "exportReport": exportCurrentReport(); break;
            }
        } catch (error) { toast(error.message, "error"); }
    }
    const reportTab = event.target.closest("[data-reporttab]");
    if (reportTab) {
        state.reportTab = reportTab.dataset.reporttab;
        renderReports();
    }
});

document.addEventListener("input", event => {
    if (event.target.id === "roleSearch") {
        const q = event.target.value.toLowerCase();
        const rows = state.roles.filter(r => `${r.role_name} ${r.description||""}`.toLowerCase().includes(q)).map(r=>`<tr><td class="id-text">#${number(r.role_id)}</td><td class="primary-cell">${esc(r.role_name)}<span class="secondary-cell">${esc(r.description||"No description added")}</span></td><td>${date(r.created_at)}</td><td><div class="row-actions"><button class="icon-btn" data-action="editRole" data-id="${r.role_id}">✎</button><button class="icon-btn danger" data-action="deleteRole" data-id="${r.role_id}">⌫</button></div></td></tr>`);
        const target = $("#careersTable");
        if (target) target.innerHTML = table(["Role ID","Career role","Created","Actions"],rows,"No matching roles","Try another search.");
        const count = $("#careerCount");
        if (count) count.textContent = `Showing ${rows.length} matching career role(s)`;
    }
    if (event.target.id === "skillSearch") filterSkills();
    if (event.target.id === "assessmentSearch") filterAssessments();
    if (event.target.id === "questionSearch") filterQuestions();
    if (event.target.id === "resourceSearch") filterResources();
    if (event.target.id === "studentSearch") {
        clearTimeout(state.searchTimer);
        state.searchTimer = setTimeout(() => searchStudents().catch(e=>toast(e.message,"error")), 300);
    }
});
document.addEventListener("change", event => {
    if (event.target.id === "skillRoleFilter") filterSkills();
    if (event.target.id === "questionAssessmentFilter") filterQuestions();
    if (event.target.id === "studentStatusFilter") searchStudents().catch(e=>toast(e.message,"error"));
    if (event.target.id === "reportRoleFilter" || event.target.id === "reportAssessmentFilter") {
        state.reportFilters.role_id = $("#reportRoleFilter")?.value || "";
        state.reportFilters.assessment_id = $("#reportAssessmentFilter")?.value || "";
        loadReports().catch(e=>toast(e.message,"error"));
    }
});

$("#mobileMenu")?.addEventListener("click", () => {
    $("#sidebar").classList.add("open");
    $("#sidebarScrim").classList.add("show");
});
$("#sidebarClose")?.addEventListener("click", () => {
    $("#sidebar").classList.remove("open");
    $("#sidebarScrim").classList.remove("show");
});
$("#sidebarScrim")?.addEventListener("click", () => {
    $("#sidebar").classList.remove("open");
    $("#sidebarScrim").classList.remove("show");
});
$("#logoutButton")?.addEventListener("click", async () => {
    if (!window.confirm("Sign out of the admin workspace?")) return;
    try {
        await api("logout.php", {}, {});
        window.location.href = "login.php";
    } catch (error) {
        toast(error.message, "error");
    }
});

document.addEventListener("DOMContentLoaded", () => setView("dashboard"));
})();
