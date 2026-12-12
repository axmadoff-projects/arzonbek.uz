<?php use App\Url; $botStart ??= ''; ?>
<aside class="bot">
  <div>
    <h2><?= e($L->t('subscribe_h')) ?></h2>
    <p><?= e($L->t('subscribe_p')) ?></p>
  </div>
  <a class="btn btn-bot" href="<?= e(Url::bot($botStart)) ?>" rel="noopener"><?= e($L->t('subscribe_btn')) ?></a>
</aside>
