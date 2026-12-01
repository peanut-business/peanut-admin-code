<?php
declare(strict_types=1);

namespace Acme\Modules\ReferenceChain\Contract;

use PeanutAdmin\Kernel\Auth\TenantContext;

interface ReferenceChainCommands
{
    /** @return array{id:int,tenant_id:int,reference:string} */
    public function create(TenantContext $context, string $reference): array;

    /** @return array{items:list<array{id:int,tenant_id:int,reference:string}>,has_more:bool,next_cursor:int|null} */
    public function list(TenantContext $context, int $limit = 50, int $afterId = 0): array;
}
