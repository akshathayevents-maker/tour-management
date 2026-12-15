// Marking a supplier "not available", and the supplier picker on a booking's
// service forms. A mark only warns: every supplier can still be picked.

/* ---- The date and reason inputs, on the supplier page and in the pop-up ---- */

document.querySelectorAll('[data-na-form]').forEach((form) => {
    const { starts_on: starts, ends_on: ends, reason } = form.elements;
    const chips = form.querySelector('[data-na-reasons]');
    chips.hidden = false;

    const sync = () => {
        ends.min = starts.value;
        if (ends.value && starts.value && ends.value < starts.value) ends.value = '';
        chips.querySelectorAll('button').forEach((chip) => chip.setAttribute('aria-pressed', String(chip.dataset.naReason === reason.value)));
    };
    starts.addEventListener('change', sync);
    reason.addEventListener('input', sync);
    chips.addEventListener('click', (event) => {
        const chip = event.target.closest('[data-na-reason]');
        if (!chip) return;
        reason.value = reason.value === chip.dataset.naReason ? '' : chip.dataset.naReason;
        sync();
    });
    form.addEventListener('na:sync', sync);
    sync();
});

/* ---- The pop-up ---- */

const dialog = document.querySelector('[data-na-dialog]');

function openDialog({ url, name, from, to }, onSaved) {
    const form = dialog.querySelector('form');
    const error = dialog.querySelector('[data-na-error]');
    const button = form.querySelector('[type="submit"]');

    form.reset();
    form.elements.starts_on.value = from;
    form.elements.ends_on.value = to && to !== from ? to : '';
    form.dispatchEvent(new Event('na:sync'));
    dialog.querySelector('[data-na-name]').textContent = name;
    error.hidden = true;

    form.onsubmit = async (event) => {
        event.preventDefault();
        button.disabled = true;
        error.hidden = true;
        try {
            const response = await fetch(url, { method: 'POST', headers: { Accept: 'application/json' }, body: new FormData(form) });
            const data = await response.json().catch(() => ({}));
            if (!response.ok) throw new Error(response.status === 422 ? data.message : '');
            dialog.close();
            onSaved(data.message);
        } catch (problem) {
            error.textContent = (problem instanceof TypeError ? '' : problem.message) || 'Could not save. Check your connection and try again.';
            error.hidden = false;
        } finally {
            button.disabled = false;
        }
    };

    dialog.showModal();
}

if (dialog) {
    dialog.querySelector('[data-na-close]').addEventListener('click', () => dialog.close());

    // Supplier list: the link works on its own, this saves the trip to the supplier page.
    document.querySelectorAll('a[data-na-open]').forEach((link) => {
        link.addEventListener('click', (event) => {
            if (event.ctrlKey || event.metaKey || event.shiftKey) return;
            event.preventDefault();
            openDialog({ url: link.dataset.url, name: link.dataset.name, from: link.dataset.from, to: link.dataset.to }, () => window.location.reload());
        });
    });
}

/* ---- Supplier picker on a service form ---- */

const GROUPS = [
    ['open', 'Nothing noted'],
    ['booked', 'Already booked with you on these dates'],
    ['unavailable', 'Marked not available'],
];
const bookingCount = (count, other = '') => `${count} ${other}${count === 1 ? 'booking' : 'bookings'}`;

document.querySelectorAll('[data-supplier-suggestions]').forEach((form) => {
    const select = form.querySelector('[data-supplier-select]');
    const status = form.querySelector('[data-suggestion-status]');
    const check = form.querySelector('[data-supplier-check]');
    const text = check.querySelector('[data-check-text]');
    const mark = check.querySelector('[data-check-mark]');
    const value = (name) => form.elements[name].value;
    let suppliers = new Map();
    let latest = 0;
    let timer;

    const describe = () => {
        const supplier = suppliers.get(select.value);
        check.hidden = !supplier;
        if (!supplier) return;

        const { notice, bookings } = supplier;
        check.classList.toggle('is-warn', Boolean(notice));
        const parts = [];
        if (notice) parts.push(`${supplier.name} is marked not available for ${notice.summary}. ${notice.noted}. You can still save if they have confirmed to you.`);
        if (bookings) parts.push(`You already have ${bookingCount(bookings, form.dataset.excludeItemId ? 'other ' : '')} with them on these dates.`);
        text.textContent = parts.join(' ') || `Nothing noted for ${supplier.name} on these dates.`;
        mark.hidden = Boolean(notice);
        check.querySelector('[data-check-link]').href = supplier.url;
    };

    const render = (groups) => {
        const chosen = select.selectedOptions[0];
        const keep = chosen?.value ? { id: chosen.value, label: chosen.dataset.name ?? chosen.textContent.trim() } : null;
        suppliers = new Map();
        select.replaceChildren(new Option(select.dataset.blank ?? 'Supplier (optional)', ''));

        GROUPS.forEach(([key, label]) => {
            // When changing hotel, the one being replaced is not a choice.
            groups[key] = groups[key].filter((supplier) => String(supplier.id) !== form.dataset.currentSupplier);
            if (!groups[key].length) return;
            const group = document.createElement('optgroup');
            group.label = label;
            groups[key].forEach((supplier) => {
                const extra = supplier.notice?.summary ?? (supplier.bookings ? bookingCount(supplier.bookings) : null);
                const option = new Option([supplier.name, supplier.location, extra].filter(Boolean).join(' · '), supplier.id);
                option.dataset.name = supplier.name;
                group.append(option);
                suppliers.set(String(supplier.id), supplier);
            });
            select.append(group);
        });

        // Changing the category must not quietly drop the supplier already chosen.
        if (keep && !suppliers.has(keep.id)) {
            const option = new Option(keep.label, keep.id);
            option.dataset.name = keep.label;
            select.append(option);
        }
        select.value = keep?.id ?? '';
        describe();
    };

    const load = async () => {
        const start = value('start_at');
        const end = value('end_at');
        if (!start) {
            suppliers = new Map();
            describe();
            status.textContent = '';
            return;
        }
        if (end && end < start) {
            status.textContent = 'The end date is before the start date.';
            return;
        }

        const params = new URLSearchParams({ start_at: start, end_at: end || start });
        if (value('category')) params.set('category', value('category'));
        if (form.dataset.excludeItemId) params.set('exclude_item_id', form.dataset.excludeItemId);

        const request = ++latest;
        status.textContent = 'Checking suppliers…';
        try {
            const response = await fetch(`${form.dataset.suggestionsUrl}?${params}`, { headers: { Accept: 'application/json' } });
            if (!response.ok) throw new Error();
            const data = await response.json();
            if (request !== latest) return;
            render(data.groups);
            status.textContent = '';
        } catch {
            if (request === latest) status.textContent = 'Could not load suppliers. Change a date to try again.';
        }
    };

    form.querySelectorAll('[data-suggestion-trigger]').forEach((field) => {
        field.addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(load, 350); });
    });
    select.addEventListener('change', describe);

    // An existing service already has its dates: check them when it is opened.
    form.closest('details')?.addEventListener('toggle', (event) => {
        if (event.target.open && !suppliers.size) load();
    });

    mark.addEventListener('click', () => {
        const supplier = suppliers.get(select.value);
        openDialog({ url: supplier.mark_url, name: supplier.name, from: value('start_at'), to: value('end_at') }, () => load());
    });
});
