<script setup lang="ts">
import { cn } from '@/lib/utils';
import Subheading from './Subheading.vue';

withDefaults(
    defineProps<{
        eyebrow: string;
        title: string;
        description: string;
        image: string;
        imageAlt?: string;
        imagePosition?: string;
        /** Desktop: image on the left, copy on the right */
        reverse?: boolean;
        dark?: boolean;
        class?: string;
    }>(),
    {
        imageAlt: '',
        imagePosition: 'top left',
        reverse: false,
        dark: false,
    },
);
</script>

<template>
    <div
        :data-dark="dark ? 'true' : undefined"
        :class="
            cn(
                'grid grid-cols-1 items-center gap-8 lg:grid-cols-2 lg:gap-12 xl:gap-16',
                $props.class,
            )
        "
    >
        <div
            :class="
                cn(
                    'max-w-xl',
                    reverse
                        ? 'lg:order-2 lg:justify-self-start'
                        : 'lg:justify-self-start',
                )
            "
        >
            <Subheading as="h3" :dark="dark">{{ eyebrow }}</Subheading>
            <p
                :class="
                    cn(
                        'mt-2 text-2xl/8 font-medium tracking-tight text-balance sm:text-3xl/9',
                        dark ? 'text-white' : 'text-gray-950',
                    )
                "
            >
                {{ title }}
            </p>
            <p
                :class="
                    cn(
                        'mt-3 text-sm/6 text-pretty sm:text-base/7',
                        dark ? 'text-gray-400' : 'text-gray-600',
                    )
                "
            >
                {{ description }}
            </p>
        </div>

        <div
            :class="
                cn(
                    'relative w-full overflow-hidden rounded-2xl bg-stone-100',
                    'aspect-[16/10] shadow-lg',
                    'outline outline-1 -outline-offset-1',
                    dark
                        ? 'bg-gray-950 shadow-black/40 outline-white/10'
                        : 'outline-black/10',
                    reverse ? 'lg:order-1' : '',
                )
            "
        >
            <img
                :src="image"
                :alt="imageAlt"
                :style="{ objectPosition: imagePosition }"
                class="size-full object-cover transition-transform duration-300 ease-out hover:scale-[1.02]"
                loading="lazy"
                decoding="async"
            />
        </div>
    </div>
</template>
