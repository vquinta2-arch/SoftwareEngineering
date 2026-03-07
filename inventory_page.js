function createClassItemMarkup(item, isReserved = false) {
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

    // Include facility name and end time if available
    let facilityStr = item.Facility_Name ? `<p><i class="fas fa-building"></i> ${item.Facility_Name}</p>` : '';
    let endTimeDisplay = endTimeStr ? `<p><i class="fas fa-clock"></i> Ends: ${endTimeStr}</p>` : '';

    let actionBtn = isReserved ? `
        <div class="action-buttons">
            <button class="btn btn-edit btn-small" onclick="openEditModal(${item.ClassID}, '${item.Title.replace(/'/g, "\\'")}')">
                <i class="fas fa-edit"></i> Edit
            </button>
            <form action="manage_class.php" method="POST" style="margin:0;">
                <input type="hidden" name="action" value="drop">
                <input type="hidden" name="classId" value="${item.ClassID}">
                <button type="submit" class="btn btn-danger btn-small">
                    <i class="fas fa-trash"></i> Cancel
                </button>
            </form>
        </div>` : '';

    return `
        <div class="class-item">
            <div class="class-info">
                <h3>${item.Title}</h3>
                <p><i class="far fa-clock"></i> ${dateStr}</p>
                ${facilityStr}
                ${endTimeDisplay}
            </div>
            ${actionBtn}
        </div>`;
}

function filterVisibleClasses(searchTerm) {
    const allClassItems = document.querySelectorAll('.class-item');
    let foundCount = 0;

    allClassItems.forEach(item => {
        const text = item.textContent.toLowerCase();

        if (text.includes(searchTerm)) {
            item.style.display = 'flex';
            foundCount += 1;
        } else {
            item.style.display = 'none';
        }
    });

    console.log(`Matching classes: ${foundCount}`);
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
    if (!searchInput) return;

    searchInput.addEventListener('input', event => {
        const searchTerm = event.target.value.toLowerCase();
        filterVisibleClasses(searchTerm);
    });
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
    if (!config) return;

    banner.textContent = config.text;
    banner.className = `status-banner is-visible ${config.className}`;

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
        const reserved = Array.isArray(data?.reserved) ? data.reserved : [];
        const available = Array.isArray(data?.available) ? data.available : [];

        reservedContainer.innerHTML = '';
        if (reserved.length === 0) {
            reservedContainer.innerHTML = '<p class="empty-state">No reservations yet.</p>';
        } else {
            reserved.slice(0, 3).forEach(item => {
                reservedContainer.innerHTML += createClassItemMarkup(item, true);
            });
        }

        availableContainer.innerHTML = '';
        if (available.length === 0) {
            availableContainer.innerHTML = '<p class="empty-state">No new classes available.</p>';
        } else {
            available.forEach(item => {
                availableContainer.innerHTML += createClassItemMarkup(item, false);
            });
        }
    } catch (err) {
        console.error(err);
        reservedContainer.innerHTML =
            '<p class="empty-state"><i class="fas fa-exclamation-triangle"></i> Failed to load classes</p>';
    }
}

// EDIT RESERVATION LOGIC
async function openEditModal(oldClassId, classTitle) {
    const modal = document.getElementById('editModal');
    const subtitle = document.getElementById('editModalSubtitle');
    const listContainer = document.getElementById('similarClassesList');
    
    subtitle.textContent = `Finding other times for: ${classTitle}`;
    listContainer.innerHTML = '<p class="empty-state">Searching for other times...</p>';
    modal.style.display = 'block';

    try {
        const response = await fetch(`get_similar_classes.php?classId=${oldClassId}`);
        const similarClasses = await response.json();

        if (similarClasses.error) {
            listContainer.innerHTML = `<p class="empty-state">❌ ${similarClasses.error}</p>`;
            return;
        }

        if (similarClasses.length === 0) {
            listContainer.innerHTML = '<p class="empty-state">No other times found for this class.</p>';
            return;
        }

        listContainer.innerHTML = '';
        similarClasses.forEach(item => {
            const dateObj = new Date(`${item.Class_Date}T${item.Class_Start_Time}`);
            const dateStr = dateObj.toLocaleDateString('en-US', {
                weekday: 'short',
                month: 'short',
                day: 'numeric',
                hour: '2-digit',
                minute: '2-digit'
            });

            listContainer.innerHTML += `
                <div class="similar-class-item">
                    <div class="similar-class-info">
                        <h4>${item.Title}</h4>
                        <p><i class="far fa-calendar-alt"></i> ${dateStr}</p>
                        <p><i class="fas fa-building"></i> ${item.Facility_Name} - ${item.Room_Name}</p>
                        <p><i class="fas fa-user-tie"></i> Instructor: ${item.Instructor}</p>
                    </div>
                    <button class="btn btn-success btn-small" onclick="swapReservation(${oldClassId}, ${item.ClassID})">
                        <i class="fas fa-exchange-alt"></i> Switch
                    </button>
                </div>
            `;
        });
    } catch (err) {
        console.error(err);
        listContainer.innerHTML = '<p class="empty-state">❌ Error loading alternatives.</p>';
    }
}

async function swapReservation(oldClassId, newClassId) {
    if (!confirm('Are you sure you want to reschedule this reservation?')) return;

    try {
        const formData = new FormData();
        formData.append('oldClassId', oldClassId);
        formData.append('newClassId', newClassId);

        const response = await fetch('swap_reservation.php', {
            method: 'POST',
            body: formData
        });

        const result = await response.json();

        if (result.success) {
            window.location.href = 'inventory_page.php?status=swapped';
        } else {
            alert(result.message || 'Failed to reschedule reservation.');
        }
    } catch (err) {
        console.error(err);
        alert('An error occurred while rescheduling.');
    }
}

document.addEventListener('DOMContentLoaded', () => {
    showStatusBanner();
    wireSearchInput();
    wireCategoryCards();
    loadReservations();

    // Modal Close Logic
    const modal = document.getElementById('editModal');
    const span = document.getElementsByClassName('close')[0];

    if (span) {
        span.onclick = function() {
            modal.style.display = 'none';
        }
    }

    window.onclick = function(event) {
        if (event.target == modal) {
            modal.style.display = 'none';
        }
    }

    document.querySelectorAll('.alert-close').forEach(btn => {
        btn.addEventListener('click', function () {
            this.parentElement.remove();
        });
    });

    const alertBox = document.getElementById("alertBox");
    const closeBtn = document.getElementById("closeAlertBtn");

    if (closeBtn) {
        closeBtn.addEventListener("click", function () {
            alertBox.style.display = "none";
        });
    }

    if (alertBox) {
        setTimeout(function () {
            alertBox.style.display = "none";
        }, 5000);
    }
});
