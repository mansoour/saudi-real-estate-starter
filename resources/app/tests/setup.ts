import { loadBundledCatalogs } from '@/i18n';

// The shipped English and Arabic words, which the app itself fetches as it starts (main.ts).
await loadBundledCatalogs('en', 'ar');
