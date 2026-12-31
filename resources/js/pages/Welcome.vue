<script setup lang="ts">
import { Head, usePage } from '@inertiajs/vue3';
import { ChevronRight } from '@lucide/vue';
import { computed, onMounted, onUnmounted } from 'vue';
import Container from '@/components/radiant/Container.vue';
import FeatureRow from '@/components/radiant/FeatureRow.vue';
import Footer from '@/components/radiant/Footer.vue';
import Gradient from '@/components/radiant/Gradient.vue';
import Heading from '@/components/radiant/Heading.vue';
import Navbar from '@/components/radiant/Navbar.vue';
import RadiantButton from '@/components/radiant/RadiantButton.vue';
import Screenshot from '@/components/radiant/Screenshot.vue';
import Subheading from '@/components/radiant/Subheading.vue';
import { setMarketingLightLock } from '@/composables/useAppearance';
import { dashboard, login } from '@/routes';

const page = usePage();
const authenticated = computed(() => Boolean(page.props.auth?.user));

/** 落地页始终浅色，避免系统 dark 把字色/描线洗白 */
onMounted(() => {
    setMarketingLightLock(true);
});

onUnmounted(() => {
    setMarketingLightLock(false);
});

const roles = [
    {
        name: '管理员',
        description:
            '负责校区与基础数据配置、全量学员与财务、报表查看及系统账号分配。',
    },
    {
        name: '教务 / 员工',
        description: '日常招生建档、班级报名、收费登记、欠费催缴与通知发送。',
    },
    {
        name: '任课教师',
        description:
            '查看本人任教班级与学员，录入考勤与成绩；需先绑定教师档案。',
    },
];

const steps = [
    {
        title: '建档报名',
        detail: '录入学员信息，分配课程班级，登记家长联系方式。',
    },
    {
        title: '上课考勤',
        detail: '课堂签到自动扣课时，支持请假登记与补课安排。',
    },
    {
        title: '收费对账',
        detail: '登记缴费与优惠，跟进欠费，查看收入报表。',
    },
    {
        title: '成绩反馈',
        detail: '录入考试成绩，通过站内通知同步教务或相关人员。',
    },
];

const faqs = [
    {
        q: '如何开通账号？',
        a: '系统不开放自行注册。请联系本机构管理员创建账号，并设置「管理员 / 教务 / 教师」角色。',
    },
    {
        q: '教师登录后看不到学员怎么办？',
        a: '请确认：① 教师档案已绑定该登录账号；② 学员已加入该教师负责的班级。未绑定档案的教师无法访问教学相关列表。',
    },
    {
        q: '支持手机使用吗？',
        a: '支持。使用手机或平板浏览器即可访问，无需单独安装 App。',
    },
    {
        q: '数据能否追溯？',
        a: '关键写操作会写入操作日志，便于核对招生、收费与考勤等关键变动。',
    },
];
</script>

<template>
    <Head title="课栈 · 让教务更简单">
        <link
            rel="stylesheet"
            href="https://fonts.bunny.net/css?family=noto-sans-sc:400,500,600,700"
        />
        <meta
            name="description"
            content="课栈，玉见未来出品的教务管理 SaaS。覆盖学员档案、班级排课、考勤课次、缴费欠费与成绩通知。"
        />
    </Head>

    <div
        lang="zh-CN"
        class="overflow-hidden bg-white font-display text-gray-950 antialiased"
    >
        <div class="radiant-hero relative min-h-svh">
            <Gradient
                class="absolute inset-2 bottom-0 rounded-4xl ring-1 ring-black/5 ring-inset"
            />
            <Container class="relative">
                <div class="radiant-hero-inner flex min-h-svh flex-col">
                    <Navbar>
                        <template #banner>
                            <a
                                href="#features"
                                class="relative flex min-h-8 items-center gap-0.5 rounded-full bg-white/70 py-1 pr-2 pl-2.5 text-xs/5 font-medium text-[#8B3F33] ring-1 ring-[#C45C4A]/25 transition-colors duration-150 ease-out hover:bg-white/90"
                            >
                                专为培训机构日常教务打造
                                <ChevronRight
                                    class="size-3.5"
                                    :stroke-width="1.5"
                                />
                            </a>
                        </template>
                    </Navbar>

                    <div
                        class="radiant-hero-body flex flex-1 flex-col justify-center py-8 sm:py-10 md:py-12"
                    >
                        <p
                            class="radiant-hero-enter radiant-hero-enter-1 text-sm font-medium tracking-wide text-[#8B3F33]/90"
                        >
                            玉见未来出品
                        </p>
                        <h1
                            class="radiant-hero-enter radiant-hero-enter-2 mt-3 font-display text-4xl/[1.15] font-medium tracking-tight text-balance text-stone-900 sm:mt-4 sm:text-5xl/[1.1] md:text-6xl/[1.08]"
                        >
                            让教务更简单
                        </h1>
                        <p
                            class="radiant-hero-enter radiant-hero-enter-3 mt-5 max-w-xl text-base/7 font-medium text-pretty text-stone-800/75 sm:mt-6 sm:text-lg/8"
                        >
                            从招生建档、班级排课、课堂考勤，到缴费欠费与成绩通知，一套系统支撑机构日常运转。账号由管理员统一分配，岗位权限清晰可控。
                        </p>
                        <div
                            class="radiant-hero-enter radiant-hero-enter-4 mt-8 flex flex-col gap-x-6 gap-y-3 sm:mt-10 sm:flex-row"
                        >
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
                                员工登录
                            </RadiantButton>
                            <RadiantButton
                                class="w-full sm:w-auto"
                                variant="secondary"
                                href="#features"
                            >
                                看看能做什么
                            </RadiantButton>
                        </div>
                        <p
                            class="radiant-hero-enter radiant-hero-enter-5 mt-6 text-sm text-pretty text-stone-600"
                        >
                            适用场景：课外辅导 · 兴趣培训 · 学科提升班
                        </p>
                    </div>
                </div>
            </Container>
        </div>

        <main>
            <div
                id="features"
                class="bg-linear-to-b from-white from-50% to-gray-100 py-24 sm:py-32"
            >
                <Container class="pb-20 sm:pb-24">
                    <Heading as="h2" class="max-w-3xl">
                        工作台一眼看清今日要事
                    </Heading>
                    <p
                        class="mt-4 max-w-2xl text-base/7 text-pretty text-gray-600 sm:text-lg/8"
                    >
                        学员规模、今日课次、本月新增与待缴费，开屏即可掌握；常用操作一键直达。
                    </p>
                    <Screenshot
                        :width="1440"
                        :height="900"
                        src="/radiant/screenshots/app.png"
                        alt="课栈工作台：今日课次、收入概览与快捷操作"
                        class="mt-12 sm:mt-16"
                    />
                </Container>

                <Container id="modules" class="mt-8 sm:mt-12">
                    <Subheading>业务模块</Subheading>
                    <Heading as="h3" class="mt-2 max-w-3xl">
                        招生、上课、收费，环环相扣
                    </Heading>
                    <p
                        class="mt-4 max-w-2xl text-base/7 text-pretty text-gray-600"
                    >
                        按培训机构真实流程设计，减少表格传递与口头确认。
                    </p>

                    <div class="mt-12 flex flex-col gap-16 sm:mt-16 sm:gap-20">
                        <FeatureRow
                            eyebrow="学员档案"
                            title="建档、标签、导入导出"
                            description="记录学校年级、小区、家长电话；支持标签分类与批量导入，续费与转介绍跟进更清楚。"
                            image="/radiant/screenshots/profile.png"
                            image-alt="学员管理列表界面"
                            image-position="top left"
                        />

                        <FeatureRow
                            reverse
                            eyebrow="班级课程"
                            title="排班与任课教师"
                            description="课程、班级、教室统一管理；学员报名进班后，任课教师与课次安排随时可查。"
                            image="/radiant/screenshots/courses.png"
                            image-alt="课程与班级管理界面"
                            image-position="top left"
                        />

                        <FeatureRow
                            eyebrow="考勤课时"
                            title="签到即扣课时"
                            description="课堂签到、请假、补课一次记清，课次自动更新，少对账、少扯皮。"
                            image="/radiant/screenshots/engagement.png"
                            image-alt="教学日历与考勤界面"
                            image-position="top center"
                        />
                    </div>
                </Container>
            </div>

            <div class="mx-2 mt-2 rounded-4xl bg-gray-900 py-24 sm:py-32">
                <Container>
                    <Subheading dark>收费与反馈</Subheading>
                    <Heading as="h3" dark class="mt-2 max-w-3xl">
                        钱账清楚，成绩可查
                    </Heading>
                    <p
                        class="mt-4 max-w-2xl text-base/7 text-pretty text-gray-400"
                    >
                        缴费、优惠、欠费与考试成绩集中管理，方便对内对账、对外沟通。
                    </p>

                    <div class="mt-12 flex flex-col gap-16 sm:mt-16 sm:gap-20">
                        <FeatureRow
                            dark
                            eyebrow="财务管理"
                            title="缴费、优惠与欠费"
                            description="登记每笔缴费，配置优惠规则，跟踪逾期未缴；收入报表按月汇总，老板和教务都能看懂。"
                            image="/radiant/screenshots/financial.png"
                            image-alt="缴费与财务概览界面"
                            image-position="top left"
                        />

                        <FeatureRow
                            dark
                            reverse
                            eyebrow="考试成绩"
                            title="阶段测评有据可查"
                            description="录入入学测、期中期末等成绩，关联学员档案，方便复盘与家长沟通。"
                            image="/radiant/screenshots/exams.png"
                            image-alt="考试成绩录入与查询界面"
                            image-position="top left"
                        />
                    </div>
                </Container>
            </div>

            <section
                id="roles"
                class="border-t border-black/5 bg-white py-24 sm:py-32"
            >
                <Container>
                    <Subheading>岗位权限</Subheading>
                    <Heading as="h2" class="mt-2 max-w-3xl">
                        谁管什么，一眼分明
                    </Heading>
                    <p
                        class="mt-4 max-w-2xl text-base/7 text-pretty text-gray-600"
                    >
                        按机构实际分工授权，降低误操作与信息越权风险。
                    </p>
                    <div class="mt-12 grid grid-cols-1 gap-6 sm:grid-cols-3">
                        <article
                            v-for="role in roles"
                            :key="role.name"
                            class="rounded-2xl bg-gray-50 p-8 ring-1 ring-black/5"
                        >
                            <h3
                                class="text-lg font-semibold tracking-tight text-gray-950"
                            >
                                {{ role.name }}
                            </h3>
                            <p class="mt-3 text-sm/6 text-pretty text-gray-600">
                                {{ role.description }}
                            </p>
                        </article>
                    </div>

                    <div class="mt-20">
                        <Subheading>推荐流程</Subheading>
                        <Heading as="h2" class="mt-2 max-w-3xl">
                            从报名到反馈，四步走完
                        </Heading>
                        <ol
                            class="mt-12 grid grid-cols-1 gap-8 sm:grid-cols-2 lg:grid-cols-4"
                        >
                            <li
                                v-for="(step, index) in steps"
                                :key="step.title"
                            >
                                <p class="text-sm font-semibold text-[#C45C4A]">
                                    第 {{ index + 1 }} 步
                                </p>
                                <h3
                                    class="mt-2 text-base font-semibold text-gray-950"
                                >
                                    {{ step.title }}
                                </h3>
                                <p
                                    class="mt-2 text-sm/6 text-pretty text-gray-600"
                                >
                                    {{ step.detail }}
                                </p>
                            </li>
                        </ol>
                    </div>
                </Container>
            </section>

            <section
                id="faq"
                class="border-t border-black/5 bg-gray-50 py-24 sm:py-32"
            >
                <Container>
                    <div class="lg:grid lg:grid-cols-12 lg:gap-12">
                        <div class="lg:col-span-4">
                            <Subheading>常见问题</Subheading>
                            <Heading as="h2" class="mt-2">
                                上线前先看这些
                            </Heading>
                            <p
                                class="mt-4 text-base/7 text-pretty text-gray-600"
                            >
                                账号与权限是最常遇到的问题，建议管理员提前配置好再分发账号。
                            </p>
                        </div>
                        <dl class="mt-10 space-y-8 lg:col-span-8 lg:mt-0">
                            <div
                                v-for="item in faqs"
                                :key="item.q"
                                class="border-b border-black/5 pb-8 last:border-0"
                            >
                                <dt
                                    class="text-base font-semibold text-gray-950"
                                >
                                    {{ item.q }}
                                </dt>
                                <dd
                                    class="mt-2 text-sm/7 text-pretty text-gray-600"
                                >
                                    {{ item.a }}
                                </dd>
                            </div>
                        </dl>
                    </div>
                </Container>
            </section>
        </main>

        <Footer :authenticated="authenticated" />
    </div>
</template>
