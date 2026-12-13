<script setup>
import { onMounted, reactive, ref } from "vue";
import { api, errorMessage } from "../app";
import { formatDate } from "../dateFormat";
const data = ref(null);
const loading = ref(true);
const error = ref("");
const filter = reactive({ from: "", to: "" });
async function load() {
    loading.value = true;
    error.value = "";
    try {
        data.value = (
            await api.get("/api/reports", { params: filter })
        ).data.data;
    } catch (e) {
        error.value = errorMessage(e);
    } finally {
        loading.value = false;
    }
}
onMounted(load);
</script>
<template>
    <div>
        <h1 class="page-title">Operational Reports</h1>
        <p class="mb-5 text-sm text-slate-500">
            Database-backed incident reporting
        </p>
        <form
            class="card mb-5 flex flex-wrap items-end gap-3"
            @submit.prevent="load"
        >
            <label
                ><span class="label">From</span
                ><input
                    v-model="filter.from"
                    class="input"
                    type="date" /></label
            ><label
                ><span class="label">To</span
                ><input v-model="filter.to" class="input" type="date" /></label
            ><button class="btn-primary">Apply dates</button>
        </form>
        <p v-if="loading" class="card">Loading reports…</p>
        <p v-else-if="error" role="alert" class="card text-red-700">
            {{ error }}
        </p>
        <div v-else-if="data" class="space-y-5">
            <div class="grid gap-4 md:grid-cols-3">
                <div class="card">
                    <div class="text-sm text-slate-500">Total incidents</div>
                    <div class="mt-2 text-3xl font-bold">
                        {{ data.summary.total }}
                    </div>
                </div>
                <div class="card">
                    <div class="text-sm text-slate-500">
                        Critical unresolved
                    </div>
                    <div class="mt-2 text-3xl font-bold">
                        {{ data.summary.critical_unresolved }}
                    </div>
                </div>
                <div class="card">
                    <div class="text-sm text-slate-500">
                        Average resolution time
                    </div>
                    <div class="mt-2 text-3xl font-bold">
                        {{
                            data.summary.average_resolution_hours === null
                                ? "—"
                                : `${data.summary.average_resolution_hours} h`
                        }}
                    </div>
                </div>
            </div>
            <div class="grid gap-5 lg:grid-cols-2">
                <section class="card">
                    <h2 class="mb-3 font-semibold">
                        Incident summary by status
                    </h2>
                    <div
                        v-for="(count, status) in data.by_status"
                        :key="status"
                        class="flex justify-between border-t py-2 text-sm capitalize"
                    >
                        <span>{{ status.replace("_", " ") }}</span
                        ><strong>{{ count }}</strong>
                    </div>
                </section>
                <section class="card">
                    <h2 class="mb-3 font-semibold">Category ranking</h2>
                    <div
                        v-for="(row, i) in data.categories"
                        :key="row.name"
                        class="flex justify-between border-t py-2 text-sm"
                    >
                        <span>{{ i + 1 }}. {{ row.name }}</span
                        ><strong>{{ row.total }}</strong>
                    </div>
                    <p
                        v-if="!data.categories.length"
                        class="text-sm text-slate-500"
                    >
                        No incidents.
                    </p>
                </section>
                <section class="card">
                    <h2 class="mb-3 font-semibold">Support workload</h2>
                    <div
                        v-for="row in data.workload"
                        :key="row.id"
                        class="flex justify-between border-t py-2 text-sm"
                    >
                        <span>{{ row.name }}</span
                        ><span
                            >{{ row.active }} active /
                            {{ row.total }} assigned</span
                        >
                    </div>
                    <p
                        v-if="!data.workload.length"
                        class="text-sm text-slate-500"
                    >
                        No support agents.
                    </p>
                </section>
                <section class="card">
                    <h2 class="mb-3 font-semibold">Daily incident trend</h2>
                    <div
                        v-for="row in data.trend"
                        :key="row.day"
                        class="flex justify-between border-t py-2 text-sm"
                    >
                        <span>{{ formatDate(row.day) }}</span
                        ><strong>{{ row.total }}</strong>
                    </div>
                    <p v-if="!data.trend.length" class="text-sm text-slate-500">
                        No incidents.
                    </p>
                </section>
            </div>
        </div>
    </div>
</template>
