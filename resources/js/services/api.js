import axios from 'axios';

const api = axios.create({
    baseURL: '/api',
    headers: {
        'Accept': 'application/json',
        'Content-Type': 'application/json',
    },
});

api.interceptors.request.use((config) => {
    const token = localStorage.getItem('videotv_token');
    if (token) {
        config.headers.Authorization = `Bearer ${token}`;
    }

    const activeProfileRaw = localStorage.getItem('videotv_active_profile');
    if (activeProfileRaw) {
        try {
            const profile = JSON.parse(activeProfileRaw);
            if (profile && profile.id) {
                config.headers['X-Profile-Id'] = profile.id;
            }
        } catch {
            // ignore corrupted storage
        }
    }

    return config;
});

export default api;
