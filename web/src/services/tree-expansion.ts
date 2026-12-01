import { ref } from 'vue';

export default function useTreeExpansion() {
  const defaultExpanded = ref(true);
  const tableKey = ref(0);

  function setExpanded(expanded: boolean) {
    defaultExpanded.value = expanded;
    // Element Plus applies the default when a table is created.
    tableKey.value += 1;
  }

  return { defaultExpanded, tableKey, setExpanded };
}
