// Day and activity rows in the itinerary template form. Field names are
// renumbered after every change, so rows can never overwrite each other.

import { askToConfirm } from './ask.js';

document.querySelectorAll('[data-tpl]').forEach((box) => {
    const list = box.querySelector('[data-tpl-days]');
    const blank = (name) => box.querySelector(`template[data-tpl-${name}-blank]`).content.firstElementChild.cloneNode(true);
    const named = ['name', 'id', 'aria-describedby', 'data-fm-error'];

    const rename = (root, change) => root.querySelectorAll('*').forEach((el) => named.forEach((name) => {
        if (el.hasAttribute(name)) el.setAttribute(name, change(el.getAttribute(name)));
    }));

    const ends = (row) => {
        row.querySelector('[data-tpl-move="-1"]').disabled = !row.previousElementSibling;
        row.querySelector('[data-tpl-move="1"]').disabled = !row.nextElementSibling;
    };

    // A time or note without an activity is a mistake; an empty row is not.
    const check = (item) => {
        const [title, ...rest] = item.querySelectorAll('input');
        title.required = rest.some((input) => input.value.trim() !== '');
    };

    const settle = () => {
        [...list.children].forEach((day, d) => {
            rename(day, (value) => value.replace(/^days\[\d+\]/, `days[${d}]`));
            day.setAttribute('aria-label', `Day ${d + 1}`);
            day.querySelector('[data-tpl-label]').textContent = `Day ${d + 1}`;
            day.querySelector('[data-tpl-number]').value = d + 1;
            ends(day);
            day.querySelector('.tpl-head [data-tpl-remove]').hidden = list.children.length === 1;
            [...day.querySelector('[data-tpl-items]').children].forEach((item, i) => {
                rename(item, (value) => value.replace(/\[items\]\[\d+\]/, `[items][${i}]`));
                ends(item);
                check(item);
            });
        });
    };

    // Tells the form script that something changed, as typing would.
    const changed = () => {
        settle();
        list.querySelector('[data-tpl-number]').dispatchEvent(new Event('input', { bubbles: true }));
    };

    const addItem = (day, after = null) => {
        const item = blank('item');
        if (after) after.after(item);
        else day.querySelector('[data-tpl-items]').append(item);
        changed();
        item.querySelector('[data-tpl-title]').focus();
    };

    box.addEventListener('click', (event) => {
        const button = event.target.closest('button');
        if (!button) return;
        const day = button.closest('[data-tpl-day]');
        const row = button.closest('[data-tpl-item]') ?? day;

        if (button.matches('[data-tpl-add-day]')) {
            const added = blank('day');
            list.append(added);
            changed();
            added.scrollIntoView({ block: 'center' });
            added.querySelector('[data-tpl-title]').focus({ preventScroll: true });
        } else if (button.matches('[data-tpl-add-item]')) {
            addItem(day);
        } else if (button.matches('[data-tpl-move]')) {
            if (button.dataset.tplMove === '1') row.nextElementSibling.after(row);
            else row.previousElementSibling.before(row);
            changed();
            (button.disabled ? button.parentElement.querySelector('[data-tpl-move]:not(:disabled)') : button)?.focus();
        } else if (button.matches('[data-tpl-remove]')) {
            const filled = row === day && [...day.querySelectorAll('input:not([type="hidden"])')].some((input) => input.value.trim() !== '');
            const next = row === day ? box.querySelector('[data-tpl-add-day]') : day.querySelector('[data-tpl-add-item]');
            const remove = () => {
                row.remove();
                changed();
                next.focus();
            };
            if (filled) askToConfirm('Remove this day and its activities?').then((yes) => yes && remove());
            else remove();
        }
    });

    box.addEventListener('input', (event) => {
        const item = event.target.closest('[data-tpl-item]');
        if (item) check(item);
    });

    box.addEventListener('keydown', (event) => {
        if (event.key !== 'Enter' || event.ctrlKey || event.metaKey || event.isComposing || !event.target.matches('input')) return;
        event.preventDefault();
        const item = event.target.closest('[data-tpl-item]');
        const day = event.target.closest('[data-tpl-day]');
        if (item) addItem(day, item);
        else day.querySelector('[data-tpl-title]')?.focus();
    });

    settle();
});
