import { defineStore } from 'pinia';
import defaultBrand from '@/generated/brand.json';
import {
  getPublicBrandConfig,
  type DemoLoginConfig,
  type WebsiteConfig,
} from '@/api/system/config';

const IMAGE_FIELDS = [
  'web_favicon',
  'web_logo',
  'login_image',
  'shop_logo',
  'pc_logo',
  'pc_ico',
  'h5_favicon',
] as const;

function normalizeWebsite(website: WebsiteConfig): WebsiteConfig {
  const footerDefaults = defaultBrand.sidebar_footer;
  const normalized = {
    ...defaultBrand.website,
    ...footerDefaults,
    ...website,
  } as WebsiteConfig;
  const baseUrl = import.meta.env.BASE_URL.replace(/\/$/, '');
  IMAGE_FIELDS.forEach((field) => {
    const value = website[field];
    const fallbackValue = defaultBrand.website[field];
    const resolvedValue =
      typeof value === 'string' && value.trim() ? value : fallbackValue;
    if (
      resolvedValue &&
      !resolvedValue.startsWith('/') &&
      !resolvedValue.startsWith('http')
    ) {
      normalized[field] = `${baseUrl}/${resolvedValue}`;
    } else {
      normalized[field] = resolvedValue;
    }
  });
  return normalized;
}

const fallback = normalizeWebsite(defaultBrand.website as WebsiteConfig);

function applyDocumentBrand(website: WebsiteConfig, tenantName: string) {
  document.title = tenantName
    ? `${tenantName} - ${website.name}`
    : website.name;
  let favicon = document.querySelector<HTMLLinkElement>('link[rel="icon"]');
  if (!favicon) {
    favicon = document.createElement('link');
    favicon.rel = 'icon';
    document.head.appendChild(favicon);
  }
  if (favicon.getAttribute('href') !== website.web_favicon) {
    favicon.href = website.web_favicon;
  }
}

const useBrandStore = defineStore('brand', {
  state: () => ({
    website: { ...fallback } as WebsiteConfig,
    entryWebsite: { ...fallback } as WebsiteConfig,
    entryTenantName: '',
    tenantName: '',
    demo: { enabled: false, email: '', password: '' } as DemoLoginConfig,
    loginEnabled: true,
    loaded: false,
    pending: null as Promise<void> | null,
  }),
  actions: {
    replace(website: WebsiteConfig) {
      this.website = normalizeWebsite(website);
      this.applyTitle();
    },
    applyTitle() {
      applyDocumentBrand(this.website, this.tenantName || this.entryTenantName);
    },
    setEntryTenantName(tenantName?: string) {
      this.entryTenantName = tenantName?.trim() || '';
      this.applyTitle();
    },
    setTenantName(tenantName?: string) {
      this.tenantName = tenantName?.trim() || '';
      if (!this.tenantName) this.website = { ...this.entryWebsite };
      this.applyTitle();
    },
    async load() {
      if (this.loaded) return;
      this.pending ??= this.loadEntry();
      try {
        await this.pending;
      } finally {
        this.pending = null;
      }
    },
    async loadEntry() {
      try {
        const { data } = await getPublicBrandConfig();
        this.demo = data.demo || { enabled: false, email: '', password: '' };
        this.loginEnabled = data.login_enabled !== false;
        this.entryWebsite = normalizeWebsite(data.website);
        this.setEntryTenantName(data.tenantName);
        if (!this.tenantName) this.replace(this.entryWebsite);
      } catch {
        if (!this.tenantName) this.replace(this.entryWebsite);
      } finally {
        this.loaded = true;
      }
    },
  },
});

export default useBrandStore;
