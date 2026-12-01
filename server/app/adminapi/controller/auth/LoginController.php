<?php

declare(strict_types=1);

namespace app\adminapi\controller\auth;

use app\adminapi\controller\BaseAdminController;
use app\adminapi\services\auth\LoginApplicationService;
use app\adminapi\services\auth\TenantSessionInfoQuery;
use app\adminapi\http\AdminTokenExtractor;
use app\adminapi\validate\auth\LoginValidate;
use think\App;

class LoginController extends BaseAdminController
{
    public function __construct(
        App $app,
        private readonly LoginApplicationService $loginApplication,
    ) {
        parent::__construct($app);
    }

    public function login()
    {
        $params = $this->request->post();

        // 管理端登录表单提交 username，业务层统一映射为管理员账号。
        $params['account']  = trim((string) ($params['account'] ?? $params['username'] ?? ''));
        $params['terminal'] = (int) ($params['terminal'] ?? 1);

        $this->validate($params, LoginValidate::class);
        return $this->data($this->loginApplication->login($this->request, $params));
    }

    public function info(TenantSessionInfoQuery $sessionInfo)
    {
        return $this->data($sessionInfo->get($this->adminInfo));
    }

    public function logout()
    {
        $token = AdminTokenExtractor::tokenFromRequest($this->request);
        if ($token !== '') {
            $this->loginApplication->logout($token);
        }

        return $this->success('退出成功');
    }
}
