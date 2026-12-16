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

<!--
    Rótulo, campo, ajuda e erro. "content-start": na mesma linha da grade, a ajuda (ou o erro) de
    um campo não empurra o campo do vizinho; todos ficam alinhados pelo rótulo.
-->
<template>
    <div class="grid content-start gap-1.5">
        <Label :for="para">{{ rotulo }}</Label>
        <slot />
        <p v-if="ajuda && !erro" class="text-xs text-muted-foreground">
            {{ ajuda }}
        </p>
        <InputError :message="erro" />
    </div>
</template>
