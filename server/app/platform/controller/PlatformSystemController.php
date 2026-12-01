<?php

declare(strict_types=1);

namespace app\platform\controller;

use app\common\infrastructure\runtime\FileCache;

final class PlatformSystemController extends BasePlatformController
{
    public function clearCache()
    {
        FileCache::clearRebuildable();
        return $this->success('缓存已更新');
    }
}
