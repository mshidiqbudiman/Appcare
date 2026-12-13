<script setup>
import { computed, onMounted, reactive, ref, watch } from "vue";
import { useRoute } from "vue-router";
import { api, auth, errorMessage } from "../app";
import { useFormValidation } from "../validation";
import Badge from "../components/Badge.vue";
import Modal from "../components/Modal.vue";
import { formatDateTime } from "../dateFormat";
const route = useRoute();

const ticket = ref(null);
const logs = ref([]);
const loading = ref(true);
const error = ref("");
const notice = ref("");
const busy = ref(false);

const agents = ref([]);
const assignee = ref("");
const assignmentValidation = useFormValidation();

const resolution = reactive({ root_cause: "", solution: "" });
const resolutionValidation = useFormValidation();

const note = ref("");
const noteValidation = useFormValidation();

const verification = ref("");
const statusValidation = useFormValidation();

const isStaff = computed(() =>
    auth.user?.roles?.some((role) => ["admin", "support"].includes(role)),
);
const nextStatus = computed(
    () =>
        ({
            open: "in_progress",
            in_progress: "resolved",
            resolved: "closed",
        })[ticket.value?.status],
);
const canInvestigate = computed(
    () =>
        isStaff.value && ["open", "in_progress"].includes(ticket.value?.status),
);
const isTerminal = computed(() =>
    ["closed", "cancelled"].includes(ticket.value?.status),
);
const canCancel = computed(
    () =>
        auth.user?.roles?.includes("reporter") &&
        ticket.value?.reporter_id === auth.user.id &&
        ["open", "in_progress"].includes(ticket.value?.status),
);
const cancellation = reactive({
    open: false,
    reason: "",
    error: "",
    saving: false,
});

async function loadTicket() {
    loading.value = true;
    try {
        ticket.value = (
            await api.get(`/api/tickets/${route.params.id}`)
        ).data.data;
        logs.value = (
            await api.get(`/api/tickets/${route.params.id}/logs`)
        ).data.data.data;
        assignee.value = ticket.value.assigned_to || "";
    } catch (e) {
        error.value = errorMessage(e);
    } finally {
        loading.value = false;
    }
}
async function action(fn, success, validation = null, after = null) {
    busy.value = true;
    error.value = "";
    notice.value = "";
    try {
        await fn();
        notice.value = success;
        validation?.reset();
        after?.();
        await loadTicket();
    } catch (e) {
        validation?.server(e);
        error.value = errorMessage(e);
    } finally {
        busy.value = false;
    }
}
function submit(event, validation, fn, success, after = null) {
    if (!validation.validate(event.target)) return;
    action(fn, success, validation, after);
}
function submitResolution(event) {
    submit(
        event,
        resolutionValidation,
        () =>
            api.post(`/api/tickets/${ticket.value.id}/resolution`, resolution),
        "Resolution recorded.",
    );
}
function submitAssignment(event) {
    submit(
        event,
        assignmentValidation,
        () =>
            api.patch(`/api/tickets/${ticket.value.id}/assign`, {
                assigned_to: Number(assignee.value),
            }),
        "Assignment updated.",
    );
}
function submitNote(event) {
    submit(
        event,
        noteValidation,
        () =>
            api.post(`/api/tickets/${ticket.value.id}/logs`, {
                notes: note.value,
            }),
        "Note added.",
        () => {
            note.value = "";
        },
    );
}
function updateResolutionValidation(event) {
    resolutionValidation.interact(event);
    error.value = "";
}
function updateAssignmentValidation(event) {
    assignmentValidation.interact(event);
    error.value = "";
}
function updateNoteValidation(event) {
    noteValidation.interact(event);
    error.value = "";
}
function updateStatusValidation(event) {
    statusValidation.interact(event);
    error.value = "";
}
function moveStatus() {
    if (nextStatus.value === "closed" && !verification.value.trim()) {
        statusValidation.errors.verification_notes =
            "Verification notes are required.";
        return;
    }
    action(
        () =>
            api.patch(`/api/tickets/${ticket.value.id}/status`, {
                status: nextStatus.value,
                verification_notes: verification.value,
            }),
        "Status updated.",
        statusValidation,
        () => {
            verification.value = "";
        },
    );
}
function closeCancel() {
    if (cancellation.saving) return;
    cancellation.open = false;
    cancellation.reason = "";
    cancellation.error = "";
}
async function cancelTicket() {
    if (cancellation.saving) return;
    const reason = cancellation.reason.trim();
    if (reason.length < 3) {
        cancellation.error =
            "Please enter a cancellation reason of at least 3 characters.";
        return;
    }
    cancellation.saving = true;
    cancellation.error = "";
    try {
        await api.patch(`/api/tickets/${ticket.value.id}/cancel`, { reason });
        cancellation.open = false;
        notice.value = "Ticket cancelled.";
        await loadTicket();
    } catch (e) {
        cancellation.error = errorMessage(e);
        await loadTicket();
    } finally {
        cancellation.saving = false;
    }
}
watch(nextStatus, () => statusValidation.reset());
onMounted(async () => {
    if (isStaff.value) {
        try {
            agents.value = (await api.get("/api/support-agents")).data.data;
        } catch (e) {
            error.value = errorMessage(e);
        }
    }
    await loadTicket();
});
</script>
<template>
    <div>
        <router-link to="/tickets" class="text-sm text-blue-700"
            >← Back to tickets</router-link
        >
        <p v-if="loading" class="card mt-5">Loading ticket…</p>
        <p
            v-else-if="error && !ticket"
            role="alert"
            class="card mt-5 text-red-700"
        >
            {{ error }}
        </p>
        <template v-else-if="ticket"
            ><div
                class="mb-5 mt-4 flex flex-wrap items-start justify-between gap-3"
            >
                <div>
                    <h1 class="page-title">{{ ticket.ticket_number }}</h1>
                    <p class="text-slate-600">{{ ticket.title }}</p>
                </div>
                <div class="flex items-center gap-2">
                    <Badge :value="ticket.priority" /><Badge
                        :value="ticket.status"
                    /><button
                        v-if="canCancel"
                        type="button"
                        class="btn-primary"
                        @click="cancellation.open = true"
                    >
                        Cancel Ticket
                    </button>
                </div>
            </div>
            <p
                v-if="notice"
                role="status"
                class="mb-4 rounded bg-emerald-50 p-3 text-sm text-emerald-800"
            >
                {{ notice }}
            </p>
            <p
                v-if="
                    error &&
                    ![
                        assignmentValidation,
                        noteValidation,
                        resolutionValidation,
                        statusValidation,
                    ].some((v) => Object.values(v.errors).some(Boolean))
                "
                role="alert"
                class="mb-4 rounded bg-red-50 p-3 text-sm text-red-700"
            >
                {{ error }}
            </p>
            <div
                v-if="ticket.status === 'cancelled'"
                class="card mb-5 border-rose-200 bg-rose-50 text-sm text-rose-900"
            >
                <p class="font-semibold">
                    This ticket has been cancelled. No further action is
                    required.
                </p>
                <div v-if="ticket.cancellation" class="mt-3 space-y-1">
                    <p>
                        <strong>Cancellation reason:</strong>
                        {{ ticket.cancellation.notes }}
                    </p>
                    <p>
                        <strong>Cancelled by:</strong>
                        {{ ticket.cancellation.user?.name || "Unknown user" }}
                    </p>
                    <p>
                        <strong>Cancelled at:</strong>
                        {{ formatDateTime(ticket.cancellation.created_at) }} WIB
                    </p>
                </div>
            </div>
            <p
                v-if="ticket.status === 'closed'"
                class="card mb-5 bg-slate-50 text-sm text-slate-700"
            >
                This ticket has been closed. No further action is required.
            </p>
            <div class="grid gap-5 lg:grid-cols-3">
                <div class="space-y-5 lg:col-span-2">
                    <section class="card">
                        <h2 class="mb-4 text-lg font-semibold">
                            Incident details
                        </h2>
                        <div class="grid gap-4 text-sm sm:grid-cols-2">
                            <div>
                                <div class="text-slate-500">Category</div>
                                {{ ticket.category?.name }}
                            </div>
                            <div>
                                <div class="text-slate-500">Reporter</div>
                                {{ ticket.reporter?.name }}
                            </div>
                            <div>
                                <div class="text-slate-500">
                                    Assigned support
                                </div>
                                {{ ticket.assignee?.name || "Unassigned" }}
                            </div>
                            <div>
                                <div class="text-slate-500">Created (WIB)</div>
                                {{ formatDateTime(ticket.created_at) }}
                            </div>
                        </div>
                        <div
                            class="mt-5 border-t pt-4 whitespace-pre-wrap text-sm"
                        >
                            {{ ticket.description }}
                        </div>
                    </section>
                    <section class="card">
                        <h2 class="mb-4 text-lg font-semibold">Resolution</h2>
                        <template v-if="ticket.resolution"
                            ><div class="space-y-3 text-sm">
                                <div>
                                    <strong>Root cause</strong>
                                    <p class="mt-1 whitespace-pre-wrap">
                                        {{ ticket.resolution.root_cause }}
                                    </p>
                                </div>
                                <div>
                                    <strong>Solution</strong>
                                    <p class="mt-1 whitespace-pre-wrap">
                                        {{ ticket.resolution.solution }}
                                    </p>
                                </div>
                                <div
                                    v-if="ticket.resolution.verification_notes"
                                >
                                    <strong>Verification</strong>
                                    <p class="mt-1 whitespace-pre-wrap">
                                        {{
                                            ticket.resolution.verification_notes
                                        }}
                                    </p>
                                </div>
                            </div></template
                        >
                        <p
                            v-else-if="
                                !isStaff || ticket.status !== 'in_progress'
                            "
                            class="text-sm text-slate-500"
                        >
                            No resolution recorded.
                        </p>
                        <form
                            v-else
                            class="space-y-3"
                            novalidate
                            @submit.prevent="submitResolution"
                            @input="updateResolutionValidation"
                        >
                            <label
                                ><span class="label">Root cause</span
                                ><textarea
                                    v-model="resolution.root_cause"
                                    name="root_cause"
                                    class="input"
                                    required
                                    rows="3"
                                ></textarea
                                ><span
                                    v-if="
                                        resolutionValidation.errors.root_cause
                                    "
                                    class="text-sm text-red-700"
                                    >{{
                                        resolutionValidation.errors.root_cause
                                    }}</span
                                ></label
                            >
                            <label
                                ><span class="label">Solution</span
                                ><textarea
                                    v-model="resolution.solution"
                                    name="solution"
                                    class="input"
                                    required
                                    rows="3"
                                ></textarea
                                ><span
                                    v-if="resolutionValidation.errors.solution"
                                    class="text-sm text-red-700"
                                    >{{
                                        resolutionValidation.errors.solution
                                    }}</span
                                ></label
                            ><button class="btn-primary" :disabled="busy">
                                Record resolution
                            </button>
                        </form>
                    </section>
                    <section class="card">
                        <h2 class="mb-4 text-lg font-semibold">
                            Activity timeline
                        </h2>
                        <p v-if="!logs.length" class="text-sm text-slate-500">
                            No activity yet.
                        </p>
                        <ol class="space-y-4">
                            <li
                                v-for="log in logs"
                                :key="log.id"
                                class="border-l-2 border-blue-200 pl-4 text-sm"
                            >
                                <div class="font-semibold capitalize">
                                    {{ log.action.replaceAll("_", " ") }}
                                </div>
                                <div class="text-slate-500">
                                    {{ log.user?.name }} ·
                                    {{ formatDateTime(log.created_at) }} WIB
                                </div>
                                <p class="mt-1 whitespace-pre-wrap">
                                    {{ log.notes }}
                                </p>
                            </li>
                        </ol>
                    </section>
                </div>
                <div v-if="isStaff && !isTerminal" class="space-y-5">
                    <section v-if="canInvestigate" class="card">
                        <h2 class="mb-3 font-semibold">Assignment</h2>
                        <form
                            class="space-y-3"
                            novalidate
                            @submit.prevent="submitAssignment"
                            @change="updateAssignmentValidation"
                        >
                            <label
                                ><span class="label">Support agent</span
                                ><select
                                    v-model="assignee"
                                    name="assigned_to"
                                    class="input"
                                    required
                                >
                                    <option value="">Select agent</option>
                                    <option
                                        v-for="agent in agents"
                                        :key="agent.id"
                                        :value="agent.id"
                                    >
                                        {{ agent.name }} ({{
                                            agent.roles.join(", ")
                                        }})
                                    </option></select
                                ><span
                                    v-if="
                                        assignmentValidation.errors.assigned_to
                                    "
                                    class="text-sm text-red-700"
                                    >{{
                                        assignmentValidation.errors.assigned_to
                                    }}</span
                                ></label
                            ><button class="btn-primary" :disabled="busy">
                                Assign
                            </button>
                        </form>
                    </section>
                    <section v-if="nextStatus" class="card">
                        <h2 class="mb-3 font-semibold">Status transition</h2>
                        <p class="mb-3 text-sm">
                            Next status: <Badge :value="nextStatus" />
                        </p>
                        <label v-if="nextStatus === 'closed'"
                            ><span class="label">Verification notes</span
                            ><textarea
                                v-model="verification"
                                name="verification_notes"
                                class="input"
                                required
                                rows="3"
                                @input="updateStatusValidation"
                            ></textarea
                            ><span
                                v-if="
                                    statusValidation.errors.verification_notes
                                "
                                class="text-sm text-red-700"
                                >{{
                                    statusValidation.errors.verification_notes
                                }}</span
                            ></label
                        ><button
                            class="btn-primary mt-3"
                            :disabled="
                                busy ||
                                (nextStatus === 'resolved' &&
                                    !ticket.resolution)
                            "
                            @click="moveStatus"
                        >
                            Move to {{ nextStatus.replace("_", " ") }}
                        </button>
                        <p
                            v-if="
                                nextStatus === 'resolved' && !ticket.resolution
                            "
                            class="mt-2 text-sm text-slate-600"
                        >
                            Complete and save the resolution before marking this
                            ticket as resolved.
                        </p>
                    </section>
                    <section v-if="canInvestigate" class="card">
                        <h2 class="mb-3 font-semibold">Investigation note</h2>
                        <form
                            class="space-y-3"
                            novalidate
                            @submit.prevent="submitNote"
                            @input="updateNoteValidation"
                        >
                            <label
                                ><span class="label">Notes</span
                                ><textarea
                                    v-model="note"
                                    name="notes"
                                    class="input"
                                    required
                                    rows="4"
                                ></textarea
                                ><span
                                    v-if="noteValidation.errors.notes"
                                    class="text-sm text-red-700"
                                    >{{ noteValidation.errors.notes }}</span
                                ></label
                            ><button class="btn-primary" :disabled="busy">
                                Add note
                            </button>
                        </form>
                    </section>
                </div>
            </div>
            <Modal
                v-if="cancellation.open"
                title="Cancel ticket"
                @close="closeCancel"
                ><form class="space-y-4" @submit.prevent="cancelTicket">
                    <p class="text-sm text-slate-600">
                        Cancel {{ ticket.ticket_number }}?
                    </p>
                    <label
                        ><span class="label">Cancellation Reason</span
                        ><textarea
                            v-model="cancellation.reason"
                            class="input"
                            required
                            minlength="3"
                            maxlength="2000"
                            rows="4"
                            @input="cancellation.error = ''"
                        ></textarea>
                    </label>
                    <p
                        v-if="cancellation.error"
                        role="alert"
                        class="text-sm text-red-700"
                    >
                        {{ cancellation.error }}
                    </p>
                    <div class="flex justify-end gap-3">
                        <button
                            type="button"
                            class="btn-secondary"
                            :disabled="cancellation.saving"
                            @click="closeCancel"
                        >
                            Keep ticket</button
                        ><button
                            type="submit"
                            class="btn-primary"
                            :disabled="cancellation.saving"
                        >
                            {{
                                cancellation.saving
                                    ? "Cancelling…"
                                    : "Cancel Ticket"
                            }}
                        </button>
                    </div>
                </form></Modal
            >
        </template>
    </div>
</template>
