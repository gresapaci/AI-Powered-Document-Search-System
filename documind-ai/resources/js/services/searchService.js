import api from './api';

export const searchService = {

    search(
        organizationId,
        query,
        topK = 5,
        filters = {}
    ) {

        return api.post(
            `/organizations/${organizationId}/search`,
            {
                query,
                top_k: topK,
                filters,
            },
            {
                timeout: 150000,
            }
        );
    },

    ask(
        organizationId,
        query,
        topK = 3,
        filters = {}
    ) {

        return api.post(
            `/organizations/${organizationId}/ask`,
            {
                query,
                top_k: topK,
                filters,
            },
            {
                timeout: 320000,
            }
        );
    },

    getHistory(organizationId) {

        return api.get(
            `/organizations/${organizationId}/search-history`
        );
    },
};
