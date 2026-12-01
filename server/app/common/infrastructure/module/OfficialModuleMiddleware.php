<?php

declare(strict_types=1);

namespace app\common\infrastructure\module;

use app\common\http\ApiProblem;
use PeanutAdmin\Kernel\Module\ModuleException;

/** Admits the module and operation for the current execution context. */
final class OfficialModuleMiddleware
{
    public function __construct(private readonly ModuleExecutionBoundary $modules) {}

    public function handle($request, \Closure $next, string $moduleKey, string $operation)
    {
        try {
            $this->modules->assertHttp($moduleKey, $operation);
        } catch (ApiProblem $problem) {
            throw $problem;
        } catch (ModuleException $exception) {
            $status = in_array($exception->errorCode, ['MODULE_NOT_INSTALLED', 'MODULE_INSTALLATION_FAILED'], true)
                ? 50300
                : 40300;
            throw ApiProblem::fromEnvelope('模块当前不可用', ['error_code' => $exception->errorCode], $status);
        } catch (\Throwable) {
            throw ApiProblem::fromEnvelope('模块当前不可用', null, 50300);
        }

        return $next($request);
    }
}
