import { createRouter, createWebHistory } from 'vue-router';
import LoginView from '@/views/LoginView.vue';
import ProfilesView from '@/views/ProfilesView.vue';
import HomeView from '@/views/HomeView.vue';
import PlayerView from '@/views/PlayerView.vue';

const routes = [
    {
        path: '/',
        redirect: '/profiles',
    },
    {
        path: '/login',
        name: 'login',
        component: LoginView,
    },
    {
        path: '/profiles',
        name: 'profiles',
        component: ProfilesView,
    },
    {
        path: '/browse',
        name: 'browse',
        component: HomeView,
    },
    {
        path: '/watch/:itemId',
        name: 'watch',
        component: PlayerView,
        props: true,
    },
];

const router = createRouter({
    history: createWebHistory(),
    routes,
    scrollBehavior() {
        return { top: 0 };
    },
});

router.beforeEach((to) => {
    const hasToken = !!localStorage.getItem('videotv_token');

    if (to.name !== 'login' && !hasToken && !import.meta.env.DEV) {
        return { name: 'login' };
    }

    if (to.name === 'login' && hasToken) {
        return { name: 'profiles' };
    }

    return true;
});

export default router;
