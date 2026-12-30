import { createInertiaApp, router } from '@inertiajs/vue3';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import type { DefineComponent } from 'vue';
import { createApp, Fragment, h } from 'vue';
import { toast } from 'vue-sonner';
import '../css/app.css';
import FlashMessages from '@/components/FlashMessages.vue';
import { initializeTheme } from '@/composables/useAppearance';
import 'vue-sonner/style.css';

const appName = import.meta.env.VITE_APP_NAME || '课栈';

void createInertiaApp({
    title: (title) => (title ? `${title} - ${appName}` : appName),
    resolve: (name) =>
        resolvePageComponent(
            `./pages/${name}.vue`,
            import.meta.glob<DefineComponent>('./pages/**/*.vue'),
        ),
    setup({ el, App, props, plugin }) {
        // FlashMessages stays at the app root so Toaster survives page/layout remounts (N7/N10).
        createApp({
            render: () => h(Fragment, null, [h(FlashMessages), h(App, props)]),
        })
            .use(plugin)
            .mount(el);
    },
    progress: {
        color: '#4B5563',
    },
});

// Inertia `error` = validation errors on a successful visit ({ errors }).
// Field-level UI handles those — do not toast "网络异常".
router.on('invalid', (event) => {
    const status = event.detail.response.status;

    if (status === 401 || status === 419) {
        toast.error('登录已过期，请重新登录');
        window.location.href = '/login';

        return false;
    }

    if (status === 429) {
        toast.error('请求过于频繁，请稍后再试');

        return false;
    }

    toast.error(`请求失败（${status}）`);

    return false;
});

router.on('exception', () => {
    toast.error('网络异常，请稍后重试');

    return false;
});

// This will set light / dark mode on page load...
initializeTheme();
