import api from './api';

export const organizationService = {

    getAll() {
        return api.get('/organizations');
    },

    create(data) {
        return api.post('/organizations', data);
    },

    getById(id) {
        return api.get(`/organizations/${id}`);
    },

    update(id, data) {
        return api.patch(`/organizations/${id}`, data);
    },

    remove(id) {
        return api.delete(`/organizations/${id}`);
    },

    getMembers(id) {
        return api.get(`/organizations/${id}/members`);
    },

    addMember(id, data) {
        return api.post(
            `/organizations/${id}/members`,
            data
        );
    },

    updateRole(id, userId, role) {
        return api.patch(
            `/organizations/${id}/members/${userId}`,
            { role }
        );
    },
};
