<script setup lang="ts">
import { router, usePage } from "@inertiajs/vue3";
import { nextTick, onMounted, onUnmounted } from "vue";
import { Toaster, toast } from "vue-sonner";

type Flash = {
    success?: string | null;
    error?: string | null;
};

const page = usePage();

let lastSuccess: string | null = null;
let lastError: string | null = null;
let removeSuccessListener: VoidFunction | undefined;

const showFlash = async (flash: Flash | undefined | null) => {
    const success = flash?.success ?? null;
    const error = flash?.error ?? null;

    // Wait for Toaster to be in the DOM (root mount + first paint).
    await nextTick();

    if (success && success !== lastSuccess) {
        toast.success(success);
        lastSuccess = success;
    }

    if (!success) {
        lastSuccess = null;
    }

    if (error && error !== lastError) {
        toast.error(error);
        lastError = error;
    }

    if (!error) {
        lastError = null;
    }
};

onMounted(() => {
    void showFlash(page.props.flash as Flash | undefined);

    removeSuccessListener = router.on("success", (event) => {
        void showFlash(event.detail.page.props.flash as Flash | undefined);
    });
});

onUnmounted(() => {
    removeSuccessListener?.();
});
</script>

<template>
    <Toaster position="top-center" rich-colors close-button />
</template>
