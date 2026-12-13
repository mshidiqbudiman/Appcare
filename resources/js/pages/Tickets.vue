<script setup>
import { onMounted, reactive, ref, watch } from "vue";
import { useRoute } from "vue-router";
import { api, auth, errorMessage } from "../app";
import { formatDateTime } from "../dateFormat";
import { useFormValidation } from "../validation";
import Badge from "../components/Badge.vue";
import Pagination from "../components/Pagination.vue";
import Modal from "../components/Modal.vue";
const route = useRoute();

const tickets = ref(null);
const loading = ref(false);
const listError = ref("");
const notice = ref("");
const page = ref(1);
const sort = ref("newest");
const perPage = ref(15);
const statuses = ["open", "in_progress", "resolved", "closed", "cancelled"];
const priorities = ["low", "medium", "high", "critical"];
const filters = reactive({
    search: "",
    status: statuses.includes(route.query.status) ? route.query.status : "",
    priority: "",
    category_id: "",
});
let requestId = 0;

const categories = ref([]);
const categoriesLoading = ref(false);
const categoryError = ref("");

const modal = ref(false);
const form = reactive({
    title: "",
    description: "",
    category_id: "",
    priority: "",
});
const validation = useFormValidation();
const formError = ref("");
const saving = ref(false);

const cancelTarget = ref(null);
const cancelReason = ref("");
const cancelError = ref("");
const cancelling = ref(false);

async function load() {
    const current = ++requestId;
    loading.value = true;
    listError.value = "";
    const params = {
        page: page.value,
        sort: sort.value,
        per_page: perPage.value,
    };

    for (const [key, value] of Object.entries(filters)) {
        if (
            value !== null &&
            value !== undefined &&
            String(value).trim() !== ""
        ) {
            params[key] = value;
        }
    }

    try {
        const result = (await api.get("/api/tickets", { params })).data.data;
        if (current === requestId) tickets.value = result;
    } catch (error) {
        if (current === requestId) {
            tickets.value = null;
            listError.value = errorMessage(error);
        }
    } finally {
        if (current === requestId) loading.value = false;
    }
}

async function loadCategories() {
    categoriesLoading.value = true;
    categoryError.value = "";

    try {
        const result = (await api.get("/api/categories")).data.data;
        if (!Array.isArray(result))
            throw new Error("Invalid category response.");
        categories.value = result;
        if (!result.length) {
            categoryError.value =
                "No categories are available. Ask an administrator to add one.";
        }
    } catch (error) {
        categories.value = [];
        categoryError.value = errorMessage(error);
    } finally {
        categoriesLoading.value = false;
    }
}

onMounted(() => {
    if (route.query.new === "1") open();
    else loadCategories();
    load();
});

watch(
    () => [
        filters.search,
        filters.status,
        filters.priority,
        filters.category_id,
        sort.value,
        perPage.value,
    ],
    () => {
        page.value = 1;
        load();
    },
);

function changePage(nextPage) {
    page.value = nextPage;
    load();
}

watch(
    () => route.query.status,
    (status) => {
        const next = statuses.includes(status) ? status : "";
        if (filters.status !== next) filters.status = next;
    },
);

function open() {
    validation.reset();
    formError.value = "";
    Object.assign(form, {
        title: "",
        description: route.query.related_ticket
            ? `Terkait tiket ${String(route.query.related_ticket)}`
            : "",
        category_id: "",
        priority: "",
    });
    modal.value = true;
    loadCategories();
}

function close() {
    modal.value = false;
    validation.reset();
    formError.value = "";
}

function updateFormValidation(event) {
    if (event.type === "input" && event.target.tagName === "SELECT") return;
    validation.interact(event);
    formError.value = "";
}

async function create(event) {
    if (!validation.validate(event.target)) return;
    if (
        !categories.value.some(
            (category) => String(category.id) === form.category_id,
        )
    ) {
        validation.errors.category_id = "Please select a valid category.";
        return;
    }

    saving.value = true;
    formError.value = "";
    try {
        await api.post("/api/tickets", {
            ...form,
            category_id: Number(form.category_id),
        });
        close();
        Object.assign(form, {
            title: "",
            description: "",
            category_id: "",
            priority: "",
        });
        notice.value = "Ticket created.";
        page.value = 1;
        await load();
    } catch (error) {
        validation.server(error);
        formError.value = errorMessage(error);
    } finally {
        saving.value = false;
    }
}

function canCancel(ticket) {
    return (
        auth.user?.roles?.includes("reporter") &&
        ticket.reporter_id === auth.user.id &&
        ["open", "in_progress"].includes(ticket.status)
    );
}

function openCancel(ticket) {
    cancelTarget.value = ticket;
    cancelReason.value = "";
    cancelError.value = "";
}

function closeCancel() {
    if (cancelling.value) return;
    cancelTarget.value = null;
    cancelReason.value = "";
    cancelError.value = "";
}

async function cancelTicket() {
    if (cancelling.value || !cancelTarget.value) return;
    const reason = cancelReason.value.trim();
    if (reason.length < 3) {
        cancelError.value =
            "Please enter a cancellation reason of at least 3 characters.";
        return;
    }

    cancelling.value = true;
    cancelError.value = "";
    try {
        await api.patch(`/api/tickets/${cancelTarget.value.id}/cancel`, {
            reason,
        });
        cancelTarget.value = null;
        notice.value = "Ticket cancelled.";
        await load();
    } catch (error) {
        cancelError.value = errorMessage(error);
        await load();
    } finally {
        cancelling.value = false;
    }
}
</script>
<template>
    <div class="tickets-page">
        <header class="tickets-header">
            <div>
                <h1 class="page-title">Tickets</h1>
                <p class="text-sm text-slate-500">
                    Search and manage incidents
                </p>
            </div>
            <button class="btn-primary tickets-create" @click="open">
                Create ticket
            </button>
        </header>

        <p
            v-if="notice"
            role="status"
            class="mb-4 rounded bg-emerald-50 p-3 text-sm text-emerald-800"
        >
            {{ notice }}
        </p>

        <section class="card tickets-filters" aria-label="Ticket filters">
            <label>
                <span class="label">Search</span>
                <input
                    v-model="filters.search"
                    class="input"
                    placeholder="Number or title"
                />
            </label>
            <label>
                <span class="label">Status</span>
                <select v-model="filters.status" class="input">
                    <option value="">All statuses</option>
                    <option
                        v-for="status in statuses"
                        :key="status"
                        :value="status"
                    >
                        {{ status.replace("_", " ") }}
                    </option>
                </select>
            </label>
            <label>
                <span class="label">Priority</span>
                <select v-model="filters.priority" class="input">
                    <option value="">All priorities</option>
                    <option
                        v-for="priority in priorities"
                        :key="priority"
                        :value="priority"
                    >
                        {{ priority }}
                    </option>
                </select>
            </label>
            <label>
                <span class="label">Category</span>
                <select v-model="filters.category_id" class="input">
                    <option value="">All categories</option>
                    <option
                        v-for="category in categories"
                        :key="category.id"
                        :value="category.id"
                    >
                        {{ category.name }}
                    </option>
                </select>
            </label>
        </section>

        <p v-if="loading" class="card" role="status">Loading tickets…</p>
        <p v-else-if="listError" class="card text-red-700" role="alert">
            {{ listError }}
        </p>
        <template v-else-if="tickets">
            <div class="tickets-toolbar">
                <p class="tickets-count">
                    Showing {{ tickets.from ?? 0 }}–{{ tickets.to ?? 0 }} of
                    {{ tickets.total }} tickets
                    <span v-if="Object.values(filters).some(Boolean)">
                        ({{ tickets.total }} filtered from
                        {{ tickets.overall_total }} total)</span
                    >
                </p>
                <div class="tickets-toolbar-controls">
                    <label>
                        <span>Sort</span>
                        <select v-model="sort" class="input">
                            <option value="newest">Terbaru</option>
                            <option value="oldest">Terlama</option>
                        </select>
                    </label>
                    <label>
                        <span>Per page</span>
                        <select v-model.number="perPage" class="input">
                            <option :value="10">10</option>
                            <option :value="15">15</option>
                            <option :value="25">25</option>
                        </select>
                    </label>
                </div>
            </div>
            <div v-if="!tickets.data.length" class="card tickets-empty">
                No tickets found.
            </div>
            <template v-else>
                <div class="table-wrap tickets-table-wrap">
                    <table class="data-table tickets-table">
                        <colgroup>
                            <col class="tickets-column-number" />
                            <col class="tickets-column-date" />
                            <col class="tickets-column-title" />
                            <col class="tickets-column-priority" />
                            <col class="tickets-column-status" />
                            <col class="tickets-column-action" />
                        </colgroup>
                        <thead>
                            <tr>
                                <th scope="col">Ticket</th>
                                <th scope="col">Created (WIB)</th>
                                <th scope="col">Title / Category</th>
                                <th scope="col">Priority</th>
                                <th scope="col">Status</th>
                                <th scope="col">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="ticket in tickets.data" :key="ticket.id">
                                <td>
                                    <router-link
                                        class="tickets-number"
                                        :to="`/tickets/${ticket.id}`"
                                        >{{ ticket.ticket_number }}</router-link
                                    >
                                </td>
                                <td>
                                    <time
                                        class="tickets-date"
                                        :datetime="ticket.created_at"
                                    >
                                        {{ formatDateTime(ticket.created_at) }}
                                        WIB
                                    </time>
                                </td>
                                <td>
                                    <span class="tickets-title">{{
                                        ticket.title
                                    }}</span>
                                    <span class="tickets-category">{{
                                        ticket.category?.name || "Uncategorized"
                                    }}</span>
                                </td>
                                <td><Badge :value="ticket.priority" /></td>
                                <td><Badge :value="ticket.status" /></td>
                                <td>
                                    <div class="tickets-actions">
                                        <router-link
                                            :to="`/tickets/${ticket.id}`"
                                            >View</router-link
                                        >
                                        <button
                                            v-if="canCancel(ticket)"
                                            type="button"
                                            class="tickets-cancel"
                                            @click="openCancel(ticket)"
                                        >
                                            Cancel Ticket
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div class="tickets-mobile-list">
                    <article
                        v-for="ticket in tickets.data"
                        :key="ticket.id"
                        class="card tickets-mobile-item"
                    >
                        <div class="tickets-mobile-top">
                            <router-link
                                class="tickets-number"
                                :to="`/tickets/${ticket.id}`"
                                >{{ ticket.ticket_number }}</router-link
                            >
                            <Badge :value="ticket.status" />
                        </div>
                        <h2 class="tickets-title">{{ ticket.title }}</h2>
                        <p class="tickets-category">
                            {{ ticket.category?.name || "Uncategorized" }}
                        </p>
                        <div class="tickets-mobile-meta">
                            <time :datetime="ticket.created_at"
                                >{{
                                    formatDateTime(ticket.created_at)
                                }}
                                WIB</time
                            >
                            <Badge :value="ticket.priority" />
                        </div>
                        <div class="tickets-actions">
                            <router-link :to="`/tickets/${ticket.id}`"
                                >View details</router-link
                            >
                            <button
                                v-if="canCancel(ticket)"
                                type="button"
                                class="tickets-cancel"
                                @click="openCancel(ticket)"
                            >
                                Cancel Ticket
                            </button>
                        </div>
                    </article>
                </div>
            </template>
            <div v-if="tickets.last_page > 1" class="tickets-pagination">
                <Pagination
                    :page="tickets.current_page"
                    :last="tickets.last_page"
                    @change="changePage"
                />
            </div>
        </template>

        <Modal v-if="modal" title="Create ticket" @close="close">
            <form
                class="space-y-4"
                novalidate
                @submit.prevent="create"
                @input="updateFormValidation"
                @change="updateFormValidation"
            >
                <label>
                    <span class="label">Title</span>
                    <input
                        v-model="form.title"
                        name="title"
                        class="input"
                        required
                        maxlength="255"
                    />
                    <span
                        v-if="validation.errors.title"
                        class="text-sm text-red-700"
                        >{{ validation.errors.title }}</span
                    >
                </label>
                <label>
                    <span class="label">Category</span>
                    <select
                        v-model="form.category_id"
                        name="category_id"
                        class="input"
                        required
                        :disabled="categoriesLoading || !categories.length"
                    >
                        <option value="">
                            {{
                                categoriesLoading
                                    ? "Loading categories…"
                                    : "Select category"
                            }}
                        </option>
                        <option
                            v-for="category in categories"
                            :key="category.id"
                            :value="String(category.id)"
                        >
                            {{ category.name }}
                        </option>
                    </select>
                    <span
                        v-if="validation.errors.category_id"
                        class="text-sm text-red-700"
                    >
                        {{ validation.errors.category_id }}
                    </span>
                    <span
                        v-if="categoryError"
                        role="alert"
                        class="block text-sm text-red-700"
                    >
                        {{ categoryError }}
                        <button
                            type="button"
                            class="font-semibold underline"
                            @click="loadCategories"
                        >
                            Retry
                        </button>
                    </span>
                </label>
                <label>
                    <span class="label">Priority</span>
                    <select
                        v-model="form.priority"
                        name="priority"
                        class="input"
                        required
                    >
                        <option value="" disabled>Select priority</option>
                        <option
                            v-for="priority in priorities"
                            :key="priority"
                            :value="priority"
                        >
                            {{ priority }}
                        </option>
                    </select>
                    <span
                        v-if="validation.errors.priority"
                        class="text-sm text-red-700"
                    >
                        {{ validation.errors.priority }}
                    </span>
                </label>
                <label>
                    <span class="label">Description</span>
                    <textarea
                        v-model="form.description"
                        name="description"
                        class="input"
                        rows="5"
                        required
                    ></textarea>
                    <span
                        v-if="validation.errors.description"
                        class="text-sm text-red-700"
                    >
                        {{ validation.errors.description }}
                    </span>
                </label>
                <p
                    v-if="
                        formError &&
                        !Object.values(validation.errors).some(Boolean)
                    "
                    role="alert"
                    class="text-sm text-red-700"
                >
                    {{ formError }}
                </p>
                <div class="flex justify-end">
                    <button class="btn-primary" :disabled="saving">
                        {{ saving ? "Creating…" : "Create ticket" }}
                    </button>
                </div>
            </form>
        </Modal>

        <Modal v-if="cancelTarget" title="Cancel ticket" @close="closeCancel">
            <form class="space-y-4" @submit.prevent="cancelTicket">
                <p class="text-sm text-slate-600">
                    Cancel {{ cancelTarget.ticket_number }}?
                </p>
                <label>
                    <span class="label">Cancellation Reason</span>
                    <textarea
                        v-model="cancelReason"
                        class="input"
                        required
                        minlength="3"
                        maxlength="2000"
                        rows="4"
                        @input="cancelError = ''"
                    ></textarea>
                </label>
                <p v-if="cancelError" role="alert" class="text-sm text-red-700">
                    {{ cancelError }}
                </p>
                <div class="flex justify-end gap-3">
                    <button
                        type="button"
                        class="btn-secondary"
                        :disabled="cancelling"
                        @click="closeCancel"
                    >
                        Keep ticket
                    </button>
                    <button
                        type="submit"
                        class="btn-primary"
                        :disabled="cancelling"
                    >
                        {{ cancelling ? "Cancelling…" : "Cancel Ticket" }}
                    </button>
                </div>
            </form>
        </Modal>
    </div>
</template>
<style scoped>
.tickets-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 1rem;
    margin-bottom: 1.5rem;
}

.tickets-filters {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 0.875rem;
    margin-bottom: 1.5rem;
}

.tickets-toolbar {
    display: flex;
    align-items: end;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 0.75rem 1.25rem;
    margin-bottom: 0.875rem;
}

.tickets-count {
    margin: 0;
    color: #475569;
    font-size: 0.875rem;
}

.tickets-toolbar-controls {
    display: flex;
    align-items: end;
    flex-wrap: wrap;
    gap: 0.75rem;
}

.tickets-toolbar-controls label {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    color: #475569;
    font-size: 0.875rem;
    white-space: nowrap;
}

.tickets-toolbar-controls select {
    width: auto;
    min-width: 6.5rem;
}

.tickets-empty {
    color: #64748b;
    text-align: center;
}

.tickets-table-wrap {
    max-width: 100%;
}

.tickets-table {
    width: 100%;
    min-width: 960px;
    table-layout: fixed;
}

.tickets-column-number {
    width: 18%;
}
.tickets-column-date {
    width: 17%;
}
.tickets-column-title {
    width: 26%;
}
.tickets-column-priority {
    width: 11%;
}
.tickets-column-status {
    width: 13%;
}
.tickets-column-action {
    width: 15%;
}

.tickets-pagination {
    display: flex;
    justify-content: center;
    margin-top: 1rem;
    padding-bottom: 1.5rem;
}

.tickets-table tbody tr {
    border-top: 1px solid #e2e8f0;
}

.tickets-table tbody tr:hover {
    background: #f8fafc;
}

.tickets-number {
    color: #1d4ed8;
    font-weight: 700;
    white-space: nowrap;
}

.tickets-number:hover,
.tickets-actions a:hover,
.tickets-actions button:hover {
    text-decoration: underline;
}

.tickets-date {
    white-space: nowrap;
    font-variant-numeric: tabular-nums;
}

.tickets-title {
    display: block;
    color: #0f172a;
    font-weight: 600;
    overflow-wrap: anywhere;
}

.tickets-category {
    display: block;
    margin-top: 0.2rem;
    color: #64748b;
    font-size: 0.75rem;
}

.tickets-actions {
    display: flex;
    flex-wrap: wrap;
    gap: 0.75rem;
    font-size: 0.875rem;
    font-weight: 600;
    white-space: nowrap;
}

.tickets-actions a {
    color: #1d4ed8;
}

.tickets-cancel {
    color: #be123c;
}

.tickets-mobile-list {
    display: none;
}

@media (max-width: 767px) {
    .tickets-toolbar {
        align-items: stretch;
    }

    .tickets-toolbar-controls {
        width: 100%;
    }

    .tickets-filters {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .tickets-table-wrap {
        display: none;
    }

    .tickets-mobile-list {
        display: grid;
        gap: 0.75rem;
    }

    .tickets-mobile-item {
        min-width: 0;
    }

    .tickets-mobile-top,
    .tickets-mobile-meta {
        display: flex;
        align-items: center;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 0.5rem;
    }

    .tickets-mobile-item .tickets-title {
        margin-top: 0.75rem;
    }

    .tickets-mobile-meta {
        margin-top: 0.75rem;
        color: #475569;
        font-size: 0.875rem;
        font-variant-numeric: tabular-nums;
    }

    .tickets-mobile-item .tickets-actions {
        margin-top: 1rem;
        padding-top: 0.75rem;
        border-top: 1px solid #e2e8f0;
    }
}

@media (max-width: 479px) {
    .tickets-toolbar-controls label {
        flex: 1 1 8rem;
    }

    .tickets-toolbar-controls select {
        flex: 1;
        min-width: 0;
    }

    .tickets-header {
        align-items: stretch;
    }

    .tickets-create {
        width: 100%;
    }

    .tickets-filters {
        grid-template-columns: 1fr;
    }
}
</style>
