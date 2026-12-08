document.addEventListener('DOMContentLoaded', () => {
    const printButton = document.querySelector('#print-report');

    if (printButton instanceof HTMLButtonElement) {
        printButton.addEventListener('click', () => window.print());
    }
});
