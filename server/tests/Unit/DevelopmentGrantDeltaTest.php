<?php

declare(strict_types=1);

use app\common\services\authorization\DevelopmentGrantDelta as Delta;
use PeanutAdmin\Kernel\Authorization\Application\AdminAccessException;
use PHPUnit\Framework\TestCase;

final class DevelopmentGrantDeltaTest extends TestCase
{
    private function rejects(string $code, callable $run): void
    {
        try {
            $run();
            self::fail('Expected rejection: ' . $code);
        } catch (AdminAccessException $error) {
            self::assertSame($code, $error->errorCode);
        }
    }

    public function testOnlyOptedInDevelopmentDebugAndExplicitTargetAreAllowed(): void
    {
        $this->rejects('DEV_GRANT_DISABLED', fn() => Delta::assertEnabled('production', true, 'enabled'));
        $this->rejects('DEV_GRANT_DISABLED', fn() => Delta::assertEnabled('development', false, 'enabled'));
        $this->rejects('DEV_GRANT_DISABLED', fn() => Delta::assertEnabled('development', true, 'disabled'));
        Delta::assertEnabled('development', true, 'enabled');
        self::assertSame(42, Delta::target('42', 42));
        $this->rejects('DEV_GRANT_TARGET_DENIED', fn() => Delta::target(43, 42));
        $this->rejects('DEV_GRANT_TARGET_DENIED', fn() => Delta::target(42, ''));
        $this->rejects('DEV_GRANT_INPUT_INVALID', fn() => Delta::keys(['*']));
        $this->rejects('DEV_GRANT_INPUT_INVALID', fn() => Delta::assertRequest(
            ['development_delta' => true, 'confirm_sha256' => str_repeat('a', 64)],
            ['development_delta', 'confirm_sha256', 'change_reason'],
        ));
    }

    public function testPreviewConfirmationPreservesExistingRightsAndNoops(): void
    {
        $preview = static fn(int $revision, array $existing, array $want, string $actor = 'member:9') => Delta::preview(
            'role_direct', 1, 42, 'qa-role', $revision, $actor,
            ['node_keys' => $existing, 'api_ids' => ['old-api']],
            ['node_keys' => $want, 'api_ids' => []],
            ['node_keys' => ['new'], 'api_ids' => []],
        );
        $plan = $preview(3, ['old'], ['new']);
        self::assertSame(['new'], $plan['missing']['node_keys']);
        self::assertSame(['new', 'old'], $plan['next']['node_keys']);
        self::assertSame(['old-api'], $plan['next']['api_ids']);
        $writes = [];
        $write = static function (array $next) use (&$writes): void { $writes[] = $next; };
        self::assertFalse(Delta::execute([], $plan, $write)['applied']);
        self::assertSame([], $writes);
        $input = ['confirm_sha256' => $plan['confirm_sha256'], 'change_reason' => 'fixture'];
        $this->rejects('DEV_GRANT_PREVIEW_CHANGED', fn() => Delta::execute($input, $preview(4, ['old'], ['new']), $write));
        $this->rejects('DEV_GRANT_PREVIEW_CHANGED', fn() => Delta::execute($input, $preview(3, ['old'], ['new'], 'member:10'), $write));
        $denied = $preview(3, ['old'], ['unavailable']);
        $this->rejects('DEV_GRANT_UNAVAILABLE', fn() => Delta::execute(['confirm_sha256' => $denied['confirm_sha256']], $denied, $write));
        self::assertSame([], $writes);
        self::assertTrue(Delta::execute($input, $plan, $write)['applied']);
        self::assertCount(1, $writes);
        $noop = $preview(4, ['old', 'new'], ['new']);
        self::assertFalse(Delta::execute(['confirm_sha256' => $noop['confirm_sha256']], $noop, $write)['applied']);
        self::assertCount(1, $writes);
    }
}
