/* Arzonbek placeholder: the demo card "types" a product, checks stores one by one, then sorts and highlights the cheapest. */
(function () {
  'use strict';
  var AB = window.AB;
  var list = document.getElementById('demo-list');
  if (!AB || !list) return;
  if (window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches) return; // keep the static sorted state

  var T = AB.T, demo = AB.demo;
  var input = document.getElementById('q');
  var search = input && input.parentNode;
  var title = document.getElementById('demo-product');
  var save = document.getElementById('demo-save');
  var saveBox = save.closest('.demo__save');
  var NBSP = ' ';
  var fmt = function (n) { return String(Math.round(n)).replace(/\B(?=(\d{3})+(?!\d))/g, NBSP); };
  var letter = function (i) { return String.fromCharCode(65 + i); };
  var wait = function (ms) { return new Promise(function (r) { setTimeout(r, ms); }); };
  var esc = function (s) { return String(s).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); };

  function rowHtml(i) {
    return '<span class="row__av row__av--' + i + '" aria-hidden="true">' + letter(i) + '</span>' +
      '<span class="row__name">' + esc(T.store) + ' ' + letter(i) + '<small>' + esc(T.checking) + '</small></span>' +
      '<span class="row__price">—' + NBSP + '—' + NBSP + '— <small>' + esc(T.sum) + '</small></span>';
  }

  function countUp(el, to, ms) {
    var t0 = performance.now();
    return new Promise(function (done) {
      (function step(t) {
        var k = Math.min(1, (t - t0) / ms), e = 1 - Math.pow(1 - k, 3);
        el.textContent = fmt(to * e);
        if (k < 1) requestAnimationFrame(step); else done();
      })(t0);
    });
  }

  function flipSort(rows) {
    var first = rows.map(function (r) { return r.getBoundingClientRect().top; });
    var sorted = rows.slice().sort(function (a, b) { return a._p - b._p; });
    sorted.forEach(function (r) { list.appendChild(r); });
    rows.forEach(function (r, k) {
      var dy = first[k] - r.getBoundingClientRect().top;
      if (!dy) return;
      r.style.transition = 'none';
      r.style.transform = 'translateY(' + dy + 'px)';
    });
    list.offsetHeight; // reflow
    rows.forEach(function (r) {
      r.style.transition = 'transform .6s cubic-bezier(.2,.8,.2,1), background .3s, border-color .3s';
      r.style.transform = '';
    });
    return sorted;
  }

  async function typeName(name) {
    search.classList.add('is-typing');
    input.value = '';
    for (var k = 1; k <= name.length; k++) { input.value = name.slice(0, k); await wait(45); }
    search.classList.remove('is-typing');
  }

  async function run(idx) {
    var item = demo[idx], name = item[0], prices = item[1];
    title.textContent = '';
    saveBox.classList.add('is-wait');
    list.innerHTML = '';
    var rows = prices.map(function (p, i) {
      var li = document.createElement('li');
      li.className = 'row is-checking';
      li.innerHTML = rowHtml(i);
      li._p = p;
      list.appendChild(li);
      return li;
    });
    await typeName(name);
    title.textContent = name;
    for (var i = 0; i < rows.length; i++) {
      await wait(320);
      var r = rows[i];
      r.classList.remove('is-checking');
      r.querySelector('small').textContent = T.instock;
      r.querySelector('.row__price').innerHTML = fmt(r._p) + ' <small>' + esc(T.sum) + '</small>';
    }
    await wait(450);
    var sorted = flipSort(rows);
    await wait(500);
    sorted[0].classList.add('is-best');
    sorted[0].querySelector('small').textContent = T.best;
    saveBox.classList.remove('is-wait');
    await countUp(save, Math.max.apply(null, prices) - Math.min.apply(null, prices), 800);
    await wait(3800);
  }

  async function loop() {
    // Start from the second product: the first one is already shown by the server.
    await wait(2500);
    for (var k = 1; ; k = (k + 1) % demo.length) {
      if (document.hidden) { await wait(1000); k = (k - 1 + demo.length) % demo.length; continue; }
      await run(k);
    }
  }
  loop();
})();
