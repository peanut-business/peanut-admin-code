// @vitest-environment happy-dom
import { shallowMount } from '@vue/test-utils';
import { reactive } from 'vue';
import { expect, it, vi } from 'vitest';
import GeneratorPage from '@/views/dev-tools/code/index.vue';
import { getGeneratorList, getGeneratorSourceTables, getGeneratorDetail, previewGenerator } from '@/api/system/generator';

const grants = reactive(new Set<string>());
vi.mock('vue-router', () => ({ useRoute: () => ({ path: '/dev-tools/code' }) }));
vi.mock('@/hooks/permission', () => ({
  hasApiAccess: (method: string, path: string) => grants.has(`${method} ${path}`),
}));
vi.mock('@/api/system/generator', () => ({
  getGeneratorDetail: vi.fn(),
  previewGenerator: vi.fn(),
  getGeneratorSourceTables: vi.fn().mockResolvedValue({ data: { lists: [], count: 0, pageNo: 1 } }),
  getGeneratorList: vi.fn().mockResolvedValue({ data: { lists: [], count: 0, pageNo: 1 } }),
}));

it('guards opening, searching and paging the import dialog when grants change', async () => {
  const source = 'GET /adminapi/v1/generator/generator/source-tables';
  const write = 'POST /adminapi/v1/generator/generator/import';
  const wrapper = shallowMount(GeneratorPage, {
    global: { mocks: { $t: (key: string) => key } },
  });
  const page = wrapper.vm as unknown as {
    openSourceTables(): Promise<void>;
    fetchSourceTables(page: number): Promise<void>;
    sourceVisible: boolean;
  };
  try {
    expect(getGeneratorList).not.toHaveBeenCalled();
    grants.add(write);
    await page.openSourceTables();
    expect(page.sourceVisible).toBe(false);
    expect(getGeneratorSourceTables).not.toHaveBeenCalled();
    grants.add(source);
    await page.openSourceTables();
    expect(page.sourceVisible).toBe(true);
    await page.fetchSourceTables(2);
    expect(getGeneratorSourceTables).toHaveBeenCalledTimes(2);
    grants.delete(source);
    await page.fetchSourceTables(1);
    await page.fetchSourceTables(2);
    expect(getGeneratorSourceTables).toHaveBeenCalledTimes(2);
  } finally {
    wrapper.unmount();
    grants.clear();
  }
});

it('discards detail and preview responses that arrive after revocation and regrant', async () => {
  const detail = 'GET /adminapi/v1/generator/generator/detail';
  const preview = 'POST /adminapi/v1/generator/generator/preview';
  grants.add(detail);
  grants.add(preview);
  const wrapper = shallowMount(GeneratorPage, { global: { mocks: { $t: (key: string) => key } } });
  const page = wrapper.vm as unknown as {
    openEdit(row: { id: number }): Promise<void>;
    openPreview(row: { id: number }): Promise<void>;
    editVisible: boolean;
    previewVisible: boolean;
    previewFiles: unknown[];
    editForm: { id: number };
  };
  let finishDetail!: () => void;
  let finishPreview!: () => void;
  vi.mocked(getGeneratorDetail).mockImplementationOnce(() => new Promise((resolve) => {
    finishDetail = () => resolve({ data: { id: 1 } } as Awaited<ReturnType<typeof getGeneratorDetail>>);
  }));
  vi.mocked(previewGenerator).mockImplementationOnce(() => new Promise((resolve) => {
    finishPreview = () => resolve({ data: [{ path: 'old' }] } as Awaited<ReturnType<typeof previewGenerator>>);
  }));
  try {
    const pending = [page.openEdit({ id: 1 }), page.openPreview({ id: 1 })];
    expect(page.previewVisible).toBe(true);
    grants.clear();
    grants.add(detail);
    grants.add(preview);
    finishDetail();
    finishPreview();
    await Promise.all(pending);
    expect(page.editVisible).toBe(false);
    expect(page.editForm.id).toBe(0);
    expect(page.previewVisible).toBe(false);
    expect(page.previewFiles).toEqual([]);
  } finally {
    wrapper.unmount();
    grants.clear();
  }
});
