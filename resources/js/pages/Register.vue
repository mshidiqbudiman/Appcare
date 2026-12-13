<script setup>
import { reactive, ref } from "vue";
import { useRouter } from "vue-router";
import { api, errorMessage } from "../app";
import { useFormValidation } from "../validation";
import PasswordInput from "../components/PasswordInput.vue";

const router = useRouter();
const form = reactive({
    name: "",
    email: "",
    password: "",
    password_confirmation: "",
});
const busy = ref(false);
const error = ref("");
const validation = useFormValidation();

function interact(event) {
    const confirm = event.target.form?.elements.namedItem(
        "password_confirmation",
    );
    const password = event.target.form?.elements.namedItem("password");
    if (confirm && password) {
        confirm.setCustomValidity(
            confirm.value && password.value !== confirm.value
                ? "Passwords do not match."
                : "",
        );
    }
    validation.interact(event);
    error.value = "";
    if (
        event.target.name === "password" &&
        validation.touched.password_confirmation &&
        confirm
    ) {
        validation.interact({ target: confirm });
    }
}

async function submit(event) {
    if (busy.value) return;
    const confirm = event.target.elements.namedItem("password_confirmation");
    const password = event.target.elements.namedItem("password");
    confirm.setCustomValidity(
        password.value !== confirm.value ? "Passwords do not match." : "",
    );
    if (!validation.validate(event.target)) return;

    busy.value = true;
    error.value = "";
    try {
        await api.post("/api/register", form);
        await router.push("/login?registered=1");
    } catch (requestError) {
        validation.server(requestError);
        error.value = errorMessage(requestError);
    } finally {
        busy.value = false;
    }
}
</script>
<template>
    <div
        class="flex min-h-screen items-center justify-center bg-slate-100 px-4 py-8"
    >
        <div class="card w-full max-w-md p-8">
            <div class="mb-6">
                <div class="text-3xl font-bold text-[#10243f]">AppCare</div>
                <h1 class="mt-3 text-xl font-semibold">Create your account</h1>
                <p class="mt-1 text-sm text-slate-500">
                    Register as a reporter to submit tickets.
                </p>
            </div>
            <form
                class="space-y-4"
                novalidate
                @submit.prevent="submit"
                @input="interact"
            >
                <div>
                    <label class="label" for="register-name">Full Name</label
                    ><input
                        id="register-name"
                        v-model="form.name"
                        name="name"
                        class="input"
                        autocomplete="name"
                        required
                        maxlength="255"
                    />
                    <p
                        v-if="validation.errors.name"
                        class="text-sm text-red-700"
                    >
                        {{ validation.errors.name }}
                    </p>
                </div>
                <div>
                    <label class="label" for="register-email"
                        >Email Address</label
                    ><input
                        id="register-email"
                        v-model="form.email"
                        name="email"
                        class="input"
                        type="email"
                        autocomplete="email"
                        required
                    />
                    <p
                        v-if="validation.errors.email"
                        class="text-sm text-red-700"
                    >
                        {{ validation.errors.email }}
                    </p>
                </div>
                <div>
                    <label class="label" for="register-password">Password</label
                    ><PasswordInput
                        id="register-password"
                        v-model="form.password"
                        name="password"
                        autocomplete="new-password"
                        required
                        :minlength="8"
                    />
                    <p
                        v-if="validation.errors.password"
                        class="text-sm text-red-700"
                    >
                        {{ validation.errors.password }}
                    </p>
                </div>
                <div>
                    <label class="label" for="register-confirm"
                        >Confirm Password</label
                    ><PasswordInput
                        id="register-confirm"
                        v-model="form.password_confirmation"
                        name="password_confirmation"
                        autocomplete="new-password"
                        required
                        :minlength="8"
                    />
                    <p
                        v-if="validation.errors.password_confirmation"
                        class="text-sm text-red-700"
                    >
                        {{ validation.errors.password_confirmation }}
                    </p>
                </div>
                <p
                    v-if="
                        error && !Object.values(validation.errors).some(Boolean)
                    "
                    role="alert"
                    class="text-sm text-red-700"
                >
                    {{ error }}
                </p>
                <button class="btn-primary w-full" :disabled="busy">
                    {{ busy ? "Creating account…" : "Create account" }}
                </button>
            </form>
            <p class="mt-5 text-center text-sm text-slate-600">
                Already have an account?
                <router-link to="/login" class="font-semibold text-blue-700"
                    >Sign In</router-link
                >
            </p>
        </div>
    </div>
</template>
