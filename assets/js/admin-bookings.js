(() => {
    const searchInput = document.getElementById('booking-search');
    const tableBody = document.getElementById('booking-table-body');
    const noResults = document.getElementById('booking-no-results');

    if (!searchInput || !tableBody || !noResults) {
        return;
    }

    searchInput.addEventListener('input', () => {
        const searchTerm = searchInput.value.trim().toLocaleLowerCase();
        const rows = Array.from(tableBody.rows);
        let visibleRows = 0;

        rows.forEach((row) => {
            const matches = row.textContent.toLocaleLowerCase().includes(searchTerm);
            row.hidden = !matches;
            if (matches) {
                visibleRows += 1;
            }
        });

        noResults.hidden = visibleRows !== 0;
    });
})();
