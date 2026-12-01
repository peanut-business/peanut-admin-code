<?php

declare(strict_types=1);

/** Static contract for flat admin CRUD controllers composed with CrudTrait. */
$serverRoot = (getenv('PEANUT_TEST_APPLICATION_ROOT') ?: dirname(__DIR__, 3)) . '/server';
require_once $serverRoot . '/vendor/autoload.php';

use PeanutAdmin\Kernel\Auth\TenantContext;
use PeanutAdmin\Kernel\Auth\ValidatedTenantSession;
use app\common\execution\AdminExecutionContext;
use app\common\execution\CurrentExecutionContext;
use app\common\execution\ExecutionContextStore;

function expectAdminTenantCrud(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function reflectAdminTenantCrud(string $class): ReflectionClass
{
    expectAdminTenantCrud(class_exists($class), 'controller class is not autoloadable: ' . $class);
    return new ReflectionClass($class);
}

function expectCrudConstant(ReflectionClass $class, string $name, mixed $expected): void
{
    $constant = $class->getReflectionConstant($name);
    expectAdminTenantCrud($constant !== null, $class->getName() . ' is missing ' . $name);
    expectAdminTenantCrud(
        $constant->getValue() === $expected,
        sprintf('%s::%s changed', $class->getName(), $name),
    );
}

$base = 'app\\adminapi\\controller\\BaseAdminController';
$trait = 'app\\common\\traits\\CrudTrait';
$actions = ['lists', 'detail', 'add', 'edit', 'delete', 'updateStatus'];
$app = new think\App($serverRoot);
$contexts = new ExecutionContextStore();
$app->instance(CurrentExecutionContext::class, new CurrentExecutionContext($contexts));
$session = new ValidatedTenantSession(1, 'crud-contract-session', 101, 301, 501, 'admin-web', new DateTimeImmutable('2035-01-01'), 1, 1);
$tenant = TenantContext::fromValidatedSession($session, 'crud-contract-request');
$execution = new AdminExecutionContext($tenant, 'crud.contract', ['id' => $tenant->memberId]);

expectAdminTenantCrud(trait_exists($trait), $trait . ' is not autoloadable');
foreach ([
    'PeanutAdmin\\Modules\\ReferenceCodes\\Controller\\DictTypeController' => [
        'service' => 'PeanutAdmin\\Modules\\ReferenceCodes\\Service\\DictTypeApplicationService',
        'property' => 'dictionaryTypes',
        'validate' => 'PeanutAdmin\\Modules\\ReferenceCodes\\Validation\\DictTypeValidate',
        'extra' => ['all'],
    ],
    'PeanutAdmin\\Modules\\ReferenceCodes\\Controller\\DictDataController' => [
        'service' => 'PeanutAdmin\\Modules\\ReferenceCodes\\Service\\DictDataApplicationService',
        'property' => 'dictionaryData',
        'validate' => 'PeanutAdmin\\Modules\\ReferenceCodes\\Validation\\DictDataValidate',
        'extra' => ['byType'],
    ],
    'app\\adminapi\\controller\\dept\\DeptController' => [
        'service' => 'app\\adminapi\\services\\dept\\DeptApplicationService',
        'property' => 'departments',
        'validate' => null,
        'extra' => ['all', 'leaderDept'],
    ],
    'app\\adminapi\\controller\\dept\\JobsController' => [
        'service' => 'app\\adminapi\\services\\dept\\JobsApplicationService',
        'property' => 'jobs',
        'validate' => null,
        'extra' => ['all'],
    ],
] as $className => $contract) {
    $class = reflectAdminTenantCrud($className);
    expectAdminTenantCrud($class->getParentClass()?->getName() === $base, $className . ' must extend BaseAdminController directly');
    expectAdminTenantCrud(in_array($trait, class_uses($className), true), $className . ' must compose CrudTrait directly');

    $constructor = $class->getConstructor();
    $parameters = $constructor?->getParameters() ?? [];
    $propertyName = $contract['property'];
    expectAdminTenantCrud(
        $constructor?->getDeclaringClass()->getName() === $className
            && count($parameters) === 2
            && $parameters[0]->getType()?->getName() === think\App::class
            && $parameters[1]->getName() === $propertyName
            && $parameters[1]->getType()?->getName() === $contract['service']
            && $parameters[1]->isPromoted(),
        $className . ' must use the native App and inject its typed CRUD service',
    );
    $property = $class->getProperty($propertyName);
    expectAdminTenantCrud(
        !$property->isPublic() && $property->isReadOnly(),
        $className . ' must keep its injected CRUD service readonly and non-public',
    );
    $contextMethod = $class->getMethod('resolveCrudContext');
    $service = (new ReflectionClass($contract['service']))->newInstanceWithoutConstructor();
    $controller = $class->newInstance($app, $service);
    expectAdminTenantCrud(
        $contextMethod->isProtected()
            && $contextMethod->getReturnType()?->getName() === TenantContext::class
            && $contexts->run($execution, fn() => $contextMethod->invoke($controller)) === $tenant,
        $className . ' must resolve CRUD from the authenticated TenantContext',
    );
    expectAdminTenantCrud($class->getMethod('crudService')->invoke($controller) === $service, $className . ' must use the injected CRUD service');
    if (($contract['soft_delete'] ?? false) === true) {
        foreach (['recycleLists', 'recycleDetail', 'restore', 'forceDelete'] as $softDeleteAction) {
            expectAdminTenantCrud($class->hasMethod($softDeleteAction), $className . ' is missing ' . $softDeleteAction . '()');
        }
    }
    if ($contract['validate'] !== null) {
        expectCrudConstant($class, 'CRUD_VALIDATE', $contract['validate']);
    }
    foreach ($actions as $action) {
        expectAdminTenantCrud($class->hasMethod($action), $className . ' is missing ' . $action . '()');
        expectAdminTenantCrud($class->getMethod($action)->isPublic(), $className . '::' . $action . '() is not public');
        expectAdminTenantCrud($class->getMethod($action)->isFinal(), $className . '::' . $action . '() is not final');
        expectAdminTenantCrud(
            $class->getMethod($action)->getReturnType()?->getName() === 'think\\response\\Json',
            $className . '::' . $action . '() must return think\\response\\Json',
        );
    }
    foreach ($contract['extra'] as $method) {
        expectAdminTenantCrud($class->hasMethod($method), $className . ' is missing ' . $method . '()');
    }
}

// Optional OAuth/Article CRUD and soft-delete contracts now belong to
// the dedicated Module application, not the selected base scaffold.

foreach ([
    $serverRoot . '/app/adminapi/controller/AbstractTenantCrudController.php',
    $serverRoot . '/app/adminapi/controller/dept/AbstractOrgCrudController.php',
    $serverRoot . '/app/Modules/Official/Article/Http/Controller/AbstractArticleCrudController.php',
] as $removedBase) {
    expectAdminTenantCrud(!is_file($removedBase), 'obsolete CRUD base remains: ' . $removedBase);
}

echo "ADMIN-TENANT-CRUD-CONTROLLER-CONTRACT-001 passed\n";
