
import api from './api';

export const profileService = {

    getProfile() {
        return api.get('/auth/user');
    },

    updateProfile(data) {
        return api.put('/user/profile-information', data);
    },

    updatePassword(data) {
        return api.put('/user/password', data);
    },

    uploadPhoto(file) {
        const formData = new FormData();

        formData.append('photo', file);

        return api.post('/user/profile-photo', formData);
    },

    removePhoto() {
        return api.delete('/user/profile-photo');
    },

};
