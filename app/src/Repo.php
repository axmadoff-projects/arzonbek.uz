<?php
declare(strict_types=1);

namespace App;

use PDO;

/** Read queries for the public pages. A model is "live" when at least one store sells it now. */
final class Repo
{
    public function __construct(private PDO $db)
    {
    }

    /** @return list<array<string,mixed>> */
    public function categories(): array
    {
        return $this->db->query('SELECT c.*, (SELECT COUNT(*) FROM models m WHERE m.category_id = c.id AND m.offers_count > 0) live FROM categories c WHERE c.enabled = 1 ORDER BY c.sort')->fetchAll();
    }

    public function categoryBySlug(string $lang, string $slug): ?array
    {
        $col = $lang === 'ru' ? 'slug_ru' : 'slug_uz';
        return $this->one("SELECT * FROM categories WHERE $col = ? AND enabled = 1", [$slug]);
    }

    public function categoryById(int $id): ?array
    {
        return $this->one('SELECT * FROM categories WHERE id = ?', [$id]);
    }

    /** Brands with live models, most models first. @return list<array<string,mixed>> */
    public function brands(?int $categoryId = null): array
    {
        $where = $categoryId ? 'AND m.category_id = ' . (int) $categoryId : '';
        return $this->db->query("SELECT b.id, b.slug, b.name, COUNT(*) models, MIN(m.min_price) min_price
            FROM brands b JOIN models m ON m.brand_id = b.id AND m.offers_count > 0 $where
            GROUP BY b.id ORDER BY models DESC, b.name")->fetchAll();
    }

    public function brandBySlug(string $slug): ?array
    {
        return $this->one('SELECT * FROM brands WHERE slug = ?', [$slug]);
    }

    /**
     * @param array{category?:int, brand?:int, storage?:int, q?:string, sort?:string} $f
     * @return list<array<string,mixed>>
     */
    public function models(array $f, int $limit = 48, int $offset = 0): array
    {
        [$where, $args] = $this->modelWhere($f);
        $order = match ($f['sort'] ?? '') {
            'cheap' => 'm.min_price ASC',
            'expensive' => 'm.min_price DESC',
            'stores' => 'm.stores_count DESC, m.min_price ASC',
            default => 'm.stores_count DESC, m.offers_count DESC, m.min_price DESC',
        };
        $st = $this->db->prepare("SELECT m.*, b.name brand, b.slug brand_slug, c.slug_uz, c.slug_ru
            FROM models m JOIN brands b ON b.id = m.brand_id JOIN categories c ON c.id = m.category_id
            WHERE $where ORDER BY $order, m.id LIMIT " . (int) $limit . ' OFFSET ' . (int) $offset);
        $st->execute($args);
        return $st->fetchAll();
    }

    /** @param array<string,mixed> $f */
    public function countModels(array $f): int
    {
        [$where, $args] = $this->modelWhere($f);
        $st = $this->db->prepare("SELECT COUNT(*) FROM models m WHERE $where");
        $st->execute($args);
        return (int) $st->fetchColumn();
    }

    /** Storage sizes present among live models, for the filter. @return list<int> */
    public function storages(array $f): array
    {
        unset($f['storage']);
        [$where, $args] = $this->modelWhere($f);
        $st = $this->db->prepare("SELECT DISTINCT m.storage_gb FROM models m WHERE $where AND m.storage_gb IS NOT NULL ORDER BY m.storage_gb");
        $st->execute($args);
        return array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
    }

    /** @return array{string, list<mixed>} */
    private function modelWhere(array $f): array
    {
        $w = ['m.offers_count > 0'];
        $a = [];
        foreach (['category' => 'm.category_id', 'brand' => 'm.brand_id', 'storage' => 'm.storage_gb'] as $k => $col) {
            if (!empty($f[$k])) {
                $w[] = "$col = ?";
                $a[] = (int) $f[$k];
            }
        }
        if (($f['q'] ?? '') !== '') {
            foreach (preg_split('~\s+~u', mb_strtolower(trim($f['q']))) ?: [] as $word) {
                $w[] = 'LOWER(m.name) LIKE ?';
                $a[] = '%' . addcslashes($word, '%_\\') . '%';
            }
        }
        return [implode(' AND ', $w), $a];
    }

    public function modelBySlug(string $slug): ?array
    {
        return $this->one('SELECT m.*, b.name brand, b.slug brand_slug FROM models m JOIN brands b ON b.id = m.brand_id WHERE m.slug = ?', [$slug]);
    }

    /** Offers of a model, in stock and cheapest first. @return list<array<string,mixed>> */
    public function offers(int $modelId): array
    {
        $st = $this->db->prepare("SELECT o.id, o.title, o.price, o.old_price, o.in_stock, o.color, o.sim, o.last_seen, s.name store, s.slug store_slug
            FROM offers o JOIN stores s ON s.id = o.store_id AND s.enabled = 1
            WHERE o.model_id = ? AND o.match_status IN ('auto','manual') AND o.price IS NOT NULL
            ORDER BY o.in_stock DESC, o.price ASC");
        $st->execute([$modelId]);
        return $st->fetchAll();
    }

    /** @return list<array{day:string, min_price:int}> */
    public function chart(int $modelId, int $days = 90): array
    {
        $st = $this->db->prepare('SELECT day, min_price FROM model_price_daily WHERE model_id = ? AND day >= ? ORDER BY day');
        $st->execute([$modelId, date('Y-m-d', strtotime("-$days days"))]);
        return array_map(static fn ($r) => ['day' => $r['day'], 'min_price' => (int) $r['min_price']], $st->fetchAll());
    }

    /** Other storage / RAM versions of the same phone. @return list<array<string,mixed>> */
    public function siblings(array $model): array
    {
        $st = $this->db->prepare('SELECT m.slug, m.name, m.storage_gb, m.ram_gb, m.min_price, m.offers_count FROM models m
            WHERE m.family = ? AND m.id <> ? AND m.offers_count > 0 ORDER BY m.storage_gb, m.ram_gb');
        $st->execute([$model['family'], $model['id']]);
        return $st->fetchAll();
    }

    /** Models where stores disagree most: the saving from choosing the right store. @return list<array<string,mixed>> */
    public function biggestSavings(int $limit = 8): array
    {
        return $this->db->query("SELECT m.*, b.name brand, c.slug_uz, c.slug_ru, (m.max_price - m.min_price) saving
            FROM models m JOIN brands b ON b.id = m.brand_id JOIN categories c ON c.id = m.category_id
            WHERE m.stores_count >= 2 AND m.max_price > m.min_price
            ORDER BY (m.max_price - m.min_price) / m.max_price DESC LIMIT " . (int) $limit)->fetchAll();
    }

    /** Models whose lowest price fell compared with $days ago. @return list<array<string,mixed>> */
    public function priceDrops(int $days = 7, int $limit = 12): array
    {
        $st = $this->db->prepare("SELECT m.*, b.name brand, c.slug_uz, c.slug_ru, p.min_price was, (p.min_price - m.min_price) drop_sum
            FROM models m JOIN brands b ON b.id = m.brand_id JOIN categories c ON c.id = m.category_id
            JOIN model_price_daily p ON p.model_id = m.id AND p.day = (SELECT MIN(day) FROM model_price_daily WHERE model_id = m.id AND day >= ?)
            WHERE m.offers_count > 0 AND p.min_price > m.min_price
            ORDER BY (p.min_price - m.min_price) / p.min_price DESC LIMIT " . (int) $limit);
        $st->execute([date('Y-m-d', strtotime("-$days days"))]);
        return $st->fetchAll();
    }

    /** @return array{models:int, offers:int, stores:int, updated:?string} */
    public function totals(): array
    {
        $r = $this->db->query("SELECT (SELECT COUNT(*) FROM models WHERE offers_count > 0) models,
            (SELECT COUNT(*) FROM offers o JOIN stores s ON s.id = o.store_id AND s.enabled = 1 WHERE o.in_stock = 1 AND o.model_id IS NOT NULL) offers,
            (SELECT COUNT(*) FROM stores WHERE enabled = 1) stores, (SELECT MAX(last_ok_at) FROM stores WHERE enabled = 1) updated")->fetch();
        return ['models' => (int) $r['models'], 'offers' => (int) $r['offers'], 'stores' => (int) $r['stores'], 'updated' => $r['updated']];
    }

    /** @return list<array<string,mixed>> */
    public function stores(): array
    {
        return $this->db->query('SELECT * FROM stores WHERE enabled = 1 ORDER BY sort')->fetchAll();
    }

    /** @return array{title:?string, description:?string, h1:?string, body:?string}|null */
    public function seo(string $key, string $lang): ?array
    {
        return $this->one('SELECT title, description, h1, body FROM seo_texts WHERE page_key = ? AND lang = ?', [$key, $lang]);
    }

    public function ad(string $slot, string $lang): string
    {
        $r = $this->one('SELECT code_uz, code_ru FROM ad_slots WHERE slot = ? AND enabled = 1', [$slot]);
        return $r ? (string) ($lang === 'ru' ? ($r['code_ru'] ?: $r['code_uz']) : ($r['code_uz'] ?: $r['code_ru'])) : '';
    }

    public function offerForRedirect(int $id): ?array
    {
        return $this->one('SELECT o.id, o.url, o.store_id FROM offers o JOIN stores s ON s.id = o.store_id AND s.enabled = 1 WHERE o.id = ?', [$id]);
    }

    /** All live models for the sitemap. @return list<array<string,mixed>> */
    public function sitemapModels(): array
    {
        return $this->db->query('SELECT m.slug, m.updated_at, c.slug_uz, c.slug_ru FROM models m JOIN categories c ON c.id = m.category_id WHERE m.offers_count > 0 ORDER BY m.id')->fetchAll();
    }

    private function one(string $sql, array $args): ?array
    {
        $st = $this->db->prepare($sql);
        $st->execute($args);
        $r = $st->fetch();
        return $r ?: null;
    }
}
