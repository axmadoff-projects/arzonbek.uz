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
    // Hysteresis: the header gets shorter when stuck, which moves the page a little; a single threshold made it flicker.
    if (hdr) { const st = hdr.classList.contains('is-stuck'); if (!st && y > 40) hdr.classList.add('is-stuck'); else if (st && y < 4) hdr.classList.remove('is-stuck'); }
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

  // Search suggestions from /api/search (the server knows every section; pages stay light). Every form.search works the same.
  const setupSearch = (form) => {
    const input = $('.search__q', form);
    const box = $('.suggest', form);
    if (!input || !box) return null;
    let sel = -1, ctl = null, timer = 0, missTimer = 0, lastEmpty = false;
    const mark = () => $$('a', box).forEach((a, i) => a.setAttribute('aria-selected', String(i === sel)));
    const fetchItems = (q, final) => {
      if (ctl) ctl.abort();
      ctl = new AbortController();
      return fetch(`${box.dataset.api}?q=${encodeURIComponent(q)}${final ? '&f=1' : ''}`, { signal: ctl.signal, headers: { Accept: 'application/json' } })
        .then((r) => (r.ok ? r.json() : { items: [] })).then((d) => d.items || []);
    };
    const renderSg = (found) => {
      box.textContent = '';
      sel = -1;
      found.forEach((p) => {
        const a = document.createElement('a');
        a.href = p.u;
        a.setAttribute('role', 'option');
        const img = document.createElement('img');
        img.src = p.i; img.alt = ''; img.width = 40; img.height = 40; img.loading = 'lazy'; if (p.h) img.dataset.ph = p.h;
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
      box.hidden = !input.value.trim();
    };
    const lookup = (final) => {
      const q = input.value.trim();
      if (!q) { box.hidden = true; box.textContent = ''; return Promise.resolve([]); }
      return fetchItems(q, final).then((found) => { if (input.value.trim() === q) { renderSg(found); lastEmpty = !found.length; } return found; }).catch(() => []);
    };
    input.addEventListener('input', () => {
      clearTimeout(timer); clearTimeout(missTimer);
      timer = setTimeout(() => lookup(false), 140);
      // A query that still finds nothing after a pause is counted once, so we learn which sections people miss.
      missTimer = setTimeout(() => { if (lastEmpty && input.value.trim().length >= 3) lookup(true); }, 1800);
    });
    input.addEventListener('keydown', (ev) => {
      const links = $$('a', box);
      if (!links.length) return;
      if (ev.key === 'ArrowDown') { sel = (sel + 1) % links.length; mark(); ev.preventDefault(); }
      if (ev.key === 'ArrowUp') { sel = (sel - 1 + links.length) % links.length; mark(); ev.preventDefault(); }
    });
    form.addEventListener('submit', (ev) => {
      ev.preventDefault();
      const go = () => {
        const links = $$('a', box);
        const pick = links[sel] || links[0];
        if (pick) location.href = pick.href; else input.focus();
      };
      if (box.hidden || !$$('a', box).length) lookup(true).then(go); else go();
    });
    document.addEventListener('keydown', (ev) => { if (ev.key === 'Escape') box.hidden = true; });
    document.addEventListener('click', (ev) => { if (!form.contains(ev.target)) box.hidden = true; });
    return { input, lookup };
  };
  const searches = $$('form.search').map(setupSearch).filter(Boolean);
  const input = searches.length ? searches[0].input : null;
  // Quick queries under the big search: fill it and show the matches.
  $$('[data-q]').forEach((b) => b.addEventListener('click', () => {
    const s = searches.find((x) => x.input.closest('.hero') && x.input.offsetParent) || searches[0];
    if (!s) return;
    s.input.value = b.dataset.q;
    s.input.focus();
    s.lookup(false);
  }));

  // "Katalog": groups and sections. A panel under the header on wide screens, a full-screen sheet on phones.
  const kat = $('#katalog');
  const katBtns = $$('[data-kat]');
  if (kat) {
    const setKat = (open) => {
      kat.hidden = !open;
      katBtns.forEach((b) => b.setAttribute('aria-expanded', String(open)));
      document.documentElement.classList.toggle('kat-open', open);
      if (open) { const f = $('.kat__g[aria-selected=true]', kat) || $('a', kat); if (f) f.focus({ preventScroll: true }); }
    };
    katBtns.forEach((b) => b.addEventListener('click', (ev) => { ev.preventDefault(); setKat(kat.hidden); }));
    $$('[data-kat-close]', kat).forEach((b) => b.addEventListener('click', () => setKat(false)));
    document.addEventListener('keydown', (ev) => { if (ev.key === 'Escape' && !kat.hidden) { setKat(false); katBtns[0] && katBtns[0].focus(); } });
    document.addEventListener('click', (ev) => { if (!kat.hidden && !kat.contains(ev.target) && !ev.target.closest('[data-kat]')) setKat(false); });
    const gs = $$('.kat__g', kat);
    const pick = (g) => {
      gs.forEach((x) => x.setAttribute('aria-selected', String(x === g)));
      $$('.kat__pane', kat).forEach((p) => { p.hidden = p.dataset.g !== g.dataset.g; });
    };
    gs.forEach((g) => { g.addEventListener('click', () => pick(g)); g.addEventListener('mouseenter', () => { if (matchMedia('(min-width:761px)').matches) pick(g); }); });
  }
  // Bottom bar on phones: search jumps to the header search.
  $$('[data-tab-search]').forEach((b) => b.addEventListener('click', (ev) => {
    ev.preventDefault();
    if (kat && !kat.hidden) $('[data-kat]').click();
    scrollTo({ top: 0, behavior: still ? 'auto' : 'smooth' });
    if (input) setTimeout(() => input.focus(), still ? 0 : 250);
  }));

  // Simple tabs (home: "where stores differ" by section).
  $$('.gtabs').forEach((tl) => {
    const btns = $$('[role=tab]', tl);
    const sel = (i, focus) => btns.forEach((b, j) => {
      const on = j === i;
      b.setAttribute('aria-selected', String(on));
      b.tabIndex = on ? 0 : -1;
      document.getElementById(b.getAttribute('aria-controls')).hidden = !on;
      if (on && focus) b.focus();
    });
    btns.forEach((b, i) => b.addEventListener('click', () => sel(i)));
    tl.addEventListener('keydown', (ev) => {
      const i = btns.indexOf(document.activeElement);
      if (i < 0) return;
      if (ev.key === 'ArrowRight') { sel((i + 1) % btns.length, true); ev.preventDefault(); }
      if (ev.key === 'ArrowLeft') { sel((i - 1 + btns.length) % btns.length, true); ev.preventDefault(); }
    });
  });

  // A store photo that does not load is replaced by our own picture for the section.
  document.addEventListener('error', (ev) => {
    const img = ev.target;
    if (img.tagName === 'IMG' && img.dataset.ph && img.src.indexOf(img.dataset.ph) < 0) img.src = img.dataset.ph;
  }, true);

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

  // Lists kept in the browser: compare (2–4 phones), saved (♡), recently viewed. Floating buttons on the right.
  const MAX = { cmp: 4, fav: 50, seen: 12 };
  const load = (n) => { try { const v = JSON.parse(localStorage.getItem('ab_' + n) || '[]'); return Array.isArray(v) ? v.filter((x) => x && x.k).slice(0, MAX[n]) : []; } catch (e) { return []; } };
  const L = { cmp: load('cmp'), fav: load('fav'), seen: load('seen') };
  const panel = $('#flypanel'), toastEl = $('.toast'), goBtn = $('[data-fly-go]');
  const base = goBtn ? goBtn.getAttribute('href') : '';
  const isCmpPage = document.body.classList.contains('pg-compare');
  let openList = null, tt = null;
  const toast = (msg) => {
    if (!toastEl || !msg) return;
    toastEl.textContent = msg; toastEl.hidden = false;
    requestAnimationFrame(() => toastEl.classList.add('is-on'));
    clearTimeout(tt);
    tt = setTimeout(() => { toastEl.classList.remove('is-on'); setTimeout(() => { toastEl.hidden = true; }, 300); }, 2000);
  };
  const url = () => `${base}?p=${L.cmp.map((x) => x.k).join(',')}`;
  const store = (n) => { try { localStorage.setItem('ab_' + n, JSON.stringify(L[n])); } catch (e) { /* private mode */ } };
  const bump = (n) => { const b = $(`[data-fly-open="${n}"]`); if (b) { b.classList.remove('is-pop'); void b.offsetWidth; b.classList.add('is-pop'); } };
  const fromBtn = (b) => ({ k: b.dataset.cmp || b.dataset.fav, n: b.dataset.n, p: b.dataset.p, i: b.dataset.i, u: b.dataset.u || location.pathname });
  const renderPanel = () => {
    if (!panel || !openList) return;
    const opener = $(`[data-fly-open="${openList}"]`);
    const items = L[openList];
    $('[data-fly-title]', panel).textContent = opener.dataset.title + (items.length ? ` · ${items.length}` : '');
    $('[data-fly-clear]', panel).hidden = !items.length;
    const list = $('[data-fly-list]', panel);
    list.textContent = '';
    items.forEach((x) => {
      const li = document.createElement('li');
      const img = document.createElement('img'); img.src = x.i; img.alt = ''; img.width = 44; img.height = 44;
      const a = document.createElement('a'); a.href = x.u || '#';
      const b = document.createElement('b'); b.textContent = x.n;
      const sm = document.createElement('small'); sm.textContent = x.p;
      a.append(b, sm);
      li.append(img, a);
      if (openList !== 'seen') {
        const rm = document.createElement('button'); rm.type = 'button'; rm.textContent = '×';
        rm.setAttribute('aria-label', panel.dataset.remove); rm.dataset.flyRemove = x.k;
        li.append(rm);
      }
      list.append(li);
    });
    const empty = $('[data-fly-empty]', panel);
    const one = openList === 'cmp' && items.length === 1;
    empty.textContent = !items.length ? opener.dataset.empty : (one ? opener.dataset.one : '');
    empty.hidden = !empty.textContent;
    goBtn.hidden = openList !== 'cmp' || !items.length;
    goBtn.textContent = opener.dataset.go || '';
    goBtn.href = url();
    goBtn.classList.toggle('is-off', items.length < 2);
  };
  const render = () => {
    ['cmp', 'fav'].forEach((n) => $$(`[data-count="${n}"]`).forEach((el) => { el.textContent = L[n].length; el.hidden = !L[n].length; }));
    $$('[data-cmp]').forEach((b) => b.setAttribute('aria-pressed', String(L.cmp.some((x) => x.k === b.dataset.cmp))));
    $$('[data-fav]').forEach((b) => b.setAttribute('aria-pressed', String(L.fav.some((x) => x.k === b.dataset.fav))));
    $$('a[data-cmp-open]').forEach((a) => { a.href = L.cmp.length >= 2 ? url() : base; });
    renderPanel();
  };
  const save = (n) => { store(n); render(); };
  const show = (n) => {
    openList = n;
    panel.hidden = false;
    $$('[data-fly-open]').forEach((b) => { const on = b.dataset.flyOpen === n; b.setAttribute('aria-expanded', String(on)); b.classList.toggle('is-on', on); });
    renderPanel();
  };
  const hide = () => {
    if (!panel) return;
    panel.hidden = true; openList = null;
    $$('[data-fly-open]').forEach((b) => { b.setAttribute('aria-expanded', 'false'); b.classList.remove('is-on'); });
  };
  const toggleItem = (n, b) => {
    const it = fromBtn(b);
    const i = L[n].findIndex((x) => x.k === it.k);
    if (i >= 0) { L[n].splice(i, 1); save(n); toast(n === 'cmp' ? toastEl.dataset.removed : toastEl.dataset.favRemoved); return; }
    if (L[n].length >= MAX[n]) {
      toast(toastEl.dataset.full);
      const ob = $(`[data-fly-open="${n}"]`);
      if (ob) { ob.classList.add('is-shake'); setTimeout(() => ob.classList.remove('is-shake'), 500); }
      return;
    }
    L[n].push(it);
    save(n);
    toast(n === 'cmp' ? toastEl.dataset.added : toastEl.dataset.favAdded);
    bump(n);
  };
  document.addEventListener('click', (ev) => {
    const t = ev.target;
    const c = t.closest('[data-cmp]');
    if (c) { ev.preventDefault(); toggleItem('cmp', c); return; }
    const f = t.closest('[data-fav]');
    if (f) { ev.preventDefault(); toggleItem('fav', f); return; }
    const op = t.closest('[data-fly-open]');
    if (op) { if (openList === op.dataset.flyOpen) hide(); else show(op.dataset.flyOpen); return; }
    const rmp = t.closest('[data-fly-remove]');
    if (rmp && openList) { L[openList] = L[openList].filter((x) => x.k !== rmp.dataset.flyRemove); save(openList); return; }
    if (t.closest('[data-fly-clear]') && openList) { L[openList] = []; save(openList); return; }
    if (t.closest('[data-fly-close]')) { hide(); return; }
    const go = t.closest('[data-fly-go]');
    if (go && L.cmp.length < 2) { ev.preventDefault(); return; }
    const rm = t.closest('[data-cmp-remove]');
    if (rm) {
      ev.preventDefault();
      L.cmp = L.cmp.filter((x) => x.k !== rm.dataset.cmpRemove);
      save('cmp');
      if (isCmpPage) location.href = L.cmp.length >= 2 ? url() : base;
      return;
    }
    if (t.closest('.fly__up')) { ev.preventDefault(); scrollTo({ top: 0, behavior: still ? 'auto' : 'smooth' }); return; }
    if (panel && !panel.hidden && !t.closest('.fly')) hide();
  });
  document.addEventListener('keydown', (ev) => { if (ev.key === 'Escape') hide(); });
  addEventListener('storage', (ev) => { const n = (ev.key || '').replace('ab_', ''); if (n in L) { L[n] = load(n); render(); } });
  // Up button shows after some scrolling.
  const upb = $('.fly__up');
  if (upb) { const u = () => upb.classList.toggle('is-hidden', scrollY < 600); addEventListener('scroll', u, { passive: true }); u(); }
  // Product page: remember it in "recently viewed".
  const me = $('.pdp [data-fav]');
  if (me) { const it = fromBtn(me); L.seen = [it, ...L.seen.filter((x) => x.k !== it.k)].slice(0, MAX.seen); store('seen'); }
  // Home: "you viewed" row from the same list.
  const seenHome = $('[data-seen-home]');
  if (seenHome && L.seen.length) {
    const box = $('[data-seen-list]', seenHome);
    L.seen.slice(0, 8).forEach((x) => {
      const a = document.createElement('a'); a.href = x.u || '#'; a.className = 'seenrow__i';
      const img = document.createElement('img'); img.src = x.i; img.alt = ''; img.width = 64; img.height = 64; img.loading = 'lazy';
      const t = document.createElement('span');
      const b = document.createElement('b'); b.textContent = x.n;
      const sm = document.createElement('small'); sm.textContent = x.p;
      t.append(b, sm); a.append(img, t); box.append(a);
    });
    seenHome.hidden = false;
  }
  if (isCmpPage && !location.search && L.cmp.length >= 2 && $('[data-cmp-empty]')) location.replace(url());
  // Compare page opened from a link: remember that list.
  if (isCmpPage && location.search) {
    const cards = $$('.compare__card');
    if (cards.length >= 2) {
      L.cmp = cards.map((c) => {
        const a = $('.compare__n', c);
        return { k: $('[data-cmp-remove]', c).dataset.cmpRemove, n: a.textContent, p: $('.compare__p', c).textContent, i: $('img', c).getAttribute('src'), u: a.getAttribute('href') };
      }).slice(0, MAX.cmp);
      store('cmp');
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
