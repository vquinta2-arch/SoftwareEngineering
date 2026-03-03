document.addEventListener('DOMContentLoaded', () => {
    loadUsers();

    // Live search logic
    document.getElementById('userSearch').addEventListener('keyup', function() {
        const filter = this.value.toLowerCase();
        const rows = document.querySelectorAll('#userTableBody tr');
        rows.forEach(row => {
            row.style.display = row.innerText.toLowerCase().includes(filter) ? "" : "none";
        });
    });
});

function loadUsers() {
    fetch('view_all_users.php?action=fetch')
        .then(response => response.json())
        .then(data => {
            const tbody = document.getElementById('userTableBody');

            // if the PHP script returned nothing or an empty array
            if (!data || data.length === 0) {
                tbody.innerHTML = '<tr><td colspan="8" style="text-align:center; padding:40px;">No users found.</td></tr>';
                return;
            }

            tbody.innerHTML = '';
            data.forEach(user => {
                tbody.innerHTML += `
                    <tr>
                        <td style="font-family: monospace; color: #a78bfa;">#${user.UserID}</td>
                        <td>${user.First_Name}</td>
                        <td>${user.Last_Name}</td>
                        <td>${user.Email}</td>
                        <td>–</td> <!-- placeholder for days since registration if needed -->
                        <td>${user.total_reservations}</td>
                        <td>–</td> <!-- placeholder for past reservations -->
                        <td>–</td> <!-- placeholder for upcoming reservations -->
                    </tr>`;
            });
        })
        .catch(err => {
            console.error('fetch error', err);
        });
}

