<?php
declare(strict_types=1);

namespace Acme\Modules\ReferenceChain\Service;

use Acme\Modules\ReferenceChain\Contract\ReferenceChainCommands;
use app\common\contract\authorization\AdminAuthorizationQuery;
use app\common\contract\module\ModuleQualificationQuery;
use PeanutAdmin\Kernel\Auth\TenantContext;
use RuntimeException;
use think\db\Raw;
use think\facade\Db;

final readonly class ReferenceChainService implements ReferenceChainCommands
{
    public function __construct(
        private AdminAuthorizationQuery $authorization,
        private ModuleQualificationQuery $modules,
    ) {}

    public function create(TenantContext $context, string $reference): array
    {
        $reference = trim($reference);
        if ($reference === '' || strlen($reference) > 120) {
            throw new RuntimeException('REFERENCE_CHAIN_REFERENCE_INVALID');
        }
        $this->assertPermission($context);
        return Db::transaction(function () use ($context, $reference): array {
            $this->assertEnabled($context->tenantId);
            $id = $this->intId(Db::name('acme_reference_chain_record')->insertGetId([
                'tenant_id' => $context->tenantId,
                'reference' => $reference,
                'created_at' => new Raw('UTC_TIMESTAMP(3)'),
            ]));
            return $this->row($context->tenantId, $id);
        });
    }

    public function list(TenantContext $context, int $limit = 50, int $afterId = 0): array
    {
        if ($limit < 1 || $limit > 100) {
            throw new RuntimeException('REFERENCE_CHAIN_LIST_LIMIT_INVALID');
        }
        if ($afterId < 0) {
            throw new RuntimeException('REFERENCE_CHAIN_CURSOR_INVALID');
        }
        $this->assertPermission($context);
        $this->assertEnabled($context->tenantId);
        $rows = Db::name('acme_reference_chain_record')
            ->where('tenant_id', $context->tenantId)
            ->where('id', '>', $afterId)
            ->field(['id', 'tenant_id', 'reference'])
            ->order('id')->limit($limit + 1)->select()->toArray();
        $items = array_map(fn(array $row): array => $this->normalizeRow($row), array_slice($rows, 0, $limit));
        return [
            'items' => $items,
            'has_more' => count($rows) > $limit,
            'next_cursor' => count($rows) > $limit && $items !== [] ? $items[array_key_last($items)]['id'] : null,
        ];
    }

    private function assertEnabled(int $tenantId): void
    {
        if (!in_array('acme.reference-chain', $this->modules->activeTenantModuleKeys($tenantId), true)) {
            throw new RuntimeException('REFERENCE_CHAIN_MODULE_NOT_ENABLED');
        }
    }

    private function assertPermission(TenantContext $context): void
    {
        $principal = $this->authorization->principal($context);
        if (!$this->authorization->decide($context, $principal, 'acme.reference-chain.write')->allowed) {
            throw new RuntimeException('REFERENCE_CHAIN_PERMISSION_DENIED');
        }
    }

    /** @return array{id:int,tenant_id:int,reference:string} */
    private function row(int $tenantId, int $id): array
    {
        $row = Db::name('acme_reference_chain_record')->where('tenant_id', $tenantId)
            ->where('id', $id)->field(['id', 'tenant_id', 'reference'])->find();
        if (!is_array($row)) {
            throw new RuntimeException('REFERENCE_CHAIN_RECORD_NOT_FOUND');
        }
        return $this->normalizeRow($row);
    }

    /** @param array<string,mixed> $row @return array{id:int,tenant_id:int,reference:string} */
    private function normalizeRow(array $row): array
    {
        return [
            'id' => $this->intId($row['id'] ?? null),
            'tenant_id' => $this->intId($row['tenant_id'] ?? null),
            'reference' => (string)($row['reference'] ?? ''),
        ];
    }

    private function intId(mixed $value): int
    {
        $text = is_int($value) ? (string)$value : (is_string($value) ? $value : '');
        if ($text === '' || preg_match('/^[1-9][0-9]*$/', $text) !== 1 || $this->compareUnsigned($text, (string)PHP_INT_MAX) > 0) {
            throw new RuntimeException('REFERENCE_CHAIN_ID_OUT_OF_RANGE');
        }
        return (int)$text;
    }

    private function compareUnsigned(string $left, string $right): int
    {
        $left = ltrim($left, '0') ?: '0';
        $right = ltrim($right, '0') ?: '0';
        return strlen($left) <=> strlen($right) ?: strcmp($left, $right);
    }
}
