/* ============================================================
   AURORA PMS  —  front-end interactions
   ============================================================ */

/* ---------- Modal open / close ---------- */
function openModal(id) {
  const m = document.getElementById(id);
  if (m) m.classList.add('open');
}
function closeModal(id) {
  const m = document.getElementById(id);
  if (m) m.classList.remove('open');
}
// close modal when clicking the dark backdrop
document.addEventListener('click', (ev) => {
  if (ev.target.classList && ev.target.classList.contains('modal-backdrop')) {
    ev.target.classList.remove('open');
  }
});
document.addEventListener('keydown', (ev) => {
  if (ev.key === 'Escape') {
    document.querySelectorAll('.modal-backdrop.open').forEach(m => m.classList.remove('open'));
  }
});

/* ---------- Live table search ---------- */
function filterTable(inputId, tableId) {
  const q = (document.getElementById(inputId).value || '').toLowerCase();
  const rows = document.querySelectorAll('#' + tableId + ' tbody tr');
  let visible = 0;
  rows.forEach(r => {
    const match = r.textContent.toLowerCase().includes(q);
    r.style.display = match ? '' : 'none';
    if (match) visible++;
  });
  const none = document.getElementById(tableId + '-empty');
  if (none) none.style.display = visible ? 'none' : '';
}

/* ---------- Auto-compute nights & total on reservation form ---------- */
function recalcStay() {
  const ci = document.getElementById('check_in');
  const co = document.getElementById('check_out');
  const rate = document.getElementById('nightly_rate');
  const out = document.getElementById('stay_summary');
  if (!ci || !co || !rate || !out) return;
  const a = new Date(ci.value), b = new Date(co.value);
  if (isNaN(a) || isNaN(b) || b <= a) { out.textContent = ''; return; }
  const nights = Math.round((b - a) / 86400000);
  const total = nights * parseFloat(rate.value || 0);
  out.textContent = `${nights} night(s) · Room total ${total.toFixed(2)}`;
}

/* ---------- POS: prefill price when an item is chosen ---------- */
function posItemChosen(select) {
  const price = select.options[select.selectedIndex]?.dataset.price;
  const priceInput = document.getElementById('unit_price');
  if (price && priceInput) priceInput.value = parseFloat(price).toFixed(2);
}

/* ---------- Confirm dangerous actions ---------- */
document.addEventListener('submit', (ev) => {
  const f = ev.target;
  if (f.dataset && f.dataset.confirm) {
    if (!confirm(f.dataset.confirm)) ev.preventDefault();
  }
});

/* ---------- Channel manager: simulate a sync ---------- */
function syncChannel(btn) {
  btn.disabled = true;
  const original = btn.textContent;
  btn.textContent = 'Syncing…';
  setTimeout(() => {
    btn.textContent = 'Synced ✓';
    const stamp = btn.closest('tr')?.querySelector('.last-sync');
    if (stamp) stamp.textContent = 'just now';
    setTimeout(() => { btn.textContent = original; btn.disabled = false; }, 1400);
  }, 900);
}
