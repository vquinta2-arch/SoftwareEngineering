let allClasses = [];

async function loadClasses() {
    const container = document.getElementById('upcomingClasses');
    container.innerHTML = '<p>Loading classes...</p>';

    try {
        const res = await fetch('reservations.php');
        const data = await res.json();

        allClasses = data;

        if (!data || data.length === 0) {
            container.innerHTML = '<p>No upcoming classes.</p>';
            return;
        }

        renderClasses(data);

    } catch (err) {
        container.innerHTML = `<p style="color:red;">Error loading classes: ${err}</p>`;
    }
}

function renderClasses(classes) {
    const container = document.getElementById('upcomingClasses');
    container.innerHTML = '';

    classes.forEach(item => {
        const div = document.createElement('div');
        div.classList.add('class-item');

        const info = document.createElement('div');
        info.classList.add('class-info');
        info.innerHTML = `
            <h3>${item.title}</h3>
            <p>${item.date} - ${item.time}</p>
            <small>${item.description}</small>
        `;

        const btn = document.createElement('button');
        btn.classList.add('btn-danger');
        btn.textContent = 'Drop';
        btn.onclick = () => div.remove();

        div.appendChild(info);
        div.appendChild(btn);
        container.appendChild(div);
    });
}

document.getElementById('searchButton').addEventListener('click', () => {
    const term = document.getElementById('searchClass').value.toLowerCase();
    const filtered = allClasses.filter(c => c.title.toLowerCase().includes(term));
    renderClasses(filtered);
});

document.getElementById('searchClass').addEventListener('keypress', e => {
    if (e.key === 'Enter') document.getElementById('searchButton').click();
});

window.addEventListener('DOMContentLoaded', loadClasses);
