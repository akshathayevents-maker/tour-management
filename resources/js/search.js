// The search box at the top: answers appear while typing. The server sends them
// as ready-made, escaped HTML, the same list the results page shows.
document.querySelectorAll('[data-find]').forEach((form) => {
    const input = form.querySelector('input');
    const box = form.querySelector('[data-find-results]');
    const status = form.querySelector('[data-find-status]');
    let timer;
    let request;
    let answered = ''; // the text the list below belongs to

    const open = (yes) => {
        box.hidden = !yes;
        input.setAttribute('aria-expanded', String(yes));
    };
    const stop = () => {
        clearTimeout(timer);
        request?.abort();
        form.removeAttribute('aria-busy');
    };

    const search = async () => {
        const text = input.value.trim();
        request = new AbortController();
        const { signal } = request;
        const url = new URL(form.action);
        url.searchParams.set('q', text);
        url.searchParams.set('box', '1');
        form.setAttribute('aria-busy', 'true');

        try {
            // Marked as a script request, so it never becomes the page "back" leads to.
            const response = await fetch(url, { signal, headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'text/html' } });
            // A redirect means the login has ended.
            if (!response.ok || response.redirected) throw new Error(response.status);
            box.innerHTML = await response.text();
            const found = box.querySelectorAll('a.find-row').length;
            status.textContent = found ? `${found} results shown. Use the down arrow to go through them.` : 'Nothing found.';
        } catch {
            if (signal.aborted) return;
            const note = document.createElement('p');
            note.className = 'find-none';
            note.textContent = 'Search is not responding. Reload the page and try again.';
            box.replaceChildren(note);
            status.textContent = note.textContent;
        }
        form.removeAttribute('aria-busy');
        answered = text;
        box.scrollTop = 0;
        open(true);
    };

    input.addEventListener('input', () => {
        stop();
        const text = input.value.trim();
        if (text.length >= 2 || /^\d$/.test(text)) timer = setTimeout(search, 200);
        else open(false);
    });
    input.addEventListener('focus', () => {
        if (answered !== '' && answered === input.value.trim()) open(true);
    });
    form.addEventListener('submit', (event) => {
        if (input.value.trim() === '') event.preventDefault();
        stop();
    });

    form.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            if (!box.hidden) event.preventDefault();
            stop();
            input.focus();
            open(false);
        }
        if (box.hidden || !['ArrowDown', 'ArrowUp'].includes(event.key)) return;
        event.preventDefault();
        const stops = [input, ...box.querySelectorAll('a')];
        const next = stops.indexOf(document.activeElement) + (event.key === 'ArrowDown' ? 1 : -1);
        stops[(next + stops.length) % stops.length].focus();
    });

    // Clicking or tabbing away closes it.
    document.addEventListener('pointerdown', (event) => { if (!form.contains(event.target)) { stop(); open(false); } });
    form.addEventListener('focusout', (event) => { if (event.relatedTarget && !form.contains(event.relatedTarget)) { stop(); open(false); } });
});

// "/" or Ctrl+K jumps to the search box from anywhere, unless something is being typed.
document.addEventListener('keydown', (event) => {
    const typing = event.target instanceof Element && event.target.closest('input, textarea, select, [contenteditable]');
    const wanted = (event.key === '/' && !typing && !event.ctrlKey && !event.metaKey && !event.altKey) || (event.key.toLowerCase() === 'k' && (event.ctrlKey || event.metaKey));
    const input = wanted && [...document.querySelectorAll('[data-find] input')].find((el) => el.offsetParent);
    if (!input) return;
    event.preventDefault();
    input.focus();
    input.select();
});
