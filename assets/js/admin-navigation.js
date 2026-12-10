(() => {
    const groups = document.querySelectorAll('.admin-nav-group');
    groups.forEach((group) => {
        group.addEventListener('toggle', () => {
            if (group.open) {
                groups.forEach((other) => {
                    if (other !== group) other.open = false;
                });
            }
        });
        group.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && group.open) {
                group.open = false;
                group.querySelector('summary').focus();
                event.stopPropagation();
            }
        });
    });
    document.addEventListener('click', (event) => {
        groups.forEach((group) => {
            if (!group.contains(event.target)) group.open = false;
        });
    });
})();
