<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import { Label } from '@/components/ui/label';

defineProps<{
    rotulo: string;
    para?: string;
    erro?: string;
    ajuda?: string;
}>();
</script>

<template>
    <div class="grid gap-1.5">
        <Label :for="para">{{ rotulo }}</Label>
        <slot />
        <p v-if="ajuda && !erro" class="text-xs text-muted-foreground">
            {{ ajuda }}
        </p>
        <InputError :message="erro" />
    </div>
</template>
