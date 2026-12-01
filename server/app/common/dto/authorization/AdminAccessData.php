<?php

declare(strict_types=1);

namespace app\common\dto\authorization;

final readonly class AdminAccessData
{
    /** @param list<array<string,mixed>> $menu @param list<string> $permissions @param list<array{method:string,path:string}> $apiAccess */
    public function __construct(
        public array $menu,
        public array $permissions,
        public array $actionBindings = [],
        public string $authorizationSource = 'legacy',
        public array $apiAccess = [],
    ) {}
}
