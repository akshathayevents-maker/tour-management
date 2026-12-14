// Places in the itinerary builder: add, reorder, remove, and how many days it all comes to.

const days = (count) => `${count} ${count === 1 ? 'day' : 'days'}`;

document.querySelectorAll('[data-bld]').forEach((box) => {
    const list = box.querySelector('[data-bld-stops]');
    const total = box.querySelector('[data-bld-total]');
    const tripDays = Number(box.dataset.tripDays) || 0;

    const settle = () => {
        let sum = 0;
        [...list.children].forEach((stop, s) => {
            stop.querySelectorAll('*').forEach((el) => ['name', 'id', 'aria-describedby', 'data-fm-error'].forEach((name) => {
                if (el.hasAttribute(name)) el.setAttribute(name, el.getAttribute(name).replace(/^segments\[\d+\]/, `segments[${s}]`));
            }));
            stop.setAttribute('aria-label', `Place ${s + 1}`);
            stop.querySelector('[data-bld-label]').textContent = `Place ${s + 1}`;
            stop.querySelector('[data-bld-move="-1"]').disabled = s === 0;
            stop.querySelector('[data-bld-move="1"]').disabled = !stop.nextElementSibling;
            stop.querySelector('.it-move').hidden = list.children.length === 1;
            stop.querySelector('[data-bld-remove]').hidden = list.children.length === 1;

            const wanted = Number(stop.querySelector('[data-bld-days]').value) || 0;
            const planned = Number(stop.querySelector('[data-bld-template]').selectedOptions[0]?.dataset.days) || 0;
            const fit = stop.querySelector('[data-bld-fit]');
            fit.hidden = !planned || !wanted || planned === wanted;
            fit.textContent = planned > wanted
                ? `Only the first ${days(wanted)} of this template will be used.`
                : `The last ${days(wanted - planned)} will be empty for you to fill in.`;
            sum += wanted;
        });

        total.hidden = !tripDays || !sum || sum === tripDays;
        total.textContent = `You have planned ${days(sum)}, but the trip is ${days(tripDays)}.`;
    };

    // Tells the form script that something changed, as typing would.
    const changed = () => {
        settle();
        list.querySelector('[data-bld-place]').dispatchEvent(new Event('input', { bubbles: true }));
    };

    box.addEventListener('click', (event) => {
        const button = event.target.closest('button');
        const stop = button?.closest('[data-bld-stop]');
        if (!button) return;

        if (button.matches('[data-bld-add]')) {
            const added = box.querySelector('template[data-bld-blank]').content.firstElementChild.cloneNode(true);
            // Offer whatever is left of the trip.
            const planned = [...list.querySelectorAll('[data-bld-days]')].reduce((sum, input) => sum + (Number(input.value) || 0), 0);
            added.querySelector('[data-bld-days]').value = Math.min(60, Math.max(1, tripDays - planned));
            list.append(added);
            changed();
            added.scrollIntoView({ block: 'center' });
            added.querySelector('[data-bld-place]').focus({ preventScroll: true });
        } else if (button.matches('[data-bld-move]')) {
            if (button.dataset.bldMove === '1') stop.nextElementSibling.after(stop);
            else stop.previousElementSibling.before(stop);
            changed();
            (button.disabled ? button.parentElement.querySelector('[data-bld-move]:not(:disabled)') : button)?.focus();
        } else if (button.matches('[data-bld-remove]')) {
            stop.remove();
            changed();
            box.querySelector('[data-bld-add]').focus();
        }
    });

    box.addEventListener('input', settle);
    box.addEventListener('change', (event) => {
        if (event.target.matches('[data-bld-template]')) {
            const option = event.target.selectedOptions[0];
            const place = event.target.closest('[data-bld-stop]').querySelector('[data-bld-place]');
            if (option.value && !place.value.trim()) {
                place.value = option.dataset.place;
                place.dispatchEvent(new Event('input', { bubbles: true }));
            }
        }
        settle();
    });

    settle();
});
