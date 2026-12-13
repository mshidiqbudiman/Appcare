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
function roleNames(user) {
    return user.roles
        .map((role) => (role === "support" ? "Support Agent" : role))
        .join(", ");
}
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
                <p class="text-sm text-slate-500">Manage account access</p>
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
            <div v-for="item in summaryItems" :key="item.key" class="card">
                <div class="text-sm text-slate-500">{{ item.label }}</div>
                <div class="mt-1 text-2xl font-bold">
                    {{ data.summary[item.key] }}
                </div>
            </div>
        </div>
        <div class="card mb-5 grid gap-3 md:grid-cols-3">
            <label>
                <span class="label">Search</span>
                <input
                    v-model="filters.search"
                    class="input"
                    placeholder="Name or email"
                />
            </label>

            <label>
                <span class="label">Role</span>
                <select v-model="filters.role" class="input">
                    <option value="">All roles</option>
                    <option value="admin">Admin</option>
                    <option value="reporter">Reporter</option>
                    <option value="support">Support Agent</option>
                </select>
            </label>

            <label>
                <span class="label">Status</span>
                <select v-model="filters.status" class="input">
                    <option value="">All statuses</option>
                    <option value="active">Active</option>
                    <option value="inactive">Inactive</option>
                </select>
            </label>
        </div>
        <p v-if="loading" role="status" class="card">Loading users…</p>
        <template v-else-if="data"
            ><div class="table-wrap">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>No.</th>
                            <th>Name</th>
                            <th>Email</th>
                            <th>Role</th>
                            <th>Status</th>
                            <th>Created At (WIB)</th>
                            <th>Action</th>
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
                            <td>{{ user.name }}</td>
                            <td>{{ user.email }}</td>
                            <td class="capitalize">
                                {{ roleNames(user) }}
                            </td>
                            <td>
                                {{ user.is_active ? "Active" : "Inactive" }}
                            </td>
                            <td class="whitespace-nowrap">
                                {{ formatDateTime(user.created_at) }}
                            </td>
                            <td>
                                <div
                                    v-if="!user.roles.includes('admin')"
                                    class="flex flex-wrap gap-3"
                                >
                                    <button
                                        type="button"
                                        class="font-semibold text-blue-700"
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
                                        class="font-semibold text-blue-700"
                                        :disabled="saving"
                                        @click="addSupport(user)"
                                    >
                                        Add Support
                                    </button>

                                    <button
                                        v-if="user.is_active"
                                        type="button"
                                        class="font-semibold text-rose-700"
                                        @click="deactivating = user"
                                    >
                                        Deactivate
                                    </button>

                                    <button
                                        v-else
                                        type="button"
                                        class="font-semibold text-emerald-700"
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
                            <td colspan="7" class="text-center text-slate-500">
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

        <Modal v-if="createOpen" title="Create Account" @close="closeForm">
            <form
                class="space-y-3"
                novalidate
                @submit.prevent="create"
                @input="interact($event, createValidation)"
                @change="interact($event, createValidation)"
            >
                <label>
                    <span class="label">Full Name</span>
                    <input
                        v-model="createForm.name"
                        name="name"
                        class="input"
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
                    <span class="label">Email Address</span>
                    <input
                        v-model="createForm.email"
                        name="email"
                        class="input"
                        type="email"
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
                    <span class="label">Role</span>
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
                    <span class="label">Password</span>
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
                    <span class="label">Confirm Password</span>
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

                <button class="btn-primary" :disabled="saving">
                    {{ saving ? "Creating…" : "Create Account" }}
                </button>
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
