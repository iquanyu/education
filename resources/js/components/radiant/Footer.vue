<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { dashboard, login } from '@/routes';
import BrandLogo from './BrandLogo.vue';
import Container from './Container.vue';
import Gradient from './Gradient.vue';
import PlusGrid from './PlusGrid.vue';
import PlusGridItem from './PlusGridItem.vue';
import PlusGridRow from './PlusGridRow.vue';
import RadiantButton from './RadiantButton.vue';
import Subheading from './Subheading.vue';

defineProps<{
    authenticated?: boolean;
}>();
</script>

<template>
    <footer>
        <Gradient class="relative">
            <div class="absolute inset-2 rounded-4xl bg-white/80" />
            <Container>
                <div class="relative pt-20 pb-16 text-center sm:py-24">
                    <hgroup>
                        <Subheading>开始使用</Subheading>
                        <p
                            class="mt-6 text-3xl font-medium tracking-tight text-balance text-gray-950 sm:text-5xl"
                        >
                            账号由机构统一分配
                            <br />
                            登录后即可开展教务工作
                        </p>
                    </hgroup>
                    <p
                        class="mx-auto mt-6 max-w-sm text-sm/6 text-pretty text-gray-500"
                    >
                        系统已关闭公开注册。如需开通管理员、教务或教师账号，请联系本机构系统管理员。
                    </p>
                    <div class="mt-6">
                        <RadiantButton
                            v-if="authenticated"
                            class="w-full sm:w-auto"
                            :href="dashboard.url()"
                        >
                            进入工作台
                        </RadiantButton>
                        <RadiantButton
                            v-else
                            class="w-full sm:w-auto"
                            :href="login.url()"
                        >
                            登录系统
                        </RadiantButton>
                    </div>
                </div>

                <PlusGrid class="relative pb-16">
                    <PlusGridRow>
                        <div
                            class="grid grid-cols-2 gap-y-10 pb-6 lg:grid-cols-6 lg:gap-8"
                        >
                            <div class="col-span-2 flex">
                                <PlusGridItem class="pt-6 lg:pb-6">
                                    <Link href="/">
                                        <BrandLogo />
                                    </Link>
                                </PlusGridItem>
                            </div>
                            <div
                                class="col-span-2 grid grid-cols-2 gap-x-8 gap-y-12 lg:col-span-4 lg:grid-cols-subgrid lg:pt-6"
                            >
                                <div>
                                    <h3
                                        class="text-sm/6 font-medium text-gray-950/50"
                                    >
                                        系统导航
                                    </h3>
                                    <ul class="mt-6 space-y-4 text-sm/6">
                                        <li>
                                            <a
                                                href="#features"
                                                class="font-medium text-gray-950 hover:text-gray-950/75"
                                                >功能介绍</a
                                            >
                                        </li>
                                        <li>
                                            <a
                                                href="#modules"
                                                class="font-medium text-gray-950 hover:text-gray-950/75"
                                                >业务模块</a
                                            >
                                        </li>
                                        <li>
                                            <a
                                                href="#roles"
                                                class="font-medium text-gray-950 hover:text-gray-950/75"
                                                >岗位权限</a
                                            >
                                        </li>
                                        <li>
                                            <a
                                                href="#faq"
                                                class="font-medium text-gray-950 hover:text-gray-950/75"
                                                >常见问题</a
                                            >
                                        </li>
                                    </ul>
                                </div>
                                <div>
                                    <h3
                                        class="text-sm/6 font-medium text-gray-950/50"
                                    >
                                        账号服务
                                    </h3>
                                    <ul class="mt-6 space-y-4 text-sm/6">
                                        <li>
                                            <Link
                                                :href="login.url()"
                                                class="font-medium text-gray-950 hover:text-gray-950/75"
                                            >
                                                员工登录
                                            </Link>
                                        </li>
                                    </ul>
                                </div>
                            </div>
                        </div>
                    </PlusGridRow>
                    <PlusGridRow class="flex justify-between">
                        <div>
                            <PlusGridItem class="py-3">
                                <div class="text-sm/6 text-gray-950">
                                    © {{ new Date().getFullYear() }}
                                    玉见未来 · 课栈
                                </div>
                                <div class="mt-1 text-xs/5 text-gray-950/60">
                                    课栈 · 玉见未来出品
                                    <span class="mx-1.5 text-gray-950/30"
                                        >·</span
                                    >
                                    玉见未来出品，如玉般好用。
                                </div>
                            </PlusGridItem>
                        </div>
                    </PlusGridRow>
                </PlusGrid>
            </Container>
        </Gradient>
    </footer>
</template>
