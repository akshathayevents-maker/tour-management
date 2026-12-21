// The hotel list on the enquiry form: follows the destination and the dates.
// Ticked hotels always stay listed, wherever the destination moves to.

document.querySelectorAll('[data-fm-hotels]').forEach((box) => {
    const form = box.closest('form');
    const list = box.querySelector('[data-hotels-list]');
    const status = box.querySelector('[data-hotels-status]');
    const search = box.querySelector('[data-hotels-search]');
    const place = form.elements.destination;
    const { start_date: from, end_date: to } = form.elements;
    const read = (name) => new Map(JSON.parse(box.querySelector(name).textContent).map((hotel) => [hotel.id, hotel]));
    const chosen = read('[data-hotels-chosen]');
    const asked = read('[data-hotels-asked]');
    const warning = box.querySelector('[data-hotels-warning]');
    let latest = 0;
    let timer;

    const row = (hotel) => {
        const label = document.createElement('label');
        const tick = document.createElement('input');
        tick.type = 'checkbox';
        tick.name = 'hotel_ids[]';
        tick.value = hotel.id;
        tick.checked = chosen.has(hotel.id);
        tick.dataset.name = hotel.name;
        tick.addEventListener('change', () => {
            if (tick.checked) chosen.set(hotel.id, hotel);
            else chosen.delete(hotel.id);
            warn();
        });

        const text = document.createElement('span');
        text.className = 'fm-option-text';
        const name = document.createElement('b');
        name.textContent = hotel.name;
        const meta = document.createElement('small');
        meta.textContent = [hotel.location || 'Location not set', hotel.category].filter(Boolean).join(' · ');
        text.append(name, meta);
        label.append(tick, text);

        const tags = document.createElement('span');
        tags.className = 'fm-hotel-tags';
        const tag = (words, hue) => {
            const el = document.createElement('span');
            el.className = `ix-tag ${hue}`;
            el.textContent = words;
            tags.append(el);
        };
        if (asked.has(hotel.id)) tag('They asked for this', 'hue-green');
        if (hotel.note) tag(hotel.note, hotel.free ? 'hue-blue' : 'hue-amber');
        if (tags.childElementCount) label.append(tags);
        return label;
    };

    // Booking only: what they asked for, or what is ticked, cannot be had on these dates.
    const warn = () => {
        if (!warning) return;
        const full = [...(chosen.size ? chosen : asked).values()].filter((hotel) => !hotel.free);
        warning.hidden = full.length === 0;
        warning.textContent = `${full.map((hotel) => hotel.name).join(' and ')} ${full.length === 1 ? 'is' : 'are'} not available on these dates. Tick another hotel below, or go ahead if they told you they have rooms.`;
    };

    const show = (found, shown = []) => {
        // Fresh details (dates may have changed) for what is listed anyway.
        [...shown, ...found].forEach((hotel) => [chosen, asked].forEach((kept) => kept.has(hotel.id) && kept.set(hotel.id, hotel)));
        const ids = new Set(found.map((hotel) => hotel.id));
        const rows = [
            ...asked.values(),
            ...[...chosen.values()].filter((hotel) => !ids.has(hotel.id) && !asked.has(hotel.id)),
            ...found.filter((hotel) => !asked.has(hotel.id)),
        ];
        list.replaceChildren(...rows.map(row));
        list.hidden = rows.length === 0;
        warn();
        form.dispatchEvent(new Event('change'));
    };

    const load = async () => {
        const request = ++latest;
        const [where, query] = [place.value.trim(), search.value.trim()];
        if (!query && where.length < 2) {
            status.textContent = 'Fill in the destination to see your hotels there.';
            return show([]);
        }

        const url = new URL(box.dataset.url);
        Object.entries({ q: query, place: where, from: from.value, to: to.value }).forEach(([key, value]) => value && url.searchParams.set(key, value));
        new Set([...asked.keys(), ...chosen.keys()]).forEach((id) => url.searchParams.append('ids[]', id));
        try {
            const response = await fetch(url, { headers: { Accept: 'application/json' } });
            if (!response.ok) throw new Error(response.status);
            const { items, total, shown } = await response.json();
            if (request !== latest) return;
            const subject = query ? `matching “${query}”` : `in ${where}`;
            if (total === 0) status.textContent = `No hotels saved ${subject}.${query ? '' : ' Search your other hotels, or add one.'}`;
            else if (total > items.length) status.textContent = `Showing ${items.length} of ${total} hotels ${subject}. Search by name for the rest.`;
            else status.textContent = `${total} ${total === 1 ? 'hotel' : 'hotels'} ${subject}. ${box.dataset.tip}`;
            show(items, shown);
        } catch {
            if (request === latest) status.textContent = 'Could not load your hotels. Check your connection and try again.';
        }
    };
    const soon = () => { clearTimeout(timer); timer = setTimeout(load, 250); };

    place.addEventListener('input', soon);
    search.addEventListener('input', soon);
    [from, to].forEach((date) => date.addEventListener('change', soon));
    search.addEventListener('keydown', (event) => {
        // Enter here means "search", not "save the enquiry".
        if (event.key === 'Enter' && !event.ctrlKey && !event.metaKey) event.preventDefault();
    });

    // "+ Add a hotel": a small dialog on this page, so the form is never left half-filled.
    const dialog = box.querySelector('[data-hotels-dialog]');
    const field = (name) => dialog.querySelector(`[data-add="${name}"]`);
    const error = dialog.querySelector('[data-add-error]');
    const save = dialog.querySelector('[data-add-save]');

    box.querySelector('[data-hotels-add]').addEventListener('click', () => {
        field('name').value = search.value.trim();
        field('operating_location').value = place.value.trim();
        field('phone').value = '';
        field('hotel_category').value = '';
        error.hidden = true;
        dialog.showModal();
        field('name').focus();
    });
    dialog.querySelector('[data-add-cancel]').addEventListener('click', () => dialog.close());
    dialog.addEventListener('keydown', (event) => {
        // Enter adds the hotel; it must never send the form behind the dialog.
        if (event.key === 'Enter' && event.target.matches('input')) {
            event.preventDefault();
            save.click();
        }
    });

    save.addEventListener('click', async () => {
        if (save.disabled) return;
        const body = new FormData();
        body.append('_token', form.elements._token.value);
        ['name', 'operating_location', 'hotel_category', 'phone'].forEach((name) => body.append(name, field(name).value.trim()));
        if (from.value) body.append('from', from.value);
        if (to.value) body.append('to', to.value);

        save.disabled = true;
        save.textContent = 'Adding…';
        try {
            const response = await fetch(dialog.dataset.url, { method: 'POST', body, headers: { Accept: 'application/json' } });
            const reply = await response.json().catch(() => ({}));
            if (!response.ok) {
                error.textContent = Object.values(reply.errors || {})[0]?.[0] || 'Could not add the hotel. Try again.';
                error.hidden = false;
                return;
            }
            const { hotel, existing } = reply;
            chosen.set(hotel.id, hotel);
            dialog.close();
            search.value = '';
            await load();
            status.textContent = existing
                ? `${hotel.name} was already in your hotels. It is ticked now.`
                : `${hotel.name} is added and ticked.`;
        } catch {
            error.textContent = 'Could not add the hotel. Check your connection and try again.';
            error.hidden = false;
        } finally {
            save.disabled = false;
            save.textContent = 'Add hotel';
        }
    });

    box.querySelector('[data-hotels-none]').disabled = false;
    show([]);
    load();
});
