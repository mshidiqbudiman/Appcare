<script setup>
import { onMounted, onUnmounted } from "vue";

const props = defineProps({ title: String, scrollable: Boolean });
defineEmits(["close"]);

let previousBodyOverflow;
onMounted(() => {
    if (!props.scrollable) return;
    previousBodyOverflow = document.body.style.overflow;
    document.body.style.overflow = "hidden";
});
onUnmounted(() => {
    if (props.scrollable) document.body.style.overflow = previousBodyOverflow;
});
</script>
<template>
    <div
        class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/60 p-4"
        @click.self="$emit('close')"
    >
        <div
            class="w-full max-w-xl rounded-xl bg-white shadow-xl"
            :class="
                scrollable
                    ? 'flex max-h-[calc(100dvh-2rem)] flex-col overflow-hidden'
                    : 'p-6'
            "
            role="dialog"
            aria-modal="true"
            :aria-label="title"
        >
            <div
                class="flex justify-between"
                :class="
                    scrollable
                        ? 'shrink-0 border-b border-slate-200 p-5'
                        : 'mb-5'
                "
            >
                <h2 class="text-xl font-semibold">{{ title }}</h2>
                <button
                    aria-label="Close"
                    class="text-xl"
                    @click="$emit('close')"
                >
                    ×
                </button>
            </div>
            <div
                v-if="scrollable"
                class="min-h-0 overflow-y-auto overscroll-contain p-5"
            >
                <slot />
            </div>
            <slot v-else />
        </div>
    </div>
</template>
