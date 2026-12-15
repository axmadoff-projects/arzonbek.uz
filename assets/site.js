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
        const img = document.createElement('img');
        img.src = p.i; img.alt = ''; img.width = 40; img.height = 40; img.loading = 'lazy';
        const t = document.createElement('span');
        t.className = 'sg__t';
        const nm = document.createElement('b');
        nm.textContent = p.n;
        const sm = document.createElement('small');
        sm.textContent = box.dataset.stores.replace('{n}', p.s);
        t.append(nm, sm);
        const pr = document.createElement('span');
        pr.className = 'sg__p';
        pr.textContent = p.p;
        a.append(img, t, pr);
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

  }

  // "/" focuses the search from anywhere.
  document.addEventListener('keydown', (ev) => {
    if (ev.key === '/' && input && !/INPUT|TEXTAREA|SELECT/.test(document.activeElement.tagName)) { ev.preventDefault(); input.focus(); }
  });

  // Compare list: kept in the browser, up to 4 phones; buttons on cards, a floating button with the list.
  const KEY = 'ab_cmp', MAX = 4;
  const load = () => { try { const v = JSON.parse(localStorage.getItem(KEY) || '[]'); return Array.isArray(v) ? v.slice(0, MAX) : []; } catch (e) { return []; } };
  let cmp = load();
  const fab = $('[data-cmp-fab]'), box2 = $('#cmpbox'), toastEl = $('.toast'), goBtn = $('[data-cmp-go]');
  const base = goBtn ? goBtn.getAttribute('href') : '';
  const isCmpPage = document.body.classList.contains('pg-compare');
  let tt = null;
  const toast = (msg) => {
    if (!toastEl) return;
    toastEl.textContent = msg; toastEl.hidden = false;
    requestAnimationFrame(() => toastEl.classList.add('is-on'));
    clearTimeout(tt);
    tt = setTimeout(() => { toastEl.classList.remove('is-on'); setTimeout(() => { toastEl.hidden = true; }, 300); }, 2200);
  };
  const url = () => `${base}?p=${cmp.map((x) => x.k).join(',')}`;
  const render = () => {
    const n = cmp.length;
    $$('[data-cmp-count]').forEach((el) => { el.textContent = n; el.hidden = !n; });
    $$('[data-cmp]').forEach((b) => b.setAttribute('aria-pressed', String(cmp.some((x) => x.k === b.dataset.cmp))));
    $$('a[data-cmp-open]').forEach((a) => { a.href = n >= 2 ? url() : base; });
    if (!fab) return;
    fab.hidden = !n || isCmpPage;
    const list = $('[data-cmp-list]');
    list.textContent = '';
    cmp.forEach((x) => {
      const li = document.createElement('li');
      const img = document.createElement('img'); img.src = x.i; img.alt = ''; img.width = 44; img.height = 44;
      const a = document.createElement('a'); a.href = x.u || '#';
      const b = document.createElement('b'); b.textContent = x.n;
      const sm = document.createElement('small'); sm.textContent = x.p;
      a.append(b, sm);
      const rm = document.createElement('button'); rm.type = 'button'; rm.textContent = '×'; rm.setAttribute('aria-label', list.dataset.remove); rm.dataset.cmpRemove = x.k;
      li.append(img, a, rm);
      list.append(li);
    });
    const hint = $('[data-cmp-hint]');
    hint.textContent = n < 2 ? hint.dataset.one : (n >= MAX ? hint.dataset.full : '');
    hint.hidden = !hint.textContent;
    goBtn.href = url();
    goBtn.classList.toggle('is-off', n < 2);
    goBtn.setAttribute('aria-disabled', String(n < 2));
  };
  const save = () => { try { localStorage.setItem(KEY, JSON.stringify(cmp)); } catch (e) { /* private mode */ } render(); };
  const toggle = (b) => {
    const k = b.dataset.cmp;
    const i = cmp.findIndex((x) => x.k === k);
    if (i >= 0) { cmp.splice(i, 1); save(); toast(toastEl.dataset.removed); return; }
    if (cmp.length >= MAX) {
      toast(toastEl.dataset.full);
      if (fab) { fab.classList.add('is-shake'); setTimeout(() => fab.classList.remove('is-shake'), 500); }
      return;
    }
    const card = b.closest('.card');
    const link = card ? $('h3 a', card) : null;
    cmp.push({ k, n: b.dataset.n, p: b.dataset.p, i: b.dataset.i, u: link ? link.getAttribute('href') : location.pathname });
    save();
    toast(toastEl.dataset.added);
    if (fab) { fab.classList.remove('is-pop'); void fab.offsetWidth; fab.classList.add('is-pop'); }
  };
  const closeBox = () => { if (box2) { box2.hidden = true; const t = $('[data-cmp-toggle]'); if (t) t.setAttribute('aria-expanded', 'false'); } };
  document.addEventListener('click', (ev) => {
    const b = ev.target.closest('[data-cmp]');
    if (b) { ev.preventDefault(); toggle(b); return; }
    const rm = ev.target.closest('[data-cmp-remove]');
    if (rm) {
      ev.preventDefault();
      cmp = cmp.filter((x) => x.k !== rm.dataset.cmpRemove);
      save();
      // On the compare page, reload with the shorter list.
      if (isCmpPage && !rm.closest('#cmpbox')) location.href = cmp.length >= 2 ? url() : base;
      return;
    }
    if (ev.target.closest('[data-cmp-clear]')) { cmp = []; save(); closeBox(); return; }
    const go = ev.target.closest('[data-cmp-go]');
    if (go && cmp.length < 2) { ev.preventDefault(); return; }
    const tg = ev.target.closest('[data-cmp-toggle]');
    if (tg) { box2.hidden = !box2.hidden; tg.setAttribute('aria-expanded', String(!box2.hidden)); return; }
    if (box2 && !box2.hidden && !ev.target.closest('.cmpfab')) closeBox();
  });
  document.addEventListener('keydown', (ev) => { if (ev.key === 'Escape') closeBox(); });
  addEventListener('storage', (ev) => { if (ev.key === KEY) { cmp = load(); render(); } });
  if (isCmpPage && !location.search && cmp.length >= 2 && $('[data-cmp-empty]')) location.replace(url());
  // Compare page opened from a link: remember that list.
  if (isCmpPage && location.search) {
    const cards = $$('.compare__card');
    if (cards.length >= 2) {
      cmp = cards.map((c) => {
        const a = $('.compare__n', c);
        return { k: $('[data-cmp-remove]', c).dataset.cmpRemove, n: a.textContent, p: $('.compare__p', c).textContent, i: $('img', c).getAttribute('src'), u: a.getAttribute('href') };
      }).slice(0, MAX);
      save();
    }
  }
  render();

  // Dropdowns: the native <select> stays (forms, no-JS), a styled list is drawn over it.
  const closeAll = () => $$('.dd.is-open').forEach((d) => { $('.dd__list', d).hidden = true; d.classList.remove('is-open'); $('.dd__btn', d).setAttribute('aria-expanded', 'false'); });
  $$('select').forEach((sel) => {
    const wrap = document.createElement('div');
    wrap.className = 'dd';
    const btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'dd__btn';
    btn.setAttribute('aria-haspopup', 'listbox');
    btn.setAttribute('aria-expanded', 'false');
    const lbl = sel.closest('label');
    if (lbl && lbl.firstChild) btn.setAttribute('aria-label', (lbl.firstChild.textContent || '').trim());
    const ul = document.createElement('ul');
    ul.className = 'dd__list';
    ul.setAttribute('role', 'listbox');
    ul.hidden = true;
    const sync = () => {
      const o = sel.options[sel.selectedIndex];
      btn.textContent = o ? o.text : '';
      $$('li', ul).forEach((li, i) => li.setAttribute('aria-selected', String(i === sel.selectedIndex)));
    };
    const close = () => { ul.hidden = true; wrap.classList.remove('is-open'); btn.setAttribute('aria-expanded', 'false'); };
    const open = () => {
      closeAll();
      ul.hidden = false; wrap.classList.add('is-open'); btn.setAttribute('aria-expanded', 'true');
      const cur = $$('li', ul)[sel.selectedIndex];
      if (cur) cur.focus();
    };
    [...sel.options].forEach((o, i) => {
      const li = document.createElement('li');
      li.setAttribute('role', 'option');
      li.tabIndex = -1;
      li.textContent = o.text;
      li.addEventListener('click', () => { sel.selectedIndex = i; sel.dispatchEvent(new Event('change', { bubbles: true })); close(); btn.focus(); });
      li.addEventListener('keydown', (ev) => {
        const lis = $$('li', ul);
        if (ev.key === 'ArrowDown') { (lis[i + 1] || lis[0]).focus(); ev.preventDefault(); }
        if (ev.key === 'ArrowUp') { (lis[i - 1] || lis[lis.length - 1]).focus(); ev.preventDefault(); }
        if (ev.key === 'Enter' || ev.key === ' ') { li.click(); ev.preventDefault(); }
        if (ev.key === 'Escape') { close(); btn.focus(); }
        if (ev.key === 'Tab') close();
      });
      ul.append(li);
    });
    btn.addEventListener('click', () => (ul.hidden ? open() : close()));
    btn.addEventListener('keydown', (ev) => { if (ev.key === 'ArrowDown' || ev.key === 'ArrowUp') { open(); ev.preventDefault(); } });
    sel.addEventListener('change', sync);
    sel.classList.add('dd__native');
    sel.tabIndex = -1;
    sel.setAttribute('aria-hidden', 'true');
    sel.parentNode.insertBefore(wrap, sel);
    wrap.append(sel, btn, ul);
    sync();
  });
  document.addEventListener('click', (ev) => { if (!ev.target.closest('.dd')) closeAll(); });

  // Compare: only differences.
  const diff = $('#diff');
  if (diff) diff.addEventListener('change', () => $('.compare').classList.toggle('only-diff', diff.checked));
})();
