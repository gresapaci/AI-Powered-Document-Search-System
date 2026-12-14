import api from './api';

export const organizationService = {

    getAll() {
        return api.get('/organizations');
    },

    getById(id) {
        return api.get(`/organizations/${id}`);
    },

    create(data) {
        return api.post('/organizations', data);
    },

    update(id, data) {
        return api.patch(`/organizations/${id}`, data);
    },

    remove(id) {
        return api.delete(`/organizations/${id}`);
    },

    getStats(id, config = {}) {
        return api.get(
            `/organizations/${id}/stats`,
            config
        );
    },

    uploadLogo(id, file) {
        const formData = new FormData();

        formData.append('logo', file);

        return api.post(
            `/organizations/${id}/logo`,
            formData
        );
    },

    removeLogo(id) {
        return api.delete(
            `/organizations/${id}/logo`
        );
    },

    getMembers(id, config = {}) {
        return api.get(
            `/organizations/${id}/members`,
            config
        );
    },

    addMember(id, data) {
        return api.post(
            `/organizations/${id}/members`,
            data
        );
    },

    updateMemberRole(organizationId, userId, data) {
        return api.patch(
            `/organizations/${organizationId}/members/${userId}`,
            data
        );
    },

    removeMember(organizationId, userId) {
        return api.delete(
            `/organizations/${organizationId}/members/${userId}`
        );
    },

};
