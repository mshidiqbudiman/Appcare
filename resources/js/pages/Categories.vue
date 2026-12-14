<script setup>
import { onMounted, reactive, ref } from "vue";
import { api, errorMessage } from "../app";
import { useFormValidation } from "../validation";
import Modal from "../components/Modal.vue";

const categories = ref([]);
const notice = ref("");
const categoryError = ref("");

const editor = reactive({
    open: false,
    category: null,
    saving: false,
    form: { name: "", description: "" },
});
const editorValidation = useFormValidation();

async function loadCategories() {
    try {
        categories.value = (await api.get("/api/categories")).data.data;
    } catch (error) {
        categoryError.value = errorMessage(error);
    }
}

function openEditor(category = null) {
    editorValidation.reset();
    categoryError.value = "";
    editor.category = category;
    Object.assign(editor.form, {
        name: category?.name || "",
        description: category?.description || "",
    });
    editor.open = true;
}

function closeEditor() {
    editor.open = false;
    editorValidation.reset();
    categoryError.value = "";
}

async function saveCategory(event) {
    if (!editorValidation.validate(event.target)) return;

    editor.saving = true;
    categoryError.value = "";
    try {
        if (editor.category) {
            await api.patch(
                `/api/categories/${editor.category.id}`,
                editor.form,
            );
        } else {
            await api.post("/api/categories", editor.form);
        }
        closeEditor();
        notice.value = "Category saved.";
        await loadCategories();
    } catch (error) {
        editorValidation.server(error);
        categoryError.value = errorMessage(error);
    } finally {
        editor.saving = false;
    }
}

onMounted(loadCategories);
</script>

<template>
    <div>
        <div class="mb-5 flex justify-between">
            <div>
                <h1 class="page-title">Categories</h1>
                <p class="text-sm text-slate-500">
                    Manage incident classification, tags, and issue categories
                </p>
            </div>
            <button class="btn-primary" @click="openEditor()">
                Create category
            </button>
        </div>

        <p v-if="notice" role="status" class="mb-4 text-emerald-700">
            {{ notice }}
        </p>
        <p
            v-if="categoryError && !editor.open"
            role="alert"
            class="mb-4 text-red-700"
        >
            {{ categoryError }}
        </p>

        <div class="table-wrap rounded-lg border border-slate-200 bg-white shadow-sm">
            <table class="data-table text-sm">
                <thead>
                    <tr>
                        <th>No.</th>
                        <th>Category Name</th>
                        <th>Description</th>
                        <th>Total Issues</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="(category, index) in categories"
                        :key="category.id"
                        class="border-t"
                    >
                        <td>{{ index + 1 }}</td>
                        <td><span class="rounded-full bg-blue-50 px-2 py-1 font-medium text-blue-700">{{ category.name }}</span></td>
                        <td>{{ category.description || "—" }}</td>
                        <td>{{ category.tickets_count }} issues</td>
                        <td>
                            <button
                                class="rounded border border-slate-300 px-2 py-1 text-slate-700"
                                @click="openEditor(category)"
                            >
                                Edit
                            </button>
                            <button type="button" class="ml-1 rounded-lg border border-red-700 bg-red-700 px-2.5 py-1.5 text-xs font-semibold text-white" disabled title="Category deletion is unavailable">Hapus</button>
                        </td>
                    </tr>
                    <tr v-if="!categories.length">
                        <td colspan="5">No categories found.</td>
                    </tr>
                </tbody>
            </table>
            <div class="border-t border-slate-200 px-3 py-3 text-xs text-slate-500">Showing {{ categories.length ? 1 : 0 }} to {{ categories.length }} of {{ categories.length }} categories</div>
        </div>

        <!-- prettier-ignore -->
        <Modal
            v-if="editor.open"
            :title="editor.category ? 'Edit category' : 'Add category'"
            @close="closeEditor"
        >
            <form
                class="space-y-4"
                novalidate
                @submit.prevent="saveCategory"
                @input="
                    editorValidation.interact($event);
                    categoryError = '';
                "
            >
                <label>
                    <span class="label">Name</span>
                    <input
                        v-model="editor.form.name"
                        name="name"
                        class="input"
                        required
                        maxlength="255"
                    >
                    <span
                        v-if="editorValidation.errors.name"
                        class="text-sm text-red-700"
                    >{{ editorValidation.errors.name }}</span>
                </label>
                <label>
                    <span class="label">Description</span>
                    <textarea
                        v-model="editor.form.description"
                        name="description"
                        class="input"
                    ></textarea>
                    <span
                        v-if="editorValidation.errors.description"
                        class="text-sm text-red-700"
                    >{{ editorValidation.errors.description }}</span>
                </label>
                <p
                    v-if="
                        categoryError &&
                        !Object.values(editorValidation.errors).some(Boolean)
                    "
                    role="alert"
                    class="text-sm text-red-700"
                >{{ categoryError }}</p>
                <button class="btn-primary" :disabled="editor.saving">
                    Save category
                </button>
            </form>
        </Modal>
    </div>
</template>
