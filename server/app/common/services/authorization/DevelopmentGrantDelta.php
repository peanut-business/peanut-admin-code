<?php

declare(strict_types=1);

namespace app\common\services\authorization;

use PeanutAdmin\Kernel\Authorization\Application\AdminAccessException;

/** Opt-in additive preview for the existing, authenticated native grant endpoints. */
final class DevelopmentGrantDelta
{
    public static function assertEnabled(mixed $environment, bool $debug, mixed $enabled): void
    {
        if ($environment !== 'development' || !$debug || $enabled !== 'enabled') {
            throw new AdminAccessException('DEV_GRANT_DISABLED', 403, 'Development grant assistance is disabled.');
        }
    }

    public static function target(mixed $value, mixed $configured): int
    {
        if ((!is_int($value) && !is_string($value)) || (!is_int($configured) && !is_string($configured))
            || preg_match('/^[1-9][0-9]{0,17}$/D', (string) $value) !== 1
            || (string) $value !== (string) $configured) {
            throw new AdminAccessException('DEV_GRANT_TARGET_DENIED', 403, 'Only the explicitly configured test target is allowed.');
        }
        return (int) $value;
    }

    public static function assertRequest(array $input, array $allowed): void
    {
        if (($input['development_delta'] ?? null) !== true || array_diff(array_keys($input), $allowed) !== []) {
            throw AdminAccessException::invalid('DEV_GRANT_INPUT_INVALID', 'Invalid development grant request.');
        }
        if (array_key_exists('confirm_sha256', $input)
            && (!is_string($input['confirm_sha256']) || preg_match('/^[a-f0-9]{64}$/D', $input['confirm_sha256']) !== 1
                || !is_string($input['change_reason'] ?? null) || trim($input['change_reason']) === ''
                || mb_strlen($input['change_reason']) > 500)) {
            throw AdminAccessException::invalid('DEV_GRANT_INPUT_INVALID', 'Confirmation and a bounded change reason are required.');
        }
    }

    /** @return list<string> */
    public static function keys(mixed $values, bool $numeric = false): array
    {
        if (!is_array($values) || !array_is_list($values) || count($values) > 1000) {
            throw AdminAccessException::invalid('DEV_GRANT_INPUT_INVALID', 'Explicit bounded grant identifiers are required.');
        }
        $keys = [];
        foreach ($values as $value) {
            if ($numeric ? (!is_int($value) || $value < 1)
                : (!is_string($value) || $value === '' || strlen($value) > 160 || str_contains($value, '*'))) {
                throw AdminAccessException::invalid('DEV_GRANT_INPUT_INVALID', 'Invalid grant identifier.');
            }
            $keys[] = (string) $value;
        }
        $keys = array_values(array_unique($keys));
        sort($keys, SORT_STRING);
        return $keys;
    }

    /**
     * Every grant family is additive, including separately assigned APIs.
     * Native writers retain their own revision, catalog, audit and delegation checks.
     */
    public static function preview(string $kind, int $tenant, int $id, string $key, int $revision,
        string $actor, array $current, array $requested, array $available): array
    {
        $missing = $unavailable = $next = [];
        foreach ($requested as $family => $keys) {
            $existing = array_values(array_unique(array_map('strval', $current[$family])));
            sort($existing, SORT_STRING);
            $missing[$family] = array_values(array_diff($keys, $existing));
            $unavailable[$family] = array_values(array_diff($missing[$family], array_map('strval', $available[$family])));
            $next[$family] = array_values(array_unique([...$existing, ...$missing[$family]]));
            sort($next[$family], SORT_STRING);
        }
        $result = [
            'kind' => $kind, 'tenant_id' => $tenant, 'target_id' => $id, 'target_key' => $key,
            'revision' => $revision, 'missing' => $missing, 'unavailable' => $unavailable,
            'next' => $next,
        ];
        return $result + ['confirm_sha256' => hash('sha256', json_encode([$actor, $requested, $result], JSON_THROW_ON_ERROR)),
            'applied' => false];
    }

    /** No confirmation means strictly read-only; stale or unassignable requests fail closed. */
    public static function execute(array $input, array $preview, callable $write): array
    {
        if (!array_key_exists('confirm_sha256', $input)) {
            return $preview;
        }
        if (!hash_equals($preview['confirm_sha256'], $input['confirm_sha256'])) {
            throw AdminAccessException::conflict('DEV_GRANT_PREVIEW_CHANGED', 'Grant preview changed; inspect again.');
        }
        foreach ($preview['unavailable'] as $keys) {
            if ($keys !== []) {
                throw AdminAccessException::invalid('DEV_GRANT_UNAVAILABLE', 'Some requested grants are not assignable.');
            }
        }
        foreach ($preview['missing'] as $keys) {
            if ($keys !== []) {
                $write($preview['next']);
                $preview['applied'] = true;
                break;
            }
        }
        return $preview;
    }

    public static function enabled(): void
    {
        self::assertEnabled(env('APP_ENV', 'production'), env('APP_DEBUG', false) === true && app()->isDebug(),
            env('PEANUT_DEV_GRANT_ASSIST', 'disabled'));
    }
}
