import {isAxiosError} from 'axios';

export function apiErrorMessage(error: unknown, fallback: string): string {
    if (isAxiosError(error)) {
        const data = error.response?.data;
        if (data && typeof data === 'object') {
            const messages = data.errors && typeof data.errors === 'object'
                ? Object.values(data.errors).flat().filter((message): message is string =>
                    typeof message === 'string' && message.trim().length > 0)
                : [];
            if (messages.length) return [...new Set(messages)].join(' ');
            if (typeof data.message === 'string' && data.message.trim()) return data.message;
        }
        return fallback;
    }
    return error instanceof Error ? error.message : fallback;
}
