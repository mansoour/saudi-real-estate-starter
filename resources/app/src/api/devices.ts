import type { ApiClient } from './client';

export interface ConnectedDevice {
    id: number;
    kind: 'chrome_extension';
    extension_version: string | null;
    platform: string | null;
    connected_at: string;
    last_used_at: string | null;
    expires_at: string | null;
    expired: boolean;
}

export function devicesApi(api: ApiClient) {
    return {
        list: () => api.get<{ data: ConnectedDevice[] }>('/devices').then((r) => r.data),
        revoke: (id: number) => api.delete<void>(`/devices/${id}`),
        approvePairing: (userCode: string) =>
            api.post<{ data: { extension_version: string | null; platform: string | null } }>('/extension/pairings/approve', { user_code: userCode, confirmed: true }).then((r) => r.data),
    };
}
