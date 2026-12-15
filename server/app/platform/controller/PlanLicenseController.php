<?php

declare(strict_types=1);

namespace app\platform\controller;

use think\App;

use PeanutAdmin\Modules\Identity\Platform\Application\PlanLicenseAdminService;
use app\common\services\authorization\DevelopmentGrantDelta;

final class PlanLicenseController extends BasePlatformController
{
    public function __construct(App $app, protected readonly PlanLicenseAdminService $plans)
    {
        parent::__construct($app);
    }
    public function lists()
    {
        $menuPlanId = $this->request->get('menu_plan_id');
        if ($menuPlanId !== null) {
            return $this->data($this->plans->menuEntitlements($this->positiveInteger($menuPlanId)));
        }
        $page = $this->positiveInteger($this->request->get('page', 1));
        $pageSize = $this->positiveInteger($this->request->get('page_size', 20));
        return $this->data($this->plans->plans($page, $pageSize));
    }

    public function create()
    {
        return $this->data($this->plans->savePlan($this->platformContext->core, $this->request->post(), true));
    }

    public function update()
    {
        $input = $this->request->put();
        if (array_key_exists('development_delta', $input)) {
            return $this->data($this->developmentDelta($input));
        }
        if (array_key_exists('menu_ids', $input)) {
            return $this->data($this->plans->saveMenuEntitlements($this->platformContext->core, $input));
        }
        return $this->data($this->plans->savePlan($this->platformContext->core, $input, false));
    }

    private function developmentDelta(array $input): array
    {
        DevelopmentGrantDelta::enabled();
        DevelopmentGrantDelta::assertRequest($input, ['development_delta', 'id', 'tenant_id', 'menu_ids', 'confirm_sha256', 'change_reason']);
        $id = DevelopmentGrantDelta::target($input['id'] ?? null, env('PEANUT_DEV_GRANT_PLAN_ID', ''));
        $tenant = DevelopmentGrantDelta::target($input['tenant_id'] ?? null, env('PEANUT_DEV_GRANT_TENANT_ID', ''));
        $code = (string) env('PEANUT_DEV_GRANT_PLAN_CODE', '');
        $wanted = DevelopmentGrantDelta::keys($input['menu_ids'] ?? null, true);
        $actor = $this->platformContext->core;
        $confirmed = array_key_exists('confirm_sha256', $input);
        $run = function () use ($input, $id, $tenant, $code, $wanted, $actor, $confirmed): array {
            $snapshot = $this->plans->developmentTestPlan($id, $tenant, $code, $confirmed);
            $available = array_column(array_filter($snapshot['menus'], static fn(array $menu): bool => $menu['assignable']), 'id');
            $preview = DevelopmentGrantDelta::preview('plan_menu', $tenant, $id, $code, (int) $snapshot['revision'],
                'platform:' . $actor->operatorId, ['menu_ids' => $snapshot['menu_ids']],
                ['menu_ids' => $wanted], ['menu_ids' => $available]);
            return DevelopmentGrantDelta::execute($input, $preview, function (array $next) use ($actor, $id, $snapshot, $input): void {
                $this->plans->saveMenuEntitlements($actor, [
                    'id' => $id, 'expected_revision' => $snapshot['revision'], 'menu_ids' => array_map('intval', $next['menu_ids']),
                    'change_reason' => $input['change_reason'],
                ]);
            });
        };
        return $confirmed ? \think\facade\Db::transaction($run) : $run();
    }

    public function license()
    {
        $tenantId = $this->request->get('tenant_id');
        if ($tenantId !== null) {
            return $this->data($this->plans->tenantLicense($this->positiveInteger($tenantId)));
        }
        return $this->data($this->plans->tenantLicenses(
            $this->positiveInteger($this->request->get('page', 1)),
            $this->positiveInteger($this->request->get('page_size', 20)),
        ));
    }

    public function updateLicense()
    {
        return $this->data($this->plans->saveLicense($this->platformContext->core, $this->request->put()));
    }

    private function positiveInteger(mixed $value): int
    {
        if ((!is_int($value) && !is_string($value))
            || preg_match('/^[1-9][0-9]*$/D', (string) $value) !== 1
            || filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false) {
            throw \PeanutAdmin\Kernel\Authorization\Application\AdminAccessException::invalid('PLAN_INPUT_INVALID', 'A positive integer is required.');
        }
        return (int) $value;
    }
}
