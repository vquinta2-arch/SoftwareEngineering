<?php
require_once 'session_config.php';

// Require authenticated user
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$alert = null;
if (isset($_SESSION['alert'])) {
    $alert = $_SESSION['alert'];
    unset($_SESSION['alert']);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Book a Class - FitAustin</title>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@300;400;500;600&family=Syne:wght@700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }

        :root {
            --bg:       #f0f0fb;
            --surface:  #ffffff;
            --surface2: #eceaf8;
            --border:   #d0cdf0;
            --accent:   #5b4fcf;
            --accent2:  #8b7fe8;
            --text:     #1a1a2e;
            --muted:    #7070a0;
            --danger:   #e05470;
            --radius:   14px;
        }

        body {
            font-family: 'DM Sans', sans-serif;
            background: linear-gradient(135deg, #3b2f8f 0%, #6c63ff 50%, #a78bfa 100%);
            background-attachment: fixed;
            color: var(--text);
            min-height: 100vh;
        }

        /* ── NAV styles removed — using shared nav_header.php ── */

        /* ── HERO ── */
        .hero { padding: 48px 40px 32px; max-width: 1200px; margin: 0 auto; }
        .hero h1 { font-family: 'Syne', sans-serif; font-size: clamp(2rem, 4vw, 3rem); line-height: 1.1; margin-bottom: 10px; color: #ffffff; }
        .hero h1 span { color: #c4b5fd; }
        .hero p { color: rgba(255,255,255,0.75); font-size: 1rem; }

        /* ── FILTER BAR ── */
        .filter-bar { max-width: 1200px; margin: 0 auto 32px; padding: 0 40px; display: flex; gap: 12px; flex-wrap: wrap; align-items: center; }
        .filter-bar select, .filter-bar input {
            background: rgba(255,255,255,0.95); border: 1px solid var(--border); color: var(--text);
            padding: 10px 16px; border-radius: 8px; font-family: 'DM Sans', sans-serif;
            font-size: .875rem; cursor: pointer; transition: border-color .2s; outline: none;
        }
        .filter-bar select:focus, .filter-bar input:focus { border-color: var(--accent); }
        .filter-bar input::placeholder { color: var(--muted); }

        /* ── LAYOUT ── */
        .layout { max-width: 1200px; margin: 0 auto; padding: 0 40px 60px; display: grid; grid-template-columns: 340px 1fr; gap: 28px; align-items: start; }

        /* ── CALENDAR ── */
        .calendar-panel { background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius); padding: 28px; position: sticky; top: 72px; box-shadow: 0 4px 24px rgba(60,40,140,0.12); }
        .cal-header { display: flex; align-items: center; justify-content: space-between; margin-bottom: 24px; }
        .cal-header h2 { font-family: 'Syne', sans-serif; font-size: 1.1rem; color: var(--text); }
        .cal-nav {
            background: var(--surface2); border: 1px solid var(--border); color: var(--accent);
            width: 32px; height: 32px; border-radius: 50%; cursor: pointer;
            display: flex; align-items: center; justify-content: center; font-size: .85rem;
            transition: background .2s, border-color .2s, color .2s;
        }
        .cal-nav:hover { background: var(--accent); color: #ffffff; border-color: var(--accent); }
        .cal-grid { display: grid; grid-template-columns: repeat(7, 1fr); gap: 4px; }
        .cal-dow { text-align: center; font-size: .7rem; color: var(--muted); font-weight: 600; padding: 6px 0; text-transform: uppercase; letter-spacing: .06em; }
        .cal-day {
            aspect-ratio: 1; display: flex; align-items: center; justify-content: center;
            border-radius: 8px; font-size: .85rem; cursor: pointer; position: relative;
            transition: background .15s, color .15s; border: 1px solid transparent;
            color: var(--text);
        }
        .cal-day:hover:not(.empty):not(.past) { background: var(--surface2); border-color: var(--border); }
        .cal-day.has-classes { box-shadow: inset 0 0 0 1px rgba(91,79,207,.2); }
        .cal-day.has-classes::after { content: ''; position: absolute; left: 50%; transform: translateX(-50%); bottom: 6px; width: 6px; height: 6px; background: var(--accent); border-radius: 50%; }
        .cal-day.selected { background: var(--accent) !important; color: #ffffff !important; font-weight: 600; border-color: var(--accent); }
        .cal-day.today { border-color: var(--accent2); color: var(--accent); font-weight: 600; }
        .cal-day.past { color: var(--muted); cursor: default; opacity: .45; }
        .cal-day.empty { cursor: default; }
        .cal-legend { display: flex; gap: 16px; margin-top: 20px; padding-top: 18px; border-top: 1px solid var(--border); font-size: .75rem; color: var(--muted); }
        .cal-legend span { display: flex; align-items: center; gap: 6px; }
        .dot { width: 8px; height: 8px; border-radius: 50%; }
        .dot.green { background: var(--accent); }
        .dot.teal  { background: var(--accent2); }

        /* ── SLOTS ── */
        .slots-header { display: flex; align-items: center; justify-content: space-between; margin-bottom: 20px; }
        .slots-header h2 { font-family: 'Syne', sans-serif; font-size: 1.3rem; color: #ffffff; }
        .slots-date-label { background: rgba(255,255,255,0.2); border: 1px solid rgba(255,255,255,0.3); border-radius: 8px; padding: 6px 14px; font-size: .8rem; color: #ffffff; }
        .state-box { background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius); padding: 60px 40px; text-align: center; box-shadow: 0 4px 24px rgba(60,40,140,0.10); }
        .state-box i { font-size: 2.5rem; color: var(--accent2); margin-bottom: 16px; display: block; opacity: .5; }
        .state-box p { color: var(--muted); font-size: .95rem; }
        .slots-list { display: flex; flex-direction: column; gap: 14px; }
        .slot-card {
            background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius);
            padding: 22px 24px; display: grid; grid-template-columns: 1fr auto; gap: 12px;
            align-items: center; transition: border-color .2s, transform .15s, box-shadow .15s;
            animation: slideIn .25s ease both;
            box-shadow: 0 2px 12px rgba(60,40,140,0.08);
        }
        .slot-card:hover { transform: translateY(-2px); box-shadow: 0 6px 24px rgba(60,40,140,0.15); }
        .slot-card.available { border-left: 3px solid var(--accent); }
        .slot-card.full { border-left: 3px solid var(--muted); opacity: .65; }
        @keyframes slideIn { from { opacity: 0; transform: translateY(10px); } to { opacity: 1; transform: translateY(0); } }
        .slot-title { font-family: 'Syne', sans-serif; font-size: 1rem; margin-bottom: 6px; color: var(--text); }
        .slot-meta { display: flex; flex-wrap: wrap; gap: 10px; font-size: .8rem; color: var(--muted); }
        .slot-meta span { display: flex; align-items: center; gap: 5px; }
        .slot-meta i { font-size: .75rem; color: var(--accent2); }
        .slot-badges { display: flex; gap: 8px; flex-wrap: wrap; margin-top: 10px; }
        .badge { font-size: .7rem; padding: 3px 10px; border-radius: 20px; font-weight: 500; text-transform: uppercase; letter-spacing: .05em; }
        .badge.available { background: rgba(91,79,207,.10); color: var(--accent); border: 1px solid rgba(91,79,207,.25); }
        .badge.full      { background: rgba(112,112,160,.10); color: var(--muted); border: 1px solid var(--border); }
        .badge.limited   { background: rgba(234,179,8,.10); color: #b45309; border: 1px solid rgba(234,179,8,.3); }
        .slot-action { display: flex; flex-direction: column; align-items: flex-end; gap: 8px; }
        .capacity-ring { text-align: center; font-size: .7rem; color: var(--muted); }
        .capacity-ring strong { display: block; font-size: 1.1rem; color: var(--accent); }
        .btn-book {
            background: var(--accent); color: #ffffff; border: none; padding: 10px 20px;
            border-radius: 8px; font-family: 'DM Sans', sans-serif; font-size: .875rem;
            font-weight: 600; cursor: pointer; transition: background .2s, transform .1s; white-space: nowrap;
        }
        .btn-book:hover { background: #4a3fb8; transform: scale(1.02); }
        .btn-book:disabled { background: var(--surface2); color: var(--muted); cursor: not-allowed; transform: none; }
        .btn-booked {
            background: transparent; color: var(--accent2); border: 1px solid var(--accent2);
            padding: 10px 20px; border-radius: 8px; font-family: 'DM Sans', sans-serif;
            font-size: .875rem; font-weight: 600; cursor: default; white-space: nowrap;
        }

        /* ── MODAL ── */
        .modal-overlay {
            position: fixed; inset: 0; background: rgba(26,26,46,.7); backdrop-filter: blur(4px);
            z-index: 500; display: flex; align-items: center; justify-content: center; padding: 20px;
            opacity: 0; pointer-events: none; transition: opacity .2s;
        }
        .modal-overlay.open { opacity: 1; pointer-events: all; }
        .modal {
            background: var(--surface); border: 1px solid var(--border); border-radius: 18px;
            padding: 36px; width: 100%; max-width: 460px;
            transform: translateY(20px); transition: transform .25s;
            box-shadow: 0 20px 60px rgba(60,40,140,0.25);
        }
        .modal-overlay.open .modal { transform: translateY(0); }
        .modal h3 { font-family: 'Syne', sans-serif; font-size: 1.25rem; margin-bottom: 6px; color: var(--text); }
        .modal-meta { color: var(--muted); font-size: .875rem; margin-bottom: 24px; }
        .modal-details { background: var(--surface2); border-radius: 10px; padding: 18px; margin-bottom: 24px; display: flex; flex-direction: column; gap: 10px; }
        .modal-details .row { display: flex; justify-content: space-between; font-size: .875rem; }
        .modal-details .row span:first-child { color: var(--muted); }
        .modal-details .row span:last-child  { color: var(--text); font-weight: 500; }
        .modal-actions { display: flex; gap: 12px; }
        .btn-cancel-modal {
            flex: 1; padding: 12px; border-radius: 8px; border: 1px solid var(--border);
            background: transparent; color: var(--muted); font-family: 'DM Sans', sans-serif;
            font-size: .875rem; cursor: pointer; transition: border-color .2s, color .2s;
        }
        .btn-cancel-modal:hover { border-color: var(--accent); color: var(--accent); }
        .btn-confirm {
            flex: 2; padding: 12px; border-radius: 8px; border: none; background: var(--accent);
            color: #ffffff; font-family: 'DM Sans', sans-serif; font-size: .875rem;
            font-weight: 600; cursor: pointer; transition: background .2s;
        }
        .btn-confirm:hover { background: #4a3fb8; }

        /* ── TOAST ── */
        .toast {
            position: fixed; bottom: 32px; right: 32px; background: var(--surface);
            border: 1px solid var(--border); border-radius: 10px; padding: 14px 20px;
            font-size: .875rem; display: flex; align-items: center; gap: 10px;
            z-index: 999; transform: translateY(80px); opacity: 0;
            transition: transform .3s, opacity .3s; min-width: 260px;
            box-shadow: 0 8px 32px rgba(60,40,140,0.18); color: var(--text);
        }
        .toast.show { transform: translateY(0); opacity: 1; }
        .toast.success { border-left: 3px solid var(--accent); }
        .toast.error   { border-left: 3px solid var(--danger); }
        .toast.success i { color: var(--accent); }
        .toast.error   i { color: var(--danger); }

        /* ── SPINNER ── */
        .spinner { width: 32px; height: 32px; border: 3px solid var(--border); border-top-color: var(--accent); border-radius: 50%; animation: spin .7s linear infinite; margin: 0 auto 16px; }
        @keyframes spin { to { transform: rotate(360deg); } }

        /* ── RESPONSIVE ── */
        @media (max-width: 820px) {
            .layout { grid-template-columns: 1fr; padding: 0 20px 60px; }
            .filter-bar, .hero { padding-left: 20px; padding-right: 20px; }
            nav { padding: 16px 20px; }
            .calendar-panel { position: static; }
        }
    </style>
</head>
<body>

<?php if ($alert): ?>
<div id="alertBox" style="background:#eceaf8;border:1px solid #5b4fcf;color:#3b2f8f;padding:14px 20px;text-align:center;font-size:.9rem;">
    <?= htmlspecialchars($alert['message']) ?>
</div>
<?php endif; ?>
<?php include 'nav_header.php'; ?>

<!-- HERO -->
<div class="hero">
    <h1>Find your next <span>class.</span></h1>
    <p>Pick a date, browse available slots, and reserve your spot.</p>
</div>

<!-- FILTER BAR -->
<div class="filter-bar">
    <select id="facilityFilter">
        <option value="">All Facilities</option>
        <option value="FusionFitness Downtown">Downtown</option>
        <option value="FusionFitness South Congress">South Congress</option>
        <option value="FusionFitness North Austin Center">North Austin</option>
    </select>
    <input type="text" id="classSearch" placeholder="🔍 Filter by class name...">
</div>

<!-- LAYOUT -->
<div class="layout">

    <!-- CALENDAR -->
    <div class="calendar-panel">
        <div class="cal-header">
            <button class="cal-nav" id="prevMonth"><i class="fas fa-chevron-left"></i></button>
            <h2 id="calTitle"></h2>
            <button class="cal-nav" id="nextMonth"><i class="fas fa-chevron-right"></i></button>
        </div>
        <div class="cal-grid" id="calGrid"></div>
        <div class="cal-legend">
            <span><span class="dot green"></span> Has classes</span>
            <span><span class="dot teal"></span> Today</span>
        </div>
    </div>

    <!-- SLOTS -->
    <div class="slots-panel">
        <div class="slots-header">
            <h2 id="slotsHeading">Select a date</h2>
            <div class="slots-date-label" id="slotsDateLabel">—</div>
        </div>
        <div id="slotsContent">
            <div class="state-box">
                <i class="fas fa-calendar-alt"></i>
                <p>Choose a day on the calendar<br>to see available classes.</p>
            </div>
        </div>
    </div>
</div>

<!-- CONFIRM MODAL -->
<div class="modal-overlay" id="modalOverlay">
    <div class="modal">
        <h3 id="modalTitle"></h3>
        <p class="modal-meta" id="modalMeta"></p>
        <div class="modal-details" id="modalDetails"></div>
        <div class="modal-actions">
            <button class="btn-cancel-modal" id="modalCancel">Cancel</button>
            <button class="btn-confirm" id="modalConfirm">Confirm Booking</button>
        </div>
    </div>
</div>

<!-- TOAST -->
<div class="toast" id="toast">
    <i class="fas fa-check-circle"></i>
    <span id="toastMsg"></span>
</div>

<script>
// ── STATE ──────────────────────────────────────────────────────────
let currentYear, currentMonth, selectedDate = null;
let pendingClassID = null;
let allSlots = [];

const today = new Date();
today.setHours(0, 0, 0, 0);

(function init() {
    currentYear  = today.getFullYear();
    currentMonth = today.getMonth();
    renderCalendar();
})();

// ── CALENDAR ───────────────────────────────────────────────────────
function renderCalendar() {
    const months = ['January','February','March','April','May','June',
                    'July','August','September','October','November','December'];
    document.getElementById('calTitle').textContent = `${months[currentMonth]} ${currentYear}`;

    const grid = document.getElementById('calGrid');
    grid.innerHTML = '';

    ['Su','Mo','Tu','We','Th','Fr','Sa'].forEach(d => {
        const el = document.createElement('div');
        el.className = 'cal-dow';
        el.textContent = d;
        grid.appendChild(el);
    });

    const firstDay    = new Date(currentYear, currentMonth, 1).getDay();
    const daysInMonth = new Date(currentYear, currentMonth + 1, 0).getDate();

    for (let i = 0; i < firstDay; i++) {
        const el = document.createElement('div');
        el.className = 'cal-day empty';
        grid.appendChild(el);
    }

    for (let d = 1; d <= daysInMonth; d++) {
        const el      = document.createElement('div');
        el.className  = 'cal-day';
        const cellDate = new Date(currentYear, currentMonth, d);
        cellDate.setHours(0,0,0,0);
        const dateStr = formatDate(currentYear, currentMonth + 1, d);

        if (cellDate < today)                        el.classList.add('past');
        if (cellDate.getTime() === today.getTime())  el.classList.add('today');
        if (selectedDate === dateStr)                el.classList.add('selected');

        el.textContent  = d;
        el.dataset.date = dateStr;

        if (!el.classList.contains('past')) {
            el.addEventListener('click', () => selectDate(dateStr, el));
        }
        grid.appendChild(el);
    }

    markDaysWithClasses();
}

async function markDaysWithClasses() {
    const facility = document.getElementById('facilityFilter').value;
    const monthStr = String(currentMonth + 1).padStart(2, '0');
    document.querySelectorAll('.cal-day.has-classes').forEach(cell => cell.classList.remove('has-classes'));

    try {
        const res  = await fetch(`get_available_classes.php?month=${currentYear}-${monthStr}&facility=${encodeURIComponent(facility)}`);
        const data = await res.json();
        if (data.success && Array.isArray(data.dates)) {
            data.dates.forEach(date => {
                const cell = document.querySelector(`.cal-day[data-date="${date}"]`);
                if (cell) cell.classList.add('has-classes');
            });
        }
    } catch(e) {
        console.warn('Unable to mark class days:', e);
    }
}

document.getElementById('prevMonth').addEventListener('click', () => {
    if (--currentMonth < 0) { currentMonth = 11; currentYear--; }
    renderCalendar();
});
document.getElementById('nextMonth').addEventListener('click', () => {
    if (++currentMonth > 11) { currentMonth = 0; currentYear++; }
    renderCalendar();
});

// ── SELECT DATE ────────────────────────────────────────────────────
function selectDate(dateStr, el) {
    selectedDate = dateStr;
    document.querySelectorAll('.cal-day').forEach(c => c.classList.remove('selected'));
    el.classList.add('selected');

    const d     = new Date(dateStr + 'T00:00:00');
    const label = d.toLocaleDateString('en-US', { weekday:'long', month:'long', day:'numeric' });
    document.getElementById('slotsHeading').textContent  = label;
    document.getElementById('slotsDateLabel').textContent = dateStr;

    loadSlots(dateStr);
}

// ── LOAD SLOTS ─────────────────────────────────────────────────────
async function loadSlots(date) {
    const facility = document.getElementById('facilityFilter').value;
    const search   = document.getElementById('classSearch').value.trim();

    document.getElementById('slotsContent').innerHTML = `
        <div class="state-box">
            <div class="spinner"></div>
            <p>Loading classes…</p>
        </div>`;

    try {
        const params = new URLSearchParams({ date, facility, search });
        const res    = await fetch(`get_available_classes.php?${params}`);
        const data   = await res.json();
        if (!data.success) throw new Error(data.message || 'Server error');
        allSlots = data.classes || [];
        renderSlots(allSlots);
    } catch(err) {
        document.getElementById('slotsContent').innerHTML = `
            <div class="state-box">
                <i class="fas fa-exclamation-circle"></i>
                <p>Could not load classes.<br><small>${err.message}</small></p>
            </div>`;
    }
}

function renderSlots(slots) {
    if (!slots.length) {
        document.getElementById('slotsContent').innerHTML = `
            <div class="state-box">
                <i class="fas fa-calendar-times"></i>
                <p>No classes available on this day.<br>Try another date!</p>
            </div>`;
        return;
    }

    const html = slots.map((cls, i) => {
        const spotsLeft = cls.capacity - cls.enrolled;
        const isFull    = spotsLeft <= 0;
        const isBooked  = cls.user_booked == 1;
        const isLimited = !isFull && spotsLeft <= 3;

        let badge = '';
        if (isBooked)       badge = `<span class="badge available">✓ Booked</span>`;
        else if (isFull)    badge = `<span class="badge full">Full</span>`;
        else if (isLimited) badge = `<span class="badge limited">${spotsLeft} spot${spotsLeft>1?'s':''} left</span>`;
        else                badge = `<span class="badge available">${spotsLeft} spots left</span>`;

        let action = '';
        if (isBooked) {
            action = `<button class="btn-booked"><i class="fas fa-check"></i> Registered</button>`;
        } else {
            action = `<button class="btn-book" onclick="openModal(${cls.class_id})" ${isFull ? 'disabled' : ''}>
                ${isFull ? 'Class Full' : 'Book Now'}</button>`;
        }

        return `
        <div class="slot-card ${isFull && !isBooked ? 'full' : 'available'}" style="animation-delay:${i*0.04}s">
            <div class="slot-info">
                <div class="slot-title">${esc(cls.title)}</div>
                <div class="slot-meta">
                    <span><i class="fas fa-clock"></i> ${fmtTime(cls.start_time)} – ${fmtTime(cls.end_time)}</span>
                    <span><i class="fas fa-map-marker-alt"></i> ${esc(cls.facility_name)}</span>
                    ${cls.instructor_name ? `<span><i class="fas fa-user"></i> ${esc(cls.instructor_name)}</span>` : ''}
                    <span><i class="fas fa-door-open"></i> ${esc(cls.room_name)}</span>
                </div>
                <div class="slot-badges">${badge}</div>
            </div>
            <div class="slot-action">
                <div class="capacity-ring">
                    <strong>${cls.enrolled}/${cls.capacity}</strong>enrolled
                </div>
                ${action}
            </div>
        </div>`;
    }).join('');

    document.getElementById('slotsContent').innerHTML = `<div class="slots-list">${html}</div>`;
}

// ── MODAL ──────────────────────────────────────────────────────────
function openModal(classID) {
    const cls = allSlots.find(c => c.class_id == classID);
    if (!cls) return;
    pendingClassID = classID;

    document.getElementById('modalTitle').textContent = cls.title;
    document.getElementById('modalMeta').textContent  =
        `${fmtDate2(cls.class_date)} · ${fmtTime(cls.start_time)} – ${fmtTime(cls.end_time)}`;

    document.getElementById('modalDetails').innerHTML = `
        <div class="row"><span>Facility</span><span>${esc(cls.facility_name)}</span></div>
        <div class="row"><span>Room</span><span>${esc(cls.room_name)}</span></div>
        ${cls.instructor_name ? `<div class="row"><span>Instructor</span><span>${esc(cls.instructor_name)}</span></div>` : ''}
        <div class="row"><span>Spots Left</span><span>${cls.capacity - cls.enrolled}</span></div>
        <div class="row"><span>Description</span><span>${esc(cls.description)}</span></div>`;

    document.getElementById('modalOverlay').classList.add('open');
}

document.getElementById('modalCancel').addEventListener('click', closeModal);
document.getElementById('modalOverlay').addEventListener('click', e => {
    if (e.target === document.getElementById('modalOverlay')) closeModal();
});
function closeModal() {
    document.getElementById('modalOverlay').classList.remove('open');
    pendingClassID = null;
}

// ── UPDATED MODAL CONFIRM (INSTANT UI) ─────────────────────────────
document.getElementById('modalConfirm').addEventListener('click', async () => {
    if (!pendingClassID) return;
    const btn = document.getElementById('modalConfirm');
    
    // UI Feedback: Show loading state on button
    btn.textContent = 'Booking...';
    btn.disabled = true;

    try {
        // Step 1: Conflict check (Synchronous, but usually very fast)
        const conflictRes = await fetch('check_conflict.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ class_id: pendingClassID })
        });
        const conflictData = await conflictRes.json();

        if (!conflictData.success) {
            closeModal();
            showToast(conflictData.message || 'Booking conflict detected.', 'error');
            return;
        }

        // Step 2: Submit reservation
        const formData = new FormData();
        formData.append('action', 'add_by_id');
        formData.append('class_id', pendingClassID);

        // We trigger the fetch. The PHP will now send a response 
        // as soon as the DB is updated, before emails are sent.
        const bookRes = await fetch('manage_class.php', { method: 'POST', body: formData });
        const bookData = await bookRes.json();

        // Step 3: Handle UI immediately
        closeModal();
        if (bookData.success) {
            showToast("You're booked! See you in class 🎉", 'success');
            // Refresh slots in background so user sees the "Registered" button
            loadSlots(selectedDate);
        } else {
            showToast(bookData.message || 'Booking failed. Try again.', 'error');
        }

    } catch(err) {
        // Fallback: If the connection hangs but the DB likely updated
        console.error("Connection hang-up handled:", err);
        closeModal();
        showToast("Processing... Please refresh in a moment.", 'success');
        loadSlots(selectedDate);
    } finally {
        btn.textContent = 'Confirm Booking';
        btn.disabled = false;
    }
});

// ── UPDATED TOAST (SNAPPY RESPONSE) ────────────────────────────────
function showToast(msg, type = 'success') {
    const toast = document.getElementById('toast');
    // Force reset if a toast is already showing
    toast.classList.remove('show');
    
    setTimeout(() => {
        document.getElementById('toastMsg').textContent = msg;
        toast.className = `toast ${type} show`;
        const icon = toast.querySelector('i');
        icon.className = `fas ${type === 'success' ? 'fa-check-circle' : 'fa-exclamation-circle'}`;
    }, 50); // Minimal delay to allow CSS to re-animate

    setTimeout(() => toast.classList.remove('show'), 4000);
}

// ── FILTER LISTENERS ──────────────────────────────────────────────
document.getElementById('facilityFilter').addEventListener('change', () => {
    renderCalendar();
    if (selectedDate) loadSlots(selectedDate);
});
document.getElementById('classSearch').addEventListener('input', () => {
    if (selectedDate) loadSlots(selectedDate);
});

// ── HELPERS ────────────────────────────────────────────────────────
function formatDate(y, m, d) { return `${y}-${String(m).padStart(2,'0')}-${String(d).padStart(2,'0')}`; }
function fmtDate2(str) {
    const d = new Date(str + 'T00:00:00');
    return d.toLocaleDateString('en-US', { weekday:'short', month:'short', day:'numeric', year:'numeric' });
}
function fmtTime(t) {
    if (!t) return '';
    const [h, m] = t.split(':');
    const hr = parseInt(h), ampm = hr >= 12 ? 'PM' : 'AM';
    return `${hr % 12 || 12}:${m} ${ampm}`;
}
function esc(s) {
    return String(s || '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
}
function showToast(msg, type = 'success') {
    const toast = document.getElementById('toast');
    document.getElementById('toastMsg').textContent = msg;
    toast.className = `toast ${type} show`;
    toast.querySelector('i').className = `fas ${type === 'success' ? 'fa-check-circle' : 'fa-exclamation-circle'}`;
    setTimeout(() => toast.classList.remove('show'), 4000);
}
</script>
</body>
</html>
