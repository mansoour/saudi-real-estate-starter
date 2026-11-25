import type { ApiClient } from './client';

/** One of the member's tasks (the starter's example feature). */
export interface Task {
    id: number;
    title: string;
    done: boolean;
    completed_at: string | null;
    created_at: string | null;
}

/** The plan's allowance for tasks: how many a member may keep (null: unlimited) and how many are left. */
export interface TaskAllowance {
    limit: number | null;
    remaining: number | null;
}

export interface TaskList {
    data: Task[];
    meta: TaskAllowance;
}

export function tasksApi(api: ApiClient) {
    return {
        list: () => api.get<TaskList>('/tasks'),
        add: (title: string) => api.post<TaskList>('/tasks', { title }),
        update: (id: number, changes: { title?: string; done?: boolean }) => api.patch<TaskList>(`/tasks/${id}`, changes),
        remove: (id: number) => api.delete<void>(`/tasks/${id}`),
    };
}
