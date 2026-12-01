<?php

declare(strict_types=1);

namespace app\common\http\input;

use PeanutAdmin\Kernel\Authorization\Application\AdminAccessException;
use PeanutAdmin\Kernel\Authorization\Application\PageRequest;

final class MenuApiBindingInput
{
    public static function detail(array $input): string
    {
        self::rejectUnknown($input, ['menu_key']);
        return self::validatedKey($input);
    }

    /** @return array{string, string, PageRequest} */
    public static function catalog(array $input): array
    {
        self::rejectUnknown($input, ['menu_key', 'search', 'page_no', 'page_size']);
        $search = $input['search'] ?? '';
        if (!is_string($search) || mb_strlen($search) > 120) {
            throw self::invalid();
        }

        return [
            self::validatedKey($input),
            trim($search),
            new PageRequest(
                self::positive($input['page_no'] ?? 1, 100000),
                self::positive($input['page_size'] ?? 20, 100),
            ),
        ];
    }

    /** @return array{string, string, list<string>, string} */
    public static function replace(array $input): array
    {
        self::rejectUnknown($input, ['menu_key', 'expected_revision', 'api_ids', 'change_reason']);
        if (!array_key_exists('expected_revision', $input)) {
            throw AdminAccessException::preconditionRequired();
        }
        $revision = $input['expected_revision'];
        $ids = $input['api_ids'] ?? null;
        $reason = $input['change_reason'] ?? null;
        if (!is_string($revision) || preg_match('/^(unset:0|(?:default|platform|tenant):[1-9][0-9]*)$/D', $revision) !== 1
            || !is_array($ids) || !array_is_list($ids) || count($ids) > 2000
            || array_filter($ids, static fn(mixed $id): bool => !is_string($id) || preg_match('/^[a-f0-9]{64}$/D', $id) !== 1)
            || count(array_unique($ids)) !== count($ids)
            || !is_string($reason) || trim($reason) !== $reason || $reason === '' || mb_strlen($reason) > 500) {
            throw self::invalid();
        }

        return [self::validatedKey($input), $revision, $ids, $reason];
    }

    private static function validatedKey(array $input): string
    {
        $key = $input['menu_key'] ?? null;
        if (!is_string($key) || trim($key) !== $key || $key === '' || strlen($key) > 160) {
            throw self::invalid();
        }
        return $key;
    }

    private static function positive(mixed $value, int $max): int
    {
        if ((!is_int($value) && !(is_string($value) && preg_match('/^[1-9][0-9]{0,5}$/D', $value) === 1))
            || (int) $value < 1 || (int) $value > $max) {
            throw self::invalid();
        }
        return (int) $value;
    }

    private static function rejectUnknown(array $input, array $fields): void
    {
        if (array_diff(array_keys($input), $fields) !== []) {
            throw self::invalid();
        }
    }

    private static function invalid(): AdminAccessException
    {
        return AdminAccessException::invalid('MENU_API_BINDING_INVALID', 'Invalid menu API binding request.');
    }
}
