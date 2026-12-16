<script setup lang="ts">
defineProps<{ claro?: boolean }>();
</script>

<template>
    <span class="inline-flex items-center gap-2 font-semibold tracking-tight">
        <span
            class="grid size-8 place-items-center rounded-md bg-primary text-sm font-bold text-primary-foreground"
            aria-hidden="true"
            >E</span
        >
        <span
            class="flex flex-col leading-tight"
            :class="claro ? 'text-sidebar-foreground' : 'text-foreground'"
        >
            Ecossistema
            <span class="text-xs font-normal opacity-70">MarkCel</span>
        </span>
    </span>
</template>
