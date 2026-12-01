<template>
  <div class="pa-page-results-toolbar pa-page-results-toolbar--standalone">
    <div class="pa-page-results-actions pa-page-results-hint text-secondary">
      <slot name="hint" />
    </div>
    <div
      v-if="$slots.actions"
      class="pa-page-results-actions pa-page-results-actions--right"
    >
      <slot name="actions" />
    </div>
  </div>
</template>
