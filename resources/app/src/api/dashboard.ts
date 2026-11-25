import type { ApiClient } from './client';

export interface SuggestedPlan {
    code: string;
    name: string;
    price: string;
    is_free: boolean;
}

/** The member app's home page (App\Http\Controllers\Api\V1\DashboardController). */
export interface Dashboard {
    onboarding: { completed: boolean; current_step: string | null; suggested_plan: SuggestedPlan | null };
    getting_started: Array<{ key: 'verify_email' | 'onboarding' | 'first_task' | 'two_factor' | 'extension'; done: boolean }>;
    tasks: { open: number; done: number };
}

export function dashboardApi(api: ApiClient) {
    return {
        get: () => api.get<{ data: Dashboard }>('/dashboard').then((r) => r.data),
    };
}
