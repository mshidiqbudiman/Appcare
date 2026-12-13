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
import { useRoute } from "vue-router";
import { api, auth, errorMessage } from "../app";
import { useFormValidation } from "../validation";
import Modal from "../components/Modal.vue";
import Pagination from "../components/Pagination.vue";
const route = useRoute();

const articles = ref(null);
const categories = ref([]);
const selectedCategoryId = ref(null);
const categoryError = ref("");
const page = ref(1);
const search = ref("");
const sort = ref("newest");
const error = ref("");
const notice = ref("");
const loading = ref(true);
const copyFeedback = ref({ articleId: null, message: "", success: false });
const articleToDelete = ref(null);
const deletingArticle = ref(false);
const deleteError = ref("");
let requestId = 0;

const selectedArticle = ref(null);
const editorOpen = ref(false);
const savingArticle = ref(false);
const formError = ref("");
const form = reactive({
    title: "",
    problem: "",
    checks: "",
    solution: "",
    category_id: "",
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
    loading.value = true;
    error.value = "";
    try {
        const params = { page: page.value, sort: sort.value };
        if (search.value.trim()) {
            params.search = search.value;
        }
        if (selectedCategoryId.value !== null) {
            params.category_id = selectedCategoryId.value;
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
    } finally {
        if (current === requestId) {
            loading.value = false;
        }
    }
}
async function loadCategories() {
    categoryError.value = "";
    try {
        categories.value = (await api.get("/api/categories")).data.data;
    } catch (requestError) {
        categoryError.value = errorMessage(requestError);
    }
}
function selectCategory(categoryId) {
    selectedCategoryId.value = categoryId;
    page.value = 1;
    loadArticles();
}
function changeSort() {
    page.value = 1;
    loadArticles();
}
function confirmDelete(article) {
    deleteError.value = "";
    articleToDelete.value = article;
}
function closeDeleteConfirmation() {
    if (deletingArticle.value) return;
    articleToDelete.value = null;
    deleteError.value = "";
}
async function deleteArticle() {
    if (!articleToDelete.value || deletingArticle.value) return;
    deletingArticle.value = true;
    deleteError.value = "";
    try {
        await api.delete(`/api/knowledge-articles/${articleToDelete.value.id}`);
        articleToDelete.value = null;
        notice.value = "Article deleted.";
        await loadArticles();
        if (page.value > 1 && !visibleArticles.value.length) {
            page.value--;
            await loadArticles();
        }
    } catch (requestError) {
        deleteError.value = errorMessage(requestError);
    } finally {
        deletingArticle.value = false;
    }
}
async function copySolution(article) {
    try {
        await navigator.clipboard.writeText(article.solution);
        copyFeedback.value = {
            articleId: article.id,
            message: "Solusi berhasil disalin.",
            success: true,
        };
    } catch {
        copyFeedback.value = {
            articleId: article.id,
            message: "Gagal menyalin solusi.",
            success: false,
        };
    }
}
function openArticleEditor() {
    form.category_id = "";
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
            category_id: form.category_id ? Number(form.category_id) : null,
            ticket_id: form.ticket_id ? Number(form.ticket_id) : null,
        });
        closeArticleEditor();
        Object.assign(form, {
            title: "",
            problem: "",
            checks: "",
            solution: "",
            category_id: "",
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
    if (event.type === "input" && event.target.tagName === "SELECT") return;
    validation.interact(event);
    formError.value = "";
}
onMounted(() => {
    loadCategories();
    loadArticles();
    const ticketId = String(route.query.ticket_id || "");
    if (staff.value && /^\d+$/.test(ticketId)) {
        api.get(`/api/tickets/${ticketId}`)
            .then(({ data }) => {
                const ticket = data.data;
                openArticleEditor();
                form.title = ticket.title;
                form.problem = ticket.description;
                form.solution = ticket.resolution?.solution || "";
                form.category_id = ticket.category_id ? String(ticket.category_id) : "";
                chooseTicket(ticket);
            })
            .catch((requestError) => {
                error.value = errorMessage(requestError);
            });
    }
});
onUnmounted(() => {
    clearTimeout(ticketTimer);
    ticketRequestId++;
});
</script>
<template>
    <div class="knowledge-page">
        <header class="knowledge-header">
            <div>
                <h1 class="page-title">Known Issues & Fixes</h1>
                <p class="text-sm text-slate-500">
                    Common support issues and practical fixes
                </p>
            </div>
            <button
                v-if="staff"
                type="button"
                class="knowledge-create-button"
                @click="openArticleEditor"
            >
                <span aria-hidden="true">+</span>
                New article
            </button>
        </header>

        <p v-if="notice" role="status" class="knowledge-notice">{{ notice }}</p>
        <p
            v-if="copyFeedback.message"
            :role="copyFeedback.success ? 'status' : 'alert'"
            class="knowledge-copy-feedback"
            :class="
                copyFeedback.success
                    ? 'knowledge-copy-success'
                    : 'knowledge-copy-error'
            "
        >
            {{ copyFeedback.message }}
        </p>

        <label class="knowledge-search">
            <span class="sr-only">Search articles</span>
            <svg
                class="knowledge-search-icon"
                aria-hidden="true"
                viewBox="0 0 24 24"
                fill="none"
                stroke="currentColor"
                stroke-width="1.8"
            >
                <circle cx="10.5" cy="10.5" r="6.5" />
                <path stroke-linecap="round" d="m15.5 15.5 5 5" />
            </svg>
            <input
                v-model="search"
                type="search"
                class="input knowledge-search-input"
                placeholder="Cari judul, masalah, atau solusi..."
                @input="searchArticles"
            />
        </label>

        <div class="knowledge-filters">
            <div
                class="knowledge-category-chips"
                role="group"
                aria-label="Filter kategori"
            >
                <button
                    type="button"
                    class="knowledge-filter-chip"
                    :class="{
                        'knowledge-filter-chip-active':
                            selectedCategoryId === null,
                    }"
                    :aria-pressed="selectedCategoryId === null"
                    @click="selectCategory(null)"
                >
                    Semua
                </button>
                <button
                    v-for="category in categories"
                    :key="category.id"
                    type="button"
                    class="knowledge-filter-chip"
                    :class="{
                        'knowledge-filter-chip-active':
                            selectedCategoryId === category.id,
                    }"
                    :aria-pressed="selectedCategoryId === category.id"
                    @click="selectCategory(category.id)"
                >
                    {{ category.name }}
                </button>
            </div>
            <label class="knowledge-sort-label">
                <span>Urut:</span>
                <select
                    v-model="sort"
                    aria-label="Urutkan artikel"
                    @change="changeSort"
                >
                    <option value="newest">Terbaru</option>
                    <option value="oldest">Terlama</option>
                    <option value="title_asc">Judul A–Z</option>
                    <option value="title_desc">Judul Z–A</option>
                </select>
            </label>
        </div>
        <p v-if="categoryError" role="alert" class="knowledge-category-error">
            {{ categoryError }}
            <button type="button" @click="loadCategories">Retry</button>
        </p>

        <p v-if="loading" role="status" class="knowledge-state">
            Memuat artikel...
        </p>
        <p
            v-else-if="error"
            role="alert"
            class="knowledge-state knowledge-error"
        >
            {{ error }}
        </p>
        <template v-else-if="articles">
            <p v-if="!visibleArticles.length" class="knowledge-state">
                {{
                    search.trim() || selectedCategoryId !== null
                        ? "Tidak ada artikel yang cocok."
                        : "Belum ada artikel."
                }}
            </p>
            <div v-else class="knowledge-list">
                <div class="knowledge-column-header">
                    <span>JUDUL</span>
                    <span>KATEGORI</span>
                    <span>TIKET REFERENSI</span>
                    <span>AKSI</span>
                </div>
                <article
                    v-for="article in visibleArticles"
                    :key="article.id"
                    class="knowledge-row"
                >
                    <div class="knowledge-main">
                        <h2 class="knowledge-title">{{ article.title }}</h2>
                    </div>
                    <div class="knowledge-category">
                        <span
                            class="knowledge-category-badge"
                            :class="{
                                'knowledge-category-badge-empty':
                                    !article.category,
                            }"
                        >
                            {{ article.category?.name || "Uncategorized" }}
                        </span>
                    </div>
                    <div
                        class="knowledge-ticket-cell"
                        :class="{
                            'knowledge-ticket-cell-empty': !(
                                article.can_view_linked_ticket &&
                                article.ticket_id
                            ),
                        }"
                    >
                        <router-link
                            v-if="
                                article.can_view_linked_ticket &&
                                article.ticket_id
                            "
                            :to="`/tickets/${article.ticket_id}`"
                            class="knowledge-ticket"
                        >
                            Tiket #{{ article.ticket_id }}
                        </router-link>
                        <span v-else class="knowledge-muted">—</span>
                    </div>
                    <div class="knowledge-actions">
                        <button
                            type="button"
                            class="knowledge-detail-button"
                            @click="selectedArticle = article"
                        >
                            Detail
                        </button>
                        <button
                            type="button"
                            class="knowledge-copy-button"
                            @click="copySolution(article)"
                        >
                            Salin Solusi
                        </button>
                        <button
                            v-if="staff"
                            type="button"
                            class="knowledge-delete-button"
                            :aria-label="`Hapus artikel ${article.title}`"
                            @click="confirmDelete(article)"
                        >
                            Hapus
                        </button>
                    </div>
                </article>
            </div>
            <Pagination
                :page="articles.current_page"
                :last="articles.last_page"
                @change="changePage"
            />
        </template>
        <Modal
            v-if="articleToDelete"
            title="Hapus artikel"
            @close="closeDeleteConfirmation"
        >
            <p class="text-sm text-slate-700">
                Hapus artikel “{{ articleToDelete.title }}”?
            </p>
            <p
                v-if="deleteError"
                role="alert"
                class="mt-3 text-sm text-red-700"
            >
                {{ deleteError }}
            </p>
            <div class="mt-5 flex justify-end gap-2">
                <button
                    type="button"
                    class="knowledge-detail-button"
                    :disabled="deletingArticle"
                    @click="closeDeleteConfirmation"
                >
                    Batal
                </button>
                <button
                    type="button"
                    class="knowledge-delete-confirm"
                    :disabled="deletingArticle"
                    @click="deleteArticle"
                >
                    {{ deletingArticle ? "Menghapus..." : "Hapus artikel" }}
                </button>
            </div>
        </Modal>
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
                <div v-if="selectedArticle.checks?.trim()">
                    <strong>Checks</strong>
                    <p class="mt-1 whitespace-pre-wrap">
                        {{ selectedArticle.checks }}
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
            title="Add Known Issue"
            scrollable
            @close="closeArticleEditor"
            ><form
                class="space-y-3"
                novalidate
                @submit.prevent="createArticle"
                @input="updateArticleValidation"
                @change="updateArticleValidation"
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
                    ><span class="label">Category (Optional)</span
                    ><select
                        v-model="form.category_id"
                        name="category_id"
                        class="input"
                    >
                        <option value="">Uncategorized</option>
                        <option
                            v-for="category in categories"
                            :key="category.id"
                            :value="String(category.id)"
                        >
                            {{ category.name }}
                        </option></select
                    ><span
                        v-if="validation.errors.category_id"
                        class="text-sm text-red-700"
                        >{{ validation.errors.category_id }}</span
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
                    ><span class="label">Checks (Optional)</span
                    ><span class="mb-1 block text-xs text-slate-500"
                        >Diagnosis steps to identify the issue.</span
                    ><textarea
                        v-model="form.checks"
                        name="checks"
                        class="input"
                    ></textarea
                    ><span
                        v-if="validation.errors.checks"
                        class="text-sm text-red-700"
                        >{{ validation.errors.checks }}</span
                    ></label
                >
                <label
                    ><span class="label">Solution</span
                    ><span class="mb-1 block text-xs text-slate-500"
                        >Steps to fix the issue.</span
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
                    Add Issue
                </button>
            </form></Modal
        >
    </div>
</template>
<style scoped>
.knowledge-header {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 1rem;
    margin-bottom: 1.25rem;
}

.knowledge-create-button,
.knowledge-detail-button,
.knowledge-copy-button,
.knowledge-delete-button {
    border: 1px solid #cbd5e1;
    border-radius: 0.5rem;
    background: #fff;
    padding: 0.5rem 0.875rem;
    color: #0f172a;
    font-size: 0.875rem;
    font-weight: 600;
}

.knowledge-create-button:hover,
.knowledge-detail-button:hover,
.knowledge-copy-button:hover {
    background: #f8fafc;
    border-color: #94a3b8;
}

.knowledge-delete-button:hover {
    background: #991b1b;
    border-color: #991b1b;
}

.knowledge-delete-button:focus-visible {
    outline: 2px solid #991b1b;
    outline-offset: 2px;
}

.knowledge-detail-button,
.knowledge-copy-button,
.knowledge-delete-button {
    padding: 0.375rem 0.625rem;
    font-size: 0.75rem;
    white-space: nowrap;
}

.knowledge-delete-button {
    border-color: #b91c1c;
    background: #b91c1c;
    color: #fff;
}

.knowledge-delete-confirm {
    border-radius: 0.5rem;
    background: #b91c1c;
    padding: 0.5rem 0.875rem;
    color: white;
    font-size: 0.875rem;
    font-weight: 600;
}

.knowledge-delete-confirm:disabled {
    opacity: 0.6;
}

.knowledge-create-button {
    display: inline-flex;
    align-items: center;
    gap: 0.5rem;
    white-space: nowrap;
}

.knowledge-notice {
    margin-bottom: 1rem;
    color: #047857;
    font-size: 0.875rem;
}

.knowledge-search {
    display: block;
    position: relative;
    margin-bottom: 0.75rem;
}

.knowledge-search-icon {
    position: absolute;
    top: 50%;
    left: 0.875rem;
    width: 1rem;
    height: 1rem;
    transform: translateY(-50%);
    color: #64748b;
    pointer-events: none;
}

.knowledge-search-input {
    width: 100%;
    padding-left: 2.5rem;
}

.knowledge-filters {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 1rem;
    margin-bottom: 0.75rem;
}

.knowledge-category-chips {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    min-width: 0;
    overflow-x: auto;
    padding-block: 0.125rem;
}

.knowledge-filter-chip {
    flex: none;
    border: 1px solid #cbd5e1;
    border-radius: 999px;
    background: #fff;
    padding: 0.375rem 0.75rem;
    color: #334155;
    font-size: 0.8125rem;
    line-height: 1.25;
    white-space: nowrap;
}

.knowledge-filter-chip:hover {
    border-color: #93c5fd;
    background: #eff6ff;
}

.knowledge-filter-chip-active {
    border-color: #2563eb;
    background: #dbeafe;
    color: #1d4ed8;
    font-weight: 700;
}

.knowledge-sort-label {
    display: inline-flex;
    align-items: center;
    gap: 0.375rem;
    flex: none;
    color: #475569;
    font-size: 0.8125rem;
    font-weight: 600;
}

.knowledge-sort-label select {
    border: 1px solid #cbd5e1;
    border-radius: 0.375rem;
    background: white;
    padding: 0.375rem 0.5rem;
    color: #334155;
}

.knowledge-category-error {
    margin-bottom: 0.75rem;
    color: #b91c1c;
    font-size: 0.8125rem;
}

.knowledge-category-error button {
    margin-left: 0.5rem;
    color: #1d4ed8;
    font-weight: 600;
    text-decoration: underline;
}

.knowledge-list {
    --knowledge-columns: minmax(0, 3fr) minmax(7rem, 1fr) minmax(8rem, 1fr)
        minmax(13.5rem, 1.6fr);
    overflow: hidden;
    border: 1px solid #e2e8f0;
    border-radius: 0.5rem;
    background: #fff;
}

.knowledge-column-header,
.knowledge-row {
    display: grid;
    grid-template-columns: var(--knowledge-columns);
    align-items: center;
    gap: 0.75rem;
    padding-inline: 0.875rem;
}

.knowledge-column-header {
    min-height: 2.5rem;
    border-bottom: 1px solid #e2e8f0;
    background: #f8fafc;
    color: #475569;
    font-size: 0.6875rem;
    font-weight: 700;
    letter-spacing: 0.04em;
}

.knowledge-column-header span:nth-child(3),
.knowledge-column-header span:last-child {
    text-align: center;
}

.knowledge-row {
    min-height: 5.5rem;
    padding-block: 0.75rem;
}

.knowledge-row + .knowledge-row {
    border-top: 1px solid #e2e8f0;
}

.knowledge-main,
.knowledge-category,
.knowledge-ticket-cell {
    min-width: 0;
}

.knowledge-ticket-cell {
    text-align: center;
}

.knowledge-title {
    display: -webkit-box;
    overflow: hidden;
    -webkit-box-orient: vertical;
    -webkit-line-clamp: 2;
    overflow-wrap: normal;
    color: #0f172a;
    font-size: 0.9375rem;
    font-weight: 700;
}

.knowledge-category-badge {
    display: inline-block;
    max-width: 100%;
    overflow: hidden;
    border-radius: 999px;
    background: #dbeafe;
    padding: 0.25rem 0.5rem;
    color: #1e40af;
    font-size: 0.75rem;
    line-height: 1.25;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.knowledge-category-badge-empty {
    background: #f1f5f9;
    color: #64748b;
}

.knowledge-ticket {
    display: inline-block;
    max-width: 100%;
    border: 1px solid #e2e8f0;
    border-radius: 999px;
    padding: 0.25rem 0.5rem;
    color: #334155;
    font-size: 0.75rem;
    font-weight: 600;
}

.knowledge-ticket:hover {
    border-color: #93c5fd;
    color: #1d4ed8;
    text-decoration: underline;
}

.knowledge-muted {
    color: #64748b;
}

.knowledge-actions {
    display: flex;
    align-items: center;
    justify-content: center;
    flex-wrap: nowrap;
    gap: 0.375rem;
}

.knowledge-copy-success,
.knowledge-copy-error {
    font-size: 0.75rem;
}

.knowledge-copy-feedback {
    margin-bottom: 0.75rem;
}

.knowledge-copy-success {
    color: #047857;
}

.knowledge-copy-error {
    color: #b91c1c;
}

.knowledge-state {
    border: 1px solid #e2e8f0;
    border-radius: 0.75rem;
    background: #fff;
    padding: 1.5rem;
    color: #64748b;
    text-align: center;
}

.knowledge-error {
    color: #b91c1c;
}

@media (max-width: 1199px) {
    .knowledge-header {
        align-items: stretch;
        flex-wrap: wrap;
    }

    .knowledge-filters {
        align-items: stretch;
        flex-direction: column;
        gap: 0.5rem;
    }

    .knowledge-category-chips {
        width: 100%;
    }

    .knowledge-sort-label {
        align-self: flex-end;
    }

    .knowledge-list {
        display: grid;
        gap: 0.75rem;
        overflow: visible;
        border: 0;
        background: transparent;
    }

    .knowledge-column-header {
        display: none;
    }

    .knowledge-row {
        grid-template-columns: minmax(0, 1fr);
        align-items: start;
        gap: 0.625rem;
        min-height: 0;
        border: 1px solid #e2e8f0;
        border-radius: 0.75rem;
        background: #fff;
        padding: 1rem;
    }

    .knowledge-row + .knowledge-row {
        border-top: 1px solid #e2e8f0;
    }

    .knowledge-muted {
        display: none;
    }

    .knowledge-ticket-cell-empty {
        display: none;
    }

    .knowledge-ticket-cell {
        text-align: left;
    }

    .knowledge-actions {
        justify-content: flex-start;
        flex-wrap: wrap;
        margin-top: 0.25rem;
    }

    .knowledge-detail-button,
    .knowledge-copy-button,
    .knowledge-delete-button {
        min-height: 2.5rem;
        padding-inline: 0.75rem;
    }
}
</style>
