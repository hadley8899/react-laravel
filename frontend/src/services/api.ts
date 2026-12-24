import axios from 'axios';

// This could come from a Vite environment variable, for example:
export const baseURL = import.meta.env.VITE_API_BASE_URL || 'http://localhost:8080';

export const api = axios.create({
    baseURL,
    headers: {
        'Content-Type': 'application/json',
        'Accept': 'application/json',
        'X-Requested-With': 'XMLHttpRequest'
    }
});

api.interceptors.request.use(config => {
    const token = localStorage.getItem('token');
    if (token) {
        config.headers.Authorization = `Bearer ${token}`;
    }

    // If the request type is PUT then add _method override header
    if (config.method?.toUpperCase() === 'PUT') {
        config.headers['_method'] = 'PUT';
    }

    return config;
});
/** Fired once when the API rejects our token, so the app can drop the dead session. */
export const SESSION_EXPIRED_EVENT = 'auth:session-expired';

const AUTH_ENDPOINTS = ['/login', '/logout', '/register', '/forgot-password', '/reset-password'];

api.interceptors.response.use(
    response => response,
    error => {
        const status = error?.response?.status;
        const url: string = error?.config?.url ?? '';
        const hadToken = Boolean(error?.config?.headers?.Authorization);

        // A 401 on login just means wrong details; only an authenticated request means the session died.
        if (status === 401 && hadToken && !AUTH_ENDPOINTS.some(path => url.startsWith(path))) {
            if (localStorage.getItem('token')) {
                localStorage.removeItem('token');
                localStorage.removeItem('user');
                window.dispatchEvent(new Event(SESSION_EXPIRED_EVENT));
            }
        }

        return Promise.reject(error);
    },
);
