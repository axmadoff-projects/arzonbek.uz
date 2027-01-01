'use strict';
/* Arzonbek Mini App: four tabs and a product screen, no framework. */
(() => {
  const tg = window.Telegram?.WebApp ?? {};
  const q = new URLSearchParams(location.search);
  const lang = (q.get('lang') || tg.initDataUnsafe?.user?.language_code || 'uz').startsWith('ru') ? 'ru' : 'uz';
  const t = (uz, ru) => (lang === 'ru' ? ru : uz);
  const view = document.getElementById('view');
  const nav = document.getElementById('tabs');
  const num = (n) => String(n).replace(/\B(?=(\d{3})+(?!\d))/g, '\u00a0');
  const sum = (n) => num(n) + '\u00a0' + t('so‘m', 'сум');
  const mln = (n) => (n / 1e6).toFixed(1).replace('.', ',') + '\u00a0' + t('mln', 'млн');
  const saved = (k, v) => { try { if (v === undefined) return JSON.parse(localStorage.getItem(k) || '[]'); localStorage.setItem(k, JSON.stringify(v)); } catch (e) { /* private mode: nothing is remembered */ } return []; };
  let cmp = saved('cmp');
  let subs = [];
  let tab = q.get('tab') || document.body.dataset.tab;
  if (!['catalog', 'compare', 'watch'].includes(tab)) tab = 'deals';
  const title = document.body.dataset[lang === 'ru' ? 'titleRu' : 'titleUz'];
  let openKey = q.get('p') || '';
  let band = '', kind = '', brand = '', query = '', seq = 0;

  /* h('div.cls', {attr}, ...children): text is always set as text, never as HTML. */
  function h(tag, attrs, ...kids) {
    const [name, ...cls] = tag.split('.');
    const el = document.createElement(name || 'div');
    if (cls.length) el.className = cls.join(' ');
    for (const [k, v] of Object.entries(attrs || {})) {
      if (k.startsWith('on')) el.addEventListener(k.slice(2), v);
      else if (v !== false && v != null) el.setAttribute(k, v === true ? '' : v);
    }
    el.append(...kids.flat(Infinity).filter((x) => x !== false && x != null));
    return el;
  }
  const get = async (params) => {
    const r = await fetch('/api/tma.php?' + new URLSearchParams({ lang, ...params }));
    if (!r.ok) throw new Error(r.status);
    return r.json();
  };
  const post = async (body) => {
    const r = await fetch('/api/tma.php?lang=' + lang, { method: 'POST', body: JSON.stringify({ initData: tg.initData || '', ...body }) });
    const d = await r.json().catch(() => ({}));
    if (!r.ok) throw new Error(d.error || r.status);
    subs = d.subs;
    return d;
  };
  const haptic = (kind) => tg.HapticFeedback?.notificationOccurred(kind);
  const say = (text) => (tg.showAlert ? tg.showAlert(text) : alert(text));
  const img = (p, size) => h('img', { src: p.image, alt: '', width: size, height: size, loading: 'lazy', onerror: (e) => { if (e.target.getAttribute('src') !== p.ph) e.target.src = p.ph; } });
  const loading = () => h('p.empty', {}, t('Yuklanmoqda…', 'Загружаю…'));
  const empty = (text) => h('p.empty', {}, text);
  const failed = () => h('div.empty', {}, h('p', {}, t('Ma’lumot kelmadi.', 'Не удалось загрузить.')), h('button.btn', { onclick: render }, t('Qayta urinish', 'Повторить')));

  const row = (p) => h('button.row', { onclick: () => open(p.key) }, img(p, 72),
    h('span.row__m', {}, h('b', {}, p.name), h('strong', {}, sum(p.price)),
      h('small', {}, p.diff ? t('eng qimmati: ', 'дороже всего: ') + num(p.max) : p.stores > 1 ? p.stores + t(' ta do‘kon', ' магазина') : t('bitta do‘konda', 'в одном магазине'))),
    p.diff ? h('em', {}, '−' + mln(p.diff)) : false);
  const card = (p) => h('button.card', { onclick: () => open(p.key) }, img(p, 120), h('b', {}, p.name), h('strong', {}, sum(p.price)),
    h('small', {}, p.stores > 1 ? p.stores + t(' ta do‘kon', ' магазина') : t('1 do‘kon', '1 магазин')), p.diff ? h('em', {}, t('foyda ', 'выгода ') + num(p.diff)) : false);
  const chip = (text, on, click) => h('button.chip' + (on ? '.is-on' : ''), { onclick: click, 'aria-pressed': on ? 'true' : 'false' }, text);

  /** Fills `box` with what `load` returns, unless the person has already moved on. */
  async function fill(box, load, draw) {
    const n = ++seq;
    box.replaceChildren(loading());
    try {
      const d = await load();
      if (n === seq) box.replaceChildren(...[draw(d)].flat());
    } catch (e) {
      if (n === seq) box.replaceChildren(failed());
    }
  }

  function searchBox(box, redraw) {
    let timer;
    return h('input.search', { type: 'search', value: query, placeholder: t('Qidiruv: iPhone, televizor…', 'Поиск: iPhone, телевизор…'), 'aria-label': t('Qidiruv', 'Поиск'), oninput: (e) => {
      query = e.target.value.trim();
      clearTimeout(timer);
      timer = setTimeout(() => (query.length > 1 ? fill(box, () => get({ a: 'search', q: query }), (d) => (d.items.length ? d.items.map(row) : empty(t('Topilmadi.', 'Ничего не нашлось.')))) : redraw()), 300);
    } });
  }

  function deals() {
    const box = h('div.list');
    const load = () => fill(box, () => get({ a: 'deals', band }), (d) => (d.items.length ? d.items.map(row) : empty(t('Bu narxda farq yo‘q.', 'В этой цене разницы пока нет.'))));
    const chips = h('div.chips', {}, [['', t('Hammasi', 'Все')], ['a', t('5 mln gacha', 'до 5 млн')], ['b', '5–10 ' + t('mln', 'млн')], ['c', t('10 mln dan', 'от 10 млн')]]
      .map(([v, name]) => chip(name, band === v, () => { band = v; query = ''; render(); })));
    const follow = subs[0] ? h('div.sec', {}, watchCard(subs[0])) : false;
    view.replaceChildren(h('header.hero', {}, h('h1', {}, title || t('Hozir eng katta narx farqi', 'Где сейчас самая большая разница')), h('p', {}, t('Bitta model, do‘konlarda turli narx', 'Одна модель, разные цены в магазинах')), searchBox(box, load)),
      h('div.sec', {}, chips), follow || '', h('div.sec', {}, box));
    load();
  }

  function catalog() {
    const box = h('div.list');
    const sections = () => fill(box, () => get({ a: 'sections' }), (d) => h('div.tiles', {}, d.items.map((s) => h('button.tile', { onclick: () => { kind = s.kind; brand = ''; render(); } }, h('b', {}, s.name), h('small', {}, num(s.n) + t(' ta model', ' моделей'))))));
    const list = () => {
      let page = 0;
      const grid = h('div.grid');
      const more = h('button.btn', { hidden: true }, t('Yana', 'Ещё'));
      const brands = h('div.chips');
      const next = async () => {
        more.disabled = true;
        try {
          const d = await get({ a: 'list', kind, brand, page });
          if (!page) brands.replaceChildren(chip(t('Hammasi', 'Все'), !brand, () => { brand = ''; render(); }), ...d.brands.map((b) => chip(b, brand === b, () => { brand = b; render(); })));
          grid.append(...d.items.map(card));
          more.hidden = !d.more;
          page++;
        } catch (e) { say(t('Yuklab bo‘lmadi.', 'Не удалось загрузить.')); more.hidden = false; }
        more.disabled = false;
      };
      more.addEventListener('click', next);
      box.replaceChildren(h('button.back', { onclick: () => { kind = ''; render(); } }, t('← Bo‘limlar', '← Разделы')), brands, grid, more);
      next();
    };
    const redraw = () => { seq++; return kind ? list() : sections(); };
    view.replaceChildren(h('div.sec.top', {}, searchBox(box, redraw), box));
    redraw();
  }

  function compare() {
    if (!cmp.length) {
      view.replaceChildren(h('div.sec.top', {}, h('h1', {}, t('Solishtirish', 'Сравнение')), empty(t('Model sahifasida «Solishtirishga» tugmasini bosing.', 'Откройте модель и нажмите «В сравнение».'))));
      return;
    }
    const box = h('div');
    view.replaceChildren(h('div.sec.top', {}, h('h1', {}, t('Solishtirish', 'Сравнение')), box));
    fill(box, () => Promise.all(cmp.map((k) => get({ a: 'product', key: k }).catch(() => null))), (all) => {
      const list = all.filter(Boolean);
      const labels = [...new Set(list.flatMap((p) => p.specs.map((s) => s[0])))];
      const line = (name, cell) => h('tr', {}, h('th', { scope: 'row' }, name), list.map((p) => h('td', {}, cell(p))));
      return h('div.scroll', {}, h('table', {},
        h('tr', {}, h('th'), list.map((p) => h('td', {}, img(p, 88), h('button.link', { onclick: () => open(p.key) }, p.name),
          h('button.link.dim', { onclick: () => { cmp = cmp.filter((k) => k !== p.key); saved('cmp', cmp); render(); } }, t('olib tashlash', 'убрать'))))),
        line(t('Eng arzon', 'Минимум'), (p) => h('strong', {}, sum(p.price))),
        line(t('Do‘konlar', 'Магазинов'), (p) => String(p.stores)),
        labels.map((l) => line(l, (p) => p.specs.find((s) => s[0] === l)?.[1] ?? '·'))));
    });
  }

  function watchCard(s) {
    return h('div.watch', {}, h('button.link', { onclick: () => open(s.key) }, t('Kuzatyapsiz: ', 'Вы следите: ') + s.name),
      h('p', {}, s.target ? t('Narx ' + sum(s.target) + ' bo‘lsa yozamiz', 'Напишем в чат, когда будет ' + sum(s.target)) : t('Narx tushsa yozamiz', 'Напишем, если подешевеет')),
      s.target ? h('div.bar', { role: 'progressbar', 'aria-valuemin': 0, 'aria-valuemax': 100, 'aria-valuenow': s.progress }, h('i', { style: 'width:' + Math.max(3, s.progress) + '%' })) : false,
      h('small', {}, t('hozir ', 'сейчас ') + num(s.price) + (s.target ? t(', qoldi ', ', осталось ') + num(Math.max(0, s.price - s.target)) : '')));
  }

  function watch() {
    const box = h('div.list');
    view.replaceChildren(h('div.sec.top', {}, h('h1', {}, t('Kuzatayotganlarim', 'Слежу за ценой')), box));
    if (!tg.initData) { box.replaceChildren(empty(t('Kuzatuv Telegram ichida ishlaydi.', 'Подписки работают внутри Telegram.'))); return; }
    fill(box, () => post({ act: 'list' }), () => (subs.length
      ? subs.map((s) => h('div.sub', {}, watchCard(s), h('button.link.dim', { onclick: async () => { await post({ act: 'unwatch', key: s.key }).catch(() => {}); render(); } }, t('to‘xtatish', 'не следить'))))
      : empty(t('Hozircha hech narsa yo‘q. Model sahifasida «Narxni kuzatish» tugmasini bosing.', 'Пока пусто. Откройте модель и нажмите «Следить за ценой».'))));
  }

  async function follow(key, target) {
    if (!tg.initData) { say(t('Kuzatuv Telegram ichida ishlaydi.', 'Подписки работают внутри Telegram.')); return; }
    // Opened from the profile the bot may not be allowed to write yet.
    if (tg.requestWriteAccess && !tg.initDataUnsafe?.user?.allows_write_to_pm) await new Promise((done) => tg.requestWriteAccess(done));
    try {
      await post({ act: 'watch', key, target });
      haptic('success');
      render();
    } catch (e) {
      haptic('error');
      say(e.message === 'target' ? t('Hozirgi narxdan past summani yozing.', 'Напишите сумму ниже текущей цены.')
        : e.message === 'limit' ? t('Ko‘pi bilan 50 ta model.', 'Не больше 50 моделей.') : t('Saqlanmadi. Botni qayta oching.', 'Не сохранилось. Откройте бота заново.'));
    }
  }

  function product() {
    const box = h('div');
    view.replaceChildren(h('div.sec.top', {}, tg.initData ? false : h('button.back', { onclick: back }, t('← Orqaga', '← Назад')) || '', box));
    fill(box, async () => {
      if (tg.initData) await post({ act: 'list' }).catch(() => {});
      return get({ a: 'product', key: openKey });
    }, (p) => {
      const best = p.offers[0];
      const sub = subs.find((s) => s.key === p.key);
      const input = h('input.search', { type: 'text', inputmode: 'numeric', placeholder: num(Math.round(p.price * 0.9 / 10000) * 10000), 'aria-label': t('Kutilayotgan narx', 'Желаемая цена'), oninput: (e) => { const d = e.target.value.replace(/\D/g, ''); e.target.value = d ? num(d) : ''; } });
      const inCmp = cmp.includes(p.key);
      return [
        h('div.photo', {}, img(p, 220)),
        h('h1', {}, p.name),
        h('p.best', {}, sum(p.price)),
        p.diff ? h('p.gain', {}, t('Eng qimmatidan ' + sum(p.diff) + ' arzon', 'Дешевле самой дорогой на ' + sum(p.diff))) : false,
        h('div.offers', {}, p.offers.map((o, i) => h('button.offer' + (i === 0 && o.avail ? '.is-best' : ''), { onclick: () => (tg.openLink ? tg.openLink(o.url) : window.open(o.url, '_blank', 'noopener')) },
          o.logo ? h('img.slogo', { src: o.logo, alt: '', width: 32, height: 32 }) : false,
          h('span', {}, h('b', {}, o.store), h('small', {}, (o.avail ? '' : t('sotuvda yo‘q · ', 'нет в наличии · ')) + o.seen)),
          h('span', {}, h('b', {}, sum(o.price)), h('small', {}, i === 0 ? t('eng arzon', 'минимум') : '+' + num(o.price - best.price))), h('i', { 'aria-hidden': 'true' }, '↗')))),
        h('button.btn.btn--main', { onclick: async () => { if (sub) { await post({ act: 'unwatch', key: p.key }).catch(() => {}); render(); } else follow(p.key, 0); } },
          sub ? t('🔕 Kuzatishni to‘xtatish', '🔕 Не следить') : t('🔔 Narxni kuzatish', '🔔 Следить за ценой')),
        sub ? watchCard(sub) : false,
        h('form.own', { onsubmit: (e) => { e.preventDefault(); const v = Number(input.value.replace(/\D/g, '')); if (v) follow(p.key, v); } }, input, h('button.btn', {}, t('Shu narxda yozing', 'Ждать эту цену'))),
        h('button.btn', { onclick: () => { cmp = inCmp ? cmp.filter((k) => k !== p.key) : [...cmp, p.key].slice(-3); saved('cmp', cmp); render(); } }, inCmp ? t('✓ Solishtirishda', '✓ В сравнении') : t('⚖️ Solishtirishga', '⚖️ В сравнение')),
        p.specs.length ? h('dl', {}, p.specs.map(([k, v]) => [h('dt', {}, k), h('dd', {}, v)])) : false,
      ].filter(Boolean);
    });
  }

  function open(key) { openKey = key; render(); window.scrollTo(0, 0); }
  function back() { openKey = ''; render(); }

  function render() {
    seq++;
    nav.replaceChildren(...[['deals', '🔥', t('Foydali', 'Выгодно')], ['catalog', '🗂', t('Katalog', 'Каталог')], ['compare', '⚖️', t('Solishtirish', 'Сравнить')], ['watch', '🔔', t('Kuzatuv', 'Слежу')]]
      .map(([id, icon, name]) => h('button' + (!openKey && tab === id ? '.is-on' : ''), { 'aria-current': !openKey && tab === id ? 'page' : false, onclick: () => { tab = id; openKey = ''; query = ''; render(); window.scrollTo(0, 0); } },
        h('span', { 'aria-hidden': 'true' }, icon), name + (id === 'compare' && cmp.length ? ' ' + cmp.length : ''))));
    if (openKey) { tg.BackButton?.show(); product(); return; }
    tg.BackButton?.hide();
    ({ deals, catalog, compare, watch })[tab]();
  }

  document.documentElement.lang = lang;
  const theme = () => { document.documentElement.dataset.theme = tg.colorScheme === 'dark' ? 'dark' : 'light'; };
  theme();
  tg.onEvent?.('themeChanged', theme);
  tg.BackButton?.onClick(back);
  tg.ready?.();
  tg.expand?.();
  render();
  if (tg.initData) post({ act: 'open' }).then(() => { if (!openKey && tab === 'deals' && !query && subs.length) render(); }).catch(() => {});
})();
