<?php
use App\Url;
$qs = static function (array $over) use ($query): string {
    $q = array_filter(array_merge(array_intersect_key($query, array_flip(['brand', 'mem', 'sort'])), $over), static fn ($v) => $v !== null && $v !== '');
    return $q ? '?' . http_build_query($q) : '';
};
?>
<h1 class="page-h1"><?= e($h1) ?></h1>
<?php if ($brands): ?>
<nav class="chips" aria-label="<?= e($L->t('brands_h')) ?>"><?php foreach ($brands as $b): ?><a class="chip" href="<?= e(Url::brand($L->code, $b['slug'])) ?>"><?= e($b['name']) ?> <span><?= e($L->t('from', ['sum' => $L->price((int) $b['min_price'])])) ?></span></a><?php endforeach; ?></nav>
<?php endif; ?>
<form class="filters" method="get" action="<?= e($basePath) ?>">
  <?php if ($brands): ?>
  <label><span><?= e($L->t('f_brand')) ?></span>
    <select name="brand" onchange="this.form.submit()">
      <option value=""><?= e($L->t('f_all')) ?></option>
      <?php foreach ($brands as $b): ?><option value="<?= e($b['slug']) ?>"<?= ($query['brand'] ?? '') === $b['slug'] ? ' selected' : '' ?>><?= e($b['name']) ?> (<?= (int) $b['models'] ?>)</option><?php endforeach; ?>
    </select>
  </label>
  <?php endif; ?>
  <?php if ($storages): ?>
  <label><span><?= e($L->t('f_storage')) ?></span>
    <select name="mem" onchange="this.form.submit()">
      <option value=""><?= e($L->t('f_all')) ?></option>
      <?php foreach ($storages as $gb): ?><option value="<?= $gb ?>"<?= (int) ($query['mem'] ?? 0) === $gb ? ' selected' : '' ?>><?= $gb >= 1024 ? ($gb / 1024) . ' TB' : $gb . ' GB' ?></option><?php endforeach; ?>
    </select>
  </label>
  <?php endif; ?>
  <label><span><?= e($L->t('f_sort')) ?></span>
    <select name="sort" onchange="this.form.submit()">
      <option value=""><?= e($L->t('s_popular')) ?></option>
      <option value="cheap"<?= ($query['sort'] ?? '') === 'cheap' ? ' selected' : '' ?>><?= e($L->t('s_cheap')) ?></option>
      <option value="expensive"<?= ($query['sort'] ?? '') === 'expensive' ? ' selected' : '' ?>><?= e($L->t('s_expensive')) ?></option>
    </select>
  </label>
  <noscript><button class="btn" type="submit"><?= e($L->t('search_btn')) ?></button></noscript>
  <span class="muted"><?= e($L->t('found', ['n' => $L->count('models', $total)])) ?></span>
</form>

<?php if ($models): ?>
<ul class="grid"><?php foreach ($models as $mc) { require ROOT . '/app/templates/_card.php'; } ?></ul>
<?php $listAd = $repo->ad('list', $L->code); if ($listAd !== ''): ?><div class="ad"><?= $listAd ?></div><?php endif; ?>
<?php if ($pages > 1): ?>
<nav class="pager">
  <?php if ($pageNo > 1): ?><a class="btn btn-ghost" href="<?= e($basePath . $qs(['p' => $pageNo > 2 ? $pageNo - 1 : null])) ?>"><?= e($L->t('page_prev')) ?></a><?php endif; ?>
  <span class="muted"><?= $pageNo ?> / <?= $pages ?></span>
  <?php if ($pageNo < $pages): ?><a class="btn btn-ghost" href="<?= e($basePath . $qs(['p' => $pageNo + 1])) ?>"><?= e($L->t('page_next')) ?></a><?php endif; ?>
</nav>
<?php endif; ?>
<?php else: ?>
<p class="empty"><?= e($L->t('nothing')) ?> <a href="<?= e($basePath) ?>"><?= e($L->t('reset')) ?></a></p>
<?php endif; ?>
<?php if (!empty($seo['body'])): ?><section class="block prose"><?= $seo['body'] ?></section><?php endif; ?>
