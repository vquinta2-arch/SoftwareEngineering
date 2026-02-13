function createClassItemMarkup(item) {
    const dateObj = new Date(`${item.Class_Date}T${item.Class_Start_Time}`);
    const dateStr = dateObj.toLocaleDateString('en-US', {
        month: 'short',
        day: 'numeric',
        hour: '2-digit',
        minute: '2-digit'
    });

    return `
        <div class="class-item">
            <div class="class-info">
                <h3>${item.Title}</h3>
                <p><i class="far fa-clock"></i> ${dateStr}</p>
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

async function loadReservations() {
    const reservedContainer = document.getElementById('upcomingClasses');
    const availableContainer = document.getElementById('classHistory');

    if (!reservedContainer || !availableContainer) return;

    try {
        const response = await fetch('reservations.php');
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
    wireSearchInput();
    wireCategoryCards();
    loadReservations();
});
