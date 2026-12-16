<script setup lang="ts">
import { nextTick, ref, watch } from 'vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { dialogoDaTela } from '@/lib/confirmar';

/** O diálogo de confirmação (e de "copie o texto") de todas as telas; fica no layout. */
const campo = ref<HTMLInputElement | null>(null);

watch(
    () => dialogoDaTela.aberto,
    async (aberto) => {
        if (aberto && dialogoDaTela.pedido.copiar !== undefined) {
            await nextTick();
            campo.value?.select();
        }
    },
);

function aoMudar(aberto: boolean): void {
    if (!aberto) {
        dialogoDaTela.responder(false);
    }
}
</script>

<template>
    <Dialog :open="dialogoDaTela.aberto" @update:open="aoMudar">
        <DialogContent data-test="dialogo-da-tela">
            <DialogHeader>
                <DialogTitle>{{ dialogoDaTela.pedido.titulo }}</DialogTitle>
                <DialogDescription v-if="dialogoDaTela.pedido.descricao">
                    {{ dialogoDaTela.pedido.descricao }}
                </DialogDescription>
            </DialogHeader>
            <input
                v-if="dialogoDaTela.pedido.copiar !== undefined"
                ref="campo"
                :value="dialogoDaTela.pedido.copiar"
                readonly
                class="w-full rounded-md border bg-muted px-3 py-2 font-mono text-sm"
                data-test="texto-para-copiar"
            />
            <DialogFooter>
                <Button
                    v-if="dialogoDaTela.pedido.copiar === undefined"
                    variant="outline"
                    data-test="confirmar-nao"
                    @click="dialogoDaTela.responder(false)"
                    >Voltar</Button
                >
                <Button
                    :variant="
                        dialogoDaTela.pedido.perigo ? 'destructive' : 'default'
                    "
                    data-test="confirmar-sim"
                    @click="dialogoDaTela.responder(true)"
                    >{{ dialogoDaTela.pedido.confirmar ?? 'Confirmar' }}</Button
                >
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
