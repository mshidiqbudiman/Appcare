<script setup>
import { computed, nextTick, onMounted, onUnmounted, reactive, ref } from "vue";
import {
    Chart,
    CategoryScale,
    Filler,
    LineController,
    LineElement,
    LinearScale,
    PointElement,
    Tooltip,
} from "chart.js";
import { api, errorMessage } from "../app";

Chart.register(
    CategoryScale,
    Filler,
    LineController,
    LineElement,
    LinearScale,
    PointElement,
    Tooltip,
);

const data = ref(null);
const loading = ref(true);
const error = ref("");
const filter = reactive({ from: "", to: "" });
const activePreset = ref("30");
const trendCanvas = ref(null);
let trendChart = null;
let requestId = 0;

const statusRows = computed(() =>
    [
        { key: "open", label: "Open", color: "blue" },
        { key: "in_progress", label: "In Progress", color: "amber" },
        { key: "resolved", label: "Resolved", color: "green" },
        { key: "closed", label: "Closed", color: "teal" },
        { key: "cancelled", label: "Cancelled", color: "slate" },
    ].map((row) => ({
        ...row,
        count: Number(data.value?.summary[row.key] ?? 0),
        percent: percent(
            data.value?.summary[row.key],
            data.value?.summary.total,
        ),
    })),
);
const completed = computed(
    () =>
        Number(data.value?.summary.resolved ?? 0) +
        Number(data.value?.summary.closed ?? 0),
);

function percent(part, total) {
    return Number(total) ? Math.round((Number(part) / Number(total)) * 100) : 0;
}

function jakartaDate(date) {
    const parts = new Intl.DateTimeFormat("en-US", {
        timeZone: "Asia/Jakarta",
        year: "numeric",
        month: "2-digit",
        day: "2-digit",
    }).formatToParts(date);
    const value = Object.fromEntries(
        parts.map((part) => [part.type, part.value]),
    );
    return `${value.year}-${value.month}-${value.day}`;
}

function choosePreset(preset) {
    activePreset.value = preset;
    if (preset === "all") {
        filter.from = "";
        filter.to = "";
    } else {
        filter.to = jakartaDate(new Date());
        if (preset === "month") {
            filter.from = `${filter.to.slice(0, 7)}-01`;
        } else {
            const start = new Date(`${filter.to}T00:00:00Z`);
            start.setUTCDate(start.getUTCDate() - (preset === "7" ? 6 : 29));
            filter.from = start.toISOString().slice(0, 10);
        }
    }
    load();
}

function openDatePicker(event) {
    const input = event.currentTarget;
    if (typeof input.showPicker !== "function") return;
    try {
        input.showPicker();
    } catch {
        /* Native date input remains available. */
    }
}

function drawTrend() {
    trendChart?.destroy();
    trendChart = null;
    if (!trendCanvas.value || !data.value?.trend.length) return;
    trendChart = new Chart(trendCanvas.value, {
        type: "line",
        data: {
            labels: data.value.trend.map((day) => day.day),
            datasets: [
                {
                    data: data.value.trend.map((day) => Number(day.total)),
                    borderColor: "#4f8bd7",
                    backgroundColor: "rgba(79,139,215,.08)",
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

async function load() {
    const current = ++requestId;
    loading.value = true;
    error.value = "";
    try {
        const result = (
            await api.get("/api/reports", { params: { ...filter } })
        ).data.data;
        if (current !== requestId) return;
        data.value = result;
        loading.value = false;
        await nextTick();
        if (current === requestId) drawTrend();
    } catch (requestError) {
        if (current === requestId) error.value = errorMessage(requestError);
    } finally {
        if (current === requestId) loading.value = false;
    }
}

function exportReport() {
    if (!data.value) return;
    const rows = [
        [
            "Operational Reports",
            `${filter.from || "All"} to ${filter.to || "All"}`,
        ],
        ["Metric", "Value"],
        ["Total incidents", data.value.summary.total],
        ["Critical unresolved", data.value.summary.critical_unresolved],
        [
            "Average resolution hours",
            data.value.summary.average_resolution_hours ?? "",
        ],
        ["Resolved or closed", completed.value],
        [],
        ["Status", "Count"],
        ...statusRows.value.map((row) => [row.label, row.count]),
        [],
        ["Category", "Count"],
        ...data.value.categories.map((row) => [row.name, row.total]),
        [],
        ["Support", "Active", "Assigned"],
        ...data.value.workload.map((row) => [row.name, row.active, row.total]),
        [],
        ["Day", "Incidents"],
        ...data.value.trend.map((row) => [row.day, row.total]),
    ];
    const csv = rows
        .map((row) =>
            row
                .map(
                    (value) => `"${String(value ?? "").replaceAll('"', '""')}"`,
                )
                .join(","),
        )
        .join("\r\n");
    const url = URL.createObjectURL(
        new Blob(["\uFEFF", csv], { type: "text/csv;charset=utf-8" }),
    );
    const link = document.createElement("a");
    link.href = url;
    link.download = "appcare-operational-report.csv";
    link.click();
    URL.revokeObjectURL(url);
}

onMounted(() => choosePreset("30"));
onUnmounted(() => trendChart?.destroy());
</script>

<template>
    <div class="reports-page">
        <header class="reports-header">
            <h1 class="page-title">Operational Reports</h1>
            <p>Database-backed incident reporting</p>
        </header>

        <form class="reports-toolbar" @submit.prevent="load">
            <div class="reports-date-range">
                <label class="reports-date-field"
                    ><span>From:</span
                    ><input
                        v-model="filter.from"
                        type="date"
                        aria-label="From date"
                        @click="openDatePicker"
                        @input="activePreset = ''"
                /></label>
                <span class="reports-date-separator">to</span>
                <label class="reports-date-field"
                    ><span>To:</span
                    ><input
                        v-model="filter.to"
                        type="date"
                        aria-label="To date"
                        @click="openDatePicker"
                        @input="activePreset = ''"
                /></label>
            </div>
            <div class="reports-presets" aria-label="Date presets">
                <button
                    type="button"
                    :aria-pressed="activePreset === '7'"
                    @click="choosePreset('7')"
                >
                    Last 7 Days
                </button>
                <button
                    type="button"
                    :aria-pressed="activePreset === '30'"
                    @click="choosePreset('30')"
                >
                    Last 30 Days
                </button>
                <button
                    type="button"
                    :aria-pressed="activePreset === 'month'"
                    @click="choosePreset('month')"
                >
                    This Month
                </button>
                <button
                    type="button"
                    :aria-pressed="activePreset === 'all'"
                    @click="choosePreset('all')"
                >
                    All Time
                </button>
            </div>
            <div class="reports-toolbar-actions">
                <button
                    type="button"
                    class="reports-export"
                    :disabled="!data || loading"
                    @click="exportReport"
                >
                    <svg aria-hidden="true" class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M6 2.75h8l4 4V21.25H6a2 2 0 0 1-2-2V4.75a2 2 0 0 1 2-2Z"/><path d="M14 2.75v4h4M8 12h8M8 16h8"/></svg>
                    Export Report
                </button>
                <button type="submit" class="reports-apply">
                    Apply Filter
                </button>
            </div>
        </form>

        <p v-if="loading" class="card" role="status">Loading reports…</p>
        <p v-else-if="error" class="card text-red-700" role="alert">
            {{ error }}
        </p>
        <div v-else-if="data" class="reports-content">
            <section class="reports-summary" aria-label="Report summary">
                <div class="reports-card reports-metric">
                    <span
                        class="reports-metric-icon reports-icon-blue"
                        aria-hidden="true"
                        >◉</span
                    >
                    <div>
                        <p>Total Incidents</p>
                        <strong>{{ data.summary.total }}</strong
                        ><small>Total tickets in selected period</small>
                    </div>
                </div>
                <div class="reports-card reports-metric">
                    <span
                        class="reports-metric-icon reports-icon-red"
                        aria-hidden="true"
                        >!</span
                    >
                    <div>
                        <p>Critical Unresolved</p>
                        <strong>{{ data.summary.critical_unresolved }}</strong
                        ><small>Open or in progress</small>
                    </div>
                </div>
                <div class="reports-card reports-metric">
                    <span
                        class="reports-metric-icon reports-icon-blue"
                        aria-hidden="true"
                        >◷</span
                    >
                    <div>
                        <p>Avg. Resolution Time</p>
                        <strong>{{
                            data.summary.average_resolution_hours === null
                                ? "—"
                                : `${data.summary.average_resolution_hours} hrs`
                        }}</strong
                        ><small>Resolved and closed tickets</small>
                    </div>
                </div>
                <div class="reports-card reports-metric">
                    <span
                        class="reports-metric-icon reports-icon-green"
                        aria-hidden="true"
                        >✓</span
                    >
                    <div>
                        <p>Resolved or Closed</p>
                        <strong>{{ completed }}</strong
                        ><small
                            >{{ percent(completed, data.summary.total) }}% of
                            selected tickets</small
                        >
                    </div>
                </div>
            </section>

            <div class="reports-panels">
                <section class="reports-card reports-panel">
                    <h2>Incident Summary by Status</h2>
                    <div
                        v-for="row in statusRows"
                        :key="row.key"
                        class="reports-status-row"
                    >
                        <span
                            class="reports-status-name"
                            :class="`reports-${row.color}`"
                            >● {{ row.label }}</span
                        ><strong>{{ row.count }}</strong>
                        <div class="reports-track">
                            <span
                                :class="`reports-fill-${row.color}`"
                                :style="{ width: `${row.percent}%` }"
                            ></span>
                        </div>
                        <span class="reports-percent">{{ row.percent }}%</span>
                    </div>
                </section>
                <section class="reports-card reports-panel">
                    <h2>Daily Incident Trend</h2>
                    <div v-if="data.trend.length" class="reports-chart">
                        <canvas
                            ref="trendCanvas"
                            aria-label="Daily incident trend chart"
                            role="img"
                        ></canvas>
                    </div>
                    <p v-else class="reports-empty">
                        No incidents in this period.
                    </p>
                </section>
                <section class="reports-card reports-panel">
                    <h2>Support Workload</h2>
                    <div
                        v-for="row in data.workload"
                        :key="row.id"
                        class="reports-workload-row"
                    >
                        <span class="reports-avatar" aria-hidden="true">{{
                            row.name.charAt(0)
                        }}</span
                        ><span class="reports-workload-name">{{
                            row.name
                        }}</span
                        ><span class="reports-workload-count"
                            >{{ row.active }} active /
                            {{ row.total }} assigned</span
                        >
                        <div class="reports-track">
                            <span
                                class="reports-fill-blue"
                                :style="{
                                    width: `${percent(row.active, row.total)}%`,
                                }"
                            ></span>
                        </div>
                        <span class="reports-percent"
                            >{{ percent(row.active, row.total) }}%</span
                        >
                    </div>
                    <p v-if="!data.workload.length" class="reports-empty">
                        No support agents.
                    </p>
                </section>
                <section class="reports-card reports-panel">
                    <h2>Category Ranking</h2>
                    <div
                        v-for="(row, index) in data.categories"
                        :key="row.name"
                        class="reports-category-row"
                    >
                        <span>{{ index + 1 }}. {{ row.name }}</span
                        ><strong>{{ row.total }}</strong>
                        <div class="reports-track">
                            <span
                                class="reports-fill-blue"
                                :style="{
                                    width: `${percent(row.total, data.summary.total)}%`,
                                }"
                            ></span>
                        </div>
                        <span class="reports-percent"
                            >{{ percent(row.total, data.summary.total) }}%</span
                        >
                    </div>
                    <p v-if="!data.categories.length" class="reports-empty">
                        No incidents.
                    </p>
                </section>
            </div>
        </div>
    </div>
</template>

<style scoped>
.reports-header {
    margin-bottom: 1.1rem;
}
.reports-header p {
    color: #64748b;
    font-size: 0.875rem;
}
.reports-toolbar {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 0.65rem 1rem;
    margin-bottom: 0.9rem;
}
.reports-date-range,
.reports-presets,
.reports-toolbar-actions {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 0.45rem;
}
.reports-date-field {
    display: flex;
    align-items: center;
    gap: 0.4rem;
    min-height: 2.1rem;
    padding: 0.25rem 0.55rem;
    border: 1px solid #cbd5e1;
    border-radius: 0.45rem;
    background: white;
    color: #475569;
    font-size: 0.75rem;
}
.reports-date-field input {
    min-width: 0;
    max-width: 8.7rem;
    border: 0;
    background: transparent;
    color: #1e293b;
    font: inherit;
    outline: none;
}
.reports-date-field:focus-within {
    outline: 2px solid #93c5fd;
    outline-offset: 1px;
}
.reports-date-separator {
    color: #64748b;
    font-size: 0.8rem;
}
.reports-presets button,
.reports-apply {
    min-height: 2.1rem;
    padding: 0.35rem 0.7rem;
    border: 1px solid #cbd5e1;
    border-radius: 0.45rem;
    background: white;
    color: #334155;
    font-size: 0.75rem;
    font-weight: 600;
    white-space: nowrap;
}
.reports-presets button:hover {
    background: #f8fafc;
}
.reports-apply {
    border-color: #2563eb;
    background: #2563eb;
    color: white;
}
.reports-apply:hover {
    border-color: #1d4ed8;
    background: #1d4ed8;
}
.reports-apply:focus-visible {
    outline: 2px solid #93c5fd;
    outline-offset: 2px;
}
.reports-presets button[aria-pressed="true"] {
    border-color: #93c5fd;
    background: #eff6ff;
    color: #1d4ed8;
}
.reports-toolbar-actions {
    margin-left: auto;
}
.reports-export {
    display: inline-flex;
    align-items: center;
    gap: 0.4rem;
    min-height: 2.1rem;
    padding: 0.35rem 0.75rem;
    border-radius: 0.45rem;
    background: #16a34a;
    color: white;
    font-size: 0.75rem;
    font-weight: 600;
    white-space: nowrap;
}
.reports-export:hover {
    background: #15803d;
}
.reports-export:focus-visible {
    outline: 2px solid #86efac;
    outline-offset: 2px;
}
.reports-export:disabled {
    opacity: 0.5;
}
.reports-content {
    display: grid;
    gap: 0.875rem;
}
.reports-summary {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 0.875rem;
}
.reports-card {
    min-width: 0;
    border: 1px solid #dbe2eb;
    border-radius: 0.6rem;
    background: white;
    box-shadow: 0 1px 2px #0f172a0d;
}
.reports-metric {
    display: flex;
    gap: 0.65rem;
    min-height: 5.3rem;
    padding: 0.9rem;
}
.reports-metric-icon {
    display: grid;
    place-items: center;
    flex: none;
    width: 1.6rem;
    height: 1.6rem;
    border-radius: 0.35rem;
    font-weight: 700;
}
.reports-icon-blue {
    background: #eff6ff;
    color: #3b82f6;
}
.reports-icon-red {
    background: #fef2f2;
    color: #dc2626;
}
.reports-icon-green {
    background: #ecfdf5;
    color: #16a34a;
}
.reports-metric p {
    color: #475569;
    font-size: 0.75rem;
    font-weight: 600;
}
.reports-metric strong {
    display: block;
    margin-top: 0.1rem;
    color: #0f172a;
    font-size: 1.35rem;
    line-height: 1.1;
}
.reports-metric small {
    display: block;
    margin-top: 0.3rem;
    color: #64748b;
    font-size: 0.65rem;
}
.reports-panels {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 0.875rem;
}
.reports-panel {
    padding: 1rem;
}
.reports-panel h2 {
    margin-bottom: 0.9rem;
    color: #1e293b;
    font-size: 0.875rem;
    font-weight: 700;
}
.reports-status-row,
.reports-category-row,
.reports-workload-row {
    display: grid;
    align-items: center;
    gap: 0.65rem;
    min-height: 1.9rem;
    font-size: 0.75rem;
}
.reports-status-row {
    grid-template-columns: minmax(7rem, 1.1fr) 1.5rem minmax(4rem, 1.5fr) 2rem;
}
.reports-status-row strong,
.reports-category-row strong {
    text-align: right;
}
.reports-status-name {
    justify-self: start;
    border-radius: 999px;
    padding: 0.15rem 0.4rem;
    white-space: nowrap;
}
.reports-blue {
    background: #eff6ff;
    color: #3369b7;
}
.reports-amber {
    background: #fff7ed;
    color: #b45309;
}
.reports-green {
    background: #ecfdf5;
    color: #047857;
}
.reports-teal {
    background: #ecfeff;
    color: #0f766e;
}
.reports-slate {
    background: #f1f5f9;
    color: #64748b;
}
.reports-track {
    height: 0.45rem;
    overflow: hidden;
    border-radius: 999px;
    background: #e5e7eb;
}
.reports-track span {
    display: block;
    height: 100%;
    border-radius: inherit;
}
.reports-fill-blue {
    background: #4f8bd7;
}
.reports-fill-amber {
    background: #f59e0b;
}
.reports-fill-green {
    background: #22c55e;
}
.reports-fill-teal {
    background: #2eb7b2;
}
.reports-fill-slate {
    background: #94a3b8;
}
.reports-percent {
    color: #64748b;
    text-align: right;
}
.reports-chart {
    height: 12rem;
}
.reports-workload-row {
    grid-template-columns:
        1.5rem minmax(5rem, 1.3fr) minmax(7rem, 1.1fr)
        minmax(3rem, 0.8fr) 2rem;
    border-bottom: 1px solid #f1f5f9;
}
.reports-avatar {
    display: grid;
    place-items: center;
    width: 1.35rem;
    height: 1.35rem;
    border-radius: 50%;
    background: #dbeafe;
    color: #1d4ed8;
    font-size: 0.7rem;
    font-weight: 700;
}
.reports-workload-name {
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}
.reports-workload-count {
    color: #475569;
    white-space: nowrap;
}
.reports-category-row {
    grid-template-columns: minmax(7rem, 1.5fr) 1.5rem minmax(3rem, 1.2fr) 2rem;
}
.reports-category-row > span:first-child {
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}
.reports-empty {
    padding: 2rem 0;
    color: #64748b;
    font-size: 0.875rem;
    text-align: center;
}
@media (max-width: 1100px) {
    .reports-summary {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
    .reports-toolbar-actions {
        margin-left: 0;
    }
}
@media (max-width: 850px) {
    .reports-panels {
        grid-template-columns: 1fr;
    }
}
@media (max-width: 550px) {
    .reports-summary {
        grid-template-columns: 1fr;
    }
    .reports-toolbar-actions {
        width: 100%;
    }
    .reports-date-range {
        width: 100%;
    }
    .reports-date-field {
        flex: 1;
    }
    .reports-date-field input {
        width: 100%;
    }
    .reports-workload-row {
        grid-template-columns: 1.5rem minmax(0, 1fr) auto;
    }
    .reports-workload-row .reports-track,
    .reports-workload-row .reports-percent {
        display: none;
    }
}
</style>
