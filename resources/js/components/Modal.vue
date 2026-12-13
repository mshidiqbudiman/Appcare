<script setup>
defineProps({ title: String });
defineEmits(["close"]);
</script>
<template>
    <div
        class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/60 p-4"
        @click.self="$emit('close')"
    >
        <div
            class="w-full max-w-xl rounded-xl bg-white p-6 shadow-xl"
            role="dialog"
            aria-modal="true"
            :aria-label="title"
        >
            <div class="mb-5 flex justify-between">
                <h2 class="text-xl font-semibold">{{ title }}</h2>
                <button
                    aria-label="Close"
                    class="text-xl"
                    @click="$emit('close')"
                >
                    ×
                </button>
            </div>
            <slot />
        </div>
    </div>
</template>
