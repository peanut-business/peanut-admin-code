<?php

declare(strict_types=1);

namespace app\api\middleware;

use PeanutAdmin\Modules\Member\Contract\MemberAccessTokens;
use PeanutAdmin\Modules\Member\Contract\MemberQueries;
use app\common\execution\ExecutionContextStore;
use app\common\execution\CurrentExecutionContext;
use app\common\http\RequestTrace;
use app\common\contract\authorization\ConsumerMemberAccessPolicy;
use app\common\contract\authorization\ConsumerTenantAccessPolicy;
use app\common\execution\ConsumerExecutionContext;
use app\common\http\ApiProblem;
use app\common\infrastructure\member\MemberApiTenantContextResolver;
use app\common\infrastructure\module\OfficialModuleMiddleware;
use app\common\services\authorization\AllowActiveTenantConsumerPolicy;

/**
 * 用户端登录中间件
 *
 * 挂载到需要登录的路由组上；未挂载的路由无需 token。
 */
class CheckTokenMiddleware
{
    public function __construct(
        private readonly CurrentExecutionContext $executionContext,
        private readonly MemberQueries $members,
        private readonly ExecutionContextStore $executionContexts,
        private readonly MemberApiTenantContextResolver $tenantContexts,
        private readonly MemberAccessTokens $tokens,
        private readonly ConsumerMemberAccessPolicy $memberPolicy,
        private readonly ConsumerTenantAccessPolicy $tenantPolicy = new AllowActiveTenantConsumerPolicy(),
    ) {}

    public function handle($request, \Closure $next, ?string $operation = null)
    {
        $token = self::bearerToken((string) $request->header('Authorization', ''));

        if (empty($token)) {
            throw ApiProblem::fromEnvelope('请求缺少 token', null, 40100);
        }

        try {
            $verifiedToken = $this->tokens->parseSessionToken($token);
            $memberId = $verifiedToken['member_id'];
        } catch (\UnexpectedValueException) {
            throw ApiProblem::fromEnvelope('登录超时，请重新登录', null, 40100);
        }

        try {
            $requestId = RequestTrace::id($this->executionContext, $request, 'member');
            $memberContext = $this->tenantContexts->resolve(
                $memberId,
                $token,
                $requestId,
                $verifiedToken['tenant_id'],
            );
        } catch (\DomainException|\UnexpectedValueException|\InvalidArgumentException) {
            throw ApiProblem::fromEnvelope('租户上下文不可用', null, 40300);
        } catch (\Throwable $exception) {
            \think\facade\Log::error('MEMBER_TENANT_CONTEXT_RESOLVE_FAILED', [
                'member_id' => $memberId,
                'exception' => $exception::class,
                'message' => $exception->getMessage(),
            ]);
            throw $exception;
        }

        $routeOperation = method_exists($request, 'rule')
            ? $request->rule()?->getOption('peanut_member_operation')
            : null;
        $operation = trim((string) ($operation ?? $routeOperation));
        if ($operation === '') {
            $operation = sprintf('http.member.%s.%s', strtolower($request->method()), trim($request->pathinfo(), '/'));
        }
        return $this->executionContexts->runHttp(
            ConsumerExecutionContext::member($memberContext, $operation),
            function () use ($memberContext, $memberId, $operation, $next, $request) {
                $member = $this->members->identity($memberContext, $memberId);
                if ($member === null) {
                    throw ApiProblem::fromEnvelope('账号不存在', null, 40100);
                }
                if (!$member->status) {
                    throw ApiProblem::fromEnvelope('账号已被禁用', null, 40300);
                }

                if (!self::delegatesToModuleMiddleware($request)
                    && !$this->tenantPolicy->allows($memberContext->tenantId, '', $operation)) {
                    throw ApiProblem::fromEnvelope('租户未开放此操作', null, 40300);
                }

                if (!$this->memberPolicy->allows($memberContext, $operation)) {
                    throw ApiProblem::fromEnvelope('暂无操作权限', null, 40300);
                }

                return $next($request);
            },
        );
    }

    private static function delegatesToModuleMiddleware(object $request): bool
    {
        if (!method_exists($request, 'rule')) {
            return false;
        }
        $middleware = $request->rule()?->getOption('middleware');
        if (!is_array($middleware)) {
            return false;
        }
        foreach ($middleware as $entry) {
            $class = is_array($entry) ? ($entry[0] ?? null) : $entry;
            if ($class === OfficialModuleMiddleware::class) {
                return true;
            }
        }
        return false;
    }

    private static function bearerToken(string $authorization): string
    {
        return preg_match(
            '/^Bearer +([A-Za-z0-9_-]+\.[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+)$/iD',
            $authorization,
            $matches,
        ) === 1 ? $matches[1] : '';
    }

}
