<h1 class="page-h1"><?= e($h1) ?></h1>
<?php if ($models): ?>
<ul class="grid"><?php foreach ($models as $mc) { require ROOT . '/app/templates/_card.php'; } ?></ul>
<?php else: ?>
<p class="empty"><?= e($L->t('search_empty')) ?></p>
<?php endif; ?>
