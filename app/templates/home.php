<?php use App\Url; ?>
<section class="hero">
  <div class="hero-text">
    <h1><?= e($L->t('home_h1')) ?></h1>
    <p class="lead"><?= e($L->t('home_lead', ['models' => $L->count('models', $totals['models']), 'stores' => $L->count('stores', $totals['stores'])])) ?></p>
    <form class="big-search" action="<?= e(Url::search($L->code)) ?>" method="get" role="search">
      <input type="search" name="q" placeholder="<?= e($L->t('search_ph')) ?>" aria-label="<?= e($L->t('search_ph')) ?>" autocomplete="off">
      <button type="submit"><?= e($L->t('search_btn')) ?></button>
    </form>
    <?php if ($totals['updated']): ?><p class="muted small"><?= e($L->t('updated', ['t' => date('H:i, d.m', strtotime($totals['updated']))])) ?></p><?php endif; ?>
  </div>
  <?php if ($savings): ?>
  <ul class="hero-tags" aria-label="<?= e($L->t('savings_h')) ?>">
    <?php foreach (array_slice($savings, 0, 3) as $i => $s): ?>
    <li class="hero-tag hero-tag-<?= $i ?>">
      <a href="<?= e(Url::model($L->code, $s)) ?>"><span class="hero-tag-name"><?= e($s['name']) ?></span></a>
      <?php $tagPrice = (int) $s['min_price']; $tagSize = 'l'; $tagNote = $L->t('save_upto', ['sum' => $L->price((int) $s['saving'])]); require ROOT . '/app/templates/_tag.php'; ?>
    </li>
    <?php endforeach; ?>
  </ul>
  <?php endif; ?>
</section>

<?php if ($brands): ?>
<nav class="chips" aria-label="<?= e($L->t('brands_h')) ?>">
  <?php foreach ($brands as $b): ?><a class="chip" href="<?= e(Url::brand($L->code, $b['slug'])) ?>"><?= e($b['name']) ?> <span><?= (int) $b['models'] ?></span></a><?php endforeach; ?>
</nav>
<?php endif; ?>

<?php if ($savings): ?>
<section class="block">
  <h2><?= e($L->t('savings_h')) ?></h2>
  <p class="muted"><?= e($L->t('savings_lead')) ?></p>
  <ol class="rows">
    <?php foreach ($savings as $s): ?>
    <li class="row">
      <a class="row-name" href="<?= e(Url::model($L->code, $s)) ?>"><?= e($s['name']) ?></a>
      <span class="row-range"><?= e($L->price((int) $s['min_price'])) ?> <span class="muted">…</span> <s><?= e($L->price((int) $s['max_price'])) ?></s></span>
      <span class="row-save"><?= e($L->t('save_upto', ['sum' => $L->price((int) $s['saving'])])) ?></span>
    </li>
    <?php endforeach; ?>
  </ol>
</section>
<?php endif; ?>

<?php if ($drops): ?>
<section class="block">
  <h2><?= e($L->t('drops_h')) ?></h2>
  <p class="muted"><?= e($L->t('drops_lead')) ?></p>
  <ul class="grid">
    <?php $cardExtra = fn ($mc) => '<span class="card-drop">−' . e($L->price((int) $mc['drop_sum'])) . '</span>'; foreach ($drops as $mc) { require ROOT . '/app/templates/_card.php'; } $cardExtra = null; ?>
  </ul>
</section>
<?php endif; ?>

<section class="block">
  <h2><?= e($L->t('popular_h')) ?></h2>
  <?php if ($popular): ?>
  <ul class="grid"><?php foreach ($popular as $mc) { require ROOT . '/app/templates/_card.php'; } ?></ul>
  <?php foreach ($cats as $c): ?><p><a class="btn btn-ghost" href="<?= e(Url::category($L->code, $c)) ?>"><?= e($L->t('all_models')) ?></a></p><?php endforeach; ?>
  <?php else: ?>
  <p class="muted"><?= e($L->t('soon_lead')) ?></p>
  <?php endif; ?>
</section>

<?php require ROOT . '/app/templates/_bot.php'; ?>
<?php if (!empty($seo['body'])): ?><section class="block prose"><?= $seo['body'] ?></section><?php endif; ?>
