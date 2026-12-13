// Payment plan editor on the booking page, and the quotation share panel.
// Without JavaScript the plan still saves from its plain rows.

document.querySelectorAll('[data-plan]').forEach((form) => {
    const list = form.querySelector('[data-plan-rows]');
    const template = form.querySelector('[data-plan-template]');
    const note = form.querySelector('[data-plan-sum]');
    const total = Number(form.dataset.total);
    const money = (value) => value.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    let next = list.children.length;

    const describe = () => {
        const sum = [...list.querySelectorAll('[data-plan-amount]')].reduce((carry, input) => carry + Math.round(Number(input.value) * 100), 0) / 100;
        const gap = Math.round((total - sum) * 100) / 100;
        note.textContent = sum === 0 ? '' : gap === 0 ? `Covers the full ${money(total)}.`
            : gap > 0 ? `${money(gap)} of ${money(total)} still has no due date.` : `${money(-gap)} more than the booking total of ${money(total)}.`;
    };

    const add = (values = ['', '', '']) => {
        const holder = document.createElement('div');
        holder.innerHTML = template.innerHTML.replaceAll('__i__', next++);
        const row = holder.firstElementChild;
        row.querySelectorAll('input').forEach((input, index) => { input.value = values[index]; });
        row.querySelector('[data-plan-remove]').hidden = false;
        list.append(row);
        return row;
    };

    form.querySelectorAll('[data-plan-presets], [data-plan-add]').forEach((el) => { el.hidden = false; });
    list.querySelectorAll('[data-plan-remove]').forEach((el) => { el.hidden = false; });

    form.addEventListener('click', (event) => {
        const preset = event.target.closest('[data-plan-preset]');
        if (preset) {
            list.replaceChildren();
            JSON.parse(preset.dataset.planPreset).forEach(add);
        } else if (event.target.closest('[data-plan-add]')) {
            add().querySelector('input').focus();
        } else if (event.target.closest('[data-plan-remove]')) {
            event.target.closest('[data-plan-row]').remove();
        } else {
            return;
        }
        describe();
    });
    form.addEventListener('input', describe);
    describe();
});

document.querySelectorAll('[data-share-form]').forEach((form) => {
    // WhatsApp opens in a new tab. Coming back to this one shows the new status and link.
    form.addEventListener('submit', () => {
        const refresh = () => document.visibilityState === 'visible' && window.location.reload();
        document.addEventListener('visibilitychange', refresh);
        window.addEventListener('focus', refresh);
    });
});

document.querySelectorAll('[data-copy-link]').forEach((button) => {
    button.addEventListener('click', async () => {
        const input = button.closest('.share-link').querySelector('[data-copy-source]');
        input.select();
        try {
            await navigator.clipboard.writeText(input.value);
        } catch {
            document.execCommand('copy');
        }
        button.textContent = 'Copied';
        setTimeout(() => { button.textContent = 'Copy link'; }, 2000);
    });
});
