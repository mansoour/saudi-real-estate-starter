import type { ApiClient } from './client';

/** A property kept in favourites (App\Http\Resources\PropertyCardResource). */
export interface PropertyCard {
    id: number;
    reference: string;
    title: string;
    url: string | null;
    image: string | null;
    price: string;
    location: string;
    purpose: 'sale' | 'rent';
    purpose_label: string;
    type_label: string;
    status: string;
    status_label: string;
    listed: boolean;
    bedrooms: number | null;
    bathrooms: number | null;
    area: string | null;
}

export type PaymentStatus = 'pending' | 'review' | 'paid' | 'waived' | 'refunded' | 'partly_refunded';

/** What the member paid or owes for a request (App\Http\Resources\MemberPaymentResource). */
export interface MemberPayment {
    id: number;
    reference: string;
    kind_label: string;
    status: PaymentStatus;
    status_label: string;
    mode_label: string;
    due: string;
    total: string | null;
    paid: string | null;
    refunded: string | null;
    paid_into: string | null;
    paid_at: string | null;
    created_at: string | null;
    url: string | null;
    invoice: MemberInvoice | null;
}

/** A confirmed payment's invoice: its number and the PDF to open or save. */
export interface MemberInvoice {
    number: string;
    url: string;
    download: string;
}

/** One of the member's requests (App\Http\Resources\MemberRequestResource). */
export interface MemberRequest {
    id: number;
    reference: string;
    kind: 'viewing' | 'interest' | 'wanted' | 'listing' | 'valuation';
    kind_label: string;
    status: 'new' | 'in_progress' | 'completed' | 'closed' | 'cancelled';
    status_label: string;
    summary: string | null;
    preferred_date: string | null;
    property: { title: string; url: string | null } | null;
    payment: { status: PaymentStatus; label: string; amount: string; url: string | null } | null;
    created_at: string | null;
}

/** One of the member's requests in full (App\Http\Resources\MemberRequestDetailResource). */
export interface MemberRequestDetail extends MemberRequest {
    preferred_time: string | null;
    message: string | null;
    details: { label: string; value: string; ltr: boolean }[];
    listed_property: { title: string; reference: string; url: string | null } | null;
    payment_details: {
        mode_label: string;
        due: string;
        total: string | null;
        paid: string | null;
        refunded: string | null;
        paid_into: string | null;
        receipt_note: string | null;
        invoice: MemberInvoice | null;
    } | null;
    events: { type: string; label: string; message: string | null; at: string | null }[];
}

/** The member area's overview (App\Http\Controllers\Api\V1\DashboardController). */
export interface Dashboard {
    favorites: { count: number; latest: PropertyCard[] };
    requests: { count: number; open: number; latest: MemberRequest[] };
}

interface Page<T> {
    data: T[];
    meta: { current_page: number; last_page: number; total: number };
}

export function memberApi(api: ApiClient) {
    return {
        dashboard: () => api.get<{ data: Dashboard }>('/dashboard').then((r) => r.data),
        favorites: (page = 1) => api.get<Page<PropertyCard>>(`/favorites?page=${page}`),
        forget: (id: number) => api.delete<void>(`/favorites/${id}`),
        requests: (page = 1) => api.get<Page<MemberRequest>>(`/requests?page=${page}`),
        request: (id: number) => api.get<{ data: MemberRequestDetail }>(`/requests/${id}`).then((r) => r.data),
        payments: (page = 1) => api.get<Page<MemberPayment>>(`/payments?page=${page}`),
    };
}
