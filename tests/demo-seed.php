<?php
// Local preview data: php tests/demo-seed.php (needs storage/db.php). Never run on the server.
declare(strict_types=1);
require __DIR__ . '/../app/bootstrap.php';
$config = require ROOT . '/app/config.php';
$db = App\Db::get($config['storage']);
$db->exec('SET FOREIGN_KEY_CHECKS = 0');
foreach ($db->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $t) { $db->exec("DROP TABLE `$t`"); }
$db->exec('SET FOREIGN_KEY_CHECKS = 1');
(new App\Migrator($db, ROOT . '/migrations'))->run();
$cat = new App\Catalog($db);
$rows = [
  ['Apple iPhone 17 8/256GB Черный', 12599000, 12529000, 12749000], ['Apple iPhone 16 128GB Pink', 10990000, 11029000, 12155000],
  ['Apple iPhone 17 Pro Max 256GB Silver', 19299000, 19559000, 20799000], ['Apple iPhone Air 256GB Space Black', 12899000, 12529000, null],
  ['Samsung Galaxy A57 8/256GB Gray', 6499000, 6259000, 6390000], ['Samsung Galaxy S26 Ultra 12/256GB Black', 14290000, 13909000, 14590000],
  ['Samsung Galaxy A18 6/128GB Black', 2939000, 3009000, 2999000], ['Xiaomi Redmi Note 15 Pro 8/256GB Black', 4499000, 4339000, 4590000],
  ['Honor 600 8/256GB Black', 6690000, 6579000, null], ['Google Pixel 10a 8/128GB Obsidian', null, 7879000, 7990000],
  ['Honor X8e 6/128GB Black', 3590000, 3609000, 3499000], ['Infinix Note 60 Pro 12/256GB Black', 6390000, 6309000, null],
  ['Tecno Spark 40 Pro 8/256GB Black', 2790000, null, 2690000], ['Xiaomi Redmi Note 15 Pro Plus 5G 12/512GB Black', 5990000, 5799000, 6190000],
];
$imgs = ['https://cdn.asaxiy.uz/asaxiy-content/product/main_image/desktop/6a0459522cc3d.jpg.webp'];
for ($d = 20; $d >= 0; $d--) {
    $now = date('Y-m-d H:i:s', strtotime("-$d days 10:00"));
    foreach ([1, 2, 3] as $store) {
        $offers = [];
        foreach ($rows as $i => $r) {
            if ($r[$store] === null) continue;
            $drift = (int) round($r[$store] * (0.0025 * $d) * (($i + $store) % 3 === 0 ? 1 : 0.4) / 1000) * 1000;
            $offers[] = ['external_id' => "d$i", 'url' => 'https://example.com/p/' . $i, 'title' => $r[0], 'brand' => null, 'price' => $r[$store] + $drift, 'in_stock' => true, 'image' => null];
        }
        $cat->import($store, $offers, $now);
    }
    $cat->refresh(substr($now, 0, 10));
}
echo "demo data ready\n";
