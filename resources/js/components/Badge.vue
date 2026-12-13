<script setup>
defineProps({ value: { type: String, default: "" } });
const badgeClasses = {
    open: "bg-sky-100 text-sky-800",
    in_progress: "bg-amber-100 text-amber-800",
    resolved: "bg-emerald-100 text-emerald-800",
    closed: "bg-slate-200 text-slate-700",
    cancelled: "bg-rose-100 text-rose-800",
    critical: "bg-red-100 text-red-800",
    high: "bg-orange-100 text-orange-800",
    medium: "bg-blue-100 text-blue-800",
    low: "bg-slate-100 text-slate-700",
};
</script>
<template>
    <span
        class="inline-flex rounded-full px-2.5 py-1 text-xs font-semibold capitalize"
        :class="badgeClasses[value] || 'bg-slate-100 text-slate-700'"
        >{{ value.replaceAll("_", " ") }}</span
    >
</template>
