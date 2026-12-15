<?php

declare(strict_types=1);

namespace tests\Unit;

use app\adminapi\services\generator\GeneratorRenderService;
use Tests\Support\GeneratorFixtureApplication;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** 执行真实预览渲染，不落业务源码或访问数据库；前端运行行为由消费者测试另验。 */
final class GeneratorElementPlusViewTest extends TestCase
{
    private GeneratorFixtureApplication $fixtureApplication;

    protected function setUp(): void
    {
        require_once dirname(__DIR__) . '/Support/GeneratorFixtureApplication.php';
        $this->fixtureApplication = new GeneratorFixtureApplication();
    }

    protected function tearDown(): void
    {
        unset($this->fixtureApplication);
    }

    public static function examples(): array
    {
        $inputs = require dirname(__DIR__) . '/fixtures/generator-element-plus-inputs.php';
        return [
            'string ordinary' => [$inputs['string-plain'], 'StringPlainViewNote', 'string-plain-view-note', 'uuid', false],
            'string recycle' => [$inputs['string-recycle'], 'StringRecycleViewNote', 'string-recycle-view-note', 'uuid', true],
            'integer ordinary' => [$inputs['int-plain'], 'IntPlainViewNote', 'int-plain-view-note', 'id', false],
            'integer recycle' => [$inputs['int-recycle'], 'IntRecycleViewNote', 'int-recycle-view-note', 'id', true],
        ];
    }

    #[DataProvider('examples')]
    public function testActualViewUsesTheDeclaredUiAndNativeComponentContracts(array $input, string $entity, string $resource, string $primary, bool $recycle): void
    {
        $files = array_column(GeneratorRenderService::render($input, $this->fixtureApplication->root), 'content', 'path');
        $view = $files['web/src/modules/fixture-delivery-record/generated/' . $resource . '/index.vue'];
        $package = json_decode(file_get_contents(dirname(__DIR__, 3) . '/web/package.json'), true, 512, JSON_THROW_ON_ERROR);
        self::assertArrayHasKey('element-plus', $package['dependencies']);
        self::assertArrayNotHasKey('@arco-design/web-vue', $package['dependencies']);
        self::assertStringNotContainsString('@arco-design', $view);
        self::assertDoesNotMatchRegularExpression('/<\/?a-/', $view);
        self::assertStringNotContainsString('TableColumnData', $view);
        foreach (['ElCard', 'CrudPage', 'CrudDetailDrawer', 'CrudFields', 'ElAlert', 'ElButton'] as $component) {
            self::assertStringContainsString('<' . $component, $view);
        }
        self::assertStringContainsString("from 'element-plus'", $view);
        self::assertStringContainsString('row-key="' . $primary . '"', $view);
        self::assertStringContainsString('v-bind="pageBindings"', $view);
        self::assertStringContainsString(':filters="filterControls"', $view);
        self::assertStringContainsString(':actions="actions"', $view);
        self::assertStringContainsString(':field-labels="fieldLabels"', $view);
        self::assertStringContainsString('<CrudFields :fields="formFields" :model="form"', $view);
        self::assertStringContainsString(':fields="columns"', $view);
        self::assertStringContainsString(':saved-views="savedViews"', $view);
        self::assertStringContainsString(':can-edit="canEditRow" :save-edit="saveRowEdit"', $view);
        self::assertStringContainsString('column-storage-key="peanut:crud:fixture.delivery-record.' . $resource . ':columns"', $view);
        self::assertStringContainsString(':audit-history="detailRecord?.audit_history"', $view);
        self::assertStringNotContainsString('@page-change="fetchData"', $view);
        self::assertStringNotContainsString('@size-change="handleSizeChange"', $view);
        self::assertStringContainsString('initialPageSize: 15', $view);
        self::assertStringContainsString('page_no: page, page_size: pageSize', $view);
        self::assertStringContainsString('}, signal)', $view);
        self::assertStringContainsString('"key":"title"', $view);
        self::assertStringContainsString('filters.title', $view);
        self::assertStringContainsString('useCrudModal(', $view);
        self::assertStringContainsString("!can('detail')", $view);
        self::assertStringContainsString('detailAction.cancel()', $view);
        self::assertStringContainsString('handleDelete(record)', $view);
        self::assertStringContainsString("v-permission=\"['fixture.delivery-record.{$resource}.add']\"", $view);
        self::assertStringContainsString("can('delete')", $view);
        self::assertStringContainsString('total: response.data.count', $view);
        self::assertStringContainsString('items: response.data.lists', $view);
    }

    #[DataProvider('examples')]
    public function testProjectionPermissionsAndTypedPrimaryKeysRemainIntact(array $input, string $entity, string $resource, string $primary, bool $recycle): void
    {
        $files = array_column(GeneratorRenderService::render($input, $this->fixtureApplication->root), 'content', 'path');
        $prefix = 'web/src/modules/fixture-delivery-record/generated/' . $resource . '/';
        $view = $files[$prefix . 'index.vue'];
        foreach (['tenant_id', 'removed_at', 'delete_time'] as $hidden) {
            self::assertStringNotContainsString($hidden, $view);
        }
        self::assertStringNotContainsString('record.api_secret', $view);
        self::assertStringContainsString("...(form.api_secret === '' ? {}", $view);
        self::assertMatchesRegularExpression('/"key":"api_secret"[^}]*"kind":"password"/', $view);
        self::assertStringContainsString('type ' . $entity . 'ListRecord', $view);
        self::assertStringContainsString("'/adminapi/v1/fixture/delivery-record/{$resource}/lists'", $files[$prefix . 'api.ts']);
        self::assertStringContainsString("'/generated/{$resource}'", $files[$prefix . 'contribution.ts']);
        if (!$recycle) {
            self::assertStringNotContainsString('recycle.list', $view);
            self::assertStringNotContainsString('handleRestore', $view);
            return;
        }
        foreach (['recycle.list', 'restore', 'purge'] as $permission) {
            self::assertStringContainsString("v-permission=\"['fixture.delivery-record.{$resource}.{$permission}']\"", $view);
        }
        self::assertStringContainsString('<template #default="{ row }">', $view);
        self::assertStringContainsString('<template #reference>', $view);
        self::assertStringContainsString('@confirm="handlePurge(row)"', $view);
        self::assertStringNotContainsString('@ok=', $view);
        self::assertStringContainsString("restore{$entity}([readPrimaryKey(record)], signal)", $view);
        self::assertStringContainsString("purge{$entity}([readPrimaryKey(record)], signal)", $view);
        $primaryType = $primary === 'uuid' ? 'string' : 'number';
        self::assertStringContainsString('readPrimaryKey = (record: unknown): ' . $primaryType, $view);
        self::assertStringContainsString("typeof record.{$primary} !== '{$primaryType}'", $view);
        self::assertStringContainsString('GENERATED_ROW_PRIMARY_KEY_INVALID', $view);
        self::assertStringContainsString('handleRestore = async (record: unknown)', $view);
        self::assertStringContainsString('handlePurge = async (record: unknown)', $view);
        self::assertStringContainsString('get' . $entity . 'RecycleList', $view);
    }

    #[DataProvider('examples')]
    public function testTemplateReusesPublicAsyncStateAndDoesNotHideFailure(array $input, string $entity, string $resource, string $primary, bool $recycle): void
    {
        $files = array_column(GeneratorRenderService::render($input, $this->fixtureApplication->root), 'content', 'path');
        $view = $files['web/src/modules/fixture-delivery-record/generated/' . $resource . '/index.vue'];
        self::assertStringContainsString("from '@/hooks/useCrudTable'", $view);
        self::assertStringContainsString('useCrudTable<', $view);
        self::assertStringContainsString('v-bind="pageBindings"', $view);
        self::assertStringContainsString("errorMessage: () => '列表加载失败，请重试'", $view);
        self::assertStringNotContainsString('<template #empty>', $view);
        self::assertStringNotContainsString(' as any', $view);
        self::assertStringNotContainsString(' as unknown as ', $view);
        self::assertStringNotContainsString('@ts-ignore', $view);
        if ($recycle) {
            self::assertStringContainsString('list.clear()', $view);
            self::assertStringContainsString('useAsyncAction(', $view);
            self::assertStringContainsString('v-if="actionError"', $view);
            self::assertStringContainsString(':disabled="actionLoading"', $view);
            self::assertStringContainsString("result.status !== 'completed'", $view);
            self::assertStringContainsString('response.data.failed.length !== 0', $view);
            self::assertStringContainsString('!Array.isArray(response.data.failed)', $view);
        }
    }

    public function testRepeatedPreviewIsDeterministicAndDoesNotApplyMergeOrCreateFiles(): void
    {
        $input = self::examples()['string recycle'][0];
        $first = GeneratorRenderService::render($input, $this->fixtureApplication->root);
        self::assertSame($first, GeneratorRenderService::render($input, $this->fixtureApplication->root));
        self::assertNotEmpty($first);
        $root = $this->fixtureApplication->root;
        foreach ($first as $file) {
            if ($file['operation'] === 'create') {
                self::assertFileDoesNotExist($root . '/' . $file['path']);
            } else {
                self::assertSame($file['base_sha256'], hash_file('sha256', $root . '/' . $file['path']));
            }
        }
    }
}
