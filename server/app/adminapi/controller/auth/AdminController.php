<?php

declare(strict_types=1);

namespace app\adminapi\controller\auth;

use think\App;

use app\adminapi\controller\BaseAdminController;
use app\adminapi\services\auth\AdminApplicationService;
use app\adminapi\validate\auth\AdminValidate;
use app\adminapi\validate\auth\EditSelfValidate;

class AdminController extends BaseAdminController
{
    public function __construct(App $app, protected readonly AdminApplicationService $admins)
    {
        parent::__construct($app);
    }
    public function lists()
    {
        $params = $this->admins->normalizeInput($this->request->get());
        $this->validate($params, AdminValidate::class . '.lists');
        return $this->data($this->admins->lists($this->tenantAdminContext(), $params));
    }

    public function detail()
    {
        $params = ['id' => $this->memberId($this->request->get('id'))];
        return $this->data($this->admins->detail($this->tenantAdminContext(), $params['id']));
    }

    public function self()
    {
        return $this->data($this->admins->detail($this->tenantAdminContext(), $this->adminId));
    }
    public function editSelf()
    {
        $params = $this->request->post();
        $this->validate($params, EditSelfValidate::class);
        $this->admins->editSelf(
            $this->tenantAdminContext(),
            $this->adminId,
            $params,
            $this->request->ip(),
            $this->request->header('User-Agent', ''),
        );
        return $this->success('操作成功');
    }

    public function add()
    {
        $params = $this->admins->normalizeInput($this->request->post());
        $this->validate($params, $this->admins->validationRules('add'));
        $this->admins->add($this->tenantAdminContext(), $params);
        return $this->success('操作成功');
    }

    public function superAdminRecoveryCandidates()
    {
        $params = $this->request->get();
        if (array_diff(array_keys($params), ['page_no', 'page_size', 'search']) !== []
            || (array_key_exists('search', $params) && !is_string($params['search']))) {
            throw \PeanutAdmin\Kernel\Authorization\Application\AdminAccessException::invalid(
                'MEMBER_RECOVERY_INPUT_INVALID', 'Invalid recovery search fields.');
        }
        $this->validate($params, ['page_no' => 'integer|between:1,100000', 'page_size' => 'integer|between:1,100',
            'search' => 'max:120']);
        return $this->data($this->admins->superAdminRecoveryCandidates($this->tenantAdminContext(),
            (int) ($params['page_no'] ?? 1), (int) ($params['page_size'] ?? 25), trim((string) ($params['search'] ?? ''))));
    }

    public function recoverSuperAdmin()
    {
        $params = $this->request->post();
        if (array_diff(array_keys($params), ['id', 'expected_revision', 'change_reason']) !== []
            || !is_string($params['change_reason'] ?? null)) {
            throw \PeanutAdmin\Kernel\Authorization\Application\AdminAccessException::invalid(
                'MEMBER_RECOVERY_INPUT_INVALID', 'Invalid recovery request fields.');
        }
        $this->validate($params, ['id' => 'require', 'expected_revision' => 'require', 'change_reason' => 'require|max:500']);
        $this->admins->recoverSuperAdmin($this->tenantAdminContext(), $this->memberId($params['id']),
            $this->memberId($params['expected_revision']), (string) $params['change_reason']);
        return $this->success('操作成功');
    }

    public function edit()
    {
        $params = $this->admins->normalizeInput($this->request->post());
        $this->validate($params, $this->admins->validationRules('edit'));
        $this->admins->edit($this->tenantAdminContext(), $params);
        return $this->success('操作成功');
    }

    public function delete()
    {
        $params = ['id' => $this->memberId($this->request->post('id'))];
        $this->admins->delete($this->tenantAdminContext(), $params['id'], $this->adminId);
        return $this->success('操作成功');
    }

    public function updateStatus()
    {
        $params = [
            'id' => $this->memberId($this->request->post('id')),
            'disable' => $this->request->post('disable'),
        ];
        $this->validate($params, ['disable' => [
            'require', static fn(mixed $value): bool => in_array($value, [0,1,'0','1'], true),
        ]]);
        $this->admins->updateStatus($this->tenantAdminContext(), $params['id'], (int) $params['disable'], $this->adminId);
        return $this->success('操作成功');
    }

    private function memberId(mixed $value): int
    {
        $this->validate(['id' => $value], ['id' => [
            'require', static fn(mixed $id): bool => (is_int($id) || is_string($id))
                && preg_match('/^[1-9][0-9]*$/D', (string) $id) === 1
                && filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) !== false,
        ]]);
        return (int) $value;
    }
}
