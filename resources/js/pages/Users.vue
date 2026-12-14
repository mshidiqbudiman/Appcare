<script setup>
import { onMounted, onUnmounted, reactive, ref, watch } from "vue";
import { api, auth, errorMessage } from "../app";
import { formatDateTime } from "../dateFormat";
import { useFormValidation } from "../validation";
import Modal from "../components/Modal.vue";
import Pagination from "../components/Pagination.vue";
import PasswordInput from "../components/PasswordInput.vue";

const data = ref(null);
const loading = ref(false);
const error = ref("");
const notice = ref("");
const page = ref(1);
const filters = reactive({ search: "", role: "", status: "" });
const summaryItems = [
    { label: "Total Users", key: "total" },
    { label: "Reporters", key: "reporters" },
    { label: "Support Agents", key: "support_agents" },
    { label: "Active Users", key: "active" },
    { label: "Inactive Users", key: "inactive" },
];
let requestId = 0;
let searchTimer = null;

const createOpen = ref(false);
const editing = ref(null);
const deactivating = ref(null);
const saving = ref(false);
const formError = ref("");
const createForm = reactive({
    name: "",
    email: "",
    role: "reporter",
    password: "",
    password_confirmation: "",
});
const editForm = reactive({ name: "", email: "" });
const createValidation = useFormValidation();
const editValidation = useFormValidation();

async function load() {
    const current = ++requestId;
    loading.value = true;
    error.value = "";
    const params = { page: page.value };
    for (const [key, value] of Object.entries(filters)) {
        if (value.trim()) {
            params[key] = value.trim();
        }
    }
    try {
        const result = (await api.get("/api/users", { params })).data.data;
        if (current === requestId) data.value = result;
    } catch (e) {
        if (current === requestId) error.value = errorMessage(e);
    } finally {
        if (current === requestId) loading.value = false;
    }
}
function changePage(nextPage) {
    page.value = nextPage;
    load();
}
function rowNumber(index) {
    return (
        (data.value.users.current_page - 1) * data.value.users.per_page +
        index +
        1
    );
}
function initials(name) { return name.split(/\s+/).map(part => part[0]).slice(0, 2).join("").toUpperCase(); }
watch(
    () => filters.search,
    () => {
        clearTimeout(searchTimer);
        page.value = 1;
        searchTimer = setTimeout(load, 300);
    },
);
watch([() => filters.role, () => filters.status], () => {
    page.value = 1;
    load();
});
onMounted(load);
onUnmounted(() => clearTimeout(searchTimer));
function openCreate() {
    createValidation.reset();
    formError.value = "";
    Object.assign(createForm, {
        name: "",
        email: "",
        role: "reporter",
        password: "",
        password_confirmation: "",
    });
    createOpen.value = true;
}
function openEdit(user) {
    editValidation.reset();
    formError.value = "";
    editing.value = user;
    Object.assign(editForm, { name: user.name, email: user.email });
}
function closeForm() {
    if (saving.value) return;
    createOpen.value = false;
    editing.value = null;
    createValidation.reset();
    editValidation.reset();
    formError.value = "";
}
function interact(event, validation) {
    if (event.target.name === "role") createForm.role = event.target.value;
    const confirm = event.target.form?.elements.namedItem(
        "password_confirmation",
    );
    const password = event.target.form?.elements.namedItem("password");
    if (confirm && password) {
        confirm.setCustomValidity(
            confirm.value && confirm.value !== password.value
                ? "Passwords do not match."
                : "",
        );
    }
    validation.interact(event);
    formError.value = "";
    if (
        event.target.name === "password" &&
        validation.touched.password_confirmation &&
        confirm
    ) {
        validation.interact({ target: confirm });
    }
}
async function create(event) {
    const confirm = event.target.elements.namedItem("password_confirmation");
    const password = event.target.elements.namedItem("password");
    confirm.setCustomValidity(
        confirm.value !== password.value ? "Passwords do not match." : "",
    );
    if (!createValidation.validate(event.target)) return;
    saving.value = true;
    formError.value = "";
    try {
        await api.post("/api/users", createForm);
        createOpen.value = false;
        notice.value = "Account created.";
        page.value = 1;
        await load();
    } catch (e) {
        createValidation.server(e);
        formError.value = errorMessage(e);
    } finally {
        saving.value = false;
    }
}
async function update(event) {
    if (!editValidation.validate(event.target)) return;
    saving.value = true;
    formError.value = "";
    try {
        await api.patch(`/api/users/${editing.value.id}`, editForm);
        editing.value = null;
        notice.value = "Account updated.";
        await load();
    } catch (e) {
        editValidation.server(e);
        formError.value = errorMessage(e);
    } finally {
        saving.value = false;
    }
}
async function activate(user) {
    if (saving.value) return;
    saving.value = true;
    error.value = "";
    try {
        await api.patch(`/api/users/${user.id}/status`, { is_active: true });
        notice.value = "Account activated.";
        await load();
    } catch (e) {
        error.value = errorMessage(e);
    } finally {
        saving.value = false;
    }
}
async function addSupport(user) {
    if (saving.value) return;
    saving.value = true;
    error.value = "";
    try {
        await api.post(`/api/users/${user.id}/roles`, { role: "support" });
        notice.value = "Support role added.";
        await load();
    } catch (e) {
        error.value = errorMessage(e);
    } finally {
        saving.value = false;
    }
}
async function deactivate() {
    if (saving.value || !deactivating.value) return;
    saving.value = true;
    error.value = "";
    try {
        await api.patch(`/api/users/${deactivating.value.id}/status`, {
            is_active: false,
        });
        deactivating.value = null;
        notice.value = "Account deactivated.";
        await load();
    } catch (e) {
        error.value = errorMessage(e);
    } finally {
        saving.value = false;
    }
}
</script>
<template>
    <div>
        <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
            <div>
                <h1 class="page-title">User Management</h1>
                <p class="text-sm text-slate-500">Manage account access, roles, and operational permissions.</p>
            </div>
            <button class="btn-primary" @click="openCreate">
                Create Account
            </button>
        </div>
        <p
            v-if="notice"
            role="status"
            class="mb-4 rounded bg-emerald-50 p-3 text-sm text-emerald-800"
        >
            {{ notice }}
        </p>
        <p
            v-if="error"
            role="alert"
            class="mb-4 rounded bg-red-50 p-3 text-sm text-red-700"
        >
            {{ error }}
        </p>
        <div v-if="data" class="mb-5 grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
            <div v-for="(item, index) in summaryItems" :key="item.key" class="card flex items-center justify-between border border-slate-200 p-4 shadow-sm">
                <div><div class="text-xs text-slate-500">{{ item.label }}</div>
                <div class="mt-1 text-xl font-bold">{{ data.summary[item.key] }}</div></div>
                <span class="flex h-10 w-10 items-center justify-center rounded-lg" :class="['bg-blue-50 text-blue-700','bg-slate-100 text-slate-600','bg-indigo-50 text-indigo-700','bg-emerald-50 text-emerald-700','bg-slate-100 text-slate-500'][index]">
                    <svg v-if="index === 0" aria-hidden="true" class="h-6 w-6" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><circle cx="9" cy="8" r="3"/><path stroke-linecap="round" d="M3.5 19v-2a5.5 5.5 0 0 1 11 0v2M16 5.5a3 3 0 0 1 0 5.5M17 13a4.5 4.5 0 0 1 3.5 4.4V19"/></svg>
                    <svg v-else-if="index === 1 || index === 4" aria-hidden="true" class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="1.6" viewBox="0 0 24 24"><circle cx="12" cy="7" r="3"/><path stroke-linecap="round" d="M6.5 20v-2.5a5.5 5.5 0 0 1 11 0V20H6.5Z"/><path v-if="index === 1" stroke-linecap="round" d="M17 16.5h3v4h-3zM18.5 16.5v-1a1.5 1.5 0 0 0-3 0"/></svg>
                    <svg v-else-if="index === 2" aria-hidden="true" class="h-6 w-6" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linejoin="round" d="M12 2.5 19 5v6.5c0 4.4-2.7 7.5-7 10-4.3-2.5-7-5.6-7-10V5l7-2.5Z"/><path stroke-linecap="round" stroke-linejoin="round" d="m9 12 2 2 4-4"/></svg>
                    <svg v-else aria-hidden="true" class="h-6 w-6" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path stroke-linecap="round" stroke-linejoin="round" d="m7.5 12 3 3 6-6"/></svg>
                </span>
                </div>
        </div>
        <div class="card mb-0 grid gap-3 rounded-b-none border border-slate-200 p-3 md:grid-cols-[minmax(0,1fr)_130px_130px]">
            <label>
                <span class="sr-only">Search</span>
                <input
                    v-model="filters.search"
                    class="input"
                    placeholder="⌕  Search by name or email..."
                />
            </label>

            <label>
                <span class="sr-only">Role</span>
                <select v-model="filters.role" class="input">
                    <option value="">All Roles</option>
                    <option value="admin">Admin</option>
                    <option value="reporter">Reporter</option>
                    <option value="support">Support Agent</option>
                </select>
            </label>

            <label>
                <span class="sr-only">Status</span>
                <select v-model="filters.status" class="input">
                    <option value="">All Statuses</option>
                    <option value="active">Active</option>
                    <option value="inactive">Inactive</option>
                </select>
            </label>
        </div>
        <p v-if="loading" role="status" class="card">Loading users…</p>
        <template v-else-if="data"
            ><div class="table-wrap rounded-t-none border border-slate-200 bg-white">
                <table class="data-table text-sm">
                    <thead>
                        <tr>
                            <th>No.</th>
                            <th>User</th>
                            <th>Role</th>
                            <th>Status</th>
                            <th>Created At (WIB)</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="(user, index) in data.users.data"
                            :key="user.id"
                            class="border-t"
                        >
                            <td>
                                {{ rowNumber(index) }}
                            </td>
                            <td><div class="flex items-center gap-2"><span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-blue-600 text-xs font-bold text-white">{{ initials(user.name) }}</span><span><span class="block font-semibold text-slate-900">{{ user.name }}</span><span class="block text-xs text-slate-500">{{ user.email }}</span></span></div></td>
                            <td>
                                <span v-for="role in user.roles" :key="role" class="mr-1 inline-block rounded-full px-2 py-0.5 text-xs capitalize" :class="role === 'admin' ? 'bg-purple-100 text-purple-700' : role === 'support' ? 'bg-indigo-100 text-indigo-700' : 'bg-slate-100 text-slate-700'">{{ role === 'support' ? 'Support Agent' : role }}</span>
                            </td>
                            <td>
                                <span class="rounded-full px-2 py-0.5 text-xs" :class="user.is_active ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-600'">● {{ user.is_active ? "Active" : "Inactive" }}</span>
                            </td>
                            <td class="whitespace-nowrap">
                                {{ formatDateTime(user.created_at) }}
                            </td>
                            <td>
                                <div
                                    v-if="!user.roles.includes('admin')"
                                    class="flex flex-wrap gap-1.5"
                                >
                                    <button
                                        type="button"
                                        class="rounded border border-slate-300 px-2 py-1 text-xs font-medium text-slate-700"
                                        @click="openEdit(user)"
                                    >
                                        Edit
                                    </button>

                                    <button
                                        v-if="
                                            user.roles.includes('reporter') &&
                                            !user.roles.includes('support')
                                        "
                                        type="button"
                                        class="rounded bg-indigo-600 px-2 py-1 text-xs font-medium text-white"
                                        :disabled="saving"
                                        @click="addSupport(user)"
                                    >
                                        + Support
                                    </button>

                                    <button
                                        v-if="user.is_active"
                                        type="button"
                                        class="rounded border border-rose-200 bg-rose-50 px-2 py-1 text-xs font-medium text-rose-700"
                                        @click="deactivating = user"
                                    >
                                        Deactivate
                                    </button>

                                    <button
                                        v-else
                                        type="button"
                                        class="rounded border border-emerald-200 bg-emerald-50 px-2 py-1 text-xs font-medium text-emerald-700"
                                        :disabled="saving"
                                        @click="activate(user)"
                                    >
                                        Activate
                                    </button>
                                </div>
                                <span v-else class="text-slate-400"
                                    >Protected</span
                                >
                            </td>
                        </tr>
                        <tr v-if="!data.users.data.length">
                            <td colspan="6" class="text-center text-slate-500">
                                No users found.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <Pagination
                :page="data.users.current_page"
                :last="data.users.last_page"
                @change="changePage"
            />
        </template>

        <Modal v-if="createOpen" title="Create Account" subtitle="Fill in the details below to add a new team member." @close="closeForm">
            <form
                class="space-y-4"
                novalidate
                @submit.prevent="create"
                @input="interact($event, createValidation)"
                @change="interact($event, createValidation)"
            >
                <label>
                    <span class="label">Full Name <span class="text-rose-600">*</span></span>
                    <input
                        v-model="createForm.name"
                        name="name"
                        class="input"
                        placeholder="e.g., Muhammad Shidiq Budiman"
                        required
                        maxlength="255"
                    />
                    <span
                        v-if="createValidation.errors.name"
                        class="text-sm text-red-700"
                    >
                        {{ createValidation.errors.name }}
                    </span>
                </label>

                <label>
                    <span class="label">Email Address <span class="text-rose-600">*</span></span>
                    <input
                        v-model="createForm.email"
                        name="email"
                        class="input"
                        type="email"
                        placeholder="e.g., name@example.com"
                        required
                    />
                    <span
                        v-if="createValidation.errors.email"
                        class="text-sm text-red-700"
                    >
                        {{ createValidation.errors.email }}
                    </span>
                </label>

                <label>
                    <span class="label">Role <span class="text-rose-600">*</span></span>
                    <select
                        v-model="createForm.role"
                        name="role"
                        class="input"
                        required
                    >
                        <option value="reporter">Reporter</option>
                        <option value="support">Support Agent</option>
                    </select>
                    <span
                        v-if="createValidation.errors.role"
                        class="text-sm text-red-700"
                    >
                        {{ createValidation.errors.role }}
                    </span>
                </label>

                <label>
                    <span class="label">Password <span class="text-rose-600">*</span></span>
                    <PasswordInput
                        v-model="createForm.password"
                        name="password"
                        autocomplete="new-password"
                        required
                        :minlength="8"
                    />
                    <span
                        v-if="createValidation.errors.password"
                        class="text-sm text-red-700"
                    >
                        {{ createValidation.errors.password }}
                    </span>
                </label>

                <label>
                    <span class="label">Confirm Password <span class="text-rose-600">*</span></span>
                    <PasswordInput
                        v-model="createForm.password_confirmation"
                        name="password_confirmation"
                        autocomplete="new-password"
                        required
                        :minlength="8"
                    />
                    <span
                        v-if="createValidation.errors.password_confirmation"
                        class="text-sm text-red-700"
                    >
                        {{ createValidation.errors.password_confirmation }}
                    </span>
                </label>

                <p
                    v-if="
                        formError &&
                        !Object.values(createValidation.errors).some(Boolean)
                    "
                    role="alert"
                    class="text-sm text-red-700"
                >
                    {{ formError }}
                </p>

                <p class="text-xs text-slate-400">Must be at least 8 characters with a mix of letters and numbers.</p>
                <div class="flex justify-end gap-2 border-t border-slate-200 pt-4">
                    <button type="button" class="btn-secondary" @click="closeForm">Cancel</button>
                    <button class="btn-primary" :disabled="saving">{{ saving ? "Creating…" : "Create Account" }}</button>
                </div>
            </form>
        </Modal>

        <Modal v-if="editing" title="Edit Account" @close="closeForm">
            <form
                class="space-y-3"
                novalidate
                @submit.prevent="update"
                @input="interact($event, editValidation)"
            >
                <label>
                    <span class="label">Full Name</span>
                    <input
                        v-model="editForm.name"
                        name="name"
                        class="input"
                        required
                        maxlength="255"
                    />
                    <span
                        v-if="editValidation.errors.name"
                        class="text-sm text-red-700"
                    >
                        {{ editValidation.errors.name }}
                    </span>
                </label>

                <label>
                    <span class="label">Email Address</span>
                    <input
                        v-model="editForm.email"
                        name="email"
                        class="input"
                        type="email"
                        required
                    />
                    <span
                        v-if="editValidation.errors.email"
                        class="text-sm text-red-700"
                    >
                        {{ editValidation.errors.email }}
                    </span>
                </label>

                <p
                    v-if="
                        formError &&
                        !Object.values(editValidation.errors).some(Boolean)
                    "
                    role="alert"
                    class="text-sm text-red-700"
                >
                    {{ formError }}
                </p>

                <button class="btn-primary" :disabled="saving">
                    {{ saving ? "Saving…" : "Save changes" }}
                </button>
            </form>
        </Modal>

        <Modal
            v-if="deactivating"
            title="Deactivate Account"
            @close="!saving && (deactivating = null)"
        >
            <p class="mb-5 text-sm">
                Deactivate {{ deactivating.name }}? This account will lose
                access immediately.
            </p>
            <div class="flex justify-end gap-3">
                <button
                    type="button"
                    class="btn-secondary"
                    :disabled="saving"
                    @click="deactivating = null"
                >
                    Keep active
                </button>

                <button
                    type="button"
                    class="btn-primary"
                    :disabled="saving"
                    @click="deactivate"
                >
                    {{ saving ? "Deactivating…" : "Deactivate" }}
                </button>
            </div>
        </Modal>
    </div>
</template>
