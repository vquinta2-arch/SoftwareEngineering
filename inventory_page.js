function createClassItemMarkup(item) {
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

    return `
        <div class="class-item">
            <div class="class-info">
                <h3>${item.Title}</h3>
                <p><i class="far fa-clock"></i> ${dateStr}</p>
                ${facilityStr}
                ${endTimeDisplay}
            </div>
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
                reservedContainer.innerHTML += createClassItemMarkup(item);
            });
            reservedContainer.innerHTML += `
                <a href="view_all_reservations.html" class="btn btn-primary view-all-link">
                    <i class="fas fa-eye"></i> View All My Reservations
                </a>`;
        }

        availableContainer.innerHTML = '';
        if (available.length === 0) {
            availableContainer.innerHTML = '<p class="empty-state">No new classes available.</p>';
        } else {
            available.forEach(item => {
                availableContainer.innerHTML += createClassItemMarkup(item);
            });
        }
    } catch (err) {
        console.error(err);
        reservedContainer.innerHTML =
            '<p class="empty-state"><i class="fas fa-exclamation-triangle"></i> Failed to load classes</p>';
    }
}

document.addEventListener('DOMContentLoaded', () => {
    showStatusBanner();
    wireSearchInput();
    wireCategoryCards();
    loadReservations();

    document.querySelectorAll('.alert-close').forEach(btn => {
        btn.addEventListener('click', function () {
            this.parentElement.remove();
        });
    });

    const alertOverlay = document.getElementById("alertOverlay");
    const closeBtn = document.getElementById("closeAlertBtn");

    if (closeBtn && alertOverlay) {
        closeBtn.addEventListener("click", function () {
            alertOverlay.style.display = "none";
        });

        // Close when clicking outside box.
        alertOverlay.addEventListener("click", function(e){
            if (e.target === alertOverlay){
                alertOverlay.style.display = "none";
    }

    // auto-hide after 10 seconds
    if (alertOverlay) {
        setTimeout(function () {
            alertBox.style.display = "none";
        }, 10000);
    }
});
