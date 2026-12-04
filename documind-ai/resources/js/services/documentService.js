import api from './api';

export const documentService = {

    getAll(organizationId) {
        return api.get(
            `/organizations/${organizationId}/documents`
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

    remove(organizationId, documentId) {
        return api.delete(
            `/organizations/${organizationId}/documents/${documentId}`
        );
    },

    downloadUrl(organizationId, documentId) {
        return `/organizations/${organizationId}/documents/${documentId}/download`;
    },
};
