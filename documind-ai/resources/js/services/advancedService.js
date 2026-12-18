import api from './api';

const base = org => `/organizations/${org}/advanced`;
export const advancedService = {
    listChats: (org, params) => api.get(`${base(org)}/chats`, { params }),
    createChat: org => api.post(`${base(org)}/chats`, {}),
    chat: (org, id) => api.get(`${base(org)}/chats/${id}`),
    rename: (org, id, title) => api.patch(`${base(org)}/chats/${id}`, { title }),
    deleteChat: (org, id) => api.delete(`${base(org)}/chats/${id}`),
    feedback: (org, chat, turn, feedback) => api.patch(
        `${base(org)}/chats/${chat}/turns/${turn}/feedback`, { feedback }),
    summaries: org => api.get(`${base(org)}/summaries`),
    summarize: (org, data) => api.post(`${base(org)}/summaries`, data),
    documents: (org, params, signal) => api.get(
        `${base(org)}/documents-page`, { params, signal }),
    collections: org => api.get(`/organizations/${org}/collections`),
    preferences: () => api.get('/user/advanced-preferences'),
    savePreferences: data => api.patch('/user/advanced-preferences', data),
    invitations: (org, page = 1) => api.get(`${base(org)}/invitations`, { params: { page } }),
    invite: (org, data) => api.post(`${base(org)}/invitations`, data),
    revoke: (org, id) => api.delete(`${base(org)}/invitations/${id}`),
    accept: token => api.post('/invitations/accept', { token }),
    notifications: org => api.get(`${base(org)}/notifications`),
    markRead: (org, id = null) => api.patch(`${base(org)}/notifications/read`, { id }),
    audit: (org, params) => api.get(`${base(org)}/audit`, { params }),
    analytics: (org, days) => api.get(`${base(org)}/analytics`, { params: { days } }),
    importStatus: org => api.get(`${base(org)}/import/status`),
    importFile: (org, data) => api.post(`${base(org)}/import`, data, { timeout: 210000 }),

    async send(org, chat, data, signal, onStatus) {
        const csrf = document.querySelector('meta[name="csrf-token"]')?.content;
        const response = await fetch(`${base(org)}/chats/${chat}/send`, {
            method: 'POST', credentials: 'same-origin', signal,
            headers: { 'Accept': 'application/json', 'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrf || '' },
            body: JSON.stringify(data),
        });
       if (!response.ok) {
    const json = await response.json()
        .catch(() => ({}));

    if (response.status === 429) {
        const retryAfter = Number(
            response.headers.get('Retry-After') || 60
        );

        const seconds = Number.isFinite(retryAfter)
            && retryAfter > 0
                ? Math.ceil(retryAfter)
                : 60;

        throw new Error(
            `Too many requests. Please try again in ${seconds} seconds.`
        );
    }

    if (response.status === 422) {
        const validationErrors = Object.values(
            json.errors || {}
        ).flat();

        throw new Error(
            validationErrors[0] ||
            json.message ||
            'Please check the selected documents.'
        );
    }

    throw new Error(
        json.message ||
        `Request failed (${response.status})`
    );
}
        const reader = response.body.getReader();
        const decoder = new TextDecoder();
        let pending = '';
        let final = null;
        function consume(line) {
            if (!line.trim()) return;
            const event = JSON.parse(line);
            if (event.type === 'status') onStatus?.(event.message);
            if (event.type === 'error') throw new Error(event.message);
            if (event.type === 'done') final = event.turn;
        }
        try {
            while (true) {
                const { value, done } = await reader.read();
                pending += done ? decoder.decode() : decoder.decode(value, { stream: true });
                const lines = pending.split('\n');
                pending = lines.pop() || '';
                for (const line of lines) consume(line);
                if (done) break;
            }
            consume(pending);
            if (!final) throw new Error('No completed answer received.');
            return final;
        } finally {
            await reader.cancel().catch(() => {});
            reader.releaseLock();
        }
    },
};

export function apiError(error, fallback = 'Unable to complete action.') {
    return error.response?.data?.message || error.message || fallback;
}
