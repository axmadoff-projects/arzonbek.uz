/* Arzonbek: menu, search suggestions, catalog filters, comparison. No dependencies; pages work without it. */
const nStores = (t, n) => { const f = t.split('|'); return (f.length < 3 ? f[0] : f[{ one: 0, few: 1 }[new Intl.PluralRules('ru').select(+n)] ?? 2]).replace('{n}', n); };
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
        sm.textContent = nStores(box.dataset.stores, p.s);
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

  // Rows that scroll sideways: arrows on the edges and a fade show there is more (a mouse has no swipe).
  $$('.gtabs, .seenrow__l, .top__head > .tabs').forEach((el) => {
    const w = document.createElement('div');
    w.className = 'hs';
    el.before(w);
    w.append(el);
    const upd = () => {
      w.classList.toggle('hs--l', el.scrollLeft > 4);
      w.classList.toggle('hs--r', el.scrollLeft + el.clientWidth < el.scrollWidth - 4);
    };
    [-1, 1].forEach((d) => {
      const b = document.createElement('button');
      b.type = 'button';
      b.className = 'hs__b hs__b--' + (d < 0 ? 'l' : 'r');
      b.tabIndex = -1;
      b.setAttribute('aria-hidden', 'true');
      b.innerHTML = '<svg viewBox="0 0 24 24"><path d="' + (d < 0 ? 'm15 6-6 6 6 6' : 'm9 6 6 6-6 6') + '"/></svg>';
      b.addEventListener('click', () => el.scrollBy({ left: d * el.clientWidth * 0.7, behavior: 'smooth' }));
      w.append(b);
    });
    el.addEventListener('scroll', upd, { passive: true });
    addEventListener('resize', upd);
    upd();
  });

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

  // Catalog: filters live in the URL and are applied on the server; the page body is swapped in without a reload.
  // Without JS (or if the request fails) the same links and form load the page as usual. Old links with #brand=… become ?brand=….
  const main = $('#main');
  if ($('#filters')) {
    if (/^#(brand|price|rom|all|mo|sort)=/.test(location.hash) && !location.search) location.replace(location.pathname.replace(/^\/+/, '/') + '?' + location.hash.slice(1));
    const ready = () => {
      const f = $('#filters');
      if (f) f.classList.add('is-auto');
      const rows = document.documentElement.classList.contains('v-rows');
      $$('[data-view]').forEach((b) => b.setAttribute('aria-pressed', String((b.dataset.view === 'rows') === rows)));
      const a = $('.chips--nav [aria-current=true]');
      if (a && a.previousElementSibling) a.parentNode.scrollLeft = a.offsetLeft - a.parentNode.offsetLeft - 16;
    };
    let turn = 0, shown = location.pathname + location.search;
    const go = (url, push) => {
      const mine = ++turn;
      const open = !!$('#filters.is-open');
      main.classList.add('is-loading');
      fetch(url).then((r) => { if (!r.ok) throw new Error(); return r.text(); }).then((html) => {
        if (mine !== turn) return; // a newer choice is on its way
        const doc = new DOMParser().parseFromString(html, 'text/html');
        main.innerHTML = doc.getElementById('main').innerHTML;
        document.title = doc.title;
        if (push) history.pushState(null, '', url);
        shown = location.pathname + location.search;
        $$('.reveal', main).forEach((el) => el.classList.add('in'));
        dropdowns(main);
        ready();
        if (open && $('#filters')) { $('#filters').classList.add('is-open'); $('[data-fsheet]').setAttribute('aria-expanded', 'true'); }
        render();
        const list = $('#list');
        if (list && list.getBoundingClientRect().top < 0) list.scrollIntoView();
        main.classList.remove('is-loading');
      }).catch(() => { location.href = url; });
    };
    const submit = (ff) => {
      // Empty fields and the default order stay out of the address.
      const q = new URLSearchParams();
      new FormData(ff).forEach((v, k) => { if (v !== '' && !(k === 'sort' && v === 'best')) q.set(k, v); });
      go(ff.getAttribute('action') + (q.toString() ? '?' + q : ''), true);
    };
    main.addEventListener('change', (ev) => { const f = ev.target.closest('#filters'); if (f) submit(f); });
    main.addEventListener('submit', (ev) => { if (ev.target.id === 'filters') { ev.preventDefault(); submit(ev.target); } });
    main.addEventListener('click', (ev) => {
      if (ev.defaultPrevented || ev.button || ev.metaKey || ev.ctrlKey || ev.shiftKey || ev.altKey) return;
      const sheet = ev.target.closest('[data-fsheet]');
      if (sheet) { sheet.setAttribute('aria-expanded', String($('#filters').classList.toggle('is-open'))); return; }
      const view = ev.target.closest('[data-view]');
      if (view) {
        document.documentElement.classList.toggle('v-rows', view.dataset.view === 'rows');
        try { sessionStorage.setItem('view', view.dataset.view); } catch (e) { /* private mode */ }
        ready();
        return;
      }
      const more = ev.target.closest('#more');
      if (!more) {
        const a = ev.target.closest('.chips--nav a, .chips--links a, .qsort a, .fsel a, .pager a');
        if (a) { ev.preventDefault(); go(a.getAttribute('href'), true); }
        return;
      }
      ev.preventDefault();
      if (more.classList.contains('is-busy')) return;
      more.classList.add('is-busy');
      const u = new URL(more.href, location.href);
      u.searchParams.set('part', '1');
      fetch(u, { headers: { Accept: 'application/json' } }).then((r) => r.json()).then((d) => {
        if (!more.isConnected) return; // the filters changed meanwhile
        $('#list').insertAdjacentHTML('beforeend', d.html);
        render();
        history.replaceState(null, '', more.getAttribute('href'));
        shown = location.pathname + location.search;
        if (d.next) { more.href = d.next; $('span', more).textContent = `${Math.min(24, d.left)} / ${d.left}`; more.classList.remove('is-busy'); } else more.parentNode.remove();
        const pg = $('.pager'); if (pg) pg.hidden = true;
      }).catch(() => { location.href = more.href; });
    });
    addEventListener('popstate', () => { if (location.pathname + location.search !== shown) go(location.pathname + location.search, false); });
    ready();
  }

  // "/" focuses the search from anywhere.
  document.addEventListener('keydown', (ev) => {
    if (ev.key === '/' && input && !/INPUT|TEXTAREA|SELECT/.test(document.activeElement.tagName)) { ev.preventDefault(); input.focus(); }
  });

  // Lists kept in the browser: compare (2–4 phones), saved (♡), recently viewed. Opened from the header (desktop) or the tab bar (phone).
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
    if (t.closest('.totop')) { ev.preventDefault(); scrollTo({ top: 0, behavior: still ? 'auto' : 'smooth' }); return; }
    if (panel && !panel.hidden && !t.closest('.fly')) hide();
  });
  document.addEventListener('keydown', (ev) => { if (ev.key === 'Escape') hide(); });
  addEventListener('storage', (ev) => { const n = (ev.key || '').replace('ab_', ''); if (n in L) { L[n] = load(n); render(); } });
  // Up button shows after some scrolling.
  const upb = $('.totop');
  if (upb) { const u = () => { upb.hidden = scrollY < 600; }; addEventListener('scroll', u, { passive: true }); u(); }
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
  const dropdowns = (root) => $$('select', root).forEach((sel) => {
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
  dropdowns(document);
  document.addEventListener('click', (ev) => { if (!ev.target.closest('.dd')) closeAll(); });

  // Compare: only differences.
  const diff = $('#diff');
  if (diff) diff.addEventListener('change', () => $('.compare').classList.toggle('only-diff', diff.checked));

  // Arzonbek assistant chat. The conversation lives in this tab only (sessionStorage) and is forgotten when it closes.
  const ask = $('#ask');
  if (ask) {
    const log = $('[data-ask-log]', ask), form = $('[data-ask-form]', ask), ta = $('textarea', form), send = $('button', form);
    const fabs = $$('.askfab');
    const KEY = 'ab_ask';
    let hist = [], busy = false;
    try { hist = JSON.parse(sessionStorage.getItem(KEY) || '[]'); } catch (e) { hist = []; }
    const save = () => { try { sessionStorage.setItem(KEY, JSON.stringify(hist.slice(-20))); } catch (e) {} };
    const esc = (t) => String(t).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const fmt = (t) => esc(t).replace(/\*\*(.+?)\*\*/g, '<b>$1</b>').replace(/\n/g, '<br>');
    const num = (n) => String(n).replace(/\B(?=(\d{3})+(?!\d))/g, '\u00a0');
    const bottom = () => { log.scrollTop = log.scrollHeight; };
    const bubble = (who, html) => { const d = document.createElement('div'); d.className = 'ask__m ask__m--' + who; d.innerHTML = html; log.append(d); bottom(); return d; };
    const drop = (n) => { if (n && n.parentNode) n.parentNode.removeChild(n); };
    const cards = (list) => {
      if (!list || !list.length) return;
      const w = document.createElement('div'); w.className = 'ask__cards';
      list.forEach((c) => {
        const a = document.createElement('a'); a.className = 'ask__card'; a.href = c.u;
        a.innerHTML = '<img src="' + esc(c.i) + '" alt="" loading="lazy" width="56" height="56"><b>' + esc(c.n) + '</b><strong>' + num(c.p) + ' ' + esc(ask.dataset.sum) + '</strong>'
          + '<span>' + esc(c.s) + ' · ' + esc(nStores(ask.dataset.stores, c.c)) + '</span>';
        const img = a.querySelector('img'); img.addEventListener('error', () => { if (img.src.indexOf(c.ph) < 0) img.src = c.ph; });
        const go = document.createElement('a'); go.className = 'pill pill--blue'; go.href = c.g; go.rel = 'nofollow sponsored'; go.target = '_blank'; go.textContent = ask.dataset.buy + ' →';
        a.append(go); w.append(a);
      });
      log.append(w); bottom();
    };
    const operator = (t) => bubble('a', '<small class="ask__who">' + esc(ask.dataset.op) + '</small>' + esc(t).replace(/\n/g, '<br>'));
    const mark = (b) => { const s = document.createElement('small'); s.className = 'ask__sent'; s.textContent = '✓ ' + ask.dataset.sent; b.append(s); bottom(); };
    hist.forEach((m) => { if (m.r === 'u') { const b = bubble('u', esc(m.t)); if (ask.dataset.chat) mark(b); } else if (m.r === 'o') operator(m.t); else { bubble('a', fmt(m.t)); cards(m.c); } });
    const chips = $('[data-ask-chips]', ask);
    if (hist.length && chips) chips.hidden = true;
    const hi = $('[data-ask-hi]');
    if (hi && !sessionStorage.getItem('ab_hi')) {
      setTimeout(() => { if (ask.hidden) { hi.hidden = false; sessionStorage.setItem('ab_hi', '1'); setTimeout(() => { hi.hidden = true; }, 9000); } }, 2500);
    }
    // Without the AI key: the catalog search, answered in the same chat.
    const find = async (q, wait) => {
      const res = await fetch(ask.dataset.search + '?f=1&q=' + encodeURIComponent(q.slice(0, 80)));
      const j = await res.json();
      drop(wait);
      const items = (j.items || []).slice(0, 5);
      bubble('a', esc(items.length ? ask.dataset.found : ask.dataset.none));
      if (!items.length) return;
      const w = document.createElement('div'); w.className = 'ask__cards';
      items.forEach((c) => {
        const a = document.createElement('a'); a.className = 'ask__card'; a.href = c.u;
        a.innerHTML = '<img src="' + esc(c.i) + '" alt="" loading="lazy" width="56" height="56"><b>' + esc(c.n) + '</b><strong>' + esc(c.p) + '</strong><span>' + esc(nStores(ask.dataset.stores, c.s)) + '</span>';
        const img = a.querySelector('img'); img.addEventListener('error', () => { if (img.src.indexOf(c.h) < 0) img.src = c.h; });
        w.append(a);
      });
      log.append(w); bottom();
    };
    // The line to the operator (only when a Telegram group is connected): typed messages go there, answers are polled.
    const line = ask.dataset.chat;
    let me = null, timer = 0;
    try { me = JSON.parse(localStorage.getItem('ab_chat') || 'null'); } catch (e) { me = null; }
    const keep = () => { try { localStorage.setItem('ab_chat', JSON.stringify(me)); } catch (e) {} };
    // What the operator has seen: all of the visitor's messages but the last `unread`.
    let typing = null;
    const seen = (unread, writing) => {
      const marks = $$('.ask__sent', log);
      marks.forEach((s, i) => { const read = i < marks.length - unread; s.textContent = read ? '✓✓ ' + ask.dataset.read : '✓ ' + ask.dataset.sent; s.classList.toggle('is-read', read); });
      if (writing && typing && typing.isConnected) { if (log.lastChild !== typing) log.append(typing); }
      else if (writing) typing = bubble('a', '<small class="ask__who">' + esc(ask.dataset.typing) + '</small><span class="ask__dots"><i></i><i></i><i></i></span>');
      else if (typing) { drop(typing); typing = null; }
    };
    const poll = async () => {
      clearTimeout(timer);
      if (!line || !me || Date.now() - me.at > 864e5) return;
      if (!document.hidden) {
        try {
          const j = await (await fetch(line + '?t=' + me.t + '&after=' + me.n)).json();
          if (j.n !== me.n) {
            me.n = j.n; keep();
            (j.msgs || []).forEach((t) => { operator(t); hist.push({ r: 'o', t }); });
            save();
            if (j.msgs.length && ask.hidden && hi) { hi.textContent = ask.dataset.answered; hi.hidden = false; }
            if (j.msgs.length && typing) { drop(typing); typing = null; }
          }
          seen(j.unread || 0, !!j.typing);
        } catch (e) {}
      }
      clearTimeout(timer);
      timer = setTimeout(poll, ask.hidden ? 30000 : 5000);
    };
    // An optional name, asked only before the first message of a conversation.
    const nm = $('[data-ask-name]', ask);
    const askName = () => { if (nm) $('[data-ask-namebox]', ask).hidden = hist.some((m) => m.r === 'u'); };
    if (nm) { try { nm.value = localStorage.getItem('ab_name') || ''; } catch (e) {} nm.addEventListener('keydown', (ev) => { if (ev.key === 'Enter') { ev.preventDefault(); ta.focus(); } }); }
    askName();
    const tell = async (x) => {
      const n = nm ? nm.value.trim() : '';
      try { if (n) localStorage.setItem('ab_name', n); } catch (e) {}
      if (!me) me = { t: Array.from(crypto.getRandomValues(new Uint8Array(16)), (b) => b.toString(16).padStart(2, '0')).join(''), n: 0, at: 0 };
      me.at = Date.now(); keep();
      try {
        const res = await fetch(line, { method: 'POST', headers: { 'Content-Type': 'application/json' }, credentials: 'same-origin',
          body: JSON.stringify({ t: me.t, x, n, p: location.pathname, l: document.documentElement.lang, m: matchMedia('(max-width: 760px)').matches }) });
        poll();
        return res.status;
      } catch (e) { return 0; }
    };
    poll();
    const open = (q) => {
      if (hi) hi.hidden = true;
      ask.hidden = false; fabs.forEach((f) => f.setAttribute('aria-expanded', 'true')); document.documentElement.classList.add('ask-open');
      if (q) ta.value = q;
      setTimeout(() => { ta.focus(); bottom(); }, 30);
      poll();
    };
    const close = () => { ask.hidden = true; fabs.forEach((f) => f.setAttribute('aria-expanded', 'false')); document.documentElement.classList.remove('ask-open'); };
    document.addEventListener('click', (ev) => {
      const o = ev.target.closest('[data-ask-open]');
      if (o) { ev.preventDefault(); open(o.dataset.askQ || ''); return; }
      const q = ev.target.closest('[data-ask-q]');
      if (q && ask.contains(q)) { ev.preventDefault(); ta.value = q.dataset.askQ; form.requestSubmit(); }
    });
    $('[data-ask-close]', ask).addEventListener('click', close);
    $('[data-ask-new]', ask).addEventListener('click', () => {
      hist = []; save();
      // A new conversation is a new room for the operator.
      me = null; clearTimeout(timer); try { localStorage.removeItem('ab_chat'); } catch (e) {}
      $$('.ask__m, .ask__cards', log).slice(1).forEach(drop);
      askName();
      if (chips) { chips.hidden = false; log.append(chips); }
      ta.focus();
    });
    document.addEventListener('keydown', (ev) => { if (ev.key === 'Escape' && !ask.hidden) close(); });
    const grow = () => { ta.style.height = 'auto'; ta.style.height = Math.min(ta.scrollHeight + 2, 120) + 'px'; ta.style.overflowY = ta.scrollHeight > 118 ? 'auto' : 'hidden'; };
    ta.addEventListener('input', grow);
    ta.addEventListener('keydown', (ev) => { if (ev.key === 'Enter' && !ev.shiftKey && !ev.isComposing) { ev.preventDefault(); form.requestSubmit(); } });
    const errText = (code) => ask.dataset['err' + code.charAt(0).toUpperCase() + code.slice(1)] || ask.dataset.errFail;
    form.addEventListener('submit', async (ev) => {
      ev.preventDefault();
      const q = ta.value.trim();
      if (!q || busy) return;
      busy = true; send.disabled = true;
      if (chips) chips.hidden = true;
      if (line) $$('.ask__m--err', log).forEach(drop);
      const mine = bubble('u', esc(q)); ta.value = ''; grow();
      if (line) {
        // A person answers here: nothing is said automatically, the message is only marked as sent.
        const status = await tell(q);
        if (status === 200) { hist.push({ r: 'u', t: q }); save(); mark(mine); askName(); }
        else { drop(mine); ta.value = q; grow(); bubble('err', esc(status === 429 ? ask.dataset.errSlow : ask.dataset.errFail)); }
        busy = false; send.disabled = false; ta.focus();
        return;
      }
      const wait = bubble('a', '<span class="ask__dots" aria-label="…"><i></i><i></i><i></i></span>');
      const prev = hist.filter((m) => m.r !== 'o').map((m) => ({ r: m.r, t: m.t }));
      if (ask.dataset.ai !== '1') {
        try { await find(q, wait); } catch (e) { drop(wait); bubble('err', esc(ask.dataset.errFail)); }
        busy = false; send.disabled = false; ta.focus();
        return;
      }
      hist.push({ r: 'u', t: q }); save();
      try {
        const res = await fetch(ask.dataset.api, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ q, h: prev }), credentials: 'same-origin' });
        const j = await res.json().catch(() => ({ error: 'fail' }));
        drop(wait);
        if (j.error || !res.ok) {
          bubble('err', esc(errText(j.error || 'fail')));
          hist.pop(); save();
        } else {
          bubble('a', fmt(j.text || '')); cards(j.cards);
          hist.push({ r: 'a', t: j.text || '', c: j.cards || [] }); save();
        }
      } catch (e) {
        drop(wait); bubble('err', esc(ask.dataset.errFail)); hist.pop(); save();
      }
      busy = false; send.disabled = false; ta.focus();
    });
  }
})();

// Light / dark theme: the choice is kept in this browser only.
(() => {
  const b = document.querySelector('[data-theme-toggle]');
  if (!b) return;
  const root = document.documentElement, sync = () => b.setAttribute('aria-pressed', String(root.dataset.theme === 'dark'));
  sync();
  b.addEventListener('click', () => {
    if (root.dataset.theme === 'dark') delete root.dataset.theme; else root.dataset.theme = 'dark';
    try { localStorage.setItem('theme', root.dataset.theme || 'light'); } catch (e) {}
    sync();
  });
})();

// Header menu: the highlight pill follows the pointer between groups.
(() => {
  const row = document.querySelector('.subnav__in');
  if (!row) return;
  row.querySelectorAll('.gnav__a').forEach(a => a.addEventListener('mouseenter', () => {
    row.style.setProperty('--px', a.parentElement.offsetLeft + 'px'); row.style.setProperty('--pw', a.offsetWidth + 'px'); row.style.setProperty('--po', '1');
  }));
  row.addEventListener('mouseleave', () => row.style.setProperty('--po', '0'));
})();

// "Show all" buttons (mobile): un-cut the target list and hide the button.
document.addEventListener('click', (e) => {
  const b = e.target.closest('[data-more]'); if (!b) return;
  const t = document.querySelector(b.dataset.more); if (t) t.classList.remove('is-cut');
  b.hidden = true;
});
