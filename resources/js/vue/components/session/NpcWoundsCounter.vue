<template>
    <!-- .stop — licznik siedzi w klikalnych/przeciąganych wierszach -->
    <div v-if="wounds" class="wounds-counter" title="Żywotność" @click.stop @mousedown.stop>
        <span class="wounds-icon" :class="{ down: wounds.current <= 0 }">❤</span>
        <button type="button" title="Odejmij 1" :disabled="saving || wounds.current <= 0" @click="setWounds(wounds.current - 1)">−</button>
        <input
            type="number"
            min="0"
            :max="wounds.max"
            :value="wounds.current"
            :disabled="saving"
            :aria-label="`Aktualna żywotność: ${token?.name}`"
            @change="onInput"
        />
        <span class="wounds-max">/ {{ wounds.max }}</span>
        <button type="button" title="Dodaj 1" :disabled="saving || wounds.current >= wounds.max" @click="setWounds(wounds.current + 1)">+</button>
        <span v-if="failed" class="wounds-error" title="Nie udało się zapisać">⚠</span>
    </div>
</template>

<script setup lang="ts">
import { computed, ref } from 'vue';
import axios from 'axios';
import type { Token } from '@/types/Token';
import { npcWounds } from './npcWounds';

const props = defineProps<{ token: Token | undefined }>();

const wounds = computed(() => npcWounds(props.token));
const saving = ref(false);
const failed = ref(false);

const setWounds = async (value: number): Promise<void> => {
    const token = props.token;
    if (saving.value || !token || !wounds.value) return;
    saving.value = true;
    failed.value = false;
    try {
        const { data } = await axios.patch<{ current_wounds: number }>(`/session/tokens/${token.id}/wounds`, {
            current_wounds: Math.max(0, Math.min(wounds.value.max, Math.trunc(value))),
        });
        // Ten sam reaktywny obiekt co na liście stołu — wszystkie liczniki i żeton odświeżają się same
        token.current_wounds = data.current_wounds;
    } catch (e) {
        console.error('Błąd aktualizacji żywotności NPC', e);
        failed.value = true;
    } finally {
        saving.value = false;
    }
};

const onInput = (event: Event): void => {
    const input = event.target as HTMLInputElement;
    if (input.value !== '') void setWounds(Number(input.value));
    // Do czasu odpowiedzi (i po błędzie) pole pokazuje zapisaną wartość
    input.value = String(wounds.value?.current ?? '');
};
</script>

<style scoped>
.wounds-counter { display: flex; align-items: center; gap: 3px; font-size: 0.75rem; cursor: default; }
.wounds-icon { color: #c0392b; }
.wounds-icon.down { color: #706f6c; }
button {
    width: 20px;
    height: 20px;
    line-height: 1;
    background: #2b2a27;
    border: 1px solid #5e4128;
    border-radius: 3px;
    color: #c4a47c;
    cursor: pointer;
}
button:disabled { opacity: 0.35; cursor: default; }
input {
    width: 40px;
    height: 20px;
    text-align: center;
    background: #1f1e1b;
    border: 1px solid #3b3a36;
    border-radius: 3px;
    color: #e4d8b4;
    font-weight: 700;
    appearance: textfield;
}
input::-webkit-inner-spin-button { appearance: none; }
.wounds-max { color: #c4a47c; white-space: nowrap; }
.wounds-error { color: #c47a5a; }
</style>
