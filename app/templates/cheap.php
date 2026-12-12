<?php use App\Url; ?>
<h1 class="page-h1"><?= e($h1) ?></h1>
<?php if ($drops): ?>
<section class="block">
  <h2><?= e($L->t('drops_h')) ?></h2>
  <p class="muted"><?= e($L->t('drops_lead')) ?></p>
  <ul class="grid"><?php $cardExtra = fn ($mc) => '<span class="card-drop">−' . e($L->price((int) $mc['drop_sum'])) . '</span>'; foreach ($drops as $mc) { require ROOT . '/app/templates/_card.php'; } $cardExtra = null; ?></ul>
</section>
<?php endif; ?>
<?php if ($savings): ?>
<section class="block">
  <h2><?= e($L->t('savings_h')) ?></h2>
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
<?php if ($budget): ?>
<section class="block">
  <h2><?= e($L->t('cheap_budget')) ?></h2>
  <ul class="grid"><?php foreach ($budget as $mc) { require ROOT . '/app/templates/_card.php'; } ?></ul>
</section>
<?php endif; ?>
<?php require ROOT . '/app/templates/_bot.php'; ?>
<?php if (!empty($seo['body'])): ?><section class="block prose"><?= $seo['body'] ?></section><?php endif; ?>
