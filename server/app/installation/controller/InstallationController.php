<?php

declare(strict_types=1);

namespace app\installation\controller;

use app\BaseController;
use app\common\exception\installation\InstallationExecutionException;
use app\common\traits\ApiResponseTrait;
use app\common\services\installation\InstallationExecutionHost;
use app\common\services\installation\InstallationConfigurationHost;
use app\common\services\installation\InstallationPreflightHost;
use think\facade\Config;
use think\App;
use PeanutAdmin\Kernel\Identity\PasswordPolicy;

final class InstallationController extends BaseController
{
    use ApiResponseTrait;

    public function __construct(
        App $app,
        private readonly InstallationConfigurationHost $configuration,
    ) {
        parent::__construct($app);
    }

    public function configuration()
    {
        return $this->data($this->configuration->status(
            InstallationPreflightHost::configuredDatabase(Config::get('database', [])),
            $this->usesBaseEnvironment(),
        ))->header(['Cache-Control' => 'no-store']);
    }

    /** The PHP owner observes the original lock; the proxy needs no private mount. */
    public function page()
    {
        if (InstallationExecutionHost::hasCompletionLock($this->app->getRootPath())) {
            return \think\Response::create('', 'html', 404)->header(['Cache-Control' => 'no-store']);
        }
        $html = file_get_contents($this->app->getRootPath() . 'public/install/index.html');
        if (!is_string($html)) {
            throw new \RuntimeException('INSTALL_PAGE_UNAVAILABLE');
        }
        return \think\Response::create($html, 'html')->header(['Cache-Control' => 'no-store']);
    }

    public function environment()
    {
        $serverRoot = $this->app->getRootPath();
        $report = (new InstallationPreflightHost($serverRoot))->inspect(false);
        return $this->data($report + ['stage' => 'environment', 'writes' => ['outcome' => 'none'],
            'safe_retry' => true,
            'completion_lock_present' => InstallationExecutionHost::hasCompletionLock($serverRoot)]);
    }

    public function databaseCheck()
    {
        return $this->data($this->host()->databaseCheck());
    }

    /** Public limits only; shares the same resolved implementation as credential writes. */
    public function passwordPolicy(PasswordPolicy $passwords)
    {
        return $this->data([
            'minimum_length' => $passwords->minimumLength(),
            'maximum_length' => $passwords->maximumLength(),
            'length_unit' => 'utf8_bytes',
            ...$passwords->requirements(),
        ]);
    }

    public function configure()
    {
        $this->assertSameOrigin();
        return $this->data($this->configuration->configure(
            $this->setupToken(),
            (string) Config::get('peanut.installation.setup_token', ''),
            $this->request->post(),
            $this->usesBaseEnvironment()
                && InstallationPreflightHost::configuredDatabase(Config::get('database', [])) === null,
        ));
    }

    private function usesBaseEnvironment(): bool
    {
        return trim((string) $this->app->env->get('env_name', '')) === '';
    }

    public function status()
    {
        return $this->data($this->host()->status());
    }

    public function entryStatus()
    {
        return $this->data([
            'installed' => InstallationExecutionHost::hasCompletionLock($this->app->getRootPath()),
            'deployment_mode' => (string) Config::get('deployment.mode', ''),
        ]);
    }

    public function execute()
    {
        $this->assertSameOrigin();
        return $this->data($this->host()->executeGuided($this->setupToken(), $this->request->post()));
    }

    private function assertSameOrigin(): void
    {
        if (!$this->sameOriginRequest()) {
            throw new InstallationExecutionException(
                'INSTALL_REQUEST_ORIGIN_INVALID',
                '安装请求来源无效。',
                403,
                null,
                ['stage' => 'request_admission',
                    'remedy' => '从安装页面所在的同源地址重新发起请求。',
                    'writes' => ['outcome' => 'none']],
            );
        }
    }

    private function host(): InstallationExecutionHost
    {
        return $this->app->make(InstallationExecutionHost::class);
    }

    private function setupToken(): string
    {
        $authorization = trim((string) $this->request->header('Authorization', ''));
        return str_starts_with($authorization, 'Bearer ')
            ? trim(substr($authorization, strlen('Bearer ')))
            : '';
    }

    private function sameOriginRequest(): bool
    {
        $fetchSite = strtolower(trim((string) $this->request->header('Sec-Fetch-Site', '')));
        if ($fetchSite === 'cross-site') {
            return false;
        }
        $origin = trim((string) $this->request->header('Origin', ''));
        if ($origin === '') {
            return true;
        }
        $originHost = parse_url($origin, PHP_URL_HOST);
        $requestHost = explode(':', strtolower((string) $this->request->host()))[0];
        return is_string($originHost) && hash_equals($requestHost, strtolower($originHost));
    }
}
