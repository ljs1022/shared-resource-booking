const grid = document.querySelector('#slots');
const slots = Array.from(grid.querySelectorAll('[data-index]'));
const form = document.querySelector('#reservation-form');
const summary = document.querySelector('#selection-summary');
const error = document.querySelector('#selection-error');
const clear = document.querySelector('#clear-selection');
const confirm = form.querySelector('[type=submit]');
const maxDuration = Number(form.dataset.maxDuration);
const reasons = {
    booked: '所選時段已被預約。',
    blocked: '所選範圍包含臨時停用的時段。',
    closed: '所選範圍包含未開放的時段。',
    past: '所選時段已開始。',
};

let anchor = null;
let endpoint = null;

function updateSelection() {
    const hasSelection = anchor !== null;
    const first = Math.min(anchor, endpoint ?? anchor);
    const last = Math.max(anchor, endpoint ?? anchor);
    const selected = hasSelection ? slots.slice(first, last + 1) : [];
    const minutes = selected.length * 30;
    const unavailable = selected.find((slot) => reasons[slot.dataset.state]);
    let reason = unavailable ? reasons[unavailable.dataset.state] : '';

    if (!reason && maxDuration && minutes > maxDuration) {
        reason = `此資源單次最多可預約 ${maxDuration} 分鐘。`;
    }

    for (const slot of slots) {
        slot.setAttribute('aria-pressed', selected.includes(slot));
    }

    summary.textContent = hasSelection
        ? `${slots[first].dataset.start}–${slots[last].dataset.end}，共 ${minutes} 分鐘`
        : '尚未選取時段';
    error.textContent = reason;
    error.hidden = !reason;
    form.elements.first_slot.value = hasSelection ? first : '';
    form.elements.last_slot.value = hasSelection ? last : '';
    confirm.disabled = !hasSelection || Boolean(reason);
    clear.disabled = !hasSelection;
}

grid.addEventListener('click', (event) => {
    const button = event.target.closest('[data-index]');
    if (!button) return;

    const index = Number(button.dataset.index);
    if (anchor === null || endpoint !== null) {
        anchor = index;
        endpoint = null;
    } else {
        endpoint = index;
    }

    updateSelection();
});

clear.addEventListener('click', () => {
    const firstSlot = slots[anchor];
    anchor = null;
    endpoint = null;
    updateSelection();
    firstSlot?.focus();
});
