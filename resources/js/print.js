// "Print" buttons. Its own file because printed and shared pages load only this.
document.addEventListener('click', (event) => {
    if (event.target.closest('[data-print]')) window.print();
});
