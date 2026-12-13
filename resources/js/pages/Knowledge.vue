<script setup>
import {
    computed,
    nextTick,
    onMounted,
    onUnmounted,
    reactive,
    ref,
    watch,
} from "vue";
import { api, auth, errorMessage } from "../app";
import { useFormValidation } from "../validation";
import Modal from "../components/Modal.vue";
import Pagination from "../components/Pagination.vue";

const articles = ref(null);
const page = ref(1);
const search = ref("");
const error = ref("");
const notice = ref("");
let requestId = 0;

const selectedArticle = ref(null);
const editorOpen = ref(false);
const savingArticle = ref(false);
const formError = ref("");
const form = reactive({
    title: "",
    problem: "",
    solution: "",
    ticket_id: null,
});
const staff = computed(() =>
    auth.user?.roles?.some((role) => ["admin", "support"].includes(role)),
);
const visibleArticles = computed(() => articles.value?.data || []);
const validation = useFormValidation();

const ticketQuery = ref("");
const ticketResults = ref([]);
const ticketLoading = ref(false);
const ticketError = ref("");
const selectedTicket = ref(null);
const activeIndex = ref(-1);
const ticketInput = ref(null);
let ticketRequestId = 0;
let ticketTimer = null;

function resetTicketSearch() {
    clearTimeout(ticketTimer);
    ticketRequestId++;
    ticketQuery.value = "";
    ticketResults.value = [];
    ticketLoading.value = false;
    ticketError.value = "";
    activeIndex.value = -1;
    selectedTicket.value = null;
    form.ticket_id = null;
}
watch(ticketQuery, (query) => {
    clearTimeout(ticketTimer);
    const current = ++ticketRequestId;
    ticketResults.value = [];
    activeIndex.value = -1;
    ticketError.value = "";
    ticketLoading.value = false;
    const search = query.trim();
    if (!editorOpen.value || selectedTicket.value || search.length < 3) return;
    ticketLoading.value = true;
    ticketTimer = setTimeout(async () => {
        try {
            const result = (
                await api.get("/api/tickets/search", { params: { search } })
            ).data.data;
            if (current === ticketRequestId && editorOpen.value) {
                ticketResults.value = result;
                activeIndex.value = result.length ? 0 : -1;
            }
        } catch (e) {
            if (current === ticketRequestId && editorOpen.value) {
                ticketError.value = errorMessage(e);
            }
        } finally {
            if (current === ticketRequestId) ticketLoading.value = false;
        }
    }, 300);
});
function chooseTicket(ticket) {
    clearTimeout(ticketTimer);
    ticketRequestId++;
    selectedTicket.value = ticket;
    form.ticket_id = ticket.id;
    ticketQuery.value = "";
    ticketResults.value = [];
    ticketError.value = "";
    validation.errors.ticket_id = "";
    formError.value = "";
}
async function clearTicket() {
    resetTicketSearch();
    validation.errors.ticket_id = "";
    formError.value = "";
    await nextTick();
    ticketInput.value?.focus();
}
function moveTicketSelection(step) {
    if (!ticketResults.value.length) return;
    activeIndex.value =
        (activeIndex.value + step + ticketResults.value.length) %
        ticketResults.value.length;
}
function selectActiveTicket() {
    if (activeIndex.value >= 0 && ticketResults.value[activeIndex.value]) {
        chooseTicket(ticketResults.value[activeIndex.value]);
    }
}
async function loadArticles() {
    const current = ++requestId;
    error.value = "";
    try {
        const params = { page: page.value };
        if (search.value.trim()) {
            params.search = search.value;
        }
        const result = (await api.get("/api/knowledge-articles", { params }))
            .data.data;
        if (current === requestId) {
            articles.value = result;
        }
    } catch (e) {
        if (current === requestId) {
            articles.value = null;
            error.value = errorMessage(e);
        }
    }
}
function openArticleEditor() {
    validation.reset();
    formError.value = "";
    resetTicketSearch();
    editorOpen.value = true;
}
function closeArticleEditor() {
    editorOpen.value = false;
    resetTicketSearch();
    validation.reset();
    formError.value = "";
}
async function createArticle(event) {
    if (!validation.validate(event.target)) return;
    savingArticle.value = true;
    formError.value = "";
    try {
        await api.post("/api/knowledge-articles", {
            ...form,
            ticket_id: form.ticket_id ? Number(form.ticket_id) : null,
        });
        closeArticleEditor();
        Object.assign(form, {
            title: "",
            problem: "",
            solution: "",
            ticket_id: null,
        });
        notice.value = "Article created.";
        page.value = 1;
        await loadArticles();
    } catch (e) {
        validation.server(e);
        formError.value = errorMessage(e);
    } finally {
        savingArticle.value = false;
    }
}
function searchArticles() {
    page.value = 1;
    loadArticles();
}
function changePage(nextPage) {
    page.value = nextPage;
    loadArticles();
}
function updateArticleValidation(event) {
    validation.interact(event);
    formError.value = "";
}
onMounted(loadArticles);
onUnmounted(() => {
    clearTimeout(ticketTimer);
    ticketRequestId++;
});
</script>
<template>
    <div>
        <div class="mb-5 flex justify-between gap-3">
            <div>
                <h1 class="page-title">Knowledge Base</h1>
                <p class="text-sm text-slate-500">
                    Reusable incident solutions
                </p>
            </div>
            <button v-if="staff" class="btn-primary" @click="openArticleEditor">
                New article
            </button>
        </div>
        <p v-if="notice" role="status" class="mb-4 text-emerald-700">
            {{ notice }}
        </p>
        <p v-if="error" role="alert" class="mb-4 text-red-700">{{ error }}</p>
        <label class="mb-5 block max-w-md"
            ><span class="label">Search articles</span
            ><input
                v-model="search"
                class="input"
                placeholder="Search title or content"
                @input="searchArticles"
        /></label>
        <div class="grid gap-4 md:grid-cols-2">
            <button
                v-for="article in visibleArticles"
                :key="article.id"
                class="card text-left hover:border-blue-400"
                @click="selectedArticle = article"
            >
                <h2 class="font-semibold text-blue-800">{{ article.title }}</h2>
                <p class="mt-2 line-clamp-2 text-sm text-slate-600">
                    {{ article.problem }}
                </p>
                <p
                    v-if="article.can_view_linked_ticket && article.ticket_id"
                    class="mt-3 text-xs text-slate-500"
                >
                    Linked ticket #{{ article.ticket_id }}
                </p>
            </button>
        </div>
        <p
            v-if="articles && !visibleArticles.length"
            class="card text-sm text-slate-500"
        >
            No articles found.
        </p>
        <Pagination
            v-if="articles"
            :page="articles.current_page"
            :last="articles.last_page"
            @change="changePage"
        />
        <Modal
            v-if="selectedArticle"
            :title="selectedArticle.title"
            @close="selectedArticle = null"
            ><div class="space-y-4 text-sm">
                <div>
                    <strong>Problem</strong>
                    <p class="mt-1 whitespace-pre-wrap">
                        {{ selectedArticle.problem }}
                    </p>
                </div>
                <div>
                    <strong>Solution</strong>
                    <p class="mt-1 whitespace-pre-wrap">
                        {{ selectedArticle.solution }}
                    </p>
                </div>
                <router-link
                    v-if="
                        selectedArticle.can_view_linked_ticket &&
                        selectedArticle.ticket_id
                    "
                    :to="`/tickets/${selectedArticle.ticket_id}`"
                    class="text-blue-700"
                    @click="selectedArticle = null"
                    >View linked ticket</router-link
                >
            </div></Modal
        >
        <Modal
            v-if="editorOpen"
            title="New knowledge article"
            @close="closeArticleEditor"
            ><form
                class="space-y-3"
                novalidate
                @submit.prevent="createArticle"
                @input="updateArticleValidation"
            >
                <label
                    ><span class="label">Title</span
                    ><input
                        v-model="form.title"
                        name="title"
                        class="input"
                        required
                        maxlength="255"
                    /><span
                        v-if="validation.errors.title"
                        class="text-sm text-red-700"
                        >{{ validation.errors.title }}</span
                    ></label
                >
                <label
                    ><span class="label">Problem</span
                    ><textarea
                        v-model="form.problem"
                        name="problem"
                        class="input"
                        required
                    ></textarea
                    ><span
                        v-if="validation.errors.problem"
                        class="text-sm text-red-700"
                        >{{ validation.errors.problem }}</span
                    ></label
                >
                <label
                    ><span class="label">Solution</span
                    ><textarea
                        v-model="form.solution"
                        name="solution"
                        class="input"
                        required
                    ></textarea
                    ><span
                        v-if="validation.errors.solution"
                        class="text-sm text-red-700"
                        >{{ validation.errors.solution }}</span
                    ></label
                >
                <div>
                    <label class="label" for="related-ticket"
                        >Related Ticket (Optional)</label
                    >
                    <div
                        v-if="selectedTicket"
                        class="flex items-center gap-2 rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    >
                        <span class="min-w-0 flex-1 truncate"
                            >{{ selectedTicket.ticket_number }} ·
                            {{ selectedTicket.title }}</span
                        ><button
                            type="button"
                            class="font-semibold text-blue-700"
                            @click="clearTicket"
                        >
                            Change</button
                        ><button
                            type="button"
                            class="font-semibold text-slate-600"
                            @click="clearTicket"
                        >
                            Remove
                        </button>
                    </div>
                    <div v-else class="relative">
                        <input
                            id="related-ticket"
                            ref="ticketInput"
                            v-model="ticketQuery"
                            class="input"
                            type="search"
                            autocomplete="off"
                            role="combobox"
                            aria-autocomplete="list"
                            :aria-expanded="ticketQuery.trim().length >= 3"
                            aria-controls="related-ticket-results"
                            :aria-activedescendant="
                                activeIndex >= 0 && ticketResults[activeIndex]
                                    ? `related-ticket-${ticketResults[activeIndex].id}`
                                    : undefined
                            "
                            placeholder="Search ticket number or title (3+ characters)"
                            @keydown.down.prevent="moveTicketSelection(1)"
                            @keydown.up.prevent="moveTicketSelection(-1)"
                            @keydown.enter.prevent="selectActiveTicket"
                            @keydown.esc="ticketQuery = ''"
                        />
                        <div
                            v-if="ticketQuery.trim().length >= 3"
                            id="related-ticket-results"
                            class="absolute z-10 mt-1 max-h-56 w-full overflow-auto rounded-lg border border-slate-200 bg-white shadow-lg"
                            role="listbox"
                        >
                            <p
                                v-if="ticketLoading"
                                class="p-3 text-sm text-slate-500"
                                role="status"
                            >
                                Searching tickets…
                            </p>
                            <p
                                v-else-if="ticketError"
                                class="p-3 text-sm text-red-700"
                                role="alert"
                            >
                                {{ ticketError }}
                            </p>
                            <p
                                v-else-if="!ticketResults.length"
                                class="p-3 text-sm text-slate-500"
                                role="status"
                            >
                                No matching tickets.
                            </p>
                            <button
                                v-for="(ticket, index) in ticketResults"
                                :id="`related-ticket-${ticket.id}`"
                                :key="ticket.id"
                                type="button"
                                role="option"
                                :aria-selected="index === activeIndex"
                                class="block w-full px-3 py-2 text-left text-sm hover:bg-blue-50"
                                :class="
                                    index === activeIndex ? 'bg-blue-50' : ''
                                "
                                @mousedown.prevent
                                @click="chooseTicket(ticket)"
                            >
                                <span class="font-semibold">{{
                                    ticket.ticket_number
                                }}</span>
                                · {{ ticket.title }}
                            </button>
                        </div>
                    </div>
                    <span
                        v-if="validation.errors.ticket_id"
                        class="text-sm text-red-700"
                        >{{ validation.errors.ticket_id }}</span
                    >
                </div>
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
                <button class="btn-primary" :disabled="savingArticle">
                    Create article
                </button>
            </form></Modal
        >
    </div>
</template>
