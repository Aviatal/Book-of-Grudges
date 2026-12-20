<template>
    <div class="spell-picker">
        <div class="spell-row">
            <span class="spell-label">Kości k10</span>
            <button
                v-for="n in book.magic"
                :key="n"
                type="button"
                class="spell-toggle spell-toggle-narrow"
                :class="{ active: diceCount === n }"
                @click="diceCount = n"
            >{{ n }}</button>
        </div>

        <div class="spell-row">
            <button type="button" class="spell-toggle" :disabled="disabled" @click="emit('channel', book.channelling.skill_id, book.channelling.hero_skill_id)">
                🎯 Rzuć na splatanie
            </button>
            <button type="button" class="spell-toggle" :class="{ active: channelled }" @click="channelled = !channelled">
                Splatanie udane (+{{ book.magic }})
            </button>
        </div>

        <div class="spell-row">
            <button v-if="book.has_shield" type="button" class="spell-toggle" :class="{ active: useShield }" @click="useShield = !useShield">
                Tarcza w użyciu
            </button>
            <button v-if="book.has_dhar" type="button" class="spell-toggle" :class="{ active: useDhar }" @click="useDhar = !useDhar">
                Dhar (+1 kość)
            </button>
            <span v-if="penalty" class="spell-penalty">Zbroja: −{{ penalty }}</span>
        </div>

        <div class="spell-row">
            <span class="spell-label">Wiatry Magii (na kość)</span>
            <button
                v-for="mod in [-3, -2, -1, 0, 1, 2, 3]"
                :key="mod"
                type="button"
                class="spell-toggle spell-toggle-narrow"
                :class="{ active: wind === mod }"
                @click="wind = mod"
            >{{ mod > 0 ? '+' + mod : mod }}</button>
        </div>

        <template v-for="group in groups" :key="group.label">
            <div class="spell-group">{{ group.label }}</div>
            <div v-for="spell in group.spells" :key="spell.id" class="spell-row spell-entry">
                <button type="button" class="spell-cast" :disabled="disabled" @click="cast(spell)">
                    <span class="spell-name">{{ spell.name }}</span>
                    <span class="spell-meta">{{ spell.casting_duration }} · PM {{ spell.casting_number }}</span>
                </button>
                <button
                    v-if="spell.ingredient_bonus"
                    type="button"
                    class="spell-toggle"
                    :class="{ active: ingredients.has(spell.id) }"
                    :title="spell.ingredient"
                    @click="toggleIngredient(spell.id)"
                >Składnik +{{ spell.ingredient_bonus }}</button>
            </div>
        </template>
    </div>
</template>

<script setup lang="ts">
import { computed, ref } from 'vue';
import type { SpellBook, SpellOption, SpellRollOptions } from '../../../composables/useHeroSkills';

const props = defineProps<{
    book: SpellBook;
    disabled?: boolean;
}>();

const emit = defineEmits<{
    cast: [options: SpellRollOptions];
    channel: [skillId: number, heroSkillId: number];
}>();

const diceCount = ref<number>(props.book.magic);
const channelled = ref<boolean>(false);
const useShield = ref<boolean>(props.book.has_shield);
const useDhar = ref<boolean>(false);
const wind = ref<number>(0);
const ingredients = ref<Set<number>>(new Set());

const penalty = computed(() => props.book.armor_penalty + (useShield.value ? props.book.shield_penalty : 0));

const groups = computed(() => {
    const byLabel = new Map<string, SpellOption[]>();
    for (const spell of props.book.spells) {
        const label = [spell.type, spell.specialization].filter(Boolean).join(' · ');
        byLabel.set(label, [...(byLabel.get(label) ?? []), spell]);
    }

    return [...byLabel].map(([label, spells]) => ({ label, spells }));
});

const toggleIngredient = (spellId: number) => {
    if (!ingredients.value.delete(spellId)) {
        ingredients.value.add(spellId);
    }
};

const cast = (spell: SpellOption) => {
    emit('cast', {
        spell_id: spell.id,
        dice: diceCount.value,
        channelled: channelled.value,
        ingredient: ingredients.value.has(spell.id),
        shield: useShield.value,
        dhar: useDhar.value,
        wind: wind.value,
    });
};
</script>

<style scoped>
.spell-picker {
    background: #0d0d0d;
    border-top: 1px solid #333;
    padding: 7px;
    display: flex;
    flex-direction: column;
    gap: 5px;
    max-height: min(45vh, 460px);
    overflow-y: auto;
}

.spell-picker > * { flex-shrink: 0; }

.spell-row {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 4px;
}

.spell-entry { flex-wrap: nowrap; }

.spell-label,
.spell-group {
    font-size: 0.6rem;
    font-weight: 800;
    letter-spacing: 0.12em;
    text-transform: uppercase;
    color: #8b5a2b;
}

.spell-label { margin-right: 4px; }
.spell-group { padding-top: 4px; }

.spell-toggle {
    background: #141414;
    border: 1px solid #2a2a2a;
    color: #888;
    padding: 4px 10px;
    border-radius: 4px;
    cursor: pointer;
    font-size: 0.78rem;
    white-space: nowrap;
}

.spell-toggle-narrow { min-width: 30px; padding: 3px 6px; }
.spell-toggle:hover:not(:disabled) { border-color: #555; color: #ccc; }
.spell-toggle.active { border-color: #d4af37; background: #1a1500; color: #d4af37; }

.spell-penalty { font-size: 0.75rem; color: #c0392b; }

.spell-cast {
    flex: 1;
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 6px;
    background: #16130a;
    border: 1px solid rgba(212, 175, 55, 0.4);
    color: #e8d68a;
    padding: 8px 10px;
    border-radius: 4px;
    cursor: pointer;
    font-size: 0.85rem;
    text-align: left;
}

.spell-cast:hover:not(:disabled) { background: #201c0e; border-color: #d4af37; }
.spell-cast:disabled, .spell-toggle:disabled { opacity: 0.5; cursor: not-allowed; }

.spell-meta {
    font-size: 0.7rem;
    color: #a08030;
    font-family: monospace;
    white-space: nowrap;
}
</style>
