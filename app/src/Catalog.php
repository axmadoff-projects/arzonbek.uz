<?php
declare(strict_types=1);

namespace App;

use PDO;

/**
 * Saves a store's offers and links them to models.
 * Same key as an existing model -> linked automatically. Close to an existing model (differs only by 5G/NFC/RAM)
 * -> waits in the admin queue with a suggestion. Nothing similar -> a new model is created.
 * Decisions made in the admin (match_locked = 1) are never overwritten by the parser.
 */
final class Catalog
{
    private ?int $phonesCategory = null;

    public function __construct(private PDO $db)
    {
    }

    /**
     * @param list<array<string,mixed>> $offers
     * @return array{seen:int, new:int, pending:int, rejected:int}
     */
    public function import(int $storeId, array $offers, ?string $now = null): array
    {
        $now ??= date('Y-m-d H:i:s');
        $today = substr($now, 0, 10);
        $stats = ['seen' => 0, 'new' => 0, 'pending' => 0, 'rejected' => 0];
        $find = $this->db->prepare('SELECT id, match_locked FROM offers WHERE store_id = ? AND external_id = ?');
        foreach ($offers as $o) {
            $stats['seen']++;
            $p = Title::parse((string) $o['title'], $o['brand'] ?? null);
            $find->execute([$storeId, (string) $o['external_id']]);
            $row = $find->fetch();
            $base = [
                'url' => mb_substr((string) $o['url'], 0, 500), 'title' => mb_substr((string) $o['title'], 0, 300),
                'brand_raw' => isset($o['brand']) ? mb_substr((string) $o['brand'], 0, 64) : null,
                'price' => $o['price'], 'in_stock' => $o['in_stock'] ? 1 : 0,
                'color' => $p['color'] ?? null, 'sim' => $p['sim'] ?? null, 'image_url' => isset($o['image']) ? mb_substr((string) $o['image'], 0, 500) : null,
                'last_seen' => $now,
            ];
            if ($row) {
                $offerId = (int) $row['id'];
                $this->update('offers', $base, $offerId);
                if ((int) $row['match_locked'] === 1) {
                    $this->history($offerId, $today, $o['price']);
                    continue;
                }
            } else {
                $offerId = $this->insert('offers', $base + ['store_id' => $storeId, 'external_id' => (string) $o['external_id'], 'first_seen' => $now]);
                $stats['new']++;
            }
            $match = $this->match($p, $base['image_url'], $now);
            $this->update('offers', $match, $offerId);
            if ($match['match_status'] === 'pending') {
                $stats['pending']++;
            } elseif ($match['match_status'] === 'rejected') {
                $stats['rejected']++;
            }
            $this->history($offerId, $today, $o['price']);
        }
        // Listings that disappeared from the store are shown as out of stock.
        $this->db->prepare('UPDATE offers SET in_stock = 0 WHERE store_id = ? AND last_seen < ?')->execute([$storeId, $now]);
        return $stats;
    }

    /** @return array{model_id:?int, match_status:string, match_note:?string, suggested_model_id:?int} */
    private function match(array $p, ?string $image, string $now): array
    {
        if (isset($p['reject'])) {
            return ['model_id' => null, 'match_status' => 'rejected', 'match_note' => mb_substr($p['reject'], 0, 190), 'suggested_model_id' => null];
        }
        $st = $this->db->prepare('SELECT id FROM models WHERE match_key = ?');
        $st->execute([$p['key']]);
        if ($id = $st->fetchColumn()) {
            return ['model_id' => (int) $id, 'match_status' => 'auto', 'match_note' => null, 'suggested_model_id' => null];
        }
        $st = $this->db->prepare('SELECT id, name FROM models WHERE near_key = ? ORDER BY id LIMIT 1');
        $st->execute([$p['near']]);
        if ($near = $st->fetch()) {
            return ['model_id' => null, 'match_status' => 'pending', 'match_note' => mb_substr('Похоже на: ' . $near['name'] . ' (распознано: ' . $p['name'] . ')', 0, 190), 'suggested_model_id' => (int) $near['id']];
        }
        return ['model_id' => $this->createModel($p, $image, $now), 'match_status' => 'auto', 'match_note' => null, 'suggested_model_id' => null];
    }

    public function createModel(array $p, ?string $image, string $now): int
    {
        $slug = $p['slug'];
        $st = $this->db->prepare('SELECT COUNT(*) FROM models WHERE slug = ?');
        for ($i = 2; ; $i++) {
            $st->execute([$slug]);
            if ((int) $st->fetchColumn() === 0) {
                break;
            }
            $slug = $p['slug'] . '-' . $i;
        }
        return $this->insert('models', [
            'category_id' => $this->phonesCategory(), 'brand_id' => $this->brandId($p['brand']),
            'slug' => $slug, 'match_key' => $p['key'], 'near_key' => $p['near'], 'name' => $p['name'], 'family' => $p['brand'] . ' ' . $p['family'],
            'storage_gb' => $p['storage'], 'ram_gb' => $p['ram'], 'image_url' => $image, 'created_at' => $now, 'updated_at' => $now,
        ]);
    }

    private function brandId(string $name): int
    {
        $slug = Title::slugify($name);
        $this->db->prepare('INSERT INTO brands (slug, name) VALUES (?, ?) ON DUPLICATE KEY UPDATE name = VALUES(name)')->execute([$slug, $name]);
        $st = $this->db->prepare('SELECT id FROM brands WHERE slug = ?');
        $st->execute([$slug]);
        return (int) $st->fetchColumn();
    }

    private function phonesCategory(): int
    {
        return $this->phonesCategory ??= (int) $this->db->query("SELECT id FROM categories WHERE slug_uz = 'smartfonlar'")->fetchColumn();
    }

    private function history(int $offerId, string $day, ?int $price): void
    {
        if ($price === null) {
            return;
        }
        $this->db->prepare('INSERT INTO price_history (offer_id, day, price) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE price = LEAST(price, VALUES(price))')
            ->execute([$offerId, $day, $price]);
    }

    /** Recomputes min/max price and counts per model, and today's point of the price chart. */
    public function refresh(?string $today = null): void
    {
        $today ??= date('Y-m-d');
        $live = "o.model_id IS NOT NULL AND o.match_status IN ('auto','manual') AND o.in_stock = 1 AND o.price IS NOT NULL";
        $this->db->exec("UPDATE models m LEFT JOIN (
              SELECT o.model_id, MIN(o.price) mn, MAX(o.price) mx, COUNT(*) n, COUNT(DISTINCT o.store_id) s
              FROM offers o JOIN stores st ON st.id = o.store_id AND st.enabled = 1
              WHERE $live GROUP BY o.model_id) a ON a.model_id = m.id
            SET m.updated_at = IF(m.min_price <=> a.mn, m.updated_at, NOW()), m.min_price = a.mn, m.max_price = a.mx, m.offers_count = COALESCE(a.n, 0), m.stores_count = COALESCE(a.s, 0)");
        $st = $this->db->prepare("INSERT INTO model_price_daily (model_id, day, min_price, stores)
              SELECT o.model_id, ?, MIN(o.price), COUNT(DISTINCT o.store_id) FROM offers o JOIN stores st ON st.id = o.store_id AND st.enabled = 1
              WHERE $live GROUP BY o.model_id
            ON DUPLICATE KEY UPDATE min_price = VALUES(min_price), stores = VALUES(stores)");
        $st->execute([$today]);
        $this->db->exec("UPDATE models m JOIN (SELECT model_id, MIN(image_url) img FROM offers WHERE image_url IS NOT NULL AND model_id IS NOT NULL GROUP BY model_id) i ON i.model_id = m.id SET m.image_url = i.img WHERE m.image_url IS NULL");
    }

    /** Admin: link an offer to a model (or reject it) and lock the decision. */
    public function decide(int $offerId, ?int $modelId): void
    {
        $this->db->prepare("UPDATE offers SET model_id = ?, match_status = ?, match_locked = 1, match_note = 'admin', suggested_model_id = NULL WHERE id = ?")
            ->execute([$modelId, $modelId ? 'manual' : 'rejected', $offerId]);
    }

    /** Admin: create a new model from the offer's title and link the offer to it. */
    public function createFromOffer(int $offerId): ?int
    {
        $st = $this->db->prepare('SELECT title, brand_raw, image_url FROM offers WHERE id = ?');
        $st->execute([$offerId]);
        $o = $st->fetch();
        if (!$o) {
            return null;
        }
        $p = Title::parse($o['title'], $o['brand_raw']);
        if (isset($p['reject'])) {
            return null;
        }
        $st = $this->db->prepare('SELECT id FROM models WHERE match_key = ?');
        $st->execute([$p['key']]);
        $id = (int) $st->fetchColumn() ?: $this->createModel($p, $o['image_url'], date('Y-m-d H:i:s'));
        $this->decide($offerId, $id);
        return $id;
    }

    /** @param array<string,mixed> $data */
    private function insert(string $table, array $data): int
    {
        $cols = array_keys($data);
        $sql = sprintf('INSERT INTO %s (%s) VALUES (%s)', $table, implode(', ', $cols), implode(', ', array_fill(0, count($cols), '?')));
        $this->db->prepare($sql)->execute(array_values($data));
        return (int) $this->db->lastInsertId();
    }

    /** @param array<string,mixed> $data */
    private function update(string $table, array $data, int $id): void
    {
        $set = implode(', ', array_map(static fn ($c) => "$c = ?", array_keys($data)));
        $this->db->prepare("UPDATE $table SET $set WHERE id = ?")->execute([...array_values($data), $id]);
    }
}
