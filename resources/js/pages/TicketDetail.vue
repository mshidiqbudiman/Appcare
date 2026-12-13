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
const copiedNumber = ref(false);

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
const closingLog = computed(() =>
    [...logs.value].reverse().find((log) => log.new_status === "closed"),
);
const resolutionDuration = computed(() => {
    if (!ticket.value?.created_at || !ticket.value?.closed_at) return null;
    const elapsed = new Date(ticket.value.closed_at) - new Date(ticket.value.created_at);
    if (!Number.isFinite(elapsed) || elapsed < 0) return null;
    const minutes = Math.round(elapsed / 60000);
    return `${Math.floor(minutes / 60)} jam ${minutes % 60} menit`;
});
const cancellationDuration = computed(() => {
    if (!ticket.value?.created_at || !ticket.value?.cancellation?.created_at) return null;
    const elapsed = new Date(ticket.value.cancellation.created_at) - new Date(ticket.value.created_at);
    if (!Number.isFinite(elapsed) || elapsed < 0) return null;
    const minutes = Math.round(elapsed / 60000);
    const hours = Math.floor(minutes / 60);
    const remainingMinutes = minutes % 60;
    if (!hours) return `${remainingMinutes} menit`;
    return remainingMinutes ? `${hours} jam ${remainingMinutes} menit` : `${hours} jam`;
});
const wasInvestigated = computed(() =>
    logs.value.some((log) => log.action === "investigation" || log.new_status === "in_progress"),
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

async function copyTicketNumber() {
    try {
        await navigator.clipboard.writeText(ticket.value.ticket_number);
        copiedNumber.value = true;
        window.setTimeout(() => {
            copiedNumber.value = false;
        }, 2000);
    } catch {
        error.value = "Could not copy the ticket number.";
    }
}

function assignToMe() {
    if (!auth.user?.id) return;
    assignee.value = auth.user.id;
    action(
        () =>
            api.patch(`/api/tickets/${ticket.value.id}/assign`, {
                assigned_to: auth.user.id,
            }),
        "Assignment updated.",
        assignmentValidation,
    );
}

function printTicket() {
    window.print();
}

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
function clearResolution() {
    resolution.root_cause = "";
    resolution.solution = "";
    resolutionValidation.reset();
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
    <div class="ticket-detail-page" :class="{ 'ticket-detail-page-closed': ticket?.status === 'closed', 'ticket-detail-page-cancelled': ticket?.status === 'cancelled' }">
        <router-link to="/tickets" class="ticket-detail-back text-sm text-blue-700"
            >← Kembali ke Daftar Tiket</router-link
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
                class="ticket-detail-header mb-5 mt-4 flex flex-wrap items-start justify-between gap-3"
                :class="{ 'ticket-detail-header-closed': ticket.status === 'closed' }"
            >
                <div>
                    <div class="ticket-detail-number-row">
                        <p class="ticket-detail-number">{{ ticket.ticket_number }}</p>
                        <button
                            type="button"
                            class="ticket-detail-copy"
                            :aria-label="copiedNumber ? 'Ticket number copied' : 'Copy ticket number'"
                            :title="copiedNumber ? 'Copied' : 'Copy ticket number'"
                            @click="copyTicketNumber"
                        >⧉</button>
                    </div>
                    <h1 class="ticket-detail-title">{{ ticket.title }}</h1>
                </div>
                <div class="ticket-detail-summary">
                    <div class="ticket-detail-summary-item">
                        <span>Category</span>
                        <span class="ticket-detail-category">{{ ticket.category?.name || "—" }}</span>
                    </div>
                    <div class="ticket-detail-summary-item">
                        <span>Priority</span>
                        <Badge :value="ticket.priority" />
                    </div>
                    <div class="ticket-detail-summary-item">
                        <span>Status</span>
                        <span v-if="ticket.status === 'closed'" class="ticket-detail-closed-badge"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="5" y="10" width="14" height="11" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3"/></svg>Closed</span>
                        <span v-else-if="ticket.status === 'cancelled'" class="ticket-detail-cancelled-badge">Cancelled</span>
                        <Badge v-else :value="ticket.status" />
                    </div>
                    <div class="ticket-detail-summary-item">
                        <span>Created</span>
                        <strong>{{ formatDateTime(ticket.created_at) }} WIB</strong>
                    </div>
                    <button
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
            <div v-if="ticket.status === 'cancelled'" class="ticket-detail-cancelled-banner">
                <span class="ticket-detail-cancelled-icon" aria-hidden="true">⊗</span>
                <div class="ticket-detail-cancelled-content">
                    <strong>Tiket telah dibatalkan (Cancelled). Tidak diperlukan tindakan lanjutan.</strong>
                    <div v-if="ticket.cancellation" class="ticket-detail-cancelled-meta">
                        <div><b>Alasan Pembatalan</b><span>{{ ticket.cancellation.notes }}</span></div>
                        <div><b>Dibatalkan Oleh</b><span>{{ ticket.cancellation.user?.name || "Unknown user" }}</span></div>
                        <div><b>Waktu Pembatalan</b><span>{{ formatDateTime(ticket.cancellation.created_at) }} WIB</span></div>
                    </div>
                </div>
            </div>
            <div v-if="ticket.status === 'closed'" class="ticket-detail-closed-banner">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="5" y="10" width="14" height="11" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3"/></svg>
                <div>
                    <strong>Tiket ini telah ditutup (Closed). Selesai diinvestigasi &amp; tidak membutuhkan tindakan lanjutan.</strong>
                    <p v-if="closingLog?.user?.name">Ditutup oleh {{ closingLog.user.name }} pada {{ formatDateTime(ticket.closed_at || closingLog.created_at) }} WIB.</p>
                    <p v-else-if="ticket.closed_at">Ditutup pada {{ formatDateTime(ticket.closed_at) }} WIB.</p>
                </div>
            </div>
            <div class="ticket-detail-layout grid" :class="{ 'ticket-detail-closed-layout': ticket.status === 'closed', 'ticket-detail-cancelled-layout': ticket.status === 'cancelled' }">
                <div class="ticket-detail-main">
                    <section class="card ticket-detail-card">
                        <h2 class="mb-4 text-lg font-semibold">Incident Details</h2>
                        <div class="ticket-detail-facts grid gap-4 text-sm sm:grid-cols-2">
                            <div class="ticket-detail-fact">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><circle cx="12" cy="8" r="3"/><path d="M5 20a7 7 0 0 1 14 0"/></svg>
                                <div><div class="text-slate-500">Pelapor</div>{{ ticket.reporter?.name }}</div>
                            </div>
                            <div class="ticket-detail-fact">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path d="M3 7a2 2 0 0 1 2-2h5l2 2h7a2 2 0 0 1 2 2v10H3z"/></svg>
                                <div><div class="text-slate-500">Kategori</div>{{ ticket.category?.name }}</div>
                            </div>
                            <div class="ticket-detail-fact">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>
                                <div><div class="text-slate-500">Waktu Dibuat</div>{{ formatDateTime(ticket.created_at) }} WIB</div>
                            </div>
                            <div class="ticket-detail-fact">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><circle cx="9" cy="8" r="3"/><path d="M3 20a6 6 0 0 1 12 0M16 5a3 3 0 0 1 0 6m2 3a6 6 0 0 1 3 6"/></svg>
                                <div><div class="text-slate-500">{{ ticket.status === "closed" ? "Agen Penyelesai" : "Agen Saat Ini" }}</div>{{ ticket.assignee?.name || "Unassigned" }}<small v-if="ticket.status === 'cancelled' && !ticket.assignee">(Tidak ditugaskan)</small></div>
                            </div>
                        </div>
                        <div
                            class="ticket-detail-description mt-5 border-t pt-4 text-sm"
                        >
                            <strong>Deskripsi Masalah:</strong>
                            <p class="whitespace-pre-wrap">{{ ticket.description }}</p>
                        </div>
                    </section>
                    <section class="card ticket-detail-card">
                        <h2 class="mb-4 text-lg font-semibold">{{ ticket.status === "closed" ? "Penyelesaian (Resolved Details)" : "Resolution & Root Cause" }}</h2>
                        <div v-if="ticket.status === 'cancelled' && !ticket.resolution" class="ticket-detail-cancelled-resolution">
                            <span aria-hidden="true">ⓘ</span>
                            <p>Tidak ada catatan penyelesaian / solusi. {{ wasInvestigated ? "Tiket dibatalkan sebelum penyelesaian dicatat." : "Tiket dibatalkan sebelum investigasi." }}<br />Status tiket: Dibatalkan oleh pelapor.</p>
                        </div>
                        <div v-else-if="ticket.status === 'closed' && ticket.resolution" class="ticket-detail-closed-resolution">
                            <div class="ticket-detail-resolution-tile">
                                <strong>Penyebab Utama (Root Cause)</strong>
                                <p class="whitespace-pre-wrap">{{ ticket.resolution.root_cause }}</p>
                                <small>Root Cause</small>
                            </div>
                            <div class="ticket-detail-resolution-tile ticket-detail-solution-tile">
                                <strong>Solusi (Solution)</strong>
                                <p class="whitespace-pre-wrap">{{ ticket.resolution.solution }}</p>
                                <small>✓ Solusi</small>
                            </div>
                            <div class="ticket-detail-resolution-tile">
                                <strong>Verifikasi</strong>
                                <p class="whitespace-pre-wrap">{{ ticket.resolution.verification_notes || '—' }}</p>
                            </div>
                        </div>
                        <template v-else-if="ticket.resolution"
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
                            class="ticket-detail-resolution-form"
                            novalidate
                            @submit.prevent="submitResolution"
                            @input="updateResolutionValidation"
                        >
                            <label
                                ><span class="label">Penyebab Utama (Root Cause)</span
                                ><textarea
                                    v-model="resolution.root_cause"
                                    name="root_cause"
                                    class="input"
                                    required
                                    rows="2"
                                    placeholder="Jelaskan penyebab utama masalah..."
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
                                ><span class="label">Solusi / Tindakan Perbaikan (Solution)</span
                                ><textarea
                                    v-model="resolution.solution"
                                    name="solution"
                                    class="input"
                                    required
                                    rows="2"
                                    placeholder="Jelaskan langkah penyelesaian yang dilakukan..."
                                ></textarea
                                ><span
                                    v-if="resolutionValidation.errors.solution"
                                    class="text-sm text-red-700"
                                    >{{
                                        resolutionValidation.errors.solution
                                    }}</span
                                ></label
                            ><div class="ticket-detail-resolution-actions">
                                <button class="btn-primary" :disabled="busy">
                                    Record Resolution
                                </button>
                                <button type="button" class="btn-secondary" @click="clearResolution">
                                    Cancel
                                </button>
                            </div>
                        </form>
                    </section>
                    <section class="card ticket-detail-card">
                        <h2 class="mb-4 text-lg font-semibold">
                            Activity Timeline
                        </h2>
                        <p v-if="!logs.length" class="text-sm text-slate-500">
                            No activity yet.
                        </p>
                        <ol class="ticket-detail-timeline">
                            <li
                                v-for="log in logs"
                                :key="log.id"
                                class="ticket-detail-log border-l-2 border-blue-200 pl-4 text-sm"
                            >
                                <div class="ticket-detail-log-heading">
                                    <strong class="capitalize">{{ log.action.replaceAll("_", " ") }}</strong>
                                    <span v-if="ticket.status === 'closed'">{{ formatDateTime(log.created_at) }} WIB · {{ log.notes }}</span>
                                    <span v-else-if="ticket.status === 'cancelled'">{{ formatDateTime(log.created_at) }} WIB</span>
                                    <span v-else>· {{ log.user?.name }} · {{ formatDateTime(log.created_at) }} WIB</span>
                                </div>
                                <p v-if="ticket.status !== 'closed'" class="mt-1 whitespace-pre-wrap">
                                    {{ log.notes }}
                                </p>
                            </li>
                        </ol>
                    </section>
                </div>
                <aside v-if="ticket.status === 'closed'" class="ticket-detail-sidebar ticket-detail-closed-sidebar">
                    <section class="card ticket-detail-card">
                        <h2>Status &amp; Penugasan</h2>
                        <p class="ticket-detail-closed-status">Status: <span class="ticket-detail-closed-badge"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="5" y="10" width="14" height="11" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3"/></svg>Closed</span></p>
                        <div class="ticket-detail-closed-assignee">
                            <span class="ticket-detail-assignee-avatar" aria-hidden="true">{{ ticket.assignee?.name?.charAt(0) || '?' }}</span>
                            <div>
                                <strong>{{ ticket.assignee?.name || "Unassigned" }}</strong>
                                <small>Support</small>
                            </div>
                        </div>
                        <p v-if="resolutionDuration" class="ticket-detail-duration"><strong>Durasi Penyelesaian:</strong> {{ resolutionDuration }}</p>
                        <p class="ticket-detail-locked">Selesai &amp; Terkunci</p>
                    </section>
                    <section class="card ticket-detail-card">
                        <h2>Rangkuman Informasi</h2>
                        <strong class="ticket-detail-summary-label">Keterangan Penutupan</strong>
                        <p class="ticket-detail-summary-text">{{ ticket.resolution?.verification_notes || "Tidak ada catatan verifikasi." }}</p>
                        <div class="ticket-detail-closed-actions">
                            <router-link
                                v-if="isStaff"
                                :to="{ path: '/knowledge', query: { ticket_id: ticket.id } }"
                                class="btn-secondary"
                            >＋ Buat Artikel dari Tiket Ini</router-link>
                            <button type="button" class="btn-secondary" @click="printTicket">Cetak / Export Tiket</button>
                        </div>
                    </section>
                </aside>
                <aside v-if="ticket.status === 'cancelled'" class="ticket-detail-sidebar ticket-detail-cancelled-sidebar">
                    <section class="card ticket-detail-card">
                        <h2>Status &amp; Penanganan</h2>
                        <div class="ticket-detail-cancelled-status-row"><span>Status</span><span class="ticket-detail-cancelled-badge">⊗ Cancelled</span></div>
                        <div class="ticket-detail-cancelled-status-row"><span>Agen Terkait</span><strong>{{ ticket.assignee?.name || "Unassigned" }}</strong></div>
                        <div v-if="cancellationDuration" class="ticket-detail-cancelled-status-row"><span>Durasi Sebelum Batal</span><strong>{{ cancellationDuration }}</strong></div>
                        <p class="ticket-detail-cancelled-final">♙&nbsp; Status Akhir: Dibatalkan</p>
                    </section>
                    <section class="card ticket-detail-card">
                        <h2>Aksi / Riwayat</h2>
                        <strong class="ticket-detail-summary-label">Rangkuman Kasus</strong>
                        <p class="ticket-detail-summary-text">{{ ticket.cancellation?.notes || "Tiket dibatalkan oleh pelapor." }}</p>
                        <div class="ticket-detail-closed-actions">
                            <router-link
                                :to="{ path: '/tickets', query: { new: '1', related_ticket: ticket.ticket_number } }"
                                class="btn-secondary"
                            >Buka Tiket Baru Terkait</router-link>
                            <button type="button" class="btn-secondary" @click="printTicket">Cetak / Unduh Riwayat Tiket</button>
                        </div>
                    </section>
                </aside>
                <div v-if="isStaff && !isTerminal" class="ticket-detail-sidebar">
                    <section v-if="canInvestigate" class="card ticket-detail-card">
                        <h2 class="mb-3 font-semibold">Penugasan Agen</h2>
                        <form
                            class="space-y-3"
                            novalidate
                            @submit.prevent="submitAssignment"
                            @change="updateAssignmentValidation"
                        >
                            <label
                                ><span class="label">Assigned Support</span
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
                            ><button class="ticket-detail-wide-button btn-secondary" :disabled="busy">
                                Assign Agent
                            </button>
                        </form>
                        <div class="ticket-detail-assign-me">
                            <span>{{ auth.user?.name }}</span>
                            <button
                                type="button"
                                class="btn-secondary"
                                :disabled="busy || Number(assignee) === auth.user?.id"
                                @click="assignToMe"
                            >Assign to Me</button>
                        </div>
                    </section>
                    <section v-if="nextStatus" class="card ticket-detail-card">
                        <h2 class="mb-3 font-semibold">Status Transition</h2>
                        <p class="ticket-detail-status-line ticket-detail-current-status text-sm">
                            <span>Status Saat Ini:</span> <Badge :value="ticket.status" />
                        </p>
                        <p class="ticket-detail-status-line text-sm">
                            <span>Ubah Status ke:</span> <Badge :value="nextStatus" />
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
                            class="ticket-detail-wide-button btn-secondary mt-3"
                            :disabled="
                                busy ||
                                (nextStatus === 'resolved' &&
                                    !ticket.resolution)
                            "
                            @click="moveStatus"
                        >
                            {{ nextStatus === "resolved" ? "Selesaikan Tiket / Move to Resolved" : `Move to ${nextStatus.replace("_", " ")}` }}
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
                    <section v-if="canInvestigate" class="card ticket-detail-card">
                        <h2 class="mb-3 font-semibold">Investigation Notes</h2>
                        <form
                            class="space-y-3"
                            novalidate
                            @submit.prevent="submitNote"
                            @input="updateNoteValidation"
                        >
                            <label
                                ><span class="label">Catatan Investigasi (Internal Notes)</span
                                ><textarea
                                    v-model="note"
                                    name="notes"
                                    class="input"
                                    required
                                    rows="2"
                                    placeholder="Tulis catatan internal untuk tim support..."
                                ></textarea
                                ><span
                                    v-if="noteValidation.errors.notes"
                                    class="text-sm text-red-700"
                                    >{{ noteValidation.errors.notes }}</span
                                ></label
                            ><button class="btn-secondary" :disabled="busy">
                                ＋ Tambah Catatan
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
<style scoped>
.ticket-detail-page {
    max-width: 82rem;
    margin-inline: auto;
    padding-bottom: 2rem;
}

.ticket-detail-back {
    display: inline-flex;
    margin-bottom: 0.75rem;
    font-size: 0.75rem;
    font-weight: 500;
}

.ticket-detail-header {
    align-items: end;
    margin-top: 0;
    margin-bottom: 1rem;
    gap: 1rem;
}

.ticket-detail-number-row {
    display: flex;
    align-items: center;
    gap: 0.4rem;
}

.ticket-detail-number {
    color: #334155;
    font-size: 0.875rem;
    font-weight: 500;
}

.ticket-detail-copy {
    border-radius: 0.25rem;
    color: #64748b;
    font-size: 1rem;
    line-height: 1;
}

.ticket-detail-copy:hover,
.ticket-detail-copy:focus-visible {
    color: #1d4ed8;
    outline-color: #1d4ed8;
}

.ticket-detail-title {
    max-width: 42rem;
    color: #0f172a;
    font-size: 1rem;
    font-weight: 700;
    line-height: 1.35;
}

.ticket-detail-summary {
    display: flex;
    align-items: end;
    flex-wrap: wrap;
    gap: 0.75rem;
}

.ticket-detail-summary-item {
    display: grid;
    align-content: start;
    gap: 0.125rem;
    min-width: 0;
    font-size: 0.6875rem;
}

.ticket-detail-summary-item > span:first-child {
    color: #64748b;
}

.ticket-detail-summary-item strong {
    color: #334155;
    font-weight: 500;
    white-space: nowrap;
}

.ticket-detail-category {
    width: fit-content;
    border-radius: 999px;
    background: #dbeafe;
    padding: 0.15rem 0.45rem;
    color: #1e40af;
    font-weight: 600;
}

.ticket-detail-summary-item :deep(.rounded-full) {
    padding: 0.15rem 0.45rem;
    font-size: 0.6875rem;
    line-height: 1.2;
}

.ticket-detail-summary-item:nth-child(2) :deep(.rounded-full) {
    background: #fef3c7;
    color: #92400e;
}

.ticket-detail-summary-item:nth-child(3) :deep(.rounded-full) {
    background: #dbeafe;
    color: #1d4ed8;
}

.ticket-detail-layout {
    grid-template-columns: minmax(0, 2.05fr) minmax(18rem, 1fr);
    align-items: start;
    gap: 0.875rem;
}

.ticket-detail-card {
    padding: 0.875rem;
    border-radius: 0.5rem;
}

.ticket-detail-main > section + section,
.ticket-detail-sidebar > section + section {
    margin-top: 0.75rem;
}

.ticket-detail-card h2 {
    margin-bottom: 0.625rem;
    font-size: 0.875rem;
    line-height: 1.3;
}

.ticket-detail-facts {
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 0.5rem;
    font-size: 0.6875rem;
    line-height: 1.4;
}

.ticket-detail-facts > div {
    min-width: 0;
}

.ticket-detail-fact {
    display: flex;
    align-items: start;
    gap: 0.4rem;
}

.ticket-detail-fact svg {
    flex: none;
    width: 0.875rem;
    height: 0.875rem;
    margin-top: 0.1rem;
    color: #64748b;
}

.ticket-detail-facts .text-slate-500 {
    margin-bottom: 0.2rem;
}

.ticket-detail-description {
    margin-top: 0.75rem;
    padding-top: 0.65rem;
    font-size: 0.75rem;
    line-height: 1.5;
}

.ticket-detail-description strong {
    display: block;
    margin-bottom: 0.15rem;
}

.ticket-detail-resolution-form {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 0.5rem 0.75rem;
}

.ticket-detail-resolution-form .label,
.ticket-detail-sidebar .label {
    font-size: 0.75rem;
}

.ticket-detail-resolution-form textarea,
.ticket-detail-sidebar textarea {
    min-height: 2.625rem;
    font-size: 0.75rem;
}

.ticket-detail-resolution-actions {
    grid-column: 1 / -1;
    display: flex;
    gap: 0.5rem;
}

.ticket-detail-resolution-actions button,
.ticket-detail-sidebar button {
    border-radius: 0.375rem;
    padding: 0.35rem 0.7rem;
    font-size: 0.75rem;
}

.ticket-detail-wide-button {
    width: 100%;
    text-align: center;
}

.ticket-detail-assign-me {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.5rem;
    margin-top: 0.75rem;
    border-top: 1px solid #e2e8f0;
    padding-top: 0.75rem;
    font-size: 0.75rem;
}

.ticket-detail-status-line {
    display: flex;
    align-items: center;
    gap: 0.35rem;
    margin-bottom: 0.3rem;
    font-size: 0.75rem;
}

.ticket-detail-status-line :deep(.rounded-full) {
    padding: 0.15rem 0.45rem;
    font-size: 0.6875rem;
    line-height: 1.2;
}

.ticket-detail-current-status :deep(.rounded-full) {
    background: #dbeafe;
    color: #1d4ed8;
}

.ticket-detail-sidebar select {
    padding-block: 0.375rem;
    font-size: 0.75rem;
}

.ticket-detail-sidebar p.mt-2 {
    font-size: 0.65rem;
    line-height: 1.35;
}

.ticket-detail-timeline {
    display: grid;
    gap: 0.75rem;
    padding-left: 0.3rem;
}

.ticket-detail-log {
    position: relative;
    border-color: #e2e8f0;
    padding-left: 0.85rem;
    font-size: 0.75rem;
}

.ticket-detail-log::before {
    position: absolute;
    top: 0.2rem;
    left: -0.3rem;
    width: 0.55rem;
    height: 0.55rem;
    border-radius: 50%;
    background: #94a3b8;
    content: "";
}

.ticket-detail-log-heading {
    display: flex;
    flex-wrap: wrap;
    gap: 0.2rem;
}

.ticket-detail-log-heading span {
    color: #64748b;
}

.ticket-detail-log p {
    color: #475569;
}

.ticket-detail-header-closed {
    margin-bottom: 0.7rem;
}

.ticket-detail-header-closed .ticket-detail-summary {
    align-items: center;
    gap: 0.65rem;
}

.ticket-detail-header-closed .ticket-detail-summary-item {
    display: flex;
    align-items: center;
}

.ticket-detail-header-closed .ticket-detail-summary-item > span:first-child {
    display: none;
}

.ticket-detail-closed-badge {
    display: inline-flex;
    align-items: center;
    gap: 0.2rem;
    border-radius: 999px;
    background: #334155;
    padding: 0.16rem 0.45rem;
    color: white;
    font-size: 0.6875rem;
    line-height: 1.2;
}

.ticket-detail-closed-badge svg {
    width: 0.7rem;
    height: 0.7rem;
}

.ticket-detail-closed-banner {
    display: flex;
    align-items: start;
    gap: 0.65rem;
    margin-bottom: 0.85rem;
    border: 1px solid #b8c4d2;
    border-radius: 0.5rem;
    background: #e2e8f0;
    padding: 0.65rem 0.75rem;
    color: #1e293b;
    font-size: 0.75rem;
    line-height: 1.4;
}

.ticket-detail-closed-banner > svg {
    flex: none;
    width: 1rem;
    height: 1rem;
    margin-top: 0.1rem;
}

.ticket-detail-closed-banner strong {
    display: block;
    font-weight: 700;
}

.ticket-detail-closed-banner p {
    color: #64748b;
    font-size: 0.6875rem;
}

.ticket-detail-closed-layout {
    grid-template-columns: minmax(0, 2.05fr) minmax(17rem, 1fr);
}

.ticket-detail-closed-resolution {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 0.5rem;
}

.ticket-detail-resolution-tile {
    min-width: 0;
    border: 1px solid #e2e8f0;
    border-radius: 0.45rem;
    background: #f8fafc;
    padding: 0.55rem;
    font-size: 0.7rem;
    line-height: 1.4;
}

.ticket-detail-resolution-tile strong {
    display: block;
    font-size: 0.6875rem;
}

.ticket-detail-resolution-tile p {
    margin-top: 0.25rem;
    overflow-wrap: anywhere;
}

.ticket-detail-resolution-tile small {
    display: inline-block;
    margin-top: 0.35rem;
    border-radius: 999px;
    background: #e2e8f0;
    padding: 0.1rem 0.4rem;
    color: #475569;
    font-size: 0.625rem;
}

.ticket-detail-solution-tile {
    border-color: #bbebd3;
    background: #effcf4;
}

.ticket-detail-solution-tile small {
    background: #d8f5e4;
    color: #047857;
}

.ticket-detail-closed-status {
    display: flex;
    align-items: center;
    gap: 0.25rem;
    font-size: 0.75rem;
}

.ticket-detail-closed-assignee {
    display: flex;
    align-items: center;
    gap: 0.45rem;
    margin-top: 0.65rem;
    font-size: 0.75rem;
}

.ticket-detail-assignee-avatar {
    display: grid;
    flex: none;
    place-items: center;
    width: 1.5rem;
    height: 1.5rem;
    border-radius: 50%;
    background: #dbeafe;
    color: #1d4ed8;
    font-weight: 700;
}

.ticket-detail-closed-assignee strong,
.ticket-detail-closed-assignee small {
    display: block;
}

.ticket-detail-closed-assignee small {
    color: #64748b;
    font-size: 0.625rem;
}

.ticket-detail-duration {
    margin-top: 0.7rem;
    font-size: 0.6875rem;
}

.ticket-detail-locked {
    margin-top: 0.65rem;
    border-top: 1px solid #e2e8f0;
    padding-top: 0.65rem;
    font-size: 0.6875rem;
    font-weight: 700;
}

.ticket-detail-summary-label {
    display: block;
    margin-top: 0.35rem;
    font-size: 0.6875rem;
}

.ticket-detail-summary-text {
    margin-top: 0.15rem;
    font-size: 0.6875rem;
    line-height: 1.4;
}

.ticket-detail-closed-actions {
    display: grid;
    gap: 0.35rem;
    margin-top: 0.75rem;
    border-top: 1px solid #e2e8f0;
    padding-top: 0.65rem;
}

.ticket-detail-closed-actions > * {
    display: block;
    width: 100%;
    padding: 0.3rem 0.5rem;
    font-size: 0.7rem;
    line-height: 1.25;
    text-align: center;
}

.ticket-detail-closed-layout .ticket-detail-facts {
    font-size: 0.625rem;
}

.ticket-detail-closed-layout .ticket-detail-card {
    padding: 0.75rem;
}

.ticket-detail-closed-layout .ticket-detail-fact:first-child > div,
.ticket-detail-closed-layout .ticket-detail-fact:last-child > div {
    white-space: nowrap;
    letter-spacing: -0.015em;
}

.ticket-detail-closed-layout .ticket-detail-description {
    margin-top: 0.6rem;
    padding-top: 0.55rem;
}

.ticket-detail-closed-layout .ticket-detail-timeline {
    gap: 0.4rem;
}

.ticket-detail-closed-layout .ticket-detail-log {
    font-size: 0.6875rem;
}

.ticket-detail-cancelled-badge {
    display: inline-flex;
    align-items: center;
    gap: 0.2rem;
    width: fit-content;
    border-radius: 999px;
    background: #fee2e2;
    padding: 0.16rem 0.5rem;
    color: #991b1b;
    font-size: 0.6875rem;
    font-weight: 600;
    line-height: 1.2;
}

.ticket-detail-page-cancelled .ticket-detail-summary-item:nth-child(2) :deep(.rounded-full) {
    background: #fef3c7;
    color: #92400e;
}

.ticket-detail-cancelled-banner {
    display: flex;
    align-items: flex-start;
    gap: 0.75rem;
    margin-bottom: 1rem;
    border: 1px solid #fecaca;
    border-radius: 0.5rem;
    background: #fff1f2;
    padding: 0.75rem 0.875rem;
    color: #7f1d1d;
    font-size: 0.75rem;
}

.ticket-detail-cancelled-icon {
    display: grid;
    flex: none;
    place-items: center;
    width: 1.75rem;
    height: 1.75rem;
    border-radius: 0.4rem;
    background: #fee2e2;
    font-size: 1.25rem;
    line-height: 1;
}

.ticket-detail-cancelled-content {
    min-width: 0;
    flex: 1;
}

.ticket-detail-cancelled-content > strong {
    display: block;
    font-size: 0.8rem;
}

.ticket-detail-cancelled-meta {
    display: grid;
    grid-template-columns: 1.5fr 0.65fr 1fr;
    gap: 0.75rem;
    margin-top: 0.45rem;
    font-size: 0.6875rem;
}

.ticket-detail-cancelled-meta b,
.ticket-detail-cancelled-meta span {
    display: block;
}

.ticket-detail-cancelled-meta span {
    margin-top: 0.15rem;
    overflow-wrap: anywhere;
}

.ticket-detail-cancelled-layout {
    grid-template-columns: minmax(0, 2.05fr) minmax(17rem, 1fr);
}

.ticket-detail-cancelled-layout .ticket-detail-card {
    padding: 0.8rem;
}

.ticket-detail-cancelled-layout .ticket-detail-facts {
    font-size: 0.6875rem;
}

.ticket-detail-cancelled-layout .ticket-detail-fact small {
    display: block;
    color: #64748b;
    font-size: 0.625rem;
}

.ticket-detail-cancelled-resolution {
    display: flex;
    align-items: start;
    gap: 0.5rem;
    border-radius: 0.35rem;
    background: #f8fafc;
    padding: 0.65rem;
    color: #334155;
    font-size: 0.75rem;
    line-height: 1.4;
}

.ticket-detail-cancelled-resolution > span {
    flex: none;
    font-size: 1rem;
    line-height: 1;
}

.ticket-detail-cancelled-status-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.5rem;
    margin-top: 0.75rem;
    font-size: 0.75rem;
}

.ticket-detail-cancelled-status-row > span:first-child {
    color: #475569;
}

.ticket-detail-cancelled-status-row strong {
    font-size: 0.6875rem;
    text-align: right;
}

.ticket-detail-cancelled-final {
    margin-top: 0.75rem;
    border-top: 1px solid #e2e8f0;
    padding-top: 0.65rem;
    color: #475569;
    font-size: 0.6875rem;
}

.ticket-detail-cancelled-layout .ticket-detail-timeline {
    gap: 0.5rem;
}

.ticket-detail-cancelled-layout .ticket-detail-log {
    font-size: 0.6875rem;
}

@media (max-width: 1023px) {
    .ticket-detail-layout,
    .ticket-detail-closed-layout,
    .ticket-detail-cancelled-layout {
        grid-template-columns: minmax(0, 1fr);
    }

    .ticket-detail-facts {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

@media (min-width: 1280px) {
    .ticket-detail-page {
        width: min(100%, 61.75rem);
        margin-inline: auto;
    }

    .ticket-detail-page-closed {
        width: min(100%, 59.25rem);
    }

    .ticket-detail-page-cancelled {
        width: min(100%, 59.25rem);
    }
}

@media (max-width: 639px) {
    .ticket-detail-header {
        align-items: start;
    }

    .ticket-detail-summary {
        width: 100%;
    }

    .ticket-detail-summary-item {
        flex: 0 0 calc(50% - 0.375rem);
    }

    .ticket-detail-summary-item strong {
        white-space: normal;
    }

    .ticket-detail-facts,
    .ticket-detail-resolution-form,
    .ticket-detail-closed-resolution {
        grid-template-columns: minmax(0, 1fr);
    }

    .ticket-detail-closed-layout .ticket-detail-fact:first-child > div,
    .ticket-detail-closed-layout .ticket-detail-fact:last-child > div {
        white-space: normal;
    }

    .ticket-detail-cancelled-meta {
        grid-template-columns: minmax(0, 1fr);
        gap: 0.45rem;
    }
}

@media print {
    :global(#app > div > aside),
    :global(#app > div > div > header),
    .ticket-detail-back,
    .ticket-detail-copy,
    .ticket-detail-closed-actions {
        display: none !important;
    }

    :global(#app > div > div) {
        padding-left: 0 !important;
    }

    :global(#app > div > div > main) {
        max-width: none !important;
        padding: 0 !important;
    }

    .ticket-detail-page {
        width: 100%;
        margin: 0;
    }

    .ticket-detail-card {
        break-inside: avoid;
        box-shadow: none;
    }
}
</style>
