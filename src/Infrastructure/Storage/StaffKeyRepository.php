<?php

declare(strict_types=1);

namespace Fluko\Tickets\Infrastructure\Storage;

use Fluko\Tickets\Domain\Staff\StaffKey;

defined('ABSPATH') || exit;

// Keys are checked on every scan by staff without an account; a cached read
// would keep a revoked key working.
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

/**
 * Staff keys. A key is 256 random bits; only its SHA-256 hash is stored, so
 * a copy of the database gives no working links. A plain hash is enough for
 * random keys of that size, unlike passwords, which are guessable.
 */
final class StaffKeyRepository
{
    /** @var \Closure(int): string */
    private readonly \Closure $bytes;

    /**
     * @param (\Closure(int): string)|null $bytes Random source, replaced in tests.
     */
    public function __construct(?\Closure $bytes = null)
    {
        $this->bytes = $bytes ?? static fn(int $length): string => random_bytes(max(1, $length));
    }

    /**
     * Creates a key and returns it with the only copy of its secret.
     *
     * @param list<int> $products
     *
     * @return array{key: StaffKey, secret: string}
     *
     * @throws StorageError When the database refuses the row.
     */
    public function create(string $label, array $products, ?\DateTimeImmutable $expiresAt, int $createdBy): array
    {
        global $wpdb;

        $secret = rtrim(strtr(base64_encode(($this->bytes)(32)), '+/', '-_'), '=');
        $products = array_values(array_unique(array_filter(array_map('intval', $products), static fn(int $id): bool => $id > 0)));
        $encoded = wp_json_encode($products);

        $written = $wpdb->query($wpdb->prepare(
            "INSERT INTO %i (key_hash, label, products, expires_at, created_by, created_at) VALUES (%s, %s, %s, NULLIF(%s, ''), %d, %s)",
            Tables::keys(),
            self::hash($secret),
            mb_substr(trim($label), 0, 100),
            $encoded === false ? '[]' : $encoded,
            (string) Tables::utc($expiresAt),
            max(0, $createdBy),
            Tables::utc(new \DateTimeImmutable('now', new \DateTimeZone('UTC'))),
        ));

        $key = $written === 1 ? $this->find((int) $wpdb->insert_id) : null;

        if ($key === null) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- goes to the plugin log, never to a page.
            throw new StorageError('Could not write the staff key: ' . $wpdb->last_error);
        }

        return ['key' => $key, 'secret' => $secret];
    }

    public function find(int $id): ?StaffKey
    {
        global $wpdb;

        $row = $wpdb->get_row($wpdb->prepare('SELECT * FROM %i WHERE id = %d', Tables::keys(), $id), ARRAY_A);

        return is_array($row) ? self::hydrate($row) : null;
    }

    /**
     * The key for a secret from a staff link, only while it is active.
     */
    public function authenticate(string $secret, \DateTimeImmutable $now): ?StaffKey
    {
        global $wpdb;

        if ($secret === '' || strlen($secret) > 100) {
            return null;
        }

        $row = $wpdb->get_row($wpdb->prepare('SELECT * FROM %i WHERE key_hash = %s', Tables::keys(), self::hash($secret)), ARRAY_A);

        if (! is_array($row)) {
            return null;
        }

        $key = self::hydrate($row);

        return $key->isActive($now) ? $key : null;
    }

    public function touch(int $id, \DateTimeImmutable $at): void
    {
        global $wpdb;

        $wpdb->query($wpdb->prepare('UPDATE %i SET last_used_at = %s WHERE id = %d', Tables::keys(), Tables::utc($at), $id));
    }

    public function revoke(int $id, \DateTimeImmutable $at): bool
    {
        global $wpdb;

        $changed = $wpdb->query($wpdb->prepare('UPDATE %i SET revoked_at = %s WHERE id = %d AND revoked_at IS NULL', Tables::keys(), Tables::utc($at), $id));

        return $changed === 1;
    }

    /**
     * @return list<StaffKey>
     */
    public function all(): array
    {
        global $wpdb;

        $rows = $wpdb->get_results($wpdb->prepare('SELECT * FROM %i ORDER BY id DESC', Tables::keys()), ARRAY_A);

        return array_values(array_map(self::hydrate(...), is_array($rows) ? $rows : []));
    }

    private static function hash(string $secret): string
    {
        return hash('sha256', $secret);
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function hydrate(array $row): StaffKey
    {
        $products = json_decode((string) ($row['products'] ?? '[]'), true);

        return new StaffKey(
            id: (int) $row['id'],
            label: (string) $row['label'],
            products: is_array($products) ? array_values(array_map('intval', $products)) : [],
            expiresAt: Tables::time($row['expires_at'] ?? null),
            createdBy: (int) $row['created_by'],
            createdAt: Tables::time($row['created_at'] ?? null) ?? new \DateTimeImmutable('@0'),
            lastUsedAt: Tables::time($row['last_used_at'] ?? null),
            revokedAt: Tables::time($row['revoked_at'] ?? null),
        );
    }
}
