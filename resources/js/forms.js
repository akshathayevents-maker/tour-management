// Behaviour for the new and edit pages (forms marked data-fm). Everything here only
// speeds up filling in ordinary inputs: the server validates what is posted.

const DAY = 86400000;
const toDate = (value) => (value ? new Date(`${value}T00:00:00Z`) : null);
const toValue = (date) => date.toISOString().slice(0, 10);
const addDays = (value, days) => toValue(new Date(toDate(value).getTime() + days * DAY));
const nightsBetween = (from, to) => Math.round((toDate(to) - toDate(from)) / DAY);
const dayLabel = (value, withYear = true) => toDate(value).toLocaleDateString('en-GB', {
    weekday: 'short', day: 'numeric', month: 'short', ...(withYear ? { year: 'numeric' } : {}), timeZone: 'UTC',
});
const money = (value) => Number(value).toLocaleString(undefined, { maximumFractionDigits: 2 });
const plural = (count, one, many = `${one}s`) => `${count} ${count === 1 ? one : many}`;
const debounce = (fn, wait) => {
    let timer;
    return (...args) => { clearTimeout(timer); timer = setTimeout(() => fn(...args), wait); };
};

// Set a value the way typing would, so every listener hears about it.
const setValue = (input, value) => {
    input.value = value;
    input.dispatchEvent(new Event('input', { bubbles: true }));
    input.dispatchEvent(new Event('change', { bubbles: true }));
};

function setUpForm(form) {
    const field = (name) => [...form.elements].find((el) => el.name === name && !el.matches(':disabled') && (el.type !== 'radio' || el.checked));
    const valueOf = (name) => field(name)?.value.trim() ?? '';

    const showError = (name, message) => {
        const slot = [...form.querySelectorAll(`[data-fm-error="${name}"]`)].find((el) => !el.closest('fieldset:disabled'));
        if (slot) {
            slot.textContent = message;
            slot.hidden = message === '';
        }
        [...form.elements].filter((el) => el.name === name && el.type !== 'radio' && el.type !== 'hidden').forEach((el) => {
            if (message) el.setAttribute('aria-invalid', 'true');
            else el.removeAttribute('aria-invalid');
        });
    };

    /* ---- Chips, steppers, "same as phone" ---- */

    form.addEventListener('click', (event) => {
        const chip = event.target.closest('[data-fm-fill]');
        if (chip) {
            const input = form.querySelector(`#${chip.dataset.fmFill}`);
            // A second tap on the chosen chip takes it back.
            setValue(input, input.value === chip.dataset.value ? '' : chip.dataset.value);
        }

        const preset = event.target.closest('[data-fm-set]');
        if (preset) {
            // As with chips, a second tap takes it back. `data-off` is the value that means "no".
            const undo = preset.getAttribute('aria-pressed') === 'true';
            const clear = (chip) => Object.keys(JSON.parse(chip.dataset.fmSet)).forEach((name) => setValue(field(name), field(name).dataset.off ?? ''));
            // Moving from "Couple" to "Group" must not leave a group of 2 behind.
            preset.parentElement.querySelectorAll('[data-fm-set][aria-pressed="true"]').forEach(clear);
            if (!undo) Object.entries(JSON.parse(preset.dataset.fmSet)).forEach(([name, value]) => setValue(field(name), value));
        }

        const step = event.target.closest('[data-step]');
        if (step) {
            const input = step.parentElement.querySelector('input');
            const next = input.value === '' ? Math.max(Number(input.min), step.dataset.step === '1' ? 1 : 0) : Number(input.value) + Number(step.dataset.step);
            setValue(input, Math.min(Number(input.max), Math.max(Number(input.min), next)));
        }
    });

    form.querySelectorAll('[data-fm-same]').forEach((box) => {
        const source = form.querySelector(`#${box.dataset.fmSame}`);
        const target = form.querySelector(`#${box.dataset.target}`);
        const sync = () => {
            target.readOnly = box.checked;
            if (box.checked) setValue(target, source.value);
        };
        box.checked = source.value !== '' && source.value === target.value;
        target.readOnly = box.checked;
        box.addEventListener('change', sync);
        source.addEventListener('input', () => { if (box.checked) setValue(target, source.value); });
    });

    /* ---- Dates: start + nights gives the end ---- */

    form.querySelectorAll('[data-fm-dates]').forEach((box) => {
        const start = box.querySelector('[name="start_date"]');
        const end = box.querySelector('[name="end_date"]');
        const note = box.querySelector('[data-fm-dates-note]');
        const chips = [...box.querySelectorAll('[data-fm-nights]')];
        let nights = start.value && end.value ? nightsBetween(start.value, end.value) : Number(box.dataset.nights) || null;

        const describe = () => {
            const ready = start.value && end.value;
            chips.forEach((chip) => chip.setAttribute('aria-pressed', String(Number(chip.dataset.fmNights) === nights)));
            end.min = start.value;

            let text = '';
            if (ready && nights < 0) text = 'The return date is before the start date.';
            else if (ready) text = `${dayLabel(start.value)} to ${dayLabel(end.value)}: ${plural(nights, 'night')}, ${plural(nights + 1, 'day')}`;
            else if (nights) text = `${plural(nights, 'night')}. Now pick the day they leave.`;
            if (start.value && start.value < toValue(new Date())) text += `${text ? '. ' : ''}The start date has already passed.`;
            note.textContent = text;
            note.hidden = text === '';
        };

        start.addEventListener('change', () => {
            // Moving the start keeps the length of the trip.
            if (start.value && nights > 0) end.value = addDays(start.value, nights);
            else if (start.value && end.value) nights = nightsBetween(start.value, end.value);
            describe();
            refresh();
        });
        end.addEventListener('change', () => {
            nights = start.value && end.value ? nightsBetween(start.value, end.value) : null;
            describe();
        });
        chips.forEach((chip) => chip.addEventListener('click', () => {
            nights = Number(chip.dataset.fmNights);
            if (start.value) setValue(end, addDays(start.value, nights));
            else start.focus();
            describe();
        }));
        describe();
    });

    /* ---- Possible duplicates ---- */

    form.querySelectorAll('[data-fm-duplicates]').forEach((input) => {
        const note = document.createElement('p');
        note.className = 'fm-warn';
        note.setAttribute('aria-live', 'polite');
        note.hidden = true;
        input.after(note);
        let latest = 0;

        input.addEventListener('input', debounce(async () => {
            const request = ++latest;
            const url = new URL(input.dataset.fmDuplicates);
            url.searchParams.set(input.dataset.param || 'phone', input.value);
            let items = [];
            if (input.value.trim().length >= 3) {
                try {
                    items = (await (await fetch(url, { headers: { Accept: 'application/json' } })).json()).items ?? [];
                } catch { /* A hint only: saving still works without it. */ }
            }
            if (request !== latest) return;

            note.replaceChildren();
            items.forEach((item, index) => {
                if (index) note.append(', ');
                else note.append('Already saved: ');
                const link = document.createElement('a');
                link.href = item.url;
                link.target = '_blank';
                link.rel = 'noopener';
                link.textContent = `${item.name} (${item.kind.toLowerCase()})`;
                note.append(link);

                const referrer = input.closest('[data-fm-referrer]');
                if (referrer && item.choice) {
                    const use = document.createElement('button');
                    use.type = 'button';
                    use.className = 'bk-btn is-small';
                    use.textContent = `Use ${item.name}`;
                    use.addEventListener('click', () => referrer.dispatchEvent(new CustomEvent('fm:use', {
                        detail: { id: item.choice, title: item.name, meta: `${item.kind} · ${input.value}` },
                    })));
                    note.append(' ', use);
                }

                const customer = input.closest('[data-fm-customer]');
                if (customer && item.kind === 'Customer') {
                    const use = document.createElement('button');
                    use.type = 'button';
                    use.className = 'bk-btn is-small';
                    use.textContent = `Use ${item.name}`;
                    use.addEventListener('click', () => customer.dispatchEvent(new CustomEvent('fm:use', {
                        detail: { id: item.id, title: item.name, meta: input.value },
                    })));
                    note.append(' ', use);
                }
            });
            note.hidden = items.length === 0;
        }, 350));
    });

    /* ---- Pickers ---- */

    const picked = {};

    form.querySelectorAll('[data-fm-picker]').forEach((picker) => {
        const value = picker.querySelector('[data-picker-value]');
        const chosen = picker.querySelector('[data-picker-chosen]');
        const search = picker.querySelector('[data-picker-search]');
        const input = search.querySelector('[role="combobox"]');
        const list = picker.querySelector('[data-picker-list]');
        const status = picker.querySelector('[data-picker-status]');
        const warn = picker.querySelector('[data-picker-warn]');
        const { initial, selected } = JSON.parse(picker.querySelector('[data-picker-data]').textContent);
        const { noun, listTitle, empty } = picker.dataset;
        let items = [];
        let active = -1;
        let latest = 0;

        const highlight = (index) => {
            active = index;
            [...list.children].forEach((option, i) => option.setAttribute('aria-selected', String(i === active)));
            if (list.children[active]) {
                input.setAttribute('aria-activedescendant', list.children[active].id);
                list.children[active].scrollIntoView({ block: 'nearest' });
            } else {
                input.removeAttribute('aria-activedescendant');
            }
        };

        const render = (result, query) => {
            items = result.items;
            list.replaceChildren(...items.map((item, index) => {
                const option = document.createElement('li');
                option.id = `${list.id}-${index}`;
                option.setAttribute('role', 'option');
                const text = document.createElement('span');
                text.className = 'fm-option-text';
                const title = document.createElement('b');
                title.textContent = item.title;
                const meta = document.createElement('small');
                meta.textContent = item.meta;
                text.append(title, meta);
                option.append(text);
                if (item.booked) {
                    const tag = document.createElement('span');
                    tag.className = 'ix-tag hue-amber';
                    tag.textContent = 'Already booked';
                    option.append(tag);
                }
                option.addEventListener('mousedown', (event) => event.preventDefault());
                option.addEventListener('click', () => choose(item));
                return option;
            }));
            list.hidden = items.length === 0;
            input.setAttribute('aria-expanded', String(items.length > 0));

            const some = result.total > items.length;
            if (items.length === 0) status.textContent = query ? `No ${noun} matches “${query}”.` : empty;
            else if (query) status.textContent = some ? `Showing ${items.length} of ${result.total} matches. Keep typing to narrow it.` : plural(result.total, 'match', 'matches');
            else status.textContent = some ? `${listTitle}: ${items.length} of ${result.total}. Type to find the rest.` : listTitle;

            // Enter picks the first match once something was typed.
            highlight(query && items.length ? 0 : -1);
        };

        const choose = (item, focus = true) => {
            value.value = item?.id ?? '';
            picked[value.name] = item;
            chosen.hidden = !item;
            search.hidden = Boolean(item);
            warn.hidden = !item?.booked;
            if (item) {
                picker.querySelector('[data-picker-title]').textContent = item.title;
                picker.querySelector('[data-picker-meta]').textContent = item.meta;
                showError(value.name, '');
            }
            if (item?.booked) {
                const link = document.createElement('a');
                link.href = item.booked.url;
                link.textContent = item.booked.label;
                warn.replaceChildren('This trip is already booked: ', link, '. Saving makes a second booking.');
            }
            const tripCustomer = form.querySelector('[data-fm-trip-customer]');
            if (value.name === 'trip_id' && tripCustomer) tripCustomer.value = item?.customer_id ?? '';
            if (focus) (item ? picker.querySelector('[data-picker-change]') : input).focus();
            if (focus) touched = true;
            refresh();
        };

        const lookUp = debounce(async () => {
            const query = input.value.trim();
            const request = ++latest;
            if (query === '') return render(initial, '');
            const url = new URL(picker.dataset.url);
            url.searchParams.set('q', query);
            try {
                const response = await fetch(url, { headers: { Accept: 'application/json' } });
                if (!response.ok) throw new Error(response.status);
                const result = await response.json();
                if (request === latest) render(result, query);
            } catch {
                if (request === latest) status.textContent = 'Search is not responding. Check your connection and try again.';
            }
        }, 180);

        input.addEventListener('input', lookUp);
        input.addEventListener('keydown', (event) => {
            if (event.ctrlKey || event.metaKey) return;
            if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                event.preventDefault();
                if (items.length) highlight((active + (event.key === 'ArrowDown' ? 1 : -1) + items.length) % items.length);
            } else if (event.key === 'Enter') {
                event.preventDefault();
                if (items[active]) choose(items[active]);
            } else if (event.key === 'Escape') {
                setValue(input, '');
            }
        });
        picker.querySelector('[data-picker-change]').addEventListener('click', () => {
            input.value = '';
            render(initial, '');
            choose(null);
        });

        picker.choose = choose;
        picker.query = () => input.value.trim();
        render(initial, '');
        if (selected) {
            picked[value.name] = selected;
            queueMicrotask(() => choose(selected, false));
        }
    });

    form.querySelectorAll('[data-fm-customer]').forEach((box) => {
        const picker = box.querySelector('[data-fm-picker]');
        const existing = box.querySelector('[data-customer-existing]');
        const fields = box.querySelector('[data-customer-fields]');
        const name = box.querySelector('[name="new_customer_name"]');
        const phone = box.querySelector('[name="new_customer_phone"]');

        const show = (adding) => {
            existing.hidden = adding;
            fields.hidden = !adding;
            name.required = phone.required = adding;
            if (!adding) name.value = phone.value = '';
            showError('customer_id', '');
            refresh();
        };
        name.required = phone.required = !fields.hidden;

        box.querySelector('[data-customer-new]').addEventListener('click', () => {
            // Carry over what was already typed into the search box.
            const typed = picker.query();
            show(true);
            if (/^[+\d][\d\s()-]{3,}$/.test(typed)) setValue(phone, typed);
            else if (typed) setValue(name, typed);
            (name.value ? phone : name).focus();
        });
        box.querySelector('[data-customer-back]')?.addEventListener('click', () => {
            show(false);
            picker.querySelector('[role="combobox"]').focus();
        });
        box.addEventListener('fm:use', (event) => {
            show(false);
            picker.choose(event.detail);
        });
    });

    // "Who referred them": a saved contact or customer, or a new contact typed in here.
    form.querySelectorAll('[data-fm-referrer]').forEach((box) => {
        const picker = box.querySelector('[data-fm-picker]');
        const existing = box.querySelector('[data-referrer-existing]');
        const fields = box.querySelector('[data-referrer-fields]');
        const details = box.querySelector('[data-referrer-details]');
        const name = box.querySelector('[name="new_referrer_name"]');
        const phone = box.querySelector('[name="new_referrer_phone"]');
        const value = picker.querySelector('[data-picker-value]');

        // Type, campaign and notes only mean something once someone is named.
        const sync = () => { if (details) details.hidden = !(value.value || !fields.hidden); };
        const show = (adding) => {
            existing.hidden = adding;
            fields.hidden = !adding;
            name.required = adding;
            if (!adding) name.value = phone.value = '';
            if (adding) picker.choose(null, false);
            sync();
            refresh();
        };
        name.required = !fields.hidden;

        box.querySelector('[data-referrer-new]').addEventListener('click', () => {
            const typed = picker.query();
            show(true);
            if (/^[+\d][\d\s()-]{3,}$/.test(typed)) setValue(phone, typed);
            else if (typed) setValue(name, typed);
            (name.value ? phone : name).focus();
        });
        box.querySelector('[data-referrer-back]').addEventListener('click', () => {
            show(false);
            picker.querySelector('[role="combobox"]').focus();
        });
        box.addEventListener('fm:use', (event) => {
            show(false);
            picker.choose(event.detail);
        });
        // The picker shows or hides its "chosen" card whenever the choice changes.
        new MutationObserver(sync).observe(picker.querySelector('[data-picker-chosen]'), { attributes: true, attributeFilter: ['hidden'] });
        sync();
    });

    /* ---- Booking: planned trip or new trip ---- */

    const modes = form.querySelector('[data-fm-modes]');
    modes?.addEventListener('change', (event) => {
        form.querySelectorAll('[data-fm-mode]').forEach((set) => {
            set.hidden = set.disabled = set.dataset.fmMode !== event.target.value;
        });
        refresh();
    });

    /* ---- Live summary, pressed chips, budget hint ---- */

    const dates = () => {
        const [from, to] = [valueOf('start_date'), valueOf('end_date')];
        if (from && to) return `${dayLabel(from, false)} to ${dayLabel(to)}`;
        return from ? `From ${dayLabel(from)}` : to ? `Until ${dayLabel(to)}` : '';
    };
    const people = () => {
        if (field('adults')) {
            const [adults, children] = [Number(valueOf('adults')), Number(valueOf('children'))];
            return [valueOf('is_group') === '1' && 'Group', adults && plural(adults, 'adult'), children && plural(children, 'child', 'children')].filter(Boolean).join(', ');
        }
        return valueOf('travellers_count') && plural(Number(valueOf('travellers_count')), 'traveller');
    };
    const customer = () => valueOf('new_customer_name') || (field('customer_id')?.value && (picked.customer_id?.title ?? field('customer_id').dataset.title)) || '';
    const planned = () => (field('trip_id') ? picked.trip_id ?? {} : null);

    const summary = {
        customer_id: customer,
        trip_customer: () => (planned() ? planned().customer : customer()),
        trip_title: () => (planned() ? planned().title : valueOf('destination')),
        dates: () => (planned() ? planned().dates : dates()),
        people: () => (planned() ? planned().people : people()),
        travellers_count: people,
        plan_days: () => plural(form.querySelectorAll('[data-tpl-day]').length, 'day'),
        plan_items: () => String([...form.querySelectorAll('[data-tpl-title]')].filter((input) => input.value.trim()).length || ''),
        build_stops: () => [...form.querySelectorAll('[data-bld-place]')].map((input) => input.value.trim()).filter(Boolean).join(', '),
        build_days: () => {
            const total = [...form.querySelectorAll('[data-bld-days]')].reduce((sum, input) => sum + (Number(input.value) || 0), 0);
            return total && plural(total, 'day');
        },
        hotel_ids: () => [...form.querySelectorAll('[name="hotel_ids[]"]:checked')].map((tick) => tick.dataset.name).join(', '),
        budget: () => valueOf('budget') && money(valueOf('budget')),
        follow_up_on: () => valueOf('follow_up_on') && dayLabel(valueOf('follow_up_on')),
    };

    function refresh() {
        form.querySelectorAll('[data-fm-echo]').forEach((slot) => {
            const name = slot.dataset.fmEcho;
            const el = field(name);
            let text;
            if (summary[name]) text = summary[name]();
            else if (el?.type === 'radio') text = el.value && el.closest('label').textContent.trim();
            else if (el?.tagName === 'SELECT') text = el.value && el.selectedOptions[0].textContent.trim();
            else text = valueOf(name);
            slot.textContent = text || 'Not set';
            slot.classList.toggle('is-blank', !text);
        });

        form.querySelectorAll('[data-fm-fill]').forEach((chip) => {
            const current = form.querySelector(`#${chip.dataset.fmFill}`).value;
            chip.setAttribute('aria-pressed', String(current !== '' && current.trim().toLowerCase() === chip.dataset.value.toLowerCase()));
        });
        form.querySelectorAll('[data-fm-set]').forEach((chip) => {
            const matches = Object.entries(JSON.parse(chip.dataset.fmSet)).every(([name, value]) => valueOf(name) !== '' && Number(valueOf(name)) === value);
            chip.setAttribute('aria-pressed', String(matches));
        });

        // Fields that only matter for some answers, like why a lead was lost.
        form.querySelectorAll('[data-fm-when]').forEach((box) => {
            const answer = valueOf(box.dataset.fmWhen);
            box.hidden = !box.dataset.show.split(' ').includes(answer);
            if (box.dataset.need) box.querySelector('.bk-input').required = box.dataset.need.split(' ').includes(answer);
        });

        const budget = form.querySelector('[data-fm-money]');
        if (budget) {
            const note = form.querySelector('[data-fm-money-note]');
            const heads = budget.dataset.fmMoney.split(',').reduce((sum, name) => sum + Number(valueOf(name)), 0);
            const amount = Number(budget.value);
            note.hidden = !(amount > 0);
            note.textContent = money(amount) + (heads > 1 ? `, about ${money(Math.round(amount / heads))} per person` : '');
        }
    }

    /* ---- Saving ---- */

    let touched = form.hasAttribute('data-fm-failed');
    let saving = false;

    form.addEventListener('input', (event) => {
        if (event.target.name) {
            touched = true;
            showError(event.target.name, '');
        }
        refresh();
    });
    form.addEventListener('change', refresh);

    // Messages appear under the field they belong to, not in a browser bubble
    // that the sticky save bar could cover.
    form.noValidate = true;
    form.addEventListener('submit', (event) => {
        const bad = new Map();
        [...form.elements].forEach((el) => {
            if (el.name && el.willValidate && !el.checkValidity() && !bad.has(el.name)) {
                bad.set(el.name, { el, message: el.validity.valueMissing ? (el.type === 'checkbox' ? 'Tick this box first.' : el.type === 'radio' ? 'Pick one.' : 'Please fill this in.') : el.validationMessage });
            }
        });
        form.querySelectorAll('[data-fm-picker]').forEach((picker) => {
            const value = picker.querySelector('[data-picker-value]');
            if (value.matches(':disabled') || value.value || picker.closest('[hidden]') || picker.hasAttribute('data-optional')) return;
            bad.set(value.name, { el: picker.querySelector('[role="combobox"]'), message: `Choose a ${picker.dataset.noun} first.` });
        });

        if (bad.size === 0) {
            saving = true;
            return;
        }

        event.preventDefault();
        bad.forEach(({ message }, name) => showError(name, message));
        const first = [...bad.values()].map(({ el }) => el).sort((a, b) => (a.compareDocumentPosition(b) & Node.DOCUMENT_POSITION_FOLLOWING ? -1 : 1))[0];
        first.focus({ preventScroll: true });
        first.scrollIntoView({ block: 'center' });
    });

    form.addEventListener('keydown', (event) => {
        if (event.key === 'Enter' && (event.ctrlKey || event.metaKey)) {
            event.preventDefault();
            form.requestSubmit(form.querySelector('button[type="submit"]'));
        }
    });

    window.addEventListener('beforeunload', (event) => {
        if (touched && !saving) event.preventDefault();
    });
    window.addEventListener('pageshow', () => { saving = false; });

    refresh();

    const failed = form.querySelector('.fm-error:not([hidden])');
    if (failed) {
        const holder = failed.closest('.fm-field, .fm-picker');
        const target = holder?.querySelector('.bk-input, input:not([type="hidden"])');
        target?.focus({ preventScroll: true });
        holder?.scrollIntoView({ block: 'center' });
    }
}

document.querySelectorAll('form[data-fm]').forEach(setUpForm);
