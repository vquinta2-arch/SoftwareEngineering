/**
 * INVENTORY PAGE LOGIC
 * - Handles class loading, searching, and reservation management.
 * - Manages both Reschedule (Edit) and Cancellation (Optional Reason) modals.
 */

/**
 * Creates the HTML markup for a class item.
 * @param {Object} item - The class data object.
 * @param {boolean} isReserved - Whether the user is already registered.
 */
function createClassItemMarkup(item, isReserved = false) {
    // FIX: Ensure we catch the ID regardless of property casing from the DB
    const safeClassId = item.ClassID || item.classid || item.id || item.class_id;

    if (!safeClassId) {
        console.error("Warning: Class item missing ID property", item);
    }

    const dateObj = new Date(`${item.Class_Date}T${item.Class_Start_Time}`);
    const dateStr = dateObj.toLocaleDateString('en-US', {
        month: 'short',
        day: 'numeric',
        hour: '2-digit',
        minute: '2-digit'   
    });

    // Format end time if available
    let endTimeStr = '';
    if (item.Class_End_Time) {
        const endObj = new Date(`${item.Class_Date}T${item.Class_End_Time}`);
        endTimeStr = endObj.toLocaleTimeString('en-US', {
            hour: '2-digit',
            minute: '2-digit',
            hour12: true
        });
    }

    let facilityStr = item.Facility_Name ? `<p><i class="fas fa-building"></i> ${item.Facility_Name}</p>` : '';
    let endTimeDisplay = endTimeStr ? `<p><i class="fas fa-clock"></i> Ends: ${endTimeStr}</p>` : '';

    // Action buttons logic
    let actionBtn = '';
    if (isReserved) {
        // Buttons for classes the user is ALREADY in
        actionBtn = `
            <div class="action-buttons" style="margin-top: 0;">
                <button type="button" class="btn btn-edit btn-small" 
                    onclick="event.stopPropagation(); openEditModal(${safeClassId}, '${item.Title.replace(/'/g, "\\'")}')">
                    <i class="fas fa-edit"></i> Edit
                </button>
                <button type="button" class="btn btn-danger btn-small" 
                    onclick="event.stopPropagation(); openCancelReasonModal(${safeClassId})">
                    <i class="fas fa-trash"></i> Cancel
                </button>
            </div>`;
    } else {
        // FIXED: Button for AVAILABLE classes now uses safeClassId for all roles
        actionBtn = `
            <div class="action-buttons" style="margin-top: 0;">
                <button type="button" class="btn btn-primary btn-small" 
                    onclick="event.stopPropagation(); registerForClass(${safeClassId}, this)">
                    <i class="fas fa-plus"></i> Register
                </button>
            </div>`;
    }

    return `
        <div class="class-item">
            <div class="class-info" style="flex: 1;">
                <h3>${item.Title}</h3>
                <p><i class="far fa-clock"></i> ${dateStr}</p>
                ${facilityStr}
                <div class="item-footer" style="display: flex; justify-content: space-between; align-items: center; margin-top: 10px; flex-wrap: wrap; gap: 10px;">
                    ${endTimeDisplay}
                    ${actionBtn}
                </div>
            </div>
        </div>`;
}

// Global state to store loaded classes for quick lookups
let availableClassesStore = [];

function escapeHtml(value) {
    return String(value ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
}

function launchConfettiBurst() {
    const layer = document.createElement('div');
    layer.className = 'celebration-layer';
    document.body.appendChild(layer);

    const colors = ['#22c55e', '#f59e0b', '#3b82f6', '#ec4899', '#8b5cf6'];
    for (let index = 0; index < 42; index += 1) {
        const piece = document.createElement('span');
        piece.className = 'confetti-piece';
        piece.style.left = `${Math.random() * 100}%`;
        piece.style.background = colors[index % colors.length];
        piece.style.animationDelay = `${Math.random() * 0.35}s`;
        layer.appendChild(piece);
    }

    window.setTimeout(() => layer.remove(), 2200);
}

function getBadgeMessage(gamification) {
    if (!gamification || !gamification.headline_badge) {
        return '';
    }

    return `Unlocked: ${gamification.headline_badge.label}`;
}

function showExperienceFeedback(title, message, meta = []) {
    const panel = document.getElementById('experienceFeedback');
    if (!panel) return;

    const chips = meta.map(item => (`
        <span class="feedback-chip ${item.variant ? `is-${item.variant}` : ''}">${escapeHtml(item.text)}</span>
    `)).join('');

    panel.innerHTML = `
        <h3>${escapeHtml(title)}</h3>
        <p>${escapeHtml(message)}</p>
        ${chips ? `<div class="feedback-meta">${chips}</div>` : ''}
    `;
    panel.classList.add('is-visible');

    window.clearTimeout(showExperienceFeedback.hideTimer);
    showExperienceFeedback.hideTimer = window.setTimeout(() => {
        panel.classList.remove('is-visible');
    }, 5200);
}

function buildSignupFeedback(result) {
    const gamification = result?.gamification;
    const meta = [];

    if (gamification?.monthly) {
        meta.push({ text: `${gamification.monthly.completed}/${gamification.monthly.goal} classes this month` });
    }

    const badgeMessage = getBadgeMessage(gamification);
    if (badgeMessage) {
        meta.push({ text: badgeMessage, variant: 'success' });
    }

    return {
        title: 'You are booked',
        message: result?.reaction || 'Locked in. Your class is on the calendar.',
        meta
    };
}

function buildDropFeedback(result, reason = '') {
    const trimmedReason = reason.trim().toLowerCase();
    let title = 'Reservation dropped';
    let message = result?.reaction || 'That class has been released.';

    if (trimmedReason.includes('sick') || trimmedReason.includes('ill')) {
        title = 'Take care first';
        message = 'Your reservation is cleared. Rest up and come back when you are ready.';
    } else if (trimmedReason.includes('work') || trimmedReason.includes('meeting')) {
        title = 'Schedule conflict handled';
        message = 'Dropped cleanly. You can rebook once the calendar opens up again.';
    } else if (trimmedReason.includes('family') || trimmedReason.includes('child')) {
        title = 'Family comes first';
        message = 'We released the spot. Pick another class whenever the timing works.';
    }

    const meta = [];
    if (result?.gamification?.monthly) {
        meta.push({ text: `${result.gamification.monthly.completed}/${result.gamification.monthly.goal} completed this month` });
    }

    return { title, message, meta };
}

/**
 * Sends a registration request to the server.
 */
async function registerForClass(classId, btnElement) {
    if (!classId) return;

    // --- STEP 1: UI FEEDBACK (The Processing Button) ---
    const isStandardButton = btnElement && btnElement.tagName === 'BUTTON';
    let originalHtml, originalClassName;
    
    if (isStandardButton) {
        originalHtml = btnElement.innerHTML;
        originalClassName = btnElement.className;
        btnElement.disabled = true;
        btnElement.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Processing...';
    }

    try {
        const formData = new FormData();
        formData.append('action', 'add');
        formData.append('classId', classId);

        const response = await fetch('manage_class.php', {
            method: 'POST',
            body: formData,
            headers: { 'Accept': 'application/json' }
        });

        const result = await response.json();

        if (result.success) {
            if (isStandardButton) {
                btnElement.innerHTML = '<i class="fas fa-check"></i> Registered!';
                btnElement.className = 'btn btn-success btn-small';
            } else {
                alert('Successfully registered!');
            }
            const feedback = buildSignupFeedback(result);
            showExperienceFeedback(feedback.title, feedback.message, feedback.meta);
            launchConfettiBurst();
            
            // Refresh lists in background without reloading the page
            if (typeof loadReservations === "function") {
                loadReservations();
            }
        } else {
            // Error: Reset button so they can try again
            alert(result.message || 'Registration failed.');
            if (isStandardButton) {
                btnElement.disabled = false;
                btnElement.innerHTML = originalHtml;
            }
        }
    } catch (err) {
        console.error('Error:', err);
        if (isStandardButton) {
            btnElement.disabled = false;
            btnElement.innerHTML = originalHtml;
        }
    }
}

/**
 * Intercepts the Quick Actions form to find ClassID locally and use AJAX.
 */
function wireQuickActionsForm() {
    const form = document.getElementById('classForm');
    if (!form) return;

    form.addEventListener('submit', async (e) => {
        const actionSelect = document.getElementById('action');
        if (!actionSelect || actionSelect.value !== 'add') return; 

        e.preventDefault();
        
        const facility = document.getElementById('facility').value;
        const title = document.getElementById('className').value.trim().toLowerCase();
        const dateTimeInput = document.getElementById('classDate').value; 

        if (!facility || !title || !dateTimeInput) {
            alert("Please fill in all fields.");
            return;
        }

        // Try to find ClassID locally from our pre-loaded list
        const [date, time] = dateTimeInput.split('T');
        const found = availableClassesStore.find(c => 
            c.Title.toLowerCase() === title && 
            c.Facility_Name === facility && 
            c.Class_Date === date && 
            (c.Class_Start_Time.startsWith(time) || time.startsWith(c.Class_Start_Time.substring(0,5)))
        );

        const submitBtn = form.querySelector('button[type="submit"]');
        if (found) {
            console.log("✓ Quick Action: Found ClassID locally:", found.ClassID);
            registerForClass(found.ClassID, submitBtn);
        } else {
            console.log("! Quick Action: ClassID not found locally, falling back to server-side search...");
            const formData = new FormData(form);
            const originalHtml = submitBtn.innerHTML;
            submitBtn.disabled = true;
            submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Searching...';

            try {
                const resp = await fetch('manage_class.php', { 
                    method: 'POST', 
                    body: formData,
                    headers: { 'Accept': 'application/json' }
                });
                const res = await resp.json();
                if (res.success) {
                    const feedback = buildSignupFeedback(res);
                    showExperienceFeedback(feedback.title, feedback.message, feedback.meta);
                    launchConfettiBurst();
                    loadReservations();
                } else {
                    alert(res.message || 'Class not found.');
                }
            } catch (err) {
                alert('Connection error.');
            } finally {
                submitBtn.disabled = false;
                submitBtn.innerHTML = originalHtml;
            }
        }
    });
}

function filterVisibleClasses(searchTerm) {
    const allClassItems = document.querySelectorAll('.class-item');
    allClassItems.forEach(item => {
        const text = item.textContent.toLowerCase();
        item.style.display = text.includes(searchTerm) ? 'flex' : 'none';
    });
}

function wireCategoryCards() {
    document.querySelectorAll('.category-card').forEach(card => {
        card.addEventListener('click', () => {
            const type = card.dataset.type;
            alert(`Showing all ${type} classes in Austin...`);
        });
    });
}

function wireSearchInput() {
    const searchInput = document.getElementById('searchClass');
    if (searchInput) {
        searchInput.addEventListener('input', e => filterVisibleClasses(e.target.value.toLowerCase()));
    }
}

function showStatusBanner() {
    const banner = document.getElementById('statusBanner');
    if (!banner) return;

    const params = new URLSearchParams(window.location.search);
    const status = params.get('status');
    if (!status) return;

    const statusMap = {
        added: { text: 'Reservation added successfully.', className: 'status-success' },
        dropped: { text: 'Reservation canceled.', className: 'status-success' },
        swapped: { text: 'Reservation rescheduled successfully.', className: 'status-success' },
        duplicate: { text: 'You are already registered for this class.', className: 'status-warning' },
        full: { text: 'This class is full.', className: 'status-warning' },
        conflict: { text: 'Time conflict with another reservation.', className: 'status-warning' },
        past: { text: 'Cannot reserve a class in the past.', className: 'status-error' },
        error: { text: 'Something went wrong. Please try again.', className: 'status-error' }
    };

    const config = statusMap[status];
    if (config) {
        banner.textContent = config.text;
        banner.className = `status-banner is-visible ${config.className}`;
    }

    params.delete('status');
    const newUrl = `${window.location.pathname}${params.toString() ? `?${params.toString()}` : ''}`;
    window.history.replaceState({}, document.title, newUrl);
}

async function loadReservations() {
    const reservedContainer = document.getElementById('upcomingClasses');
    const availableContainer = document.getElementById('classHistory');

    if (!reservedContainer || !availableContainer) return;

    try {
        const response = await fetch('reserved_classes.php');
        const data = await response.json();
        
        // Log the data to console so you can inspect the property names (ClassID vs classid)
        console.log("Class Data Loaded:", data);

        const reserved = Array.isArray(data?.reserved) ? data.reserved : [];
        const available = Array.isArray(data?.available) ? data.available : [];

        // Store available classes globally for Quick Action lookups
        availableClassesStore = available;

        reservedContainer.innerHTML = reserved.length === 0 ? '<p class="empty-state">No reservations yet.</p>' : 
            reserved.slice(0, 3).map(item => createClassItemMarkup(item, true)).join('') + 
            '<a href="profile_dual.php" class="btn btn-primary view-all-link"><i class="fas fa-eye"></i> View All My Reservations</a>';

        availableContainer.innerHTML = available.length === 0 ? '<p class="empty-state">No new classes available.</p>' :
            available.map(item => createClassItemMarkup(item, false)).join('');
    } catch (err) {
        console.error(err);
        reservedContainer.innerHTML = '<p class="empty-state">❌ Failed to load classes</p>';
    }
}

// --- MODAL LOGIC: EDIT/SWAP ---
let isModalOpening = false;

function openEditModal(oldClassId, classTitle) {
    if (isModalOpening) return;
    isModalOpening = true;

    const modal = document.getElementById('editModal');
    document.getElementById('editOldClassId').value = oldClassId;
    document.getElementById('editModalSubtitle').textContent = `Finding other times for: ${classTitle}`;
    document.getElementById('similarClassesList').innerHTML = '<div class="empty-state"><i class="fas fa-spinner fa-spin"></i> Searching...</div>';
    
    modal.style.display = 'block';
    findSimilarClasses();
    setTimeout(() => { isModalOpening = false; }, 500);
}

async function findSimilarClasses() {
    const oldClassId = document.getElementById('editOldClassId').value;
    const listContainer = document.getElementById('similarClassesList');

    try {
        const response = await fetch(`get_similar_classes.php?classId=${oldClassId}`);
        const similarClasses = await response.json();

        if (similarClasses.error) {
            listContainer.innerHTML = `<p class="empty-state">❌ ${similarClasses.error}</p>`;
            return;
        }

        if (!Array.isArray(similarClasses) || similarClasses.length === 0) {
            listContainer.innerHTML = '<p class="empty-state">No other times found for this class.</p>';
            return;
        }

        listContainer.innerHTML = similarClasses.map(item => {
            const dateObj = new Date(`${item.Class_Date}T${item.Class_Start_Time}`);
            const dateStr = dateObj.toLocaleDateString('en-US', {
                weekday: 'short',
                month: 'short', day: 'numeric',
                hour: '2-digit', minute: '2-digit'
            });

            // Use the same safe ID logic in the modal
            const simClassId = item.ClassID || item.classid || item.id || item.class_id;

            return `
                <div class="similar-class-item">
                    <div class="similar-class-info">
                        <h4>${item.Title}</h4>
                        <p><i class="far fa-calendar-alt"></i> ${dateStr}</p>
                        <p><i class="fas fa-building"></i> ${item.Facility_Name} - ${item.Room_Name}</p>
                    </div>
                    <button type="button" class="btn btn-success btn-small" 
                        onclick="swapReservation(${oldClassId}, ${simClassId})">
                        <i class="fas fa-exchange-alt"></i> Switch
                   </button>
                </div>`;
        }).join('');
    } catch (err) {
        listContainer.innerHTML = '<p class="empty-state">❌ Error loading alternatives.</p>';
    }
}

async function swapReservation(oldClassId, newClassId) {
    if (!confirm('Are you sure you want to reschedule?')) return;

    try {
        const formData = new FormData();
        formData.append('oldClassId', oldClassId);
        formData.append('newClassId', newClassId);

        const response = await fetch('swap_reservation.php', { method: 'POST', body: formData });
        const result = await response.json();

        if (result.success) {
            window.location.href = 'inventory_page.php?status=swapped';
        } else {
            alert(result.message || 'Failed to reschedule.');
        }
    } catch (err) {
        alert('An error occurred.');
    }
}

// --- MODAL LOGIC: CANCELLATION REASON ---
function openCancelReasonModal(classId) {
    const modal = document.getElementById('cancelReasonModal');
    const classIdInput = document.getElementById('cancelTargetClassId');
    const reasonTextarea = document.getElementById('cancel_reason');
    
    if (modal && classIdInput) {
        classIdInput.value = classId;
        if (reasonTextarea) reasonTextarea.value = ''; 
        modal.style.display = 'block';
    }
}

async function submitCancellationForm(event) {
    event.preventDefault();

    const form = event.currentTarget;
    const submitButton = form.querySelector('button[type="submit"]');
    const originalLabel = submitButton ? submitButton.innerHTML : '';
    const reason = document.getElementById('cancel_reason')?.value || '';

    if (submitButton) {
        submitButton.disabled = true;
        submitButton.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Cancelling...';
    }

    try {
        const response = await fetch('manage_class.php', {
            method: 'POST',
            body: new FormData(form),
            headers: {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest'
            }
        });
        const result = await response.json();

        if (!result.success) {
            alert(result.message || 'Could not cancel the reservation.');
            return;
        }

        const feedback = buildDropFeedback(result, reason);
        showExperienceFeedback(feedback.title, feedback.message, feedback.meta);

        const cancelModal = document.getElementById('cancelReasonModal');
        if (cancelModal) {
            cancelModal.style.display = 'none';
        }
        form.reset();
        loadReservations();
    } catch (error) {
        console.error(error);
        alert('An error occurred while cancelling the reservation.');
    } finally {
        if (submitButton) {
            submitButton.disabled = false;
            submitButton.innerHTML = originalLabel;
        }
    }
}

document.addEventListener('DOMContentLoaded', () => {
    showStatusBanner();
    wireSearchInput();
    wireCategoryCards();
    wireQuickActionsForm();
    loadReservations();

    const editModal = document.getElementById('editModal');
    const cancelModal = document.getElementById('cancelReasonModal');
    
    const closeEditX = document.querySelector('#editModal .close');
    const closeCancelX = document.querySelector('.close-cancel');
    const abortCancelBtn = document.getElementById('abortCancelBtn');
    const cancelReasonForm = document.getElementById('cancelReasonForm');

    if (closeEditX) closeEditX.onclick = () => editModal.style.display = 'none';
    if (closeCancelX) closeCancelX.onclick = () => cancelModal.style.display = 'none';
    if (abortCancelBtn) abortCancelBtn.onclick = () => cancelModal.style.display = 'none';
    if (cancelReasonForm) cancelReasonForm.addEventListener('submit', submitCancellationForm);
    
    window.onclick = (event) => {
        if (event.target === editModal) editModal.style.display = 'none';
        if (event.target === cancelModal) cancelModal.style.display = 'none';
    };

    const alertBox = document.getElementById("alertBox");
    const closeAlert = document.getElementById("closeAlertBtn");
    if (closeAlert) closeAlert.onclick = () => alertBox.style.display = "none";
    if (alertBox) setTimeout(() => alertBox.style.display = "none", 5000);
});
