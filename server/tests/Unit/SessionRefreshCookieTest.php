<?php

declare(strict_types=1);

namespace tests\Unit;

use app\common\http\ApiProblemMapper;
use app\common\http\SessionRefreshCookie;
use app\platform\exception\PlatformRefreshCredentialException;
use app\platform\http\PlatformRequest;
use app\platform\services\PlatformOperatorSessionService;
use DateTimeImmutable;
use PeanutAdmin\Kernel\Auth\AuthException;
use PeanutAdmin\Kernel\Auth\PlatformRefreshCookie;
use PeanutAdmin\Kernel\Auth\RawToken;
use PeanutAdmin\Kernel\Auth\SystemClock;
use PeanutAdmin\Kernel\Auth\TenantContext;
use PeanutAdmin\Kernel\Auth\TokenIssuer;
use PeanutAdmin\Kernel\Auth\ValidatedTenantSession;
use PeanutAdmin\Kernel\Authorization\RevisionPermissionCache;
use PeanutAdmin\Kernel\Identity\PasswordHasher;
use PeanutAdmin\Kernel\Platform\Authorization\PlatformAuthorizationEvaluator;
use PeanutAdmin\Kernel\Platform\Authorization\PlatformAuthorizationRepository;
use PeanutAdmin\Modules\Identity\Auth\PlatformAuthRepository;
use PeanutAdmin\Modules\Identity\Auth\PlatformAuthService;
use PeanutAdmin\Modules\Identity\Auth\TenantAuthentication;
use PeanutAdmin\Modules\Identity\Auth\TenantAuthRepository;
use PeanutAdmin\Modules\Identity\Auth\TenantAuthService;
use PeanutAdmin\Modules\Identity\Auth\TenantTokenPair;
use PeanutAdmin\Modules\Identity\Authorization\ApiPermissionCatalog;
use PeanutAdmin\Modules\Identity\Http\TenantAuthEndpoint;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use think\Cookie;
use think\Request;
use think\response\Json;

/** Native response Cookie queue contracts with synthetic credentials; no browser or database. */
final class SessionRefreshCookieTest extends TestCase
{
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testDevelopmentLongSessionRequiresOptInPrivateHostAndTrustedHttps(): void
    {
        new \think\App(sys_get_temp_dir());
        require_once dirname(__DIR__, 2) . '/vendor/topthink/framework/src/helper.php';
        $fixture = sys_get_temp_dir() . '/peanut-admin-session-config-' . bin2hex(random_bytes(8));
        mkdir($fixture, 0700);
        copy(dirname(__DIR__, 2) . '/config/peanut.php', $fixture . '/peanut.php');
        try {
            \think\facade\Env::set(['APP_ENV' => 'development', 'PEANUT_DEV_ADMIN_LONG_SESSION' => 'enabled']);
            $read = static fn() => (require $fixture . '/peanut.php')['development_admin_session'];
            $_SERVER = ['HTTP_HOST' => 'platform.mt.dev.peanut.test', 'REMOTE_ADDR' => '127.0.0.1', 'HTTP_X_FORWARDED_PROTO' => 'https'];
            self::assertSame([], $read(), 'A raw forwarded scheme is not verified just because the final hop is loopback.');
            $proof = bin2hex(random_bytes(32));
            \think\facade\Env::set('PEANUT_DEV_HTTPS_PROXY_PROOF', $proof);
            $_SERVER['HTTP_X_PEANUT_DEV_HTTPS_PROOF'] = str_repeat('0', 64);
            self::assertSame([], $read(), 'Incorrect private proof cannot enable long sessions.');
            $_SERVER['HTTP_X_PEANUT_DEV_HTTPS_PROOF'] = $proof;
            self::assertSame(['refresh_seconds' => 86400, 'renewal_grace_seconds' => 86400, 'idle_seconds' => 172800], $read());
            $_SERVER['HTTP_X_FORWARDED_PROTO'] = 'http';
            self::assertSame([], $read(), 'A private proof must accompany a verified HTTPS scheme.');
            $_SERVER['HTTP_X_FORWARDED_PROTO'] = 'https';
            $_SERVER['REMOTE_ADDR'] = '192.0.2.10';
            self::assertSame([], $read(), 'Direct clients cannot assert HTTPS via a forwarded header.');
            $_SERVER['HTTP_PEANUT_VERIFIED_FORWARDED_HTTPS'] = '1';
            self::assertSame([], $read(), 'An ordinary HTTP header cannot grant the internal FastCGI marker.');
            $_SERVER['PEANUT_VERIFIED_FORWARDED_HTTPS'] = '1';
            self::assertSame(['refresh_seconds' => 86400, 'renewal_grace_seconds' => 86400, 'idle_seconds' => 172800], $read());
            $_SERVER['HTTP_X_FORWARDED_PROTO'] = 'http';
            self::assertSame([], $read(), 'A verified marker still requires the external HTTPS scheme.');
            unset($_SERVER['PEANUT_VERIFIED_FORWARDED_HTTPS'], $_SERVER['HTTP_PEANUT_VERIFIED_FORWARDED_HTTPS']);
            $_SERVER['HTTPS'] = 'on';
            self::assertSame(['refresh_seconds' => 86400, 'renewal_grace_seconds' => 86400, 'idle_seconds' => 172800], $read());
            $_SERVER['HTTP_HOST'] = 'example.invalid';
            self::assertSame([], $read());
            $_SERVER['HTTP_HOST'] = 'tenant-a.mt.dev.peanut.test';
            \think\facade\Env::set('APP_ENV', 'production');
            self::assertSame([], $read());
            \think\facade\Env::set(['APP_ENV' => 'development', 'PEANUT_DEV_ADMIN_LONG_SESSION' => 'disabled']);
            self::assertSame([], $read());
        } finally {
            unlink($fixture . '/peanut.php');
            rmdir($fixture);
        }
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testDevelopmentCookieUsesNativeRefreshDeadlineWithoutChangingDefaultPolicy(): void
    {
        new \think\App(sys_get_temp_dir());
        require_once dirname(__DIR__, 2) . '/vendor/topthink/framework/src/helper.php';
        $name = SessionRefreshCookie::name(PlatformRefreshCookie::NAME, 'synthetic-access');
        $deadline = new DateTimeImmutable('+2 days');
        \think\facade\Config::set(['development_admin_session' => ['refresh_seconds' => 604800, 'idle_seconds' => 172800]], 'peanut');
        $response = new Json(new Cookie(new Request()), []);
        SessionRefreshCookie::apply($response, [$name => 'synthetic-refresh'], $deadline);
        [, $expires, $options] = $response->getCookie()->getCookie()[$name];
        self::assertSame($deadline->getTimestamp(), $expires);
        self::assertSame('', $options['domain']);
        self::assertSame('/', $options['path']);
        self::assertTrue($options['secure']);
        self::assertTrue($options['httponly']);
        self::assertSame('Lax', $options['samesite']);
        \think\facade\Config::set(['development_admin_session' => []], 'peanut');
        $response = new Json(new Cookie(new Request()), []);
        $shortDeadline = new DateTimeImmutable('+5 minutes');
        SessionRefreshCookie::apply($response, [$name => 'synthetic-refresh'], $shortDeadline);
        $expires = $response->getCookie()->getCookie()[$name][1];
        self::assertSame($shortDeadline->getTimestamp(), $expires);
        $response = new Json(new Cookie(new Request()), []);
        SessionRefreshCookie::apply($response, [$name => 'synthetic-refresh'], $deadline);
        self::assertSame($deadline->getTimestamp(), $response->getCookie()->getCookie()[$name][1]);
        $response = new Json(new Cookie(new Request()), []);
        $before = time();
        SessionRefreshCookie::apply($response, [$name => 'synthetic-refresh']);
        $expires = $response->getCookie()->getCookie()[$name][1];
        self::assertGreaterThanOrEqual($before + 86400, $expires);
        self::assertLessThanOrEqual(time() + 86400, $expires);
    }

    private function request(array $cookies, string $accessToken = ''): object
    {
        return new class ($cookies, $accessToken) {
            public function __construct(private array $cookies, private string $accessToken) {}
            public function cookie(string $name = '', mixed $default = null): mixed
            {
                return $name === '' ? $this->cookies : ($this->cookies[$name] ?? $default);
            }
            public function header(string $name, string $default = ''): string
            {
                return $name === 'Authorization' && $this->accessToken !== '' ? 'Bearer ' . $this->accessToken : $default;
            }
        };
    }

    private function queued(array $cookies): array
    {
        $response = new Json(new Cookie(new Request()), []);
        SessionRefreshCookie::apply($response, $cookies);
        return $response->getCookie()->getCookie();
    }

    public function testNamesBindTheExactAccessTokenAndKeepAudienceAndClientIsolation(): void
    {
        $tenantBase = '__Host-pa_tenant_refresh_admin-web';
        $first = SessionRefreshCookie::name($tenantBase, 'pa_tat_first');
        self::assertSame($tenantBase . '_' . hash('sha256', 'pa_tat_first'), $first);
        self::assertNotSame($first, SessionRefreshCookie::name($tenantBase, 'pa_tat_second'));
        self::assertNotSame($first, SessionRefreshCookie::name('__Host-pa_tenant_refresh_admin-pc', 'pa_tat_first'));
        self::assertNotSame($first, SessionRefreshCookie::name(PlatformRefreshCookie::NAME, 'pa_tat_first'));
        self::assertStringNotContainsString('pa_tat_first', $first);
    }

    public function testMissingAccessCredentialCannotSelectACookie(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('SESSION_COOKIE_ACCESS_REQUIRED');
        SessionRefreshCookie::name(PlatformRefreshCookie::NAME, '');
    }

    public function testObservedCleanupSelectsOnlyIncomingAccessBoundCookiesForThisClient(): void
    {
        $base = '__Host-pa_tenant_refresh_admin-web';
        $old = SessionRefreshCookie::name($base, 'old');
        $foreign = SessionRefreshCookie::name('__Host-pa_tenant_refresh_admin-pc', 'old');
        self::assertSame([$old], SessionRefreshCookie::observedNames($this->request([
            $old => 'refresh', $foreign => 'foreign', $base => 'legacy', $base . '_invalid' => 'invalid',
        ]), $base));
    }

    public function testPlatformMissingBearerOrAnotherSelectorsCookieFailsBeforePersistence(): void
    {
        if (!interface_exists(\PeanutAdmin\Modules\Identity\Auth\PlatformAuthRepository::class)) {
            self::markTestSkipped('Requires official module Identity.');
        }
        $base = PlatformRefreshCookie::NAME;
        $cookies = [SessionRefreshCookie::name($base, 'pa_pat_other') => 'pa_prt_other', $base => 'pa_prt_legacy'];
        $repository = $this->createMock(PlatformAuthRepository::class);
        $repository->expects(self::never())->method('sessionByTokenHash');
        $permissions = $this->createStub(PlatformAuthorizationRepository::class);
        $request = new Request();
        $sessions = new PlatformOperatorSessionService(
            new PlatformAuthService($repository, new PasswordHasher(), new SystemClock(), new TokenIssuer(), str_repeat('h', 32)),
            new \app\platform\services\PlatformApiAuthorization(
                new PlatformAuthorizationEvaluator($permissions, new RevisionPermissionCache()),
                new \app\common\services\authorization\EndpointPermissionGrant($request),
            ),
            $permissions,
            new ApiPermissionCatalog(),
            $request,
        );
        foreach (['', 'pa_pat_current'] as $accessToken) {
            $refresh = PlatformRequest::refreshToken($this->request($cookies, $accessToken));
            self::assertSame('', $refresh);
            try {
                $sessions->refresh($refresh, '127.0.0.1', null, 'cookie-contract');
                self::fail('A missing selected credential must be rejected.');
            } catch (PlatformRefreshCredentialException $error) {
                self::assertInstanceOf(AuthException::class, $error->getPrevious());
            }
        }
        $current = SessionRefreshCookie::name($base, 'pa_pat_current');
        self::assertSame('pa_prt_current', PlatformRequest::refreshToken($this->request([$current => 'pa_prt_current', ...$cookies], 'pa_pat_current')));
    }

    public function testLateRefreshAndLogoutCannotOverwriteOrDeleteANewerLoginCookie(): void
    {
        $base = PlatformRefreshCookie::NAME;
        $old = SessionRefreshCookie::name($base, 'old-access');
        $rotated = SessionRefreshCookie::name($base, 'rotated-access');
        $new = SessionRefreshCookie::name($base, 'new-login-access');
        $loginSnapshot = SessionRefreshCookie::observedNames($this->request([$old => 'old-refresh']), $base);
        $login = $this->queued([...SessionRefreshCookie::clear($loginSnapshot), $new => 'new-login-refresh']);
        $lateRefresh = $this->queued([$old => null, $rotated => 'rotated-refresh']);
        $lateLogout = $this->queued([$old => null]);
        self::assertSame([$old, $new], array_keys($login));
        self::assertSame([$old, $rotated], array_keys($lateRefresh));
        self::assertSame([$old], array_keys($lateLogout));
        self::assertArrayNotHasKey($new, $lateRefresh);
        self::assertArrayNotHasKey($new, $lateLogout);
        $jar = [];
        foreach ([$login, $lateRefresh, $lateLogout] as $queued) {
            foreach ($queued as $name => [$value, $expires, $options]) {
                self::assertSame('/', $options['path']);
                self::assertSame('', $options['domain']);
                self::assertTrue($options['secure']);
                self::assertTrue($options['httponly']);
                self::assertSame('Lax', $options['samesite']);
                if ($expires < time()) {
                    unset($jar[$name]);
                } else {
                    $jar[$name] = $value;
                }
            }
        }
        self::assertSame('new-login-refresh', $jar[$new]);
        self::assertSame('rotated-refresh', $jar[$rotated]);
        self::assertArrayNotHasKey($old, $jar);
    }

    public function testTenantEndpointUsesItsRealClientAndStructuredNativeCookieMutations(): void
    {
        if (!class_exists(\PeanutAdmin\Modules\Identity\Auth\TenantAuthService::class)) {
            self::markTestSkipped('Requires official module Identity.');
        }
        $auth = new TenantAuthService($this->createStub(TenantAuthRepository::class), new PasswordHasher(), new SystemClock(), new TokenIssuer(), str_repeat('t', 32));
        $endpoint = new TenantAuthEndpoint($auth);
        $old = $endpoint->refreshCookieName('pa_tat_old');
        $now = new DateTimeImmutable();
        $context = TenantContext::fromValidatedSession(new ValidatedTenantSession(1, 'synthetic', 11, 21, 31, $auth->client()->key, $now, 1, 1), 'cookie-contract');
        $authentication = new TenantAuthentication(new TenantTokenPair(new RawToken('pa_tat_new'), new RawToken('pa_trt_new'), $now, $now), $context);
        $response = (new ReflectionMethod($endpoint, 'authenticated'))->invoke($endpoint, $authentication, 'cookie-contract', [$old]);
        self::assertSame([], $response->headers);
        self::assertSame([$old => null, $endpoint->refreshCookieName('pa_tat_new') => 'pa_trt_new'], $response->cookies);
        self::assertSame('pa_tat_new', $response->body['data']['access_token']);
        self::assertSame($now, $response->refreshExpiresAt);
        self::assertCount(2, $this->queued($response->cookies));
    }

    public function testRefreshFailureMappingDoesNotClearAnyBrowserSessionCookie(): void
    {
        $problem = (new ApiProblemMapper())->map(new PlatformRefreshCredentialException(new AuthException('AUTH_TOKEN_INVALID', 401)));
        self::assertNotNull($problem);
        self::assertSame(40100, $problem->responseCode);
        self::assertSame([], $problem->headers);
    }

    public function testTenantExpectedAccessAndOriginChecksStillRejectBeforePersistence(): void
    {
        if (!interface_exists(\PeanutAdmin\Modules\Identity\Auth\TenantAuthRepository::class)) {
            self::markTestSkipped('Requires official module Identity.');
        }
        $repository = $this->createMock(TenantAuthRepository::class);
        $repository->expects(self::never())->method('sessionByTokenHash');
        $endpoint = new TenantAuthEndpoint(new TenantAuthService($repository, new PasswordHasher(), new SystemClock(), new TokenIssuer(), str_repeat('t', 32)));
        foreach ([['', true], ['pa_tat_selected', false]] as [$accessToken, $trustedOrigin]) {
            try {
                $endpoint->refresh('pa_trt_refresh', $accessToken, $trustedOrigin, '127.0.0.1', null, 'cookie-contract', 11);
                self::fail('Invalid expected access or origin must not refresh a session.');
            } catch (AuthException $error) {
                self::assertSame('AUTH_TOKEN_INVALID', $error->errorCode);
            }
        }
    }
}
