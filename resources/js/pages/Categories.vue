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
                    Manage incident classification
                </p>
            </div>
            <button class="btn-primary" @click="openEditor()">
                Add category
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

        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Name</th>
                        <th>Description</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="category in categories"
                        :key="category.id"
                        class="border-t"
                    >
                        <td class="font-medium">{{ category.name }}</td>
                        <td>{{ category.description || "—" }}</td>
                        <td>
                            <button
                                class="text-blue-700"
                                @click="openEditor(category)"
                            >
                                Edit
                            </button>
                        </td>
                    </tr>
                    <tr v-if="!categories.length">
                        <td colspan="3">No categories yet.</td>
                    </tr>
                </tbody>
            </table>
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
