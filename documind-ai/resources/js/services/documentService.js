import api from './api';

export const documentService = {

    getAll(organizationId) {
        return api.get(
            `/organizations/${organizationId}/documents`
        );
    },

    getById(organizationId, documentId) {
        return api.get(
            `/organizations/${organizationId}/documents/${documentId}`
        );
    },

    upload(organizationId, formData, onProgress) {
        return api.post(
            `/organizations/${organizationId}/documents`,
            formData,
            {
                onUploadProgress: onProgress,
            }
        );
    },

    update(organizationId, documentId, data) {
        return api.patch(
            `/organizations/${organizationId}/documents/${documentId}`,
            data
        );
    },

    remove(organizationId, documentId) {
        return api.delete(
            `/organizations/${organizationId}/documents/${documentId}`
        );
    },

    downloadUrl(organizationId, documentId) {
        return `/organizations/${organizationId}/documents/${documentId}/download`;
    },

};
