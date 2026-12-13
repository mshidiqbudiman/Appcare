<script setup>
import { computed, nextTick, onMounted, onUnmounted, ref } from "vue";
import { api, auth, errorMessage } from "../app";
import Badge from "../components/Badge.vue";
import { formatDate, formatDateTime } from "../dateFormat";
import {
    Chart,
    LineController,
    LineElement,
    CategoryScale,
    LinearScale,
    PointElement,
    Tooltip,
    Filler,
} from "chart.js";
Chart.register(
    LineController,
    LineElement,
    CategoryScale,
    LinearScale,
    PointElement,
    Tooltip,
    Filler,
);
const data = ref(null);
const loading = ref(true);
const error = ref("");
const trendCanvas = ref(null);
let trendChart = null;
const isStaff = computed(() =>
    auth.user?.roles?.some((role) => ["admin", "support"].includes(role)),
);
const statusItems = [
    { key: "open", label: "Open", color: "blue" },
    { key: "in_progress", label: "In Progress", color: "amber" },
    { key: "resolved", label: "Resolved", color: "green" },
    { key: "closed", label: "Closed", color: "teal" },
    { key: "cancelled", label: "Cancelled", color: "slate" },
];
const reporterSummaryItems = [
    { label: "Total Tickets", key: "total", status: "" },
    { label: "Open", key: "open", status: "open" },
    { label: "In Progress", key: "in_progress", status: "in_progress" },
    { label: "Resolved", key: "resolved", status: "resolved" },
    { label: "Closed", key: "closed", status: "closed" },
    { label: "Cancelled", key: "cancelled", status: "cancelled" },
];
function percent(part, total) {
    return Number(total) ? Math.round((Number(part) / Number(total)) * 100) : 0;
}

function drawTrend() {
    if (!trendCanvas.value || !data.value?.trend.length) return;
    trendChart?.destroy();
    trendChart = new Chart(trendCanvas.value, {
        type: "line",
        data: {
            labels: data.value.trend.map((day) => formatDate(day.day)),
            datasets: [
                {
                    data: data.value.trend.map((day) => Number(day.total)),
                    borderColor: "#366cb3",
                    backgroundColor: "rgba(54,108,179,.1)",
                    borderWidth: 2,
                    pointRadius: 3,
                    tension: 0.3,
                    fill: true,
                },
            ],
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: { legend: { display: false } },
            scales: {
                x: { grid: { display: false }, ticks: { maxTicksLimit: 7 } },
                y: { beginAtZero: true, ticks: { precision: 0 } },
            },
        },
    });
}
onMounted(async () => {
    try {
        if (!isStaff.value) {
            const [summary, tickets] = await Promise.all([
                api.get("/api/tickets/summary"),
                api.get("/api/tickets?per_page=8"),
            ]);
            data.value = {
                reporter: true,
                summary: summary.data.data,
                tickets: tickets.data.data,
            };
            return;
        }
        data.value = (await api.get("/api/reports")).data.data;
        loading.value = false;
        await nextTick();
        drawTrend();
    } catch (e) {
        error.value = errorMessage(e);
    } finally {
        loading.value = false;
    }
});
onUnmounted(() => trendChart?.destroy());
</script>
<template>
    <div>
        <header class="dashboard-header">
            <div>
                <h1 class="page-title">Dashboard</h1>
                <p class="text-sm text-slate-500">Operational overview</p>
            </div>
            <router-link
                v-if="isStaff"
                to="/tickets?new=1"
                class="dashboard-new-ticket"
                >+ New ticket</router-link
            >
        </header>
        <p v-if="loading" class="card">Loading dashboard…</p>
        <p v-else-if="error" role="alert" class="card text-red-700">
            {{ error }}
        </p>
        <template v-else-if="data?.reporter"
            ><div class="mb-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-6">
                <router-link
                    v-for="item in reporterSummaryItems"
                    :key="item.key"
                    :to="{
                        path: '/tickets',
                        query: item.status ? { status: item.status } : {},
                    }"
                    class="card block transition hover:border-blue-300 hover:shadow-md focus:outline-blue-600"
                    ><div class="text-sm text-slate-500">{{ item.label }}</div>
                    <div class="mt-2 text-3xl font-bold text-slate-900">
                        {{ data.summary[item.key] }}
                    </div></router-link
                >
            </div>
            <div class="card">
                <h2 class="mb-3 font-semibold">My recent tickets</h2>
                <p v-if="!data.tickets.data.length">No tickets yet.</p>
                <div
                    v-for="ticket in data.tickets.data"
                    :key="ticket.id"
                    class="flex items-center justify-between border-t py-3"
                >
                    <router-link
                        :to="`/tickets/${ticket.id}`"
                        class="font-medium text-blue-700"
                        >{{ ticket.ticket_number }} ·
                        {{ ticket.title }}</router-link
                    ><span class="text-xs text-slate-500"
                        >{{ formatDateTime(ticket.created_at) }} WIB</span
                    ><Badge :value="ticket.status" />
                </div></div></template
        ><template v-else-if="data">
            <section class="dashboard-metrics" aria-label="Ticket summary">
                <div class="dashboard-card dashboard-metric">
                    <span>Total Tickets</span
                    ><strong>{{ data.summary.total }}</strong
                    ><small>All reported incidents</small>
                </div>
                <div class="dashboard-card dashboard-metric">
                    <span>Active Tickets</span
                    ><strong class="text-blue-700">{{
                        Number(data.summary.open) +
                        Number(data.summary.in_progress)
                    }}</strong
                    ><small
                        >{{ data.summary.open }} Open ·
                        {{ data.summary.in_progress }} In Progress</small
                    >
                </div>
                <div class="dashboard-card dashboard-metric">
                    <span>Resolved &amp; Closed</span
                    ><strong class="text-emerald-700">{{
                        Number(data.summary.resolved) +
                        Number(data.summary.closed)
                    }}</strong
                    ><small
                        >{{ data.summary.resolved }} Resolved ·
                        {{ data.summary.closed }} Closed</small
                    >
                </div>
                <div class="dashboard-card dashboard-metric">
                    <span>Critical Unresolved</span
                    ><strong class="text-emerald-700">{{
                        data.summary.critical_unresolved
                    }}</strong
                    ><small>Open or in progress</small>
                </div>
                <div class="dashboard-card dashboard-metric">
                    <span>Avg. Resolution Time</span
                    ><strong>{{
                        data.summary.average_resolution_hours === null
                            ? "—"
                            : `${data.summary.average_resolution_hours}h`
                    }}</strong
                    ><small>Resolved and closed tickets</small>
                </div>
            </section>

            <div class="dashboard-grid">
                <section class="dashboard-card dashboard-panel">
                    <div class="dashboard-panel-heading">
                        <h2>Incident Trend &amp; Status</h2>
                        <div class="dashboard-status-pills">
                            <span
                                v-for="status in statusItems"
                                :key="status.key"
                                :class="`dashboard-pill-${status.color}`"
                                >{{ status.label }}
                                {{ data.summary[status.key] }}</span
                            >
                        </div>
                    </div>
                    <div v-if="data.trend.length" class="dashboard-trend">
                        <canvas
                            ref="trendCanvas"
                            aria-label="Daily incident trend"
                            role="img"
                        ></canvas>
                    </div>
                    <p v-else class="dashboard-empty">No incidents yet.</p>
                </section>
                <section class="dashboard-card dashboard-panel">
                    <h2>Top Incident Categories</h2>
                    <div
                        v-for="category in data.categories.slice(0, 5)"
                        :key="category.name"
                        class="dashboard-category-row"
                    >
                        <span>{{ category.name }}</span>
                        <div class="dashboard-track">
                            <span
                                :style="{
                                    width: `${percent(category.total, data.summary.total)}%`,
                                }"
                            ></span>
                        </div>
                        <strong>{{ category.total }}</strong>
                    </div>
                    <p v-if="!data.categories.length" class="dashboard-empty">
                        No incidents yet.
                    </p>
                </section>
                <section class="dashboard-card dashboard-panel">
                    <h2>Recent Incidents</h2>
                    <div class="dashboard-recent-scroll">
                        <table class="dashboard-recent-table">
                            <thead>
                                <tr>
                                    <th>Ticket</th>
                                    <th>Incident</th>
                                    <th>Date</th>
                                    <th>Status</th>
                                    <th>Assignment</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr
                                    v-for="ticket in data.recent.slice(0, 5)"
                                    :key="ticket.id"
                                >
                                    <td>
                                        <router-link
                                            :to="`/tickets/${ticket.id}`"
                                            >{{
                                                ticket.ticket_number
                                            }}</router-link
                                        >
                                    </td>
                                    <td>{{ ticket.title }}</td>
                                    <td>
                                        {{ formatDateTime(ticket.created_at) }}
                                        WIB
                                    </td>
                                    <td><Badge :value="ticket.status" /></td>
                                    <td>
                                        {{
                                            ticket.assignee?.name ||
                                            "Unassigned"
                                        }}
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <p v-if="!data.recent.length" class="dashboard-empty">
                        No incidents yet.
                    </p>
                    <router-link to="/tickets" class="dashboard-view-all"
                        >View all tickets →</router-link
                    >
                </section>
                <section class="dashboard-card dashboard-panel">
                    <h2>Support Workload &amp; Critical Status</h2>
                    <div class="dashboard-subpanel">
                        <h3>Active Support Team</h3>
                        <div
                            v-for="agent in data.workload"
                            :key="agent.id"
                            class="dashboard-workload-row"
                        >
                            <span>{{ agent.name }}</span>
                            <div class="dashboard-track">
                                <span
                                    :style="{
                                        width: `${percent(agent.active, agent.total)}%`,
                                    }"
                                ></span>
                            </div>
                            <small
                                >{{ agent.active }} active /
                                {{ agent.total }} assigned</small
                            >
                        </div>
                        <p v-if="!data.workload.length" class="dashboard-empty">
                            No support agents.
                        </p>
                    </div>
                    <div class="dashboard-subpanel">
                        <h3>Current Critical Tickets</h3>
                        <p
                            v-if="!data.critical_tickets.length"
                            class="dashboard-critical-empty"
                        >
                            No critical unresolved tickets.
                        </p>
                        <router-link
                            v-for="ticket in data.critical_tickets.slice(0, 3)"
                            :key="ticket.id"
                            :to="`/tickets/${ticket.id}`"
                            class="dashboard-critical-link"
                            >{{ ticket.ticket_number }} ·
                            {{ ticket.title }}</router-link
                        >
                    </div>
                </section>
            </div>
        </template>
    </div>
</template>
<style scoped>
.dashboard-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 1rem;
    margin-bottom: 1.1rem;
}
.dashboard-new-ticket {
    border-radius: 0.45rem;
    background: #10243f;
    padding: 0.5rem 0.75rem;
    color: white;
    font-size: 0.75rem;
    font-weight: 600;
    white-space: nowrap;
}
.dashboard-new-ticket:hover {
    background: #1d4ed8;
}
.dashboard-metrics {
    display: grid;
    grid-template-columns: repeat(5, minmax(0, 1fr));
    gap: 0.75rem;
    margin-bottom: 0.75rem;
}
.dashboard-card {
    min-width: 0;
    border: 1px solid #d7e0ea;
    border-radius: 0.55rem;
    background: white;
    box-shadow: 0 1px 2px #0f172a0d;
}
.dashboard-metric {
    display: flex;
    flex-direction: column;
    justify-content: center;
    min-height: 5.1rem;
    padding: 0.7rem;
}
.dashboard-metric span {
    color: #334155;
    font-size: 0.7rem;
    font-weight: 700;
}
.dashboard-metric strong {
    margin-top: 0.3rem;
    color: #0f172a;
    font-size: 1.2rem;
    line-height: 1;
}
.dashboard-metric small {
    margin-top: 0.45rem;
    color: #64748b;
    font-size: 0.65rem;
}
.dashboard-grid {
    display: grid;
    grid-template-columns: minmax(0, 1.5fr) minmax(0, 1fr);
    gap: 0.75rem;
}
.dashboard-panel {
    padding: 0.85rem;
}
.dashboard-panel h2 {
    margin-bottom: 0.75rem;
    color: #1e293b;
    font-size: 0.85rem;
    font-weight: 700;
}
.dashboard-panel-heading {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 0.5rem;
}
.dashboard-status-pills {
    display: flex;
    flex-wrap: wrap;
    gap: 0.25rem;
}
.dashboard-status-pills span {
    border-radius: 999px;
    padding: 0.2rem 0.4rem;
    font-size: 0.6rem;
    white-space: nowrap;
}
.dashboard-pill-blue {
    background: #eff6ff;
    color: #1d4ed8;
}
.dashboard-pill-amber {
    background: #fffbeb;
    color: #a16207;
}
.dashboard-pill-green {
    background: #ecfdf5;
    color: #047857;
}
.dashboard-pill-teal {
    background: #f0fdfa;
    color: #0f766e;
}
.dashboard-pill-slate {
    background: #f1f5f9;
    color: #475569;
}
.dashboard-trend {
    height: 11rem;
}
.dashboard-category-row {
    display: grid;
    grid-template-columns: minmax(0, 1.15fr) minmax(3rem, 1.4fr) 1.25rem;
    align-items: center;
    gap: 0.55rem;
    min-height: 1.65rem;
    font-size: 0.7rem;
}
.dashboard-category-row > span {
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}
.dashboard-track {
    height: 0.4rem;
    overflow: hidden;
    border-radius: 999px;
    background: #e5e7eb;
}
.dashboard-track span {
    display: block;
    height: 100%;
    border-radius: inherit;
    background: #3b82f6;
}
.dashboard-category-row strong {
    text-align: right;
}
.dashboard-recent-scroll {
    overflow-x: auto;
}
.dashboard-recent-table {
    width: 100%;
    min-width: 35rem;
    border-collapse: collapse;
    text-align: left;
    font-size: 0.67rem;
}
.dashboard-recent-table th {
    background: #f8fafc;
    color: #475569;
    font-weight: 600;
}
.dashboard-recent-table th,
.dashboard-recent-table td {
    padding: 0.45rem 0.35rem;
    border-bottom: 1px solid #e2e8f0;
    vertical-align: top;
}
.dashboard-recent-table th:nth-child(2),
.dashboard-recent-table td:nth-child(2) {
    width: 35%;
}
.dashboard-recent-table td:first-child {
    white-space: nowrap;
}
.dashboard-recent-table a,
.dashboard-view-all,
.dashboard-critical-link {
    color: #1d4ed8;
}
.dashboard-view-all {
    display: block;
    margin-top: 0.6rem;
    font-size: 0.72rem;
    font-weight: 600;
    text-align: right;
}
.dashboard-subpanel {
    margin-top: 0.6rem;
    border: 1px solid #e2e8f0;
    border-radius: 0.45rem;
    padding: 0.55rem;
}
.dashboard-subpanel h3 {
    margin-bottom: 0.45rem;
    font-size: 0.72rem;
    font-weight: 700;
}
.dashboard-workload-row {
    display: grid;
    grid-template-columns: minmax(0, 1fr) minmax(2rem, 0.8fr) auto;
    align-items: center;
    gap: 0.45rem;
    min-height: 1.4rem;
    font-size: 0.65rem;
}
.dashboard-workload-row > span {
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}
.dashboard-workload-row small {
    color: #475569;
    white-space: nowrap;
}
.dashboard-critical-empty {
    border-radius: 0.4rem;
    background: #ecfdf5;
    padding: 0.6rem;
    color: #047857;
    font-size: 0.7rem;
}
.dashboard-critical-link {
    display: block;
    padding: 0.35rem 0;
    font-size: 0.7rem;
}
.dashboard-empty {
    padding: 1rem 0;
    color: #64748b;
    font-size: 0.75rem;
}
@media (max-width: 1100px) {
    .dashboard-metrics {
        grid-template-columns: repeat(3, minmax(0, 1fr));
    }
    .dashboard-grid {
        grid-template-columns: 1fr;
    }
}
@media (max-width: 640px) {
    .dashboard-metrics {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
    .dashboard-workload-row {
        grid-template-columns: minmax(0, 1fr) auto;
    }
    .dashboard-workload-row .dashboard-track {
        display: none;
    }
}
@media (max-width: 420px) {
    .dashboard-metrics {
        grid-template-columns: 1fr;
    }
    .dashboard-header {
        align-items: stretch;
        flex-wrap: wrap;
    }
}
</style>
