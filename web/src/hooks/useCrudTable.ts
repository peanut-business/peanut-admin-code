import { computed } from 'vue';
import { useCrudTable as useCoreCrudTable } from '@peanut-admin/vue';
import type { CrudTableOptions } from '@peanut-admin/vue';
import useCrudTab from './useCrudTab';

export default function useCrudTable<
  TRecord,
  TFilters extends Record<string, unknown>
>(options: CrudTableOptions<TRecord, TFilters>) {
  const active = useCrudTab(() => undefined);
  let requestedPage = 1;
  const table = useCoreCrudTable<TRecord, TFilters>({
    ...options,
    scope: { active },
    load(query) {
      requestedPage = query.page;
      return options.load(query);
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
    onPageChange: table.fetchList,
    onSizeChange: (size: number) => {
      table.pagination.pageSize = size;
      return table.handleSearch();
    },
  }));
  return { ...table, pageBindings };
}
