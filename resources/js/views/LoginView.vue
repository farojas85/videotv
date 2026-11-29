<template>
    <div
        class="min-vh-100 d-flex flex-column justify-content-between position-relative"
        style="
            background: linear-gradient(rgba(20, 20, 20, 0.78), rgba(20, 20, 20, 0.96)),
                url('https://images.unsplash.com/photo-1518709268805-4e9042af9f23?auto=format&fit=crop&w=1920&q=80') center/cover no-repeat;
        "
    >
        <!-- Header -->
        <header class="p-4 px-md-5">
            <div class="videotv-logo d-inline-flex align-items-center gap-2">
                <i class="fa-solid fa-play text-videotv-red"></i>
                <span>VIDEOTV</span>
            </div>
        </header>

        <!-- Login Form Card -->
        <main class="container d-flex justify-content-center align-items-center my-auto py-4">
            <div
                class="p-4 p-md-5 rounded-4 shadow-lg border border-secondary border-opacity-25 w-100"
                style="max-width: 440px; background-color: rgba(0, 0, 0, 0.82); backdrop-filter: blur(12px);"
            >
                <h2 class="fw-bold mb-4 text-white">Iniciar sesión</h2>

                <form @submit.prevent="handleLogin">
                    <div class="mb-3">
                        <label class="form-label small text-secondary">Correo electrónico</label>
                        <input
                            v-model="email"
                            type="email"
                            class="form-control form-control-lg bg-dark text-white border-secondary border-opacity-50"
                            placeholder="admin@videotv.app"
                            required
                        />
                    </div>

                    <div class="mb-4">
                        <label class="form-label small text-secondary">Contraseña</label>
                        <input
                            v-model="password"
                            type="password"
                            class="form-control form-control-lg bg-dark text-white border-secondary border-opacity-50"
                            placeholder="••••••••"
                            required
                        />
                    </div>

                    <button
                        type="submit"
                        class="btn btn-videotv-red btn-lg w-100 py-2 mb-3"
                        :disabled="authStore.loading"
                    >
                        <span v-if="authStore.loading">
                            <i class="fa-solid fa-circle-notch fa-spin me-2"></i>Conectando...
                        </span>
                        <span v-else>Iniciar sesión</span>
                    </button>

                    <button
                        type="button"
                        class="btn btn-outline-light btn-sm w-100 py-2"
                        @click="fillDemoCredentials"
                    >
                        <i class="fa-solid fa-bolt text-warning me-2"></i>
                        Usar cuenta Admin Demo (admin@videotv.app)
                    </button>
                </form>
            </div>
        </main>

        <footer class="text-center py-3 text-secondary small">
            VideoTV Streaming Engine · Laravel + PostgreSQL 16 + Jellyfin HLS Bridge
        </footer>
    </div>
</template>

<script setup>
import { ref } from 'vue';
import { useRouter } from 'vue-router';
import { useAuthStore } from '@/stores/authStore';
import { DarkSwal } from '@/utils/swal';

const router = useRouter();
const authStore = useAuthStore();

const email = ref('admin@videotv.app');
const password = ref('admin123456');

function fillDemoCredentials() {
    email.value = 'admin@videotv.app';
    password.value = 'admin123456';
    handleLogin();
}

async function handleLogin() {
    try {
        await authStore.login(email.value, password.value);
        router.push('/profiles');
    } catch (error) {
        const msg =
            error.response?.data?.message ||
            'No se pudo iniciar sesión. Verifica tus credenciales.';
        DarkSwal.fire('Error de autenticación', msg, 'error');
    }
}
</script>
