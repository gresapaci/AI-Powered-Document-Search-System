import api from './api';

export const searchService = {

    search(organizationId, query, topK = 5) {
        return api.post(
            `/organizations/${organizationId}/search`,
            {
                query,
                top_k: topK,
            },
            {
                timeout: 150000,
            }
        );
    },

    ask(organizationId, query, topK = 5) {
        return api.post(
            `/organizations/${organizationId}/ask`,
            {
                query,
                top_k: topK,
            },
            {
                timeout: 320000,
            }
        );
    },

    getHistory(organizationId, page = 1) {
        return api.get(
            `/organizations/${organizationId}/search-history`,
            {
                params: { page }
            }
        );
    },
};
