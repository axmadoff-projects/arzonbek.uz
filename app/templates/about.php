<?php $names = implode(', ', array_column($stores, 'name')); ?>
<h1 class="page-h1"><?= e($h1) ?></h1>
<section class="prose"><?= !empty($seo['body']) ? $seo['body'] : str_replace('{stores}', e($names), $L->t('about_body')) ?></section>
