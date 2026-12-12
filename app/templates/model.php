<?php
use App\Url;
$go = static fn (array $o) => '/go/' . (int) $o['id'] . '/';
$colors = array_values(array_unique(array_filter(array_column($live, 'color'))));
?>
<article class="model">
  <h1 class="page-h1"><?= e($h1) ?></h1>
  <div class="model-top">
    <div class="model-img"><?php if (!empty($m['image_url'])): ?><img src="<?= e($m['image_url']) ?>" alt="<?= e($m['name']) ?>" width="320" height="320" referrerpolicy="no-referrer"><?php else: require ROOT . '/app/templates/_mark.php'; endif; ?></div>
    <div class="model-best">
      <?php if ($best): ?>
      <p class="muted"><?= e($L->t('best_price')) ?></p>
      <?php $tagPrice = (int) $best['price']; $tagSize = 'xl'; $tagNote = $L->t('at_store', ['store' => $best['store']]); require ROOT . '/app/templates/_tag.php'; ?>
      <p><a class="btn" href="<?= e($go($best)) ?>" rel="nofollow noopener" target="_blank"><?= e($L->t('go_store')) ?>: <?= e($best['store']) ?></a></p>
      <p class="muted small"><?= e($L->t('checked', ['t' => date('H:i, d.m.Y', strtotime($best['last_seen']))])) ?></p>
      <?php else: ?>
      <p class="empty"><?= e($L->t('model_none')) ?></p>
      <?php endif; ?>
      <?php if ($colors): ?><p class="small"><?= e($L->t('colors')) ?>: <?= e(implode(', ', array_map(fn ($c) => $L->t('color_' . $c), $colors))) ?></p><?php endif; ?>
      <?php if ($siblings): ?>
      <p class="small muted"><?= e($L->t('siblings_h')) ?></p>
      <nav class="chips">
        <?php foreach ($siblings as $s): ?><a class="chip" href="<?= e(Url::model($L->code, $s + $cat)) ?>"><?= e(($s['ram_gb'] ? $s['ram_gb'] . '/' : '') . ($s['storage_gb'] >= 1024 ? ($s['storage_gb'] / 1024) . 'TB' : $s['storage_gb'] . 'GB')) ?> <span><?= e($L->t('from', ['sum' => $L->price((int) $s['min_price'])])) ?></span></a><?php endforeach; ?>
      </nav>
      <?php endif; ?>
    </div>
  </div>

  <?php if ($offers): ?>
  <section class="block">
    <h2><?= e($L->t('offers_h')) ?></h2>
    <table class="offers">
      <thead><tr><th scope="col"><?= e($L->t('th_store')) ?></th><th scope="col"><?= e($L->t('th_variant')) ?></th><th scope="col" class="num"><?= e($L->t('th_price')) ?></th><th scope="col"><span class="sr"><?= e($L->t('go')) ?></span></th></tr></thead>
      <tbody>
      <?php foreach ($offers as $i => $o): $in = (int) $o['in_stock'] === 1; ?>
        <tr class="<?= !$in ? 'off' : ($o === $best ? 'best' : '') ?>">
          <td><strong><?= e($o['store']) ?></strong></td>
          <td><?= e($o['color'] ? $L->t('color_' . $o['color']) : '—') ?><?php if ($o['sim']): ?> <span class="pill"><?= e($L->t('sim_' . $o['sim'])) ?></span><?php endif; ?></td>
          <td class="num"><?= $in ? e($L->price((int) $o['price'])) : '<span class="muted">' . e($L->t('out_of_stock')) . '</span>' ?></td>
          <td class="go"><?php if ($in): ?><a class="btn btn-small<?= $o === $best ? '' : ' btn-ghost' ?>" href="<?= e($go($o)) ?>" rel="nofollow noopener" target="_blank"><?= e($L->t('go')) ?></a><?php endif; ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </section>
  <?php endif; ?>

  <?php if ($ad): ?><div class="ad"><?= $ad ?></div><?php endif; ?>

  <section class="block two">
    <div>
      <h2><?= e($L->t('chart_h')) ?></h2>
      <?php $svg = App\Chart::svg($chart, $L); echo $svg !== '' ? $svg : '<p class="muted">' . e($L->t('chart_empty')) . '</p>'; ?>
    </div>
    <?php if ($facts): ?>
    <div>
      <h2><?= e($L->t('facts_h')) ?></h2>
      <ul class="facts"><?php foreach ($facts as $f): ?><li><?= e($f) ?></li><?php endforeach; ?></ul>
    </div>
    <?php endif; ?>
  </section>

  <?php $botStart = 'm' . (int) $m['id']; require ROOT . '/app/templates/_bot.php'; ?>
  <?php if (!empty($seo['body'])): ?><section class="block prose"><?= $seo['body'] ?></section><?php endif; ?>
</article>
