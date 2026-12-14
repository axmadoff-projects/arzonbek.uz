<?php
/**
 * Preview of the "showroom" design: /preview/ and /ru/preview/. Demo data, noindex.
 * @var string $lang @var string $sub path after /preview/
 */
declare(strict_types=1);

$D = require __DIR__ . '/data.php';
require_once __DIR__ . '/parts.php';

$page = null; $slug = null;
if ($sub === '') $page = 'home';
elseif ($sub === 'telefonlar/') $page = 'category';
elseif ($sub === 'solishtirish/') $page = 'compare';
elseif (preg_match('~^p/([a-z0-9-]+)/$~', $sub, $m) && isset($D['products'][$m[1]])) { $page = 'product'; $slug = $m[1]; }

return pv_page($D, $lang, $page, $slug, $sub);
