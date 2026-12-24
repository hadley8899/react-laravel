import {api} from './api';
import {Company} from '../interfaces/Company.ts';

export type UpdateCompanyPayload = {
    name?: string;
    address?: string | null;
    phone?: string | null;
    email?: string;
    website?: string | null;
    logo?: File | null;
    tax_id?: string | null;
    registration_number?: string | null;
    industry?: string | null;
};

export const getMyCompany = async (): Promise<Company> => {
    const userJson = localStorage.getItem('user');
    let localCompany: Company | null = null;

    if (userJson) {
        try {
            const user = JSON.parse(userJson);
            if (user.company) {
                localCompany = user.company;
            }
        } catch (e) {
            console.error('Error parsing user data from localStorage', e);
        }
    }

    try {
        const {data} = await api.get<{ data: Company }>('/current-company');

        // Update localStorage with fresh data
        if (userJson) {
            try {
                const user = JSON.parse(userJson);
                user.company = data.data; // Replace the entire company object
                localStorage.setItem('user', JSON.stringify(user));
            } catch (e) {
                console.error('Error updating localStorage', e);
            }
        }

        return data.data;
    } catch (e) {
        console.error('Failed to fetch company from server:', e);
        if (localCompany) {
            console.warn('Using potentially stale company data from localStorage.');
            return localCompany;
        }
        throw e;
    }
};

export const updateCompany = async (
    uuid: string,
    payload: UpdateCompanyPayload,
): Promise<Company> => {
    let updatedCompany: Company;

    // Remove logo from payload if it's null before creating FormData
    const hasLogo = payload.logo instanceof File;
    const payloadWithoutLogo = {...payload};
    if (!hasLogo) {
        delete payloadWithoutLogo.logo;
    }


    if (hasLogo && payload.logo) {
        const form = new FormData();
        Object.entries(payloadWithoutLogo).forEach(([k, v]) => {
            if (v !== undefined && v !== null) { // Check for undefined as well
                form.append(k, String(v));
            }
        });

        form.append('logo', payload.logo);

        const {data} = await api.post<{ data: Company }>(
            `/companies/${uuid}?_method=PUT`,
            form,
            {headers: {'Content-Type': 'multipart/form-data'}},
        );
        updatedCompany = data.data;
    } else {
        const cleanPayload = Object.fromEntries(
            Object.entries(payloadWithoutLogo).filter(([, v]) => v !== undefined) // Keep 'null' values if intended, filter undefined
        );

        const {data} = await api.put<{ data: Company }>(`/companies/${uuid}`, cleanPayload);
        updatedCompany = data.data;
    }

    // Update the company in localStorage
    const userJson = localStorage.getItem('user');
    if (userJson) {
        try {
            const user = JSON.parse(userJson);
            // Only update if the company object exists
            if (user.company && user.company.uuid === uuid) {
                // Merge updated fields into existing company data in localStorage
                // This preserves fields not returned by the specific update operation
                user.company = {...user.company, ...updatedCompany};
                localStorage.setItem('user', JSON.stringify(user));

                // Dispatch event to notify components of the update
                window.dispatchEvent(new Event('user-updated'));

            } else if (!user.company) {
                // If no company existed before, set it (less likely case here)
                user.company = updatedCompany;
                localStorage.setItem('user', JSON.stringify(user));

                // Dispatch event to notify components of the update
                window.dispatchEvent(new Event('user-updated'));
            }

        } catch (e) {
            console.error('Error updating localStorage after company update', e);
        }
    }

    return updatedCompany;
};

export const completeCompanySetup = async (uuid: string, payload: any): Promise<Company> => {
    // Add method _PATCH to the post data so Laravel picks it up
    payload._method = 'PATCH'; // Laravel expects this for PATCH requests
    const {data} = await api.patch(`/companies/${uuid}/setup`, payload);
    return data.company;
};
