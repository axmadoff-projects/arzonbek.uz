<?php /** Model card. @var array $mc */ use App\Url; ?>
<li class="card">
  <a class="card-link" href="<?= e(Url::model($L->code, $mc)) ?>">
    <span class="card-img"><?php if (!empty($mc['image_url'])): ?><img src="<?= e($mc['image_url']) ?>" alt="" loading="lazy" decoding="async" width="160" height="160" referrerpolicy="no-referrer"><?php else: require ROOT . '/app/templates/_mark.php'; endif; ?></span>
    <span class="card-name"><?= e($mc['name']) ?></span>
  </a>
  <span class="card-foot">
    <?php $tagPrice = (int) $mc['min_price']; $tagSize = 's'; $tagNote = null; require ROOT . '/app/templates/_tag.php'; ?>
    <span class="card-meta"><?= e($L->t('in_stores', ['n' => $L->count('stores', (int) $mc['stores_count']), 'k' => (int) $mc['stores_count']])) ?></span>
  </span>
  <?php if (!empty($cardExtra)) { echo $cardExtra($mc); } ?>
</li>
