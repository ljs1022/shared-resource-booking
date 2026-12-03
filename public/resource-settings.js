const resourceSettings = document.querySelector('#resource-settings');
const openingHours = document.querySelector('#opening-hours');
const periodTemplate = document.querySelector('#opening-period-template');
const addPeriod = document.querySelector('#add-opening-period');
const confirmation = resourceSettings.elements.confirmation;
const submitSettings = resourceSettings.querySelector('[type=submit]');
const impactPreview = document.querySelector('.message.preview');
let nextIndex = Number(openingHours.dataset.nextIndex);

function clearConfirmation() {
    if (confirmation && confirmation.value) {
        confirmation.value = '';
        submitSettings.textContent = '重新預覽影響';
        impactPreview.hidden = true;
    }
}

resourceSettings.addEventListener('input', clearConfirmation);
addPeriod.addEventListener('click', () => {
    const row = periodTemplate.content.cloneNode(true);
    for (const field of row.querySelectorAll('[name]')) {
        field.name = field.name.replace('__INDEX__', nextIndex);
    }
    nextIndex += 1;
    openingHours.append(row);
    openingHours.lastElementChild.querySelector('select').focus();
    clearConfirmation();
});

openingHours.addEventListener('click', (event) => {
    const button = event.target.closest('[data-remove-opening-period]');
    if (!button) return;

    const row = button.closest('[data-opening-period]');
    const next = row.nextElementSibling ?? row.previousElementSibling;
    row.remove();
    (next?.querySelector('select') ?? addPeriod).focus();
    clearConfirmation();
});
