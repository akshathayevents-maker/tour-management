// Forms that undo or remove something ask first, in the page's own dialog.
let confirmDialog;

export function askToConfirm(question) {
    if (!confirmDialog) {
        confirmDialog = document.createElement('dialog');
        confirmDialog.className = 'dash ask-dialog';
        confirmDialog.setAttribute('aria-labelledby', 'ask-dialog-text');
        confirmDialog.innerHTML = '<form method="dialog"><p id="ask-dialog-text"></p>'
            + '<div class="ask-dialog-acts"><button value="no" class="bk-btn" autofocus>Go back</button>'
            + '<button value="yes" class="bk-btn is-main" data-ask-yes></button></div></form>';
        document.body.append(confirmDialog);
    }

    // The question names the action; the button repeats it, so the safe choice is never ambiguous.
    const [, action] = question.match(/^(Cancel|Void|Remove|Delete|Turn off|Convert|Create|Mark|Email)\b/i) || [];
    const risky = /^(Cancel|Void|Remove|Delete|Turn off)/i.test(question);
    confirmDialog.querySelector('#ask-dialog-text').textContent = question;
    const yes = confirmDialog.querySelector('[data-ask-yes]');
    yes.textContent = action ? `Yes, ${action.toLowerCase()}` : 'Yes, go ahead';
    yes.classList.toggle('is-danger', risky);
    yes.classList.toggle('is-main', !risky);
    confirmDialog.returnValue = '';
    confirmDialog.showModal();

    return new Promise((resolve) => {
        confirmDialog.addEventListener('close', () => resolve(confirmDialog.returnValue === 'yes'), { once: true });
    });
}

