import {api} from './api';

export type KeyAbility = 'customers:read' | 'customers:write';

export type TokenMeta = {
  id: number;
  name: string;
  abilities: KeyAbility[];
  last_used_at: string | null;
  created_at: string;
  expires_at: string | null;
};

export async function listTokens(): Promise<{data: TokenMeta[]; documentation_url: string}> {
  const {data} = await api.get<{data: TokenMeta[]; documentation_url: string}>('/tokens');
  return data;
}

export async function createToken(payload: {
  name: string;
  abilities: KeyAbility[];
  ttl_days?: number;
}): Promise<{token: string; meta: TokenMeta}> {
  const {data} = await api.post<{token: string; meta: TokenMeta}>('/tokens', payload);
  return data;
}

export async function revokeToken(id: number): Promise<void> {
  await api.delete(`/tokens/${id}`);
}
