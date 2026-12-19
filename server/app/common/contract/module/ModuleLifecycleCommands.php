<?php

declare(strict_types=1);

namespace app\common\contract\module;

interface ModuleLifecycleCommands
{
    /** @return array<string,mixed> */
    public function install(string $pluginKey): array;

    /** Verify prebuilt dependencies once, then install/resume the selected packages in order.
     * @param list<string> $pluginKeys
     * @return array<string,mixed>
     */
    public function installPrepared(array $pluginKeys, ?callable $onPackageStarting = null): array;

    /** Reads the actual install/resume policy without changing lifecycle state.
     * Optional native consumer runs before the same package advisory lock is released.
     * @return array<string,mixed>
     */
    public function installPlan(string $pluginKey, ?callable $consumePlan = null): array;

    /** @return array<string,mixed> */
    public function reconcile(string $pluginKey, bool $preparedRelease = false, bool $withoutMigrations = false, ?array $reviewedPlan = null): array;

    /** Read-only check of the complete active dependency graph already installed in this application. */
    public function verifyPreparedDevelopment(array $pluginKeys): array;

    /** Apply a reviewed combination under package and migration locks. DDL requires explicit release maintenance. */
    public function reconcilePreparedDevelopment(array $reviewedPackages, callable $validate, callable $verify, bool $maintenance = false): array;

    /** Reconcile one of the explicitly supported AI key replacements against prepared source. */
    public function replaceAiKey(string $targetKey, bool $dryRun): array;

    /** Prepare the selected already installed graph once, then reconcile it in dependency order. */
    public function reconcileInstalled(array $pluginKeys): array;

    /** Reads a release reconcile action without changing installation, catalog or migration state.
     * Optional native consumer runs before the same package advisory lock is released.
     * Prepared release plans use upgrade recovery rules for previously activated failed installations.
     * The catalog owner may be scheduled earlier in this same read-only release plan.
     */
    public function reconcilePlan(string $pluginKey, bool $preserveDisabled = false, ?callable $consumePlan = null, bool $preparedRelease = false, bool $catalogOwnerScheduled = false): array;

    /** A consumer is allowed only for dry-run and runs inside the existing package lock.
     * @return array<string,mixed>
     */
    public function upgrade(string $pluginKey, bool $dryRun, ?callable $consumePlan = null): array;

    /** @return array<string,mixed> */
    public function rollbackPlan(string $pluginKey): array;

    /** @return array<string,mixed> */
    public function uninstall(string $pluginKey): array;
}
