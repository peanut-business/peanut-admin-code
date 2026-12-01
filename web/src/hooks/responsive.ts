import { watch } from 'vue';
import { useMediaQuery } from '@vueuse/core';
import { useAppStore } from '@/store';

export default function useResponsive() {
  const appStore = useAppStore();
  const isMobile = useMediaQuery('(max-width: 991px)');

  watch(
    isMobile,
    (mobile) => {
      appStore.toggleDevice(mobile ? 'mobile' : 'desktop');
      appStore.toggleMenu(mobile);
    },
    { immediate: true }
  );
}
