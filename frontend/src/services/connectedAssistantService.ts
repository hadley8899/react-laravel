import {api, baseURL} from './api';

export type ConnectedAssistant = {id: string; name: string; connected_at: string | null};

export const connectorUrl = `${baseURL.replace(/\/+$/, '')}/mcp`;

export async function fetchConnectedAssistants(): Promise<ConnectedAssistant[]> {
    const {data} = await api.get<{data: ConnectedAssistant[]}>('/connected-assistants');
    return data.data;
}

export async function disconnectAssistant(id: string): Promise<void> {
    await api.delete(`/connected-assistants/${id}`);
}
