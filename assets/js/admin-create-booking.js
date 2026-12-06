(() => {
    const form = document.getElementById('booking-create-form');
    const apartmentSelect = document.getElementById('booking-apartment');
    const calendarGrid = document.getElementById('booking-calendar-grid');
    const monthLabel = document.getElementById('booking-month-label');
    const selectionLabel = document.getElementById('booking-calendar-selection');
    const message = document.getElementById('booking-calendar-message');
    const startInput = document.getElementById('booking-start-date');
    const endInput = document.getElementById('booking-end-date');
    const privateFields = document.getElementById('booking-private-fields');

    if (!form || !apartmentSelect || !calendarGrid || !monthLabel || !startInput || !endInput || !privateFields) {
        return;
    }

    const weekdayNames = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
    const dateFormatter = new Intl.DateTimeFormat('en-GB', {
        day: '2-digit',
        month: 'short',
        year: 'numeric',
    });
    const initialStart = /^\d{4}-\d{2}-\d{2}$/.test(startInput.value)
        ? new Date(`${startInput.value}T12:00:00`)
        : new Date();
    let displayedMonth = new Date(initialStart.getFullYear(), initialStart.getMonth(), 1);
    let selectedStart = startInput.value;
    let selectedEnd = endInput.value;
    let occupiedRanges = [];
    let availabilityLoaded = false;
    let requestNumber = 0;

    function toDateString(date) {
        const year = date.getFullYear();
        const month = String(date.getMonth() + 1).padStart(2, '0');
        const day = String(date.getDate()).padStart(2, '0');
        return `${year}-${month}-${day}`;
    }

    function nextDay(dateString) {
        const date = new Date(`${dateString}T12:00:00`);
        date.setDate(date.getDate() + 1);
        return toDateString(date);
    }

    function formatDate(dateString) {
        return dateFormatter.format(new Date(`${dateString}T12:00:00`));
    }

    function overlaps(start, end, range) {
        return range.start < end && range.end > start;
    }

    function canCheckIn(dateString) {
        const start = `${dateString} 11:00:00`;
        const end = `${nextDay(dateString)} 10:00:00`;
        return !occupiedRanges.some((range) => overlaps(start, end, range));
    }

    function canCheckOut(dateString) {
        if (!selectedStart || dateString <= selectedStart) {
            return false;
        }

        const start = `${selectedStart} 11:00:00`;
        const end = `${dateString} 10:00:00`;
        return !occupiedRanges.some((range) => overlaps(start, end, range));
    }

    function updateSelection() {
        startInput.value = selectedStart;
        endInput.value = selectedEnd;
        if (selectedStart && selectedEnd) {
            selectionLabel.textContent = `Check-in: ${formatDate(selectedStart)} → Check-out: ${formatDate(selectedEnd)} (11:00 / 10:00)`;
        } else if (selectedStart) {
            selectionLabel.textContent = `Arrival: ${formatDate(selectedStart)}. Select a departure date.`;
        } else {
            selectionLabel.textContent = 'No dates selected.';
        }
    }

    function selectDate(dateString) {
        message.textContent = '';
        if (!selectedStart || selectedEnd) {
            if (!canCheckIn(dateString)) {
                message.textContent = 'That night is already booked or blocked.';
                return;
            }
            selectedStart = dateString;
            selectedEnd = '';
        } else if (dateString <= selectedStart) {
            if (!canCheckIn(dateString)) {
                message.textContent = 'That night is already booked or blocked.';
                return;
            }
            selectedStart = dateString;
            selectedEnd = '';
        } else if (canCheckOut(dateString)) {
            selectedEnd = dateString;
        } else if (canCheckIn(dateString)) {
            selectedStart = dateString;
            selectedEnd = '';
        } else {
            message.textContent = 'That date range includes a booked or blocked night.';
            return;
        }

        updateSelection();
        renderCalendar();
    }

    function renderCalendar() {
        const year = displayedMonth.getFullYear();
        const month = displayedMonth.getMonth();
        monthLabel.textContent = new Intl.DateTimeFormat('en', { month: 'long', year: 'numeric' }).format(displayedMonth);
        calendarGrid.replaceChildren();

        weekdayNames.forEach((name) => {
            const weekday = document.createElement('span');
            weekday.className = 'admin-booking-calendar__weekday';
            weekday.textContent = name;
            calendarGrid.append(weekday);
        });

        const firstWeekday = (new Date(year, month, 1).getDay() + 6) % 7;
        for (let blank = 0; blank < firstWeekday; blank += 1) {
            const emptyCell = document.createElement('span');
            emptyCell.className = 'admin-booking-calendar__empty';
            emptyCell.setAttribute('aria-hidden', 'true');
            calendarGrid.append(emptyCell);
        }

        const daysInMonth = new Date(year, month + 1, 0).getDate();
        for (let day = 1; day <= daysInMonth; day += 1) {
            const date = new Date(year, month, day, 12);
            const dateString = toDateString(date);
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'admin-booking-calendar__day';
            button.textContent = String(day);

            const startAllowed = availabilityLoaded && canCheckIn(dateString);
            const endAllowed = availabilityLoaded && !selectedEnd && canCheckOut(dateString);
            const canRestart = availabilityLoaded && selectedStart && !selectedEnd && dateString > selectedStart && startAllowed;
            const mayChooseStart = !selectedStart || selectedEnd || dateString <= selectedStart || canRestart;
            const mayChooseEnd = Boolean(selectedStart && !selectedEnd && dateString > selectedStart && endAllowed);
            button.disabled = !availabilityLoaded || !(mayChooseStart ? startAllowed : mayChooseEnd);

            if (availabilityLoaded && !startAllowed) {
                button.classList.add('is-busy');
            }
            if (dateString === toDateString(new Date())) {
                button.classList.add('is-today');
            }
            if (selectedStart && selectedEnd && dateString >= selectedStart && dateString <= selectedEnd) {
                button.classList.add('is-range');
            }
            if (dateString === selectedStart) {
                button.classList.add('is-range-start');
            }
            if (selectedEnd && dateString === selectedEnd) {
                button.classList.add('is-range-end');
            }

            const status = startAllowed ? 'available' : 'unavailable';
            button.setAttribute('aria-label', `${formatDate(dateString)}, ${status}`);
            button.title = `${formatDate(dateString)} — ${status}`;
            button.addEventListener('click', () => selectDate(dateString));
            calendarGrid.append(button);
        }
    }

    async function loadAvailability() {
        const thisRequest = ++requestNumber;
        availabilityLoaded = false;
        message.textContent = 'Loading availability…';
        renderCalendar();

        const monthKey = `${displayedMonth.getFullYear()}-${String(displayedMonth.getMonth() + 1).padStart(2, '0')}`;
        const query = new URLSearchParams({
            apartment_id: apartmentSelect.value,
            month: monthKey,
        });

        try {
            const response = await fetch(`booking-availability.php?${query.toString()}`, {
                headers: { Accept: 'application/json' },
                credentials: 'same-origin',
            });
            const result = await response.json();
            if (!response.ok || !Array.isArray(result.ranges)) {
                throw new Error(result.error || 'Availability could not be loaded.');
            }
            if (thisRequest !== requestNumber) {
                return;
            }
            const monthStart = `${monthKey}-01 00:00:00`;
            const monthEndDate = new Date(`${monthKey}-01T12:00:00`);
            monthEndDate.setMonth(monthEndDate.getMonth() + 1);
            const monthEnd = `${toDateString(monthEndDate)} 00:00:00`;
            occupiedRanges = occupiedRanges.filter((range) => !overlaps(monthStart, monthEnd, range));
            const currentRanges = result.ranges.filter(
                (range) => typeof range.start === 'string' && typeof range.end === 'string'
            );
            const knownRanges = new Map(occupiedRanges.map((range) => [`${range.start}|${range.end}`, range]));
            currentRanges.forEach((range) => knownRanges.set(`${range.start}|${range.end}`, range));
            occupiedRanges = Array.from(knownRanges.values());
            availabilityLoaded = true;
            message.textContent = '';
        } catch (error) {
            if (thisRequest !== requestNumber) {
                return;
            }
            occupiedRanges = [];
            message.textContent = error instanceof Error ? error.message : 'Availability could not be loaded.';
        }

        renderCalendar();
    }

    function updateRoomPreview() {
        const selectedOption = apartmentSelect.selectedOptions[0];
        const image = document.getElementById('booking-room-image');
        const name = document.getElementById('booking-room-name');
        const capacity = document.getElementById('booking-room-capacity');
        if (selectedOption && image && name && capacity) {
            image.src = selectedOption.dataset.image || '';
            image.alt = selectedOption.dataset.name || '';
            name.textContent = selectedOption.dataset.name || selectedOption.textContent.trim();
            capacity.textContent = selectedOption.dataset.capacity
                ? `${selectedOption.dataset.capacity} guests maximum`
                : '';
        }
    }

    function updateEntryType() {
        const selectedType = form.querySelector('input[name="entry_type"]:checked');
        const entryType = selectedType ? selectedType.value : 'private';
        const privateMode = entryType === 'private';
        privateFields.hidden = !privateMode;
        form.querySelectorAll('input[name="entry_type"]').forEach((input) => {
            const label = input.closest('label');
            if (label) {
                label.classList.toggle('is-selected', input.checked);
            }
        });
        privateFields.querySelectorAll('input').forEach((input) => {
            input.disabled = !privateMode;
        });
        const guestName = privateFields.querySelector('input[name="guest_name"]');
        if (guestName) {
            guestName.required = privateMode;
        }
    }

    const previousMonth = document.getElementById('booking-month-previous');
    previousMonth?.addEventListener('click', () => {
        displayedMonth = new Date(displayedMonth.getFullYear(), displayedMonth.getMonth() - 1, 1);
        loadAvailability();
    });
    const nextMonthButton = document.getElementById('booking-month-next');
    nextMonthButton?.addEventListener('click', () => {
        displayedMonth = new Date(displayedMonth.getFullYear(), displayedMonth.getMonth() + 1, 1);
        loadAvailability();
    });
    apartmentSelect.addEventListener('change', () => {
        selectedStart = '';
        selectedEnd = '';
        occupiedRanges = [];
        updateSelection();
        updateRoomPreview();
        loadAvailability();
    });
    form.querySelectorAll('input[name="entry_type"]').forEach((input) => {
        input.addEventListener('change', updateEntryType);
    });
    form.addEventListener('submit', (event) => {
        if (!selectedStart || !selectedEnd || !availabilityLoaded) {
            event.preventDefault();
            message.textContent = availabilityLoaded
                ? 'Select an arrival and departure date first.'
                : 'Wait for room availability to load before saving.';
        }
    });

    updateEntryType();
    updateSelection();
    updateRoomPreview();
    renderCalendar();
    loadAvailability();
})();
