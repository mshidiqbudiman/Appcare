<script setup>
import { ref } from "vue";
defineProps({
    id: String,
    name: String,
    autocomplete: String,
    required: Boolean,
    minlength: Number,
});
const model = defineModel({ type: String, default: "" });
const visible = ref(false);
</script>
<template>
    <div class="relative">
        <input
            :id="id"
            :name="name"
            :value="model"
            class="input pr-12"
            :type="visible ? 'text' : 'password'"
            :autocomplete="autocomplete"
            :required="required"
            :minlength="minlength"
            @input="model = $event.target.value"
        /><button
            type="button"
            class="absolute inset-y-0 right-0 flex w-11 items-center justify-center text-slate-500"
            :aria-label="visible ? 'Hide password' : 'Show password'"
            :aria-pressed="visible"
            @click="visible = !visible"
        >
            <svg
                v-if="visible"
                aria-hidden="true"
                class="h-5 w-5"
                fill="none"
                stroke="currentColor"
                stroke-width="1.8"
                viewBox="0 0 24 24"
            >
                <path
                    stroke-linecap="round"
                    stroke-linejoin="round"
                    d="M3 3l18 18M10.6 10.6a2 2 0 002.8 2.8M9.9 5.2A10.8 10.8 0 0112 5c5 0 9 4 10 7a12.3 12.3 0 01-3.1 4.5M6.1 6.1A12.3 12.3 0 002 12c1 3 5 7 10 7 1.4 0 2.8-.3 4-.9"
                /></svg
            ><svg
                v-else
                aria-hidden="true"
                class="h-5 w-5"
                fill="none"
                stroke="currentColor"
                stroke-width="1.8"
                viewBox="0 0 24 24"
            >
                <path
                    stroke-linecap="round"
                    stroke-linejoin="round"
                    d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"
                />
                <circle cx="12" cy="12" r="3" />
            </svg>
        </button>
    </div>
</template>
