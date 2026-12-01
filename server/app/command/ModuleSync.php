<?php

declare(strict_types=1);

namespace app\command;

use app\platform\exception\module\ModuleLifecycleException;
use app\common\execution\ModuleContextualCommand;
use PeanutAdmin\Modules\Identity\Menu\MenuCatalogSynchronizer;
use think\console\Input;
use think\console\input\Option;
use think\console\Output;

final class ModuleSync extends ModuleContextualCommand
{
    protected function configure()
    {
        $this->setName('module:sync')->setDescription('Synchronize active module.json catalog contributions into a development database')
            ->addOption('module', null, Option::VALUE_REQUIRED, 'Optional single Module key', '')
            ->addOption('menu-step', null, Option::VALUE_REQUIRED, 'Only synchronize menus or api-defaults');
    }

    protected function handle(Input $input, Output $output): int
    {
        try {
            $this->assertDevelopmentInstanceMaintenanceAccess();
            $config = $this->getApp()->config->get('modules', []);
            if (!is_array($config)) {
                throw new ModuleLifecycleException('MODULE_REGISTRY_UNAVAILABLE', 'Module registry is unavailable.');
            }
            $key = trim((string) $input->getOption('module'));
            $menuStep = $input->getOption('menu-step');
            if ($menuStep !== null && !in_array($menuStep, [
                MenuCatalogSynchronizer::MENU_STEP_CATALOG, MenuCatalogSynchronizer::MENU_STEP_API_DEFAULTS,
            ], true)) {
                throw new ModuleLifecycleException('MODULE_MENU_SYNC_STEP_INVALID', 'Choose menus or api-defaults.');
            }
            $result = $this->moduleRuntime()->sync($key === '' ? null : $key, $menuStep);
            $output->writeln((string) json_encode($result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
            return 0;
        } catch (ModuleLifecycleException $exception) {
            $output->writeln((string) json_encode(['error' => $exception->errorCode], JSON_THROW_ON_ERROR));
            return 1;
        } catch (\Throwable $exception) {
            $this->getApp()->make(\think\exception\Handle::class)->report($exception);
            $output->writeln('{"error":"MODULE_SYNC_FAILED"}');
            return 1;
        }
    }
}
