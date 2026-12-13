<script setup>
import { computed, ref } from "vue";
import { useRouter } from "vue-router";
import { api, auth } from "./state";
const router = useRouter();
const mobileMenuOpen = ref(false);
const links = [
    { to: "/", label: "Dashboard" },
    { to: "/tickets", label: "Tickets" },
    { to: "/knowledge", label: "Known Issues & Fixes" },
    { to: "/reports", label: "Reports", staff: true },
    { to: "/categories", label: "Categories", admin: true },
    { to: "/users", label: "User Management", admin: true },
];
const visibleLinks = computed(() =>
    links
        .filter(
            (link) =>
                !link.staff ||
                auth.user?.roles?.some((role) =>
                    ["admin", "support"].includes(role),
                ),
        )
        .filter((link) => !link.admin || auth.user?.roles?.includes("admin")),
);

async function logout() {
    try {
        await api.post("/spa/logout");
    } finally {
        auth.user = null;
        router.push("/login");
    }
}
</script>
<template>
    <router-view v-if="$route.meta.public" />
    <div v-else class="min-h-screen bg-slate-100 text-slate-900">
        <div
            v-if="mobileMenuOpen"
            class="fixed inset-0 z-20 bg-slate-950/50 lg:hidden"
            @click="mobileMenuOpen = false"
        ></div>
        <aside
            class="fixed inset-y-0 left-0 z-30 w-64 bg-[#10243f] text-white transition-transform lg:translate-x-0"
            :class="mobileMenuOpen ? 'translate-x-0' : '-translate-x-full'"
        >
            <div class="border-b border-white/10 px-6 py-6">
                <div class="text-2xl font-bold tracking-tight">AppCare</div>
                <div class="mt-1 text-xs text-slate-300">
                    Application Support
                </div>
            </div>
            <nav class="space-y-1 p-4" aria-label="Main navigation">
                <router-link
                    v-for="link in visibleLinks"
                    :key="link.to"
                    :to="link.to"
                    class="block rounded-lg px-4 py-3 text-sm text-slate-200 hover:bg-white/10 focus:outline-white"
                    active-class="bg-blue-600 !text-white"
                    @click="mobileMenuOpen = false"
                    >{{ link.label }}</router-link
                >
            </nav>
            <div
                class="absolute bottom-0 w-full border-t border-white/10 p-4 text-sm"
            >
                <div class="font-semibold">{{ auth.user?.name }}</div>
                <div class="mb-3 capitalize text-slate-300">
                    {{ auth.user?.roles?.join(", ") }}
                </div>
                <button class="text-blue-200 hover:text-white" @click="logout">
                    Sign out
                </button>
            </div>
        </aside>
        <div class="lg:pl-64">
            <header
                class="flex h-16 items-center gap-4 border-b border-slate-200 bg-white px-5 lg:px-8"
            >
                <button
                    class="rounded p-2 lg:hidden"
                    aria-label="Open menu"
                    @click="mobileMenuOpen = true"
                >
                    ☰</button
                ><span class="font-semibold text-slate-700"
                    >Incident Management</span
                ><span class="ml-auto text-sm text-slate-500">{{
                    auth.user?.name
                }}</span>
            </header>
            <main class="mx-auto max-w-7xl p-5 lg:p-8"><router-view /></main>
        </div>
    </div>
</template>
