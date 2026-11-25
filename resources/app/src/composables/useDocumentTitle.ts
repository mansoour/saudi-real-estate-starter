import { onBeforeUnmount, toValue, watchEffect, type MaybeRefOrGetter } from 'vue';
import { useI18n } from 'vue-i18n';
import { useAppContext } from '@/context';

/**
 * The browser tab's title for a page ("Tasks · Starter"), as the server writes it
 * for search engines; back to the brand alone when the page is left.
 */
export function useDocumentTitle(title: MaybeRefOrGetter<string | null | undefined>): void {
    const { bootstrap } = useAppContext();
    const { t, locale } = useI18n();
    const brand = () => bootstrap.brand?.names[locale.value] ?? bootstrap.brand?.names[bootstrap.fallbackLocale] ?? t('app.brand');

    watchEffect(() => {
        const value = toValue(title);
        document.title = value ? `${value} · ${brand()}` : brand();
    });
    onBeforeUnmount(() => {
        document.title = brand();
    });
}
