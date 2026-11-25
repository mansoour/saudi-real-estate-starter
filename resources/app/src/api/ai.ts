import type { ApiClient } from './client';

export interface Allowance { used: number; limit: number | null; remaining: number | null }

export interface Review { summary: string; strengths: string[]; improve: string[]; fixes: Array<{ quote: string; suggestion: string; replacement: string }> }

/** Kinds of text the writing and review tools know (App\Services\Ai\Assistant::KINDS). */
export const TEXT_KINDS = ['email', 'post', 'description', 'summary', 'letter', 'other'] as const;
export type TextKind = (typeof TEXT_KINDS)[number];

/**
 * An answer from the assistant: text from the knowledge base for answers, or null for kinds the
 * app words itself (limits, a question for the team, answers switched off).
 */
export interface AskAnswer {
    kind: string;
    text: string | null;
    sources: Array<{ title: string; url: string }>;
    question_id: number | null;
    allowance: Allowance | null;
}

type WithAllowance<T> = T & { allowance: Allowance };

/** AI help; each call uses one of the month's allowance for its feature, only when answered. */
export const aiApi = (api: ApiClient) => ({
    explain: (question: string, context: string | null) =>
        api.post<{ data: WithAllowance<{ text: string }> }>('/ai/help', { mode: 'explain', question, context }).then((r) => r.data),
    translate: (text: string, to: 'en' | 'ar') =>
        api.post<{ data: WithAllowance<{ text: string }> }>('/ai/help', { mode: 'translate', text, to }).then((r) => r.data),
    write: (body: { kind: TextKind; language: 'en' | 'ar'; facts: string; draft: string | null }) =>
        api.post<{ data: WithAllowance<{ text: string }> }>('/ai/write', body).then((r) => r.data),
    review: (body: { kind: TextKind; text: string }) =>
        api.post<{ data: WithAllowance<Review> }>('/ai/review', body).then((r) => r.data),
    ask: (question: string) => api.post<{ data: AskAnswer }>('/ai/ask', { question }).then((r) => r.data),
    rateAnswer: (questionId: number, rating: 'up' | 'down') => api.post<void>(`/ai/ask/${questionId}/feedback`, { rating }),
});
