/* Preview pages: tabs, search, menu, filters. No dependencies; the pages read fine without it. */
(() => {
  const $ = (s, r = document) => r.querySelector(s);
  const $$ = (s, r = document) => [...r.querySelectorAll(s)];

  // Toast for demo links and sections that are not built yet.
  const toast = $('.toast');
  let timer;
  document.addEventListener('click', (ev) => {
    const el = ev.target.closest('[data-store],[data-soon]');
    if (!el || el === toast) return;
    toast.textContent = el.hasAttribute('data-store') ? toast.dataset.store.replace('{s}', el.dataset.store) : toast.dataset.soon;
    toast.hidden = false;
    clearTimeout(timer);
    timer = setTimeout(() => { toast.hidden = true; }, 2600);
  });

  // Top search tabs.
  const tabs = $$('.tabs [role=tab]');
  tabs.forEach((tab) => tab.addEventListener('click', () => {
    tabs.forEach((t) => {
      t.setAttribute('aria-selected', String(t === tab));
      document.getElementById(t.getAttribute('aria-controls')).hidden = t !== tab;
    });
  }));

  // Mobile menu.
  const burger = $('.burger');
  burger.addEventListener('click', () => {
    const open = $('#menu').classList.toggle('is-open');
    burger.setAttribute('aria-expanded', String(open));
  });

  // Search suggestions.
  const catalog = JSON.parse($('#catalog').textContent);
  const input = $('#q');
  const box = $('#suggest');
  const find = () => {
    const words = input.value.trim().toLowerCase().split(/\s+/).filter(Boolean);
    return words.length ? catalog.filter((p) => words.every((w) => p.n.toLowerCase().includes(w))).slice(0, 6) : [];
  };
  input.addEventListener('input', () => {
    box.textContent = '';
    box.hidden = !input.value.trim();
    const found = find();
    found.forEach((p) => {
      const a = document.createElement('a');
      a.href = p.u;
      a.textContent = p.n;
      const s = document.createElement('span');
      s.textContent = p.p;
      a.append(s);
      box.append(a);
    });
    if (!found.length) {
      const n = document.createElement('p');
      n.textContent = box.dataset.empty;
      box.append(n);
    }
  });
  $('form.search').addEventListener('submit', (ev) => {
    ev.preventDefault();
    const [first] = find();
    if (first) location.href = first.u; else input.focus();
  });
  document.addEventListener('keydown', (ev) => { if (ev.key === 'Escape') box.hidden = true; });
  document.addEventListener('click', (ev) => { if (!ev.target.closest('.search')) box.hidden = true; });

  // iPhone colours.
  const swatches = $$('.swatches button');
  swatches.forEach((b) => b.addEventListener('click', () => {
    swatches.forEach((x) => x.setAttribute('aria-pressed', String(x === b)));
    $('.gallery__img').src = b.dataset.img;
  }));

  // Category: brand filter, sorting, comparison.
  const list = $('#list');
  if (list) {
    const cards = $$('.card', list);
    const chips = $$('.chips button');
    chips.forEach((c) => c.addEventListener('click', () => {
      chips.forEach((x) => x.setAttribute('aria-pressed', String(x === c)));
      cards.forEach((card) => { card.hidden = !!c.dataset.brand && card.dataset.brand !== c.dataset.brand; });
    }));
    $('#sort').addEventListener('change', (ev) => {
      const by = ev.target.value;
      const sorted = [...cards].sort((a, b) => (by === 'price' ? a.dataset.price - b.dataset.price : by === 'drop' ? b.dataset.drop - a.dataset.drop : 0));
      list.append(...sorted);
    });
    const bar = $('#cmpbar');
    const base = bar.getAttribute('href');
    list.addEventListener('change', (ev) => {
      let picked = $$('.cmp input:checked', list);
      if (picked.length > 3) { ev.target.checked = false; picked = $$('.cmp input:checked', list); }
      bar.hidden = picked.length < 2;
      bar.href = `${base}?p=${picked.map((i) => i.value).join(',')}`;
      bar.textContent = `${bar.dataset.label} (${picked.length})`;
    });
  }

  // Compare: only differences.
  const diff = $('#diff');
  if (diff) diff.addEventListener('change', () => $('.compare').classList.toggle('only-diff', diff.checked));
})();
