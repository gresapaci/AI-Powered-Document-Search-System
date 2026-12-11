import api from './api';

export const analyticsService = {

    async getAnalytics(
        organizationId,
        days = 30,
        signal = undefined
    ) {

        const response = await api.get(
            `/organizations/${organizationId}/analytics`,
            {
                params: {
                    days,
                },
                signal,
            }
        );

        return response.data;
    },
};
