import { api } from './api';

export interface DashboardOverview {
    total_users: number;
    active_users: number;
    customers: number;
    new_customers: number;
    deltas: {
        total_users: number;
        active_users: number;
        customers: number;
        new_customers: number;
    };
}

export interface Activity {
    id: string;
    type: string;
    description: string;
    status: string;
    date_diff: string;        // "3 hours ago"
    user: { name: string; avatar: string | null };
}

export interface DashboardChartData {
    labels: string[];
    active_users: number[];
    new_signups: number[];
    customers_by_status: Record<string, number>;
}

export async function getDashboardOverview(): Promise<DashboardOverview> {
    const { data } = await api.get<{ data: DashboardOverview }>('/dashboard/overview');
    return data.data;
}

export async function getDashboardCharts(): Promise<DashboardChartData> {
    const { data } = await api.get<{ data: DashboardChartData }>('/dashboard/charts');
    return data.data;
}

export async function getDashboardActivities(): Promise<Activity[]> {
    const { data } = await api.get<{ data: Activity[] }>('/dashboard/activity');
    return data.data;
}