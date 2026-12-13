<script setup>
import { computed, nextTick, onMounted, ref } from "vue";
import { api, auth, errorMessage } from "../app";
import Badge from "../components/Badge.vue";
import { formatDate, formatDateTime } from "../dateFormat";
import {
    Chart,
    BarController,
    BarElement,
    LineController,
    LineElement,
    CategoryScale,
    LinearScale,
    PointElement,
    Tooltip,
    Legend,
} from "chart.js";
Chart.register(
    BarController,
    BarElement,
    LineController,
    LineElement,
    CategoryScale,
    LinearScale,
    PointElement,
    Tooltip,
    Legend,
);
const data = ref(null);
const loading = ref(true);
const error = ref("");
const statusCanvas = ref(null);
const categoryCanvas = ref(null);
const trendCanvas = ref(null);
const charts = [];
const reporterSummaryItems = [
    { label: "Total Tickets", key: "total", status: "" },
    { label: "Open", key: "open", status: "open" },
    { label: "In Progress", key: "in_progress", status: "in_progress" },
    { label: "Resolved", key: "resolved", status: "resolved" },
    { label: "Closed", key: "closed", status: "closed" },
    { label: "Cancelled", key: "cancelled", status: "cancelled" },
];
const staffSummaryItems = computed(() => [
    { label: "Total Tickets", value: data.value.summary.total },
    { label: "Open Tickets", value: data.value.summary.open },
    { label: "In Progress", value: data.value.summary.in_progress },
    { label: "Resolved Tickets", value: data.value.summary.resolved },
    { label: "Closed Tickets", value: data.value.summary.closed },
    { label: "Cancelled Tickets", value: data.value.summary.cancelled },
    {
        label: "Critical Unresolved",
        value: data.value.summary.critical_unresolved,
    },
    {
        label: "Average Resolution Time",
        value:
            data.value.summary.average_resolution_hours === null
                ? "—"
                : `${data.value.summary.average_resolution_hours} h`,
    },
]);

function draw(canvas, type, labels, values, color) {
    if (!canvas) return;
    charts.push(
        new Chart(canvas, {
            type,
            data: {
                labels,
                datasets: [
                    {
                        label: "Incidents",
                        data: values,
                        backgroundColor: color,
                        borderColor: "#2563eb",
                        tension: 0.3,
                    },
                ],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: { legend: { display: false } },
                scales: { y: { beginAtZero: true, ticks: { precision: 0 } } },
            },
        }),
    );
}
onMounted(async () => {
    try {
        if (
            !auth.user.roles?.some((role) =>
                ["admin", "support"].includes(role),
            )
        ) {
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
        draw(
            statusCanvas.value,
            "bar",
            Object.keys(data.value.by_status),
            Object.values(data.value.by_status),
            "#2563eb",
        );
        draw(
            categoryCanvas.value,
            "bar",
            data.value.categories.map((category) => category.name),
            data.value.categories.map((category) => category.total),
            "#0f766e",
        );
        draw(
            trendCanvas.value,
            "line",
            data.value.trend.map((day) => formatDate(day.day)),
            data.value.trend.map((day) => day.total),
            "#2563eb",
        );
    } catch (e) {
        error.value = errorMessage(e);
    } finally {
        loading.value = false;
    }
});
</script>
<template>
    <div>
        <h1 class="page-title">Dashboard</h1>
        <p class="mb-6 text-sm text-slate-500">Live operational overview</p>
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
        ><template v-else-if="data"
            ><div class="mb-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <div
                    v-for="item in staffSummaryItems"
                    :key="item.label"
                    class="card"
                >
                    <div class="text-sm text-slate-500">{{ item.label }}</div>
                    <div class="mt-2 text-3xl font-bold text-slate-900">
                        {{ item.value }}
                    </div>
                </div>
            </div>
            <div class="grid gap-5 lg:grid-cols-2">
                <div class="card">
                    <h2 class="mb-4 font-semibold">Tickets by status</h2>
                    <div class="h-60"><canvas ref="statusCanvas"></canvas></div>
                </div>
                <div class="card">
                    <h2 class="mb-4 font-semibold">Incidents by category</h2>
                    <div class="h-60">
                        <canvas ref="categoryCanvas"></canvas>
                    </div>
                </div>
                <div class="card lg:col-span-2">
                    <h2 class="mb-4 font-semibold">Daily incident trend</h2>
                    <div class="h-60"><canvas ref="trendCanvas"></canvas></div>
                </div>
                <div class="card">
                    <h2 class="mb-3 font-semibold">Recent incidents</h2>
                    <p
                        v-if="!data.recent.length"
                        class="text-sm text-slate-500"
                    >
                        No incidents yet.
                    </p>
                    <div
                        v-for="ticket in data.recent"
                        :key="ticket.id"
                        class="flex items-center justify-between gap-3 border-t py-3 text-sm"
                    >
                        <router-link
                            :to="`/tickets/${ticket.id}`"
                            class="text-blue-700"
                            >{{ ticket.ticket_number }} ·
                            {{ ticket.title }}</router-link
                        ><span class="text-xs text-slate-500"
                            >{{ formatDateTime(ticket.created_at) }} WIB</span
                        ><Badge :value="ticket.status" />
                    </div>
                </div>
                <div class="card">
                    <h2 class="mb-3 font-semibold">Critical unresolved</h2>
                    <p
                        v-if="!data.critical_tickets.length"
                        class="text-sm text-slate-500"
                    >
                        No critical unresolved tickets.
                    </p>
                    <div
                        v-for="ticket in data.critical_tickets"
                        :key="ticket.id"
                        class="border-t py-3 text-sm"
                    >
                        <router-link
                            :to="`/tickets/${ticket.id}`"
                            class="text-blue-700"
                            >{{ ticket.ticket_number }} ·
                            {{ ticket.title }}</router-link
                        >
                    </div>
                </div>
            </div></template
        >
    </div>
</template>
