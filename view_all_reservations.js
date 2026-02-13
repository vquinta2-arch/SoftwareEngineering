document.addEventListener('DOMContentLoaded', () => {
    loadReservations();

    // Live search logic
    document.getElementById('reservationSearch').addEventListener('keyup', function() {
        const filter = this.value.toLowerCase();
        const rows = document.querySelectorAll('#reservationTableBody tr');
        rows.forEach(row => {
            row.style.display = row.innerText.toLowerCase().includes(filter) ? "" : "none";
        });
    });
});

function loadReservations() {
    fetch('view_all_reservations.php?action=fetch')
        .then(response => response.json())
        .then(data => {
            const tbody = document.getElementById('reservationTableBody');
            
            if (!data || data.length === 0) {
                tbody.innerHTML = '<tr><td colspan="7" style="text-align:center; padding:40px;">No upcoming reservations found.</td></tr>';
                return;
            }
            
            tbody.innerHTML = '';
            data.forEach(res => {
                // --- DATE & TIME FORMATTING LOGIC ---
                
                // Construct Date objects using the same date for both to normalize time comparison
                const startObj = new Date(`${res.Class_Date}T${res.Class_Start_Time}`);
                const endObj = new Date(`${res.Class_Date}T${res.Class_End_Time}`);

                // Format Date: Mon, Feb 9, 2026
                const formattedDate = startObj.toLocaleDateString('en-US', { 
                    weekday: 'short', 
                    month: 'short', 
                    day: 'numeric', 
                    year: 'numeric' 
                });

                // Format Start Time: 08:30 PM
                const formattedStartTime = startObj.toLocaleTimeString('en-US', { 
                    hour: '2-digit', 
                    minute: '2-digit',
                    hour12: true 
                });

                // Format End Time: 09:30 PM
                const formattedEndTime = endObj.toLocaleTimeString('en-US', { 
                    hour: '2-digit', 
                    minute: '2-digit',
                    hour12: true 
                });

                // --- TABLE ROW INJECTION ---
                tbody.innerHTML += `
                    <tr>
                        <td style="font-family: monospace; color: #a78bfa;">#${res.ClassID}-${res.UserID}</td>
                        <td><strong>${res.Title}</strong></td>
                        <td>${res.Facility_Name}</td>
                        <td>${res.Email}</td>
                        <td>
                            ${formattedDate}<br>
                            <span style="font-size: 0.85em; color: #60a5fa;">Starts: ${formattedStartTime}</span>
                        </td>
                        <td>
                            <span style="font-size: 0.9em; opacity: 0.9;">${formattedEndTime}</span>
                        </td>
                        <td>
                            <button class="delete-btn" onclick="deleteRes(${res.ClassID}, ${res.UserID})">Delete</button>
                        </td>
                    </tr>`;
            });
        });
}

function deleteRes(classId, userId) {
    if (confirm(`Are you sure you want to cancel this reservation?`)) {
        const formData = new FormData();
        formData.append('class_id', classId);
        formData.append('user_id', userId);

        fetch('view_all_reservations.php', {
            method: 'POST',
            body: formData
        })
        .then(response => {
            if (response.ok) {
                loadReservations();
            } else {
                alert("Error deleting reservation.");
            }
        })
        .catch(error => console.error('Error:', error));
    }
}
