<?php

declare(strict_types=1);

namespace app\adminapi\controller\auth;

use app\adminapi\controller\BaseAdminController;
use PeanutAdmin\Kernel\Authorization\Application\AdminAccessException;
use PeanutAdmin\Modules\Identity\Platform\Application\PlanLicenseAdminService;

final class TenantLicenseController extends BaseAdminController
{
    public function detail(PlanLicenseAdminService $plans)
    {
        $actor = $this->tenantAdminContext();
        if (!$this->tenantAdminActor()->root) {
            throw new AdminAccessException('TENANT_LICENSE_READ_FORBIDDEN', 403, '只有租户负责人可以查看套餐授权。');
        }
        return $this->data($plans->tenantLicense($actor->tenantId, includeMenus: false));
    }
}
