import {api} from './api';

export type TwoFactorSetup = {secret: string; qr_code: string};
export type TwoFactorCredentials = {current_password: string; code: string};

export async function fetchTwoFactorStatus(): Promise<boolean> {
    const {data} = await api.get<{enabled: boolean}>('/user/two-factor');
    return data.enabled;
}

export async function beginTwoFactorSetup(currentPassword: string): Promise<TwoFactorSetup> {
    const {data} = await api.post<TwoFactorSetup>('/user/two-factor/setup', {current_password: currentPassword});
    return data;
}

export async function confirmTwoFactorSetup(credentials: TwoFactorCredentials): Promise<string[]> {
    const {data} = await api.post<{recovery_codes: string[]}>('/user/two-factor/confirm', credentials);
    return data.recovery_codes;
}

export async function disableTwoFactor(credentials: TwoFactorCredentials): Promise<void> {
    await api.post('/user/two-factor/disable', credentials);
}

export async function regenerateRecoveryCodes(credentials: TwoFactorCredentials): Promise<string[]> {
    const {data} = await api.post<{recovery_codes: string[]}>('/user/two-factor/recovery-codes', credentials);
    return data.recovery_codes;
}
