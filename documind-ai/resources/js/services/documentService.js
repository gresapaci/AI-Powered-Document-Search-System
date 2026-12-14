import api from './api';

export const documentService = {
    getAll(organizationId) {
        return api.get(`/organizations/${organizationId}/documents`);
    },
    getById(organizationId, documentId) {
        return api.get(`/organizations/${organizationId}/documents/${documentId}`);
    },
    upload(organizationId, formData, onProgress) {
        return api.post(`/organizations/${organizationId}/documents`, formData,
            { onUploadProgress: onProgress });
    },
    update(organizationId, documentId, data) {
        return api.patch(`/organizations/${organizationId}/documents/${documentId}`, data);
    },
    remove(organizationId, documentId) {
        return api.delete(`/organizations/${organizationId}/documents/${documentId}`);
    },
    downloadUrl(organizationId, documentId) {
        return `/organizations/${organizationId}/documents/${documentId}/download`;
    },
    previewUrl(organizationId, documentId) {
        return `/organizations/${organizationId}/documents/${documentId}/preview`;
    },
    reprocess(organizationId, documentId) {
        return api.post(`/organizations/${organizationId}/documents/${documentId}/reprocess`);
    },
    bulk(organizationId, action, documentIds) {
        return api.post(`/organizations/${organizationId}/documents/bulk`, {
            action, document_ids: documentIds,
        });
    },
    organize(organizationId, documentId, data) {
        return api.patch(`/organizations/${organizationId}/documents/${documentId}/organize`, data);
    },
    getCollections(organizationId) {
        return api.get(`/organizations/${organizationId}/collections`);
    },
    createCollection(organizationId, data) {
        return api.post(`/organizations/${organizationId}/collections`, data);
    },
    updateCollection(organizationId, collectionId, data) {
        return api.patch(`/organizations/${organizationId}/collections/${collectionId}`, data);
    },
    removeCollection(organizationId, collectionId) {
        return api.delete(`/organizations/${organizationId}/collections/${collectionId}`);
    },
};
