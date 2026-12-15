/* Arzonbek: menu, search suggestions, catalog filters, comparison. No dependencies; pages work without it. */
(() => {
  const $ = (s, r = document) => r.querySelector(s);
  const $$ = (s, r = document) => [...r.querySelectorAll(s)];

  // Mobile menu.
  const burger = $('.burger');
  if (burger) burger.addEventListener('click', () => {
    const open = $('#menu').classList.toggle('is-open');
    burger.setAttribute('aria-expanded', String(open));
  });

  // Header: compact shadow once the page scrolls; "up" button.
  const hdr = $('.hdr'), up = $('.up');
  const onScroll = () => {
    const y = scrollY;
    if (hdr) hdr.classList.toggle('is-stuck', y > 8);
    if (up) up.classList.toggle('is-on', y > 900);
  };
  addEventListener('scroll', onScroll, { passive: true });
  onScroll();
  if (up) up.addEventListener('click', (ev) => { ev.preventDefault(); scrollTo({ top: 0, behavior: 'smooth' }); });
  $$('[data-focus]').forEach((a) => a.addEventListener('click', (ev) => {
    const el = document.getElementById(a.dataset.focus);
    if (!el) return;
    ev.preventDefault();
    el.scrollIntoView({ behavior: 'smooth', block: 'center' });
    setTimeout(() => el.focus({ preventScroll: true }), 350);
  }));

  const still = matchMedia('(prefers-reduced-motion: reduce)').matches;

  // Sections appear as they scroll into view.
  const rev = $$('.reveal');
  if ('IntersectionObserver' in window && !still) {
    const io = new IntersectionObserver((es) => es.forEach((e) => { if (e.isIntersecting) { e.target.classList.add('in'); io.unobserve(e.target); } }), { rootMargin: '0px 0px -8% 0px' });
    rev.forEach((el) => io.observe(el));
  } else rev.forEach((el) => el.classList.add('in'));

  // Numbers count up once.
  if (!still) $$('[data-count]').forEach((el) => {
    const to = +el.dataset.count;
    if (!(to > 3)) return;
    const t0 = performance.now();
    const tick = (t) => {
      const k = Math.min(1, (t - t0) / 1100);
      el.textContent = String(Math.round(to * (1 - Math.pow(1 - k, 3))));
      if (k < 1) requestAnimationFrame(tick);
    };
    requestAnimationFrame(tick);
  });

  // Showcase tabs: switch on click/arrows, rotate by themselves until the visitor touches them.
  const tabs = $('.top .tabs');
  if (tabs) {
    const btns = $$('[role=tab]', tabs);
    let cur = 0, timer = null;
    const show = (i, focus) => {
      cur = (i + btns.length) % btns.length;
      btns.forEach((b, j) => {
        const on = j === cur;
        b.setAttribute('aria-selected', String(on));
        b.tabIndex = on ? 0 : -1;
        document.getElementById(b.getAttribute('aria-controls')).hidden = !on;
      });
      if (focus) btns[cur].focus();
      // Keep the active tab visible inside the scrolling strip without moving the page.
      const b = btns[cur];
      tabs.scrollTo({ left: b.offsetLeft - tabs.clientWidth / 2 + b.clientWidth / 2, behavior: still ? 'auto' : 'smooth' });
    };
    const stop = () => { clearInterval(timer); timer = null; tabs.classList.remove('is-auto'); };
    const start = () => {
      if (still || btns.length < 2) return;
      tabs.classList.add('is-auto');
      timer = setInterval(() => {
        // Restart the progress bar for the next tab.
        tabs.classList.remove('is-auto'); void tabs.offsetWidth; tabs.classList.add('is-auto');
        show(cur + 1);
      }, 7000);
    };
    btns.forEach((b, i) => b.addEventListener('click', () => { stop(); show(i); }));
    tabs.addEventListener('keydown', (ev) => {
      if (ev.key === 'ArrowRight') { stop(); show(cur + 1, true); ev.preventDefault(); }
      if (ev.key === 'ArrowLeft') { stop(); show(cur - 1, true); ev.preventDefault(); }
    });
    const top = $('.top');
    top.addEventListener('pointerdown', stop);
    top.addEventListener('focusin', stop);
    // Rotate only while the showcase is on screen.
    if ('IntersectionObserver' in window) {
      new IntersectionObserver(([e]) => { if (e.isIntersecting) { if (!timer && !top.dataset.touched) start(); } else stop(); }).observe(top);
      top.addEventListener('pointerdown', () => { top.dataset.touched = '1'; });
    } else start();
  }

  // Search suggestions (all models are in the page, no request needed).
  const catalog = JSON.parse(($('#catalog') || {}).textContent || '[]');
  const input = $('#q');
  const box = $('#suggest');
  let sel = -1;
  const norm = (s) => s.toLowerCase().replace(/ё/g, 'е').replace(/[‘’ʻ']/g, '');
  const find = () => {
    const words = norm(input.value.trim()).split(/\s+/).filter(Boolean);
    return words.length ? catalog.filter((p) => words.every((w) => norm(p.n).includes(w))).slice(0, 8) : [];
  };
  const mark = () => $$('a', box).forEach((a, i) => a.setAttribute('aria-selected', String(i === sel)));
  if (input) {
    input.addEventListener('input', () => {
      box.textContent = '';
      sel = -1;
      box.hidden = !input.value.trim();
      const found = find();
      found.forEach((p) => {
        const a = document.createElement('a');
        a.href = p.u;
        a.setAttribute('role', 'option');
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
    input.addEventListener('keydown', (ev) => {
      const links = $$('a', box);
      if (!links.length) return;
      if (ev.key === 'ArrowDown') { sel = (sel + 1) % links.length; mark(); ev.preventDefault(); }
      if (ev.key === 'ArrowUp') { sel = (sel - 1 + links.length) % links.length; mark(); ev.preventDefault(); }
    });
    $('form.search').addEventListener('submit', (ev) => {
      ev.preventDefault();
      const links = $$('a', box);
      const pick = links[sel] || links[0];
      if (pick) location.href = pick.href; else input.focus();
    });
    document.addEventListener('keydown', (ev) => { if (ev.key === 'Escape') box.hidden = true; });
    document.addEventListener('click', (ev) => { if (!ev.target.closest('.search')) box.hidden = true; });
  }

  // Catalog: brand, price, memory, stock, sort. State lives in the URL hash so links can be shared.
  const list = $('#list');
  if (list) {
    const cards = $$('.card', list);
    const chips = $$('#brands button');
    const price = $('#price'), rom = $('#rom'), avail = $('#avail'), month = $('#month'), sort = $('#sort'), found = $('#found'), empty = $('#empty');
    const st = { brand: '', price: '', rom: '', all: '', mo: '', sort: 'price' };
    const read = () => {
      new URLSearchParams(location.hash.slice(1)).forEach((v, k) => { if (k in st) st[k] = v; });
      chips.forEach((c) => c.setAttribute('aria-pressed', String(c.dataset.brand === st.brand)));
      price.value = st.price; rom.value = st.rom; avail.checked = st.all !== '1'; month.checked = st.mo === '1'; sort.value = st.sort || 'price';
    };
    const apply = () => {
      const [lo, hi] = (st.price || '0-0').split('-').map(Number);
      let n = 0;
      cards.forEach((c) => {
        const p = +c.dataset.price;
        const ok = (!st.brand || c.dataset.brand === st.brand) && (!st.price || (p >= lo && (!hi || p < hi)))
          && (!st.rom || c.dataset.rom === st.rom) && (st.all === '1' || c.dataset.avail === '1') && (st.mo !== '1' || c.dataset.month === '1');
        c.hidden = !ok;
        if (ok) n++;
      });
      shown = step();
      const by = st.sort || 'price';
      const sorted = [...cards].sort((a, b) => (by === 'new' ? b.dataset.new - a.dataset.new : by === '-price' ? b.dataset.price - a.dataset.price : a.dataset.price - b.dataset.price));
      list.append(...sorted);
      found.textContent = found.dataset.t.replace('{n}', n);
      empty.hidden = n > 0;
      page();
    };
    // Show the list in portions: 24 on wide screens, 10 on phones.
    const step = () => (matchMedia('(max-width:720px)').matches ? 10 : 24);
    let shown = step();
    const more = $('#more');
    const page = () => {
      let i = 0;
      $$('.card', list).forEach((c) => { if (!c.hidden) { c.classList.toggle('is-more', i >= shown); i++; } else c.classList.remove('is-more'); });
      more.hidden = i <= shown;
    };
    more.addEventListener('click', () => { shown += step() * 2; page(); });
    const write = () => {
      const q = new URLSearchParams();
      Object.entries(st).forEach(([k, v]) => { if (v && !(k === 'sort' && v === 'price')) q.set(k, v); });
      history.replaceState(null, '', q.toString() ? `#${q}` : location.pathname);
      apply();
    };
    chips.forEach((c) => c.addEventListener('click', () => {
      st.brand = c.dataset.brand;
      chips.forEach((x) => x.setAttribute('aria-pressed', String(x === c)));
      write();
    }));
    price.addEventListener('change', () => { st.price = price.value; write(); });
    rom.addEventListener('change', () => { st.rom = rom.value; write(); });
    avail.addEventListener('change', () => { st.all = avail.checked ? '' : '1'; write(); });
    month.addEventListener('change', () => { st.mo = month.checked ? '1' : ''; write(); });
    sort.addEventListener('change', () => { st.sort = sort.value; write(); });
    read();
    apply();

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
