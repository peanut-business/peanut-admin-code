<?php

declare(strict_types=1);

namespace app\common\services\audit;

use app\common\infrastructure\audit\OperationLogProjection;
use app\common\policy\audit\RedactionPolicy;
use app\common\contract\audit\AuditActor;
use app\common\contract\audit\AuditEvent;
use app\common\contract\audit\AuditResource;
use app\common\contract\audit\AuditTrace;
use app\common\execution\CurrentExecutionContext;
use PeanutAdmin\Kernel\Audit\AuditOutcome;
use PeanutAdmin\Kernel\Support\FieldDiffCalculator;
use PeanutAdmin\Modules\Identity\Audit\AuditService;
use PeanutAdmin\Modules\Identity\Audit\Model\TenantAuditEventRecord;
use PeanutAdmin\Modules\Identity\Contract\AdminDirectoryQuery;
use PeanutAdmin\Kernel\Auth\TenantContext;
use think\facade\Db;

final class AuditContractHost
{
    private const CRUD_FIELD_DIFF = 'crud.field_diff';
    private OperationLogProjection $operationLogs;
    private AuditService $identityAudit;

    public function __construct(?CurrentExecutionContext $execution, ?AuditService $identityAudit = null)
    {
        $this->operationLogs = new OperationLogProjection($execution);
        $this->identityAudit = $identityAudit ?? new AuditService();
    }

    public function record(AuditEvent $event): void
    {
        if ($event->projection === AuditEvent::OPERATION_LOG) {
            Db::transaction(function () use ($event): void {
                $this->operationLogs->append($event);
                $this->appendTenantEvent($event);
            });
            return;
        }
        if ($event->projection === AuditEvent::PLATFORM) {
            $this->appendPlatformEvent($event);
            return;
        }
        $this->appendTenantEvent($event);
    }

    /** @param array<string, array{before: mixed, after: mixed}> $diff */
    public function recordCrudFieldDiff(TenantContext $context, AuditResource $resource, array $diff): void
    {
        $this->recordBusinessChange($context, $resource, $diff);
    }

    /**
     * Pass two allowlisted snapshots, or one explicit field => {before, after} map.
     * Call inside the mutation transaction after authorizing the resource.
     */
    public function recordBusinessChange(
        TenantContext $context,
        AuditResource $resource,
        array $before,
        ?array $after = null,
    ): void {
        // Normalize ORM objects before comparison and recursive redaction.
        [$before, $after] = json_decode(
            json_encode([$before, $after], JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE),
            true, 512, JSON_THROW_ON_ERROR,
        );
        if ($after === null) {
            $diff = $before;
            $before = $after = [];
            foreach ($diff as $field => $pair) {
                if (!is_array($pair) || !array_key_exists('before', $pair) || !array_key_exists('after', $pair)) {
                    throw new \InvalidArgumentException('AUDIT_FIELD_DIFF_INVALID');
                }
                $before[$field] = $pair['before'];
                $after[$field] = $pair['after'];
            }
        }
        $changes = (new FieldDiffCalculator())->calculate($before, $after);
        $before = RedactionPolicy::sanitize(array_intersect_key($before, $changes));
        $after = RedactionPolicy::sanitize(array_intersect_key($after, $changes));
        if ($before === $after) {
            return;
        }
        $this->record(new AuditEvent(
            AuditEvent::TENANT,
            $context->tenantId,
            AuditActor::tenantMember($context),
            self::CRUD_FIELD_DIFF,
            'update',
            $resource,
            null,
            new AuditTrace($context->requestId),
            AuditOutcome::Success,
            null,
            before: $before,
            after: $after,
        ));
    }

    /** Read the latest changes for an already authorized resource and its current field allowlist. */
    public function crudFieldHistory(TenantContext $context, AuditResource $resource, array $fields): array
    {
        return $this->businessFieldHistory($context, $resource, $fields);
    }

    /** The caller owns object authorization and the current readable field allowlist.
     * @param list<string>|array<string,mixed> $fields
     */
    public function businessFieldHistory(TenantContext $context, AuditResource $resource, array $fields): array
    {
        if (array_is_list($fields)) {
            $fields = array_fill_keys($fields, true);
        }
        if ($fields === []) {
            return [];
        }
        $rows = TenantAuditEventRecord::where('tenant_id', $context->tenantId)
            ->where('event_type', self::CRUD_FIELD_DIFF)
            ->where('target_resource_type', $resource->type)
            ->where('target_resource_id', $resource->id)
            // The table's text collation is case-insensitive; resource identifiers may not be.
            ->whereRaw('HEX(target_resource_type) = ? AND HEX(target_resource_id) = ?', [
                strtoupper(bin2hex($resource->type)), strtoupper(bin2hex($resource->id)),
            ])
            ->field('id, occurred_at, before_json, after_json, actor_tenant_id, actor_tenant_member_id')
            ->order('occurred_at', 'desc')->order('id', 'desc')->limit(30)->select();
        $history = [];
        foreach ($rows as $row) {
            $before = $row->getAttr('before_json') ?? [];
            $after = $row->getAttr('after_json') ?? [];
            if ($before === ['_redacted' => 'payload_unavailable'] || $after === ['_redacted' => 'payload_unavailable']) {
                continue;
            }
            $before = RedactionPolicy::sanitize(array_intersect_key($before, $fields));
            $after = RedactionPolicy::sanitize(array_intersect_key($after, $fields));
            if ($before !== $after) {
                $history[] = [
                    'id' => (string) $row->getAttr('id'),
                    'occurred_at' => (string) $row->getAttr('occurred_at'),
                    'actor_member_id' => (int) $row->getAttr('actor_tenant_id') === $context->tenantId
                        && (int) $row->getAttr('actor_tenant_member_id') > 0
                        ? (int) $row->getAttr('actor_tenant_member_id') : null,
                    'before' => $before,
                    'after' => $after,
                ];
            }
        }
        $actorIds = array_values(array_unique(array_filter(array_column($history, 'actor_member_id'))));
        // Current display names, not historical snapshots. One bounded tenant-scoped lookup.
        $names = $actorIds === [] ? [] : app(AdminDirectoryQuery::class)->memberDisplayNames($context, $actorIds);
        foreach ($history as &$entry) {
            $entry['actor_name'] = $names[$entry['actor_member_id']] ?? null;
        }
        unset($entry);
        return $history;
    }

    public function recordOperationLog(
        TenantContext $context,
        int $adminId,
        string $username,
        string $ip,
        string $uri,
        string $method,
        mixed $params,
        AuditOutcome $outcome = AuditOutcome::Success,
        ?string $reasonCode = null,
        int $httpStatus = 200,
    ): void {
        $this->record(AuditEvent::operationLog(
            $context,
            $adminId,
            $username,
            $ip,
            $uri,
            $method,
            $params,
            $outcome,
            $reasonCode,
            $httpStatus,
        ));
    }

    public function appendPlatform(
        string $eventType,
        string $action,
        string $requestId,
        ?int $operatorId,
        ?int $accountId,
        array $metadata = [],
    ): void {
        $this->recordPlatform($eventType, $action, $requestId, $operatorId, $accountId, $metadata);
    }

    public function appendTenantSystem(
        int $tenantId,
        string $eventType,
        string $action,
        string $requestId,
        array $metadata = [],
    ): void {
        $this->recordTenantSystem($tenantId, $eventType, $action, $requestId, $metadata);
    }

    public function recordPlatform(
        string $eventType,
        string $operation,
        string $requestId,
        ?int $operatorId,
        ?int $accountId,
        array $metadata = [],
        AuditOutcome $outcome = AuditOutcome::Success,
        ?string $reasonCode = null,
        ?AuditResource $resource = null,
    ): void {
        $this->record(AuditEvent::platform(
            $eventType,
            $operation,
            $requestId,
            $operatorId,
            $accountId,
            $metadata,
            $outcome,
            $reasonCode,
            $resource,
        ));
    }

    public function recordTenantSystem(
        int $tenantId,
        string $eventType,
        string $operation,
        string $requestId,
        array $metadata = [],
        AuditOutcome $outcome = AuditOutcome::Success,
        ?string $reasonCode = null,
        ?AuditResource $resource = null,
    ): void {
        $this->record(AuditEvent::tenantSystem(
            $tenantId,
            $eventType,
            $operation,
            $requestId,
            $metadata,
            $outcome,
            $reasonCode,
            $resource,
        ));
    }

    public function appendTenantMember(
        TenantContext $context,
        string $eventType,
        string $action,
        ?string $targetResourceType = null,
        ?string $targetResourceId = null,
        ?string $boundaryTargetType = null,
        ?string $boundaryTargetId = null,
        int $targetCount = 0,
        ?string $targetSetDigest = null,
        array $metadata = [],
    ): void {
        $this->record(AuditEvent::tenantMember(
            $context,
            $eventType,
            $action,
            $targetResourceType === null || $targetResourceId === null
                ? null
                : new AuditResource($targetResourceType, $targetResourceId),
            $boundaryTargetType === null || $boundaryTargetId === null
                ? null
                : new AuditResource($boundaryTargetType, $boundaryTargetId),
            $targetCount,
            $targetSetDigest,
            $metadata,
        ));
    }

    public function appendTenantPlatformOperator(
        int $tenantId,
        int $operatorId,
        int $accountId,
        string $eventType,
        string $action,
        string $requestId,
        array $metadata = [],
    ): void {
        $this->record(AuditEvent::tenantPlatformOperator(
            $tenantId,
            $operatorId,
            $accountId,
            $eventType,
            $action,
            $requestId,
            $metadata,
        ));
    }

    private function appendPlatformEvent(AuditEvent $event): void
    {
        $actor = $event->actor;
        $this->identityAudit->appendPlatformEvent(
            $event->eventType,
            $event->operation,
            $event->outcome->value,
            $event->reasonCode,
            $actor->platformOperatorId,
            $actor->accountId,
            $event->resource?->type,
            $event->resource?->id,
            $event->trace->requestId,
            $event->trace->operationId,
            $event->trace->ipAddress,
            $event->trace->userAgentHash,
            RedactionPolicy::nullableJson($event->before),
            RedactionPolicy::nullableJson($event->after),
            RedactionPolicy::nullableJson($event->metadata),
        );
    }

    private function appendTenantEvent(AuditEvent $event): void
    {
        if ($event->tenantId === null) {
            throw new \InvalidArgumentException('AUDIT_TENANT_REQUIRED');
        }
        $actor = $event->actor;
        $this->identityAudit->appendTenantEvent(
            $event->tenantId,
            $event->eventType,
            $event->operation,
            $event->outcome->value,
            $event->reasonCode,
            $actor->type === AuditActor::TENANT_MEMBER || $actor->type === AuditActor::TENANT_SYSTEM
                ? $actor->tenantId
                : null,
            $actor->tenantMemberId,
            $actor->accountId,
            $actor->platformOperatorId,
            $actor->type,
            $event->resource?->type,
            $event->resource?->id,
            $event->boundaryTarget?->type,
            $event->boundaryTarget?->id,
            $event->targetCount,
            $event->targetSetDigest,
            RedactionPolicy::nullableJson($event->authorizationBasis),
            $event->trace->requestId,
            $event->trace->operationId,
            $event->trace->ipAddress,
            $event->trace->userAgentHash,
            RedactionPolicy::nullableJson($event->before),
            RedactionPolicy::nullableJson($event->after),
            RedactionPolicy::nullableJson($event->metadata),
        );
    }
}
