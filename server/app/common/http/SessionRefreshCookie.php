<?php

declare(strict_types=1);

namespace app\common\http;

use DateTimeImmutable;
use think\Response;

/** APP browser policy: a late response can only mutate cookies selected by its own access credential. */
final class SessionRefreshCookie
{
    private const OPTIONS = ['path' => '/', 'domain' => '', 'httponly' => true, 'samesite' => 'Lax'];

    public static function name(string $baseName, #[\SensitiveParameter] string $accessToken): string
    {
        if ($accessToken === '') {
            throw new \InvalidArgumentException('SESSION_COOKIE_ACCESS_REQUIRED');
        }
        return self::browserBaseName($baseName) . '_' . hash('sha256', $accessToken);
    }

    /** Snapshot only this client's access-bound names present in the incoming request. @return list<string> */
    public static function observedNames(object $request, string $baseName): array
    {
        $baseName = self::browserBaseName($baseName);
        $names = [];
        foreach (array_keys((array) $request->cookie()) as $name) {
            if (is_string($name) && preg_match('/^' . preg_quote($baseName, '/') . '_[a-f0-9]{64}$/D', $name) === 1) {
                $names[] = $name;
            }
        }
        return $names;
    }

    /** @param list<string> $names @return array<string,null> */
    public static function clear(array $names): array
    {
        return array_fill_keys($names, null);
    }

    /** @param array<string,string|null> $cookies */
    public static function apply(
        Response $response,
        #[\SensitiveParameter] array $cookies,
        ?DateTimeImmutable $refreshExpiresAt = null,
    ): Response {
        $options = [...self::OPTIONS, 'secure' => !self::isLoopbackDevelopment()];
        $expires = function_exists('config') && config('peanut.development_admin_session.refresh_seconds')
            ? ($refreshExpiresAt ?? 86400) : 86400;
        foreach ($cookies as $name => $value) {
            if ($value === null) {
                $response->getCookie()->delete($name, $options);
            } else {
                $response->cookie($name, $value, ['expire' => $expires, ...$options]);
            }
        }
        return $response;
    }

    private static function browserBaseName(string $baseName): string
    {
        // Browsers reject __Host- cookies without Secure, including on HTTP loopback.
        return self::isLoopbackDevelopment()
            ? 'dev_' . preg_replace('/^__Host-/', '', $baseName)
            : $baseName;
    }

    private static function isLoopbackDevelopment(): bool
    {
        return PHP_SAPI === 'cli-server'
            && env('APP_ENV', false) === 'development'
            && ($_SERVER['SERVER_NAME'] ?? '') === '127.0.0.1'
            && ($_SERVER['REMOTE_ADDR'] ?? '') === '127.0.0.1'
            && preg_match('/^(?:127\.0\.0\.1|(?:[a-z0-9-]+\.)*localhost)(?::[0-9]+)?$/iD', $_SERVER['HTTP_HOST'] ?? '') === 1;
    }

    private function __construct() {}
}
