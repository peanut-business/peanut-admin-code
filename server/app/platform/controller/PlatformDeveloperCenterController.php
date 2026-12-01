<?php

declare(strict_types=1);

namespace app\platform\controller;

use app\common\http\ApiProblem;
use app\platform\services\developer\DeveloperCacheCatalog;
use think\App;

use app\platform\services\developer\DeveloperCenterCatalogService;

final class PlatformDeveloperCenterController extends BasePlatformController
{
    public function __construct(App $app, protected readonly DeveloperCenterCatalogService $developerCatalog)
    {
        parent::__construct($app);
    }
    public function catalog()
    {
        if ($this->request->get('section') === 'cache') {
            if (!DeveloperCacheCatalog::available($this->app)) {
                throw ApiProblem::fromEnvelope('缓存目录仅在开发环境中可用。', null, 40300);
            }
            return $this->data(DeveloperCacheCatalog::snapshot($this->app));
        }
        $moduleKey = trim((string) $this->request->get('module_key', ''));
        return $this->data($this->developerCatalog->snapshot($moduleKey === '' ? null : $moduleKey));
    }
}
