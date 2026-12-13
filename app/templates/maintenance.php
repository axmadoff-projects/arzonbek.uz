<?php
/** Stand-alone "work in progress" page shown while the site is closed. No site chrome, no links. */
$uz = $L->code === 'uz';
$t = [
    'uz' => ['h' => 'Saytda texnik ishlar olib borilmoqda', 'p' => 'Arzonbekni yangilayapmiz. Tez orada qaytamiz.'],
    'ru' => ['h' => 'На сайте ведутся работы', 'p' => 'Мы обновляем Arzonbek. Скоро вернёмся.'],
];
$main = $t[$L->code] ?? $t['uz'];
$alt = $uz ? $t['ru'] : $t['uz'];
?><!doctype html>
<html lang="<?= e($L->code) ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?= e($main['h']) ?> | Arzonbek</title>
<link rel="icon" href="/assets/img/favicon.svg" type="image/svg+xml">
<style>
@font-face{font-family:Unbounded;font-weight:500 700;font-display:swap;src:url(/assets/fonts/unbounded-latin.woff2) format("woff2");unicode-range:U+0000-00FF,U+2018-201E,U+02BB}
@font-face{font-family:Unbounded;font-weight:500 700;font-display:swap;src:url(/assets/fonts/unbounded-cyrillic.woff2) format("woff2");unicode-range:U+0400-045F,U+0490-0491}
@font-face{font-family:Onest;font-weight:400 600;font-display:swap;src:url(/assets/fonts/onest-latin.woff2) format("woff2");unicode-range:U+0000-00FF,U+2018-201E,U+02BB}
@font-face{font-family:Onest;font-weight:400 600;font-display:swap;src:url(/assets/fonts/onest-cyrillic.woff2) format("woff2");unicode-range:U+0400-045F,U+0490-0491}
:root{--ink:#1c2140;--bg:#eef3f2;--tag:#ffc93c;--deal:#0b7a55;--line:#c9d6d3}
*{box-sizing:border-box;margin:0}
html,body{height:100%}
body{min-height:100%;display:grid;place-items:center;background:var(--bg);color:var(--ink);font:400 17px/1.55 Onest,system-ui,sans-serif;overflow:hidden;
  background-image:radial-gradient(var(--line) 1px,transparent 1px);background-size:22px 22px}
main{position:relative;width:min(560px,100% - 40px);text-align:center;padding:24px 0}
.stage{position:relative;height:250px;margin:0 auto 28px;width:260px}
.nail{position:absolute;left:50%;top:6px;width:12px;height:12px;margin-left:-6px;border-radius:50%;background:var(--ink);box-shadow:0 2px 0 rgba(28,33,64,.25)}
.swing{position:absolute;left:50%;top:12px;width:0;height:0;transform-origin:0 0;animation:swing 3.6s ease-in-out infinite}
.string{position:absolute;left:-1px;top:0;width:2px;height:62px;background:var(--ink)}
.tag{position:absolute;left:-104px;top:58px;width:208px;height:132px;background:var(--tag);color:var(--ink);
  clip-path:polygon(22% 0,78% 0,100% 22%,100% 100%,0 100%,0 22%);border-radius:6px;
  display:flex;flex-direction:column;align-items:center;justify-content:center;gap:4px;filter:drop-shadow(0 14px 18px rgba(28,33,64,.18))}
.tag::before{content:"";position:absolute;top:13px;left:50%;width:14px;height:14px;margin-left:-7px;border-radius:50%;background:var(--bg);box-shadow:inset 0 0 0 3px rgba(28,33,64,.15)}
.price{font:700 30px/1 Unbounded,system-ui,sans-serif;letter-spacing:-.02em;font-variant-numeric:tabular-nums;margin-top:18px;white-space:nowrap}
.cur{font-size:13px;font-weight:600;opacity:.7}
.shadow{position:absolute;left:50%;bottom:0;width:150px;height:14px;margin-left:-75px;border-radius:50%;background:rgba(28,33,64,.12);animation:shadow 3.6s ease-in-out infinite}
@keyframes swing{0%,100%{transform:rotate(9deg)}50%{transform:rotate(-9deg)}}
@keyframes shadow{0%,100%{transform:translateX(-14px) scaleX(.9)}50%{transform:translateX(14px) scaleX(.9)}25%,75%{transform:translateX(0) scaleX(1)}}
h1{font:600 clamp(22px,4.6vw,32px)/1.2 Unbounded,system-ui,sans-serif;letter-spacing:-.01em;text-wrap:balance}
p{margin-top:12px;color:#4a5170}
.bar{position:relative;width:180px;height:4px;margin:26px auto 0;border-radius:4px;background:var(--line);overflow:hidden}
.bar::after{content:"";position:absolute;inset:0;width:40%;border-radius:4px;background:var(--deal);animation:load 1.8s ease-in-out infinite}
@keyframes load{0%{transform:translateX(-100%)}100%{transform:translateX(250%)}}
.alt{margin-top:34px;padding-top:18px;border-top:1px solid var(--line);font-size:15px;color:#5c6380}
.alt b{display:block;font-weight:600;color:var(--ink)}
@media (prefers-reduced-motion:reduce){.swing,.shadow,.bar::after{animation:none}.swing{transform:rotate(4deg)}}
</style>
</head>
<body>
<main>
  <div class="stage" aria-hidden="true">
    <span class="nail"></span>
    <div class="swing"><span class="string"></span>
      <div class="tag"><span class="price" id="p">2 490 000</span><span class="cur"><?= $uz ? 'so‘m' : 'сум' ?></span></div>
    </div>
    <span class="shadow"></span>
  </div>
  <h1><?= e($main['h']) ?></h1>
  <p><?= e($main['p']) ?></p>
  <div class="bar" role="progressbar" aria-label="<?= e($main['h']) ?>"></div>
  <div class="alt" lang="<?= $uz ? 'ru' : 'uz' ?>"><b><?= e($alt['h']) ?></b><?= e($alt['p']) ?></div>
</main>
<script>
(function () {
  if (matchMedia('(prefers-reduced-motion: reduce)').matches) return;
  var el = document.getElementById('p'), cur = 2490000;
  function fmt(n) { return String(n).replace(/\B(?=(\d{3})+(?!\d))/g, ' '); }
  // The price keeps "searching" for a cheaper store: it rolls to a new value, mostly downwards.
  function roll() {
    var target = Math.round((cur * (0.9 + Math.random() * 0.14)) / 1000) * 1000;
    if (target < 1200000 || target > 4900000) target = 2490000;
    var from = cur, t0 = performance.now(), d = 900;
    (function step(t) {
      var k = Math.min(1, (t - t0) / d), e = 1 - Math.pow(1 - k, 3);
      el.textContent = fmt(Math.round((from + (target - from) * e) / 1000) * 1000);
      if (k < 1) requestAnimationFrame(step); else cur = target;
    })(t0);
  }
  setInterval(roll, 2600);
})();
</script>
</body>
</html>
