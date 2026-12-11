import api from './api';

export const historyService = {

    async getHistory(organizationId, filters = {}) {

        const response = await api.get(
            `/organizations/${organizationId}/search-history`,
            {
                params: filters,
            }
        );

        return response.data;
    },
};
