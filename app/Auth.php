<?php
declare(strict_types=1);

/**
 * Admin sign-in: one password, hashed in storage/admin.json (set on the server with cron/admin-password.php).
 * No server-side sessions: after sign-in the browser gets a signed cookie (expiry + HMAC). The signing key is
 * derived from the password hash, so setting a new password signs everybody out. The cookie covers the whole
 * site: while the site is closed, a signed-in admin sees the real pages and everybody else the placeholder.
 * Five wrong passwords lock an address for 15 minutes.
 */
final class Auth
{
    public const COOKIE = 'ab_admin';
    private const TTL = 7 * 86400;
    private const MAX_FAILS = 5;
    private const LOCK = 900;
    private ?int $until = null;

    public function __construct(private string $storage)
    {
    }

    public function hasPassword(): bool
    {
        return $this->hash() !== '';
    }

    private function hash(): string
    {
        $f = $this->storage . '/admin.json';
        $d = is_file($f) ? json_decode((string) file_get_contents($f), true) : null;
        return is_array($d) ? (string) ($d['hash'] ?? '') : '';
    }

    private function key(): string
    {
        $h = $this->hash();
        return $h === '' ? '' : hash('sha256', 'arzonbek-admin|' . $h, true);
    }

    /** Kept for callers written for sessions: reads the cookie, nothing else. */
    public function start(): void
    {
        $this->until = null;
        $c = (string) ($_COOKIE[self::COOKIE] ?? '');
        $key = $this->key();
        if ($key === '' || !preg_match('~^(\d{10})\.([a-f0-9]{64})$~', $c, $m)) return;
        if ((int) $m[1] < time() || !hash_equals(hash_hmac('sha256', $m[1], $key), $m[2])) return;
        $this->until = (int) $m[1];
    }

    public function loggedIn(): bool
    {
        return $this->until !== null;
    }

    private function setCookie(string $value, int $expires): void
    {
        setcookie(self::COOKIE, $value, [
            'expires' => $expires, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax',
            'secure' => ($_SERVER['HTTPS'] ?? '') !== '' && ($_SERVER['HTTPS'] ?? '') !== 'off' || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https',
        ]);
    }

    /** @return true|string true on success, otherwise an error message */
    public function login(string $password, string $ip): bool|string
    {
        // One attempt at a time: parallel guesses would otherwise all read the same failure count.
        $lock = @fopen($this->storage . '/admin_fails.lock', 'c');
        if ($lock) flock($lock, LOCK_EX);
        $k = substr(hash('sha256', $ip), 0, 16);
        $fails = $this->fails();
        [$n, $since] = $fails[$k] ?? [0, 0];
        if ($n >= self::MAX_FAILS && time() - $since < self::LOCK) {
            return 'Слишком много попыток. Попробуйте через ' . ceil((self::LOCK - (time() - $since)) / 60) . ' мин.';
        }
        $hash = $this->hash();
        if ($hash === '' || !password_verify($password, $hash)) {
            $fails[$k] = [$n + 1, $n ? $since : time()];
            $this->saveFails($fails);
            usleep(400000);
            return 'Неверный пароль.';
        }
        unset($fails[$k]);
        $this->saveFails($fails);
        $until = time() + self::TTL;
        $this->setCookie($until . '.' . hash_hmac('sha256', (string) $until, $this->key()), $until);
        $this->until = $until;
        return true;
    }

    public function logout(): void
    {
        $this->setCookie('', time() - 3600);
        $this->until = null;
    }

    public function csrf(): string
    {
        return hash_hmac('sha256', 'csrf|' . $this->until, $this->key());
    }

    public function checkCsrf(?string $token): bool
    {
        return $this->until !== null && is_string($token) && hash_equals($this->csrf(), $token);
    }

    private function fails(): array
    {
        $f = $this->storage . '/admin_fails.json';
        $d = is_file($f) ? json_decode((string) file_get_contents($f), true) : null;
        return is_array($d) ? array_filter($d, fn($v) => time() - ($v[1] ?? 0) < self::LOCK) : [];
    }

    private function saveFails(array $d): void
    {
        @file_put_contents($this->storage . '/admin_fails.json', json_encode($d), LOCK_EX);
    }
}
