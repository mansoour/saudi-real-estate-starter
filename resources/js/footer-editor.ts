type FooterRow = {
    id?: string; file?: string; kind?: string; label?: string; url?: string; icon?: string;
    enabled?: boolean | number | string;
};

export function footerEditor(settings: { socials?: FooterRow[]; assets?: FooterRow[] }) {
    const normalize = (rows: FooterRow[]) => rows.map((row, index) => ({ ...row, enabled: row.enabled === true || row.enabled === 1 || row.enabled === '1', _key: `saved-${index}` }));
    return {
        socials: normalize(settings.socials ?? []),
        assets: normalize(settings.assets ?? []),
        nextKey: 0,
        addSocial() { this.socials.push({ _key: `new-${this.nextKey++}`, label: '', url: '', icon: 'globe', enabled: true }); },
        addAsset(kind: 'payment' | 'verification') { this.assets.push({ _key: `new-${this.nextKey++}`, id: '', kind, label: '', url: '', enabled: true }); },
        removeSocial(key: string) { this.socials = this.socials.filter(row => row._key !== key); },
        removeAsset(key: string) { this.assets = this.assets.filter(row => row._key !== key); },
    };
}
