import { computed } from 'vue';
import { useCrudTable as useCoreCrudTable } from '@peanut-admin/vue';
import type { CrudTableOptions } from '@peanut-admin/vue';
import useCrudTab from './useCrudTab';
import loadClampedPage from './loadClampedPage';

export default function useCrudTable<
  TRecord,
  TFilters extends Record<string, unknown>
>(options: CrudTableOptions<TRecord, TFilters>) {
  const active = useCrudTab(() => undefined);
  let requestedPage = 1;
  const table = useCoreCrudTable<TRecord, TFilters>({
    ...options,
    scope: { active },
    async load(query) {
      requestedPage = query.page;
      const result = await loadClampedPage(
        query.page, query.pageSize, query.signal,
        (page) => options.load({ ...query, page })
      );
      requestedPage = result.page;
      return result;
    },
  });
  const pageBindings = computed(() => ({
    data: table.data.value,
    loading: table.loading.value,
    error: table.error.value,
    pagination: table.pagination,
    filterModel: table.searchForm.value,
    onSearch: table.handleSearch,
    onReset: table.handleReset,
    onRetry: () => table.fetchList(requestedPage),
    onPageChange: (page: number) => {
      if (page !== table.pagination.page && (!table.loading.value || page !== requestedPage)) {
        return table.fetchList(page);
      }
    },
    onSizeChange: (size: number) => {
      table.pagination.pageSize = size;
      return table.handleSearch();
    },
  }));
  return { ...table, pageBindings };
}
