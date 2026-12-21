<template>
    <div class="dr">
        <div class="dr-label">Odejmij od obrażeń (Wt + pancerz)</div>
        <div v-if="reduction" class="dr-grid">
            <div v-for="location in reduction.locations" :key="location.name" class="dr-cell">
                <span class="dr-name">{{ location.name }}</span>
                <span class="dr-total">{{ location.total }}</span>
                <span class="dr-parts">{{ reduction.toughness }}+{{ location.armor }}</span>
            </div>
        </div>
        <div v-else class="dr-label">{{ failed ? 'Nie udało się pobrać pancerza' : 'Ładowanie...' }}</div>
    </div>
</template>

<script setup lang="ts">
import { onMounted, onUnmounted, ref } from 'vue';
import axios from 'axios';

interface DamageReduction {
    toughness: number;
    locations: { name: string; armor: number; total: number }[];
}

// Adres redukcji: bohatera gracza albo tokenu NPC
const props = defineProps<{ url: string }>();

const reduction = ref<DamageReduction | null>(null);
const failed = ref(false);

const load = async (): Promise<void> => {
    try {
        const { data } = await axios.get<DamageReduction>(props.url);
        reduction.value = data;
        failed.value = false;
    } catch (e) {
        console.error('Błąd pobierania redukcji obrażeń', e);
        failed.value = true;
    }
};

// Panel pobiera dane przy każdym otwarciu; jeśli jest otwarty, to także po powrocie z karty postaci
onMounted(() => {
    load();
    window.addEventListener('focus', load);
});
onUnmounted(() => window.removeEventListener('focus', load));
</script>

<style scoped>
.dr {
    background: #0d0d0d;
    border-top: 1px solid #333;
    padding: 8px;
}

.dr-label {
    font-size: 11px;
    color: #a08a68;
}

.dr-grid {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 4px;
    margin-top: 4px;
}

.dr-cell {
    display: flex;
    flex-direction: column;
    align-items: center;
    padding-bottom: 3px;
    background: #1f1a13;
    border: 1px solid #3a2d1f;
}

.dr-name {
    align-self: stretch;
    margin-bottom: 2px;
    padding: 3px 0;
    background: #33271a;
    border-bottom: 1px solid #8b5a2b;
    font-size: 12px;
    font-weight: 700;
    letter-spacing: .08em;
    text-align: center;
    text-transform: uppercase;
    color: #e4d8b4;
}

.dr-total {
    font-size: 18px;
    line-height: 1.2;
    color: #d4af37;
    font-variant-numeric: tabular-nums;
}

.dr-parts {
    font-size: 10px;
    color: #a08a68;
}
</style>
