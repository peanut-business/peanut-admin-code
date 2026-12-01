<?php

declare(strict_types=1);

namespace app\platform\controller;

use app\platform\query\PlatformRoleNodeSource;
use PeanutAdmin\Kernel\Authorization\Application\AdminAccessException;
use PeanutAdmin\Modules\Identity\Contract\PlatformRoleNodeWriteContract;
use think\App;

/**
 * Native Platform role authorization adapter. Identity owns validation, permissions,
 * trusted node re-resolution, transaction, revision CAS and audit.
 */
final class PlatformRoleNodeWriteController extends BasePlatformController
{
    public function __construct(
        App $app,
        private readonly PlatformRoleNodeWriteContract $writes,
        private readonly PlatformRoleNodeSource $source,
    ) {
        parent::__construct($app);
    }

    public function roleNodes()
    {
        if ($this->platformContext === null) {
            throw \app\common\http\ApiProblem::fromEnvelope('Platform authentication is required.', null, 40100);
        }
        if (!method_exists($this->writes, 'read')) {
            throw AdminAccessException::conflict('PLATFORM_DIRECT_AUTHORIZATION_INACTIVE', 'The direct role source is not available.');
        }
        return $this->data($this->writes->read(
            $this->platformContext->core,
            $this->request->get(),
            $this->source->authoritativeCandidate(...),
        ));
    }

    public function prepare()
    {
        if ($this->platformContext === null) {
            throw \app\common\http\ApiProblem::fromEnvelope('Platform authentication is required.', null, 40100);
        }
        return $this->data($this->writes->prepare(
            $this->platformContext->core,
            $this->request->post(),
            fn(array $candidate): array => $this->source->authoritativeCandidate($candidate),
        ));
    }

    public function save()
    {
        if ($this->platformContext === null) {
            throw \app\common\http\ApiProblem::fromEnvelope('Platform authentication is required.', null, 40100);
        }
        return $this->data($this->writes->save(
            $this->platformContext->core,
            $this->request->post(),
            $this->source->authoritativeCandidate(...),
            requireDirect: true,
        ));
    }
}
