<template>
    <section class="npc-actions">
        <DamageReductionPanel :url="`/session/tokens/${token.id}/damage-reduction`" />

        <div v-if="error" class="npc-actions-row npc-actions-error">{{ error }}</div>

        <!-- Testy cech i umiejętności rzuca się klikając je na karcie, stąd brak przycisku testu -->
        <RollPicker
            hide-skill-test
            hide-dice
            :skills="actions?.skills ?? []"
            :characteristics="actions?.characteristics ?? []"
            :is-loading-skills="isLoading"
            :weapons="actions?.weapons ?? []"
            :is-loading-weapons="isLoading"
            no-weapons-text="Brak broni na karcie NPC"
            :disabled="isRolling"
            can-test-skills
            :spell-book="actions?.spells.can_cast ? actions.spells : null"
            @roll-skill="rollSkill"
            @roll-attack="rollAttack"
            @roll-spell="rollSpell"
        />

        <div v-if="missingForSpells.length" class="npc-actions-row npc-actions-hint">
            ✨ Brak zaklęć — na karcie potrzeba: {{ missingForSpells.join(', ') }}.
        </div>
    </section>
</template>

<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import axios from 'axios';
import type { Token } from '@/types/Token';
import type { Message } from '@/types/Message';
import type { SkillOption, SpellBook, SpellRollOptions, WeaponOption } from '../../../composables/useHeroSkills';
import RollPicker from './RollPicker.vue';
import DamageReductionPanel from './DamageReductionPanel.vue';

interface NpcActions {
    characteristics: { key: string; val: number }[];
    skills: SkillOption[];
    weapons: WeaponOption[];
    spells: SpellBook | { can_cast: false; missing: string[] };
}

const props = defineProps<{ token: Token }>();

const emit = defineEmits<{
    message: [message: Message];
}>();

const actions = ref<NpcActions | null>(null);
const isLoading = ref(false);
const isRolling = ref(false);
const error = ref<string | null>(null);

const missingForSpells = computed(() => (actions.value && !actions.value.spells.can_cast ? actions.value.spells.missing : []));

const load = async (): Promise<void> => {
    isLoading.value = true;
    try {
        const { data } = await axios.get<NpcActions>(`/session/tokens/${props.token.id}/actions`);
        actions.value = data;
        error.value = null;
    } catch (e) {
        console.error('Błąd pobierania akcji NPC', e);
        error.value = 'Nie udało się pobrać danych z karty NPC';
    } finally {
        isLoading.value = false;
    }
};

const roll = async (action: string, payload: object): Promise<void> => {
    if (isRolling.value) return;
    isRolling.value = true;
    error.value = null;
    try {
        const { data } = await axios.post<{ message: Message }>(`/session/tokens/${props.token.id}/${action}`, payload);
        emit('message', data.message);
    } catch (e) {
        console.error('Błąd rzutu NPC', e);
        error.value = (axios.isAxiosError(e) && e.response?.data?.error) || 'Nie udało się wykonać rzutu';
    } finally {
        isRolling.value = false;
    }
};

const rollSkill = (skillId: number, modifier: number, half: boolean, heroSkillId: number | null) => {
    const skill = actions.value?.skills.find(s => s.id === skillId && s.hero_skill_id === heroSkillId);
    if (!skill) return;

    const specialization = skill.additional_name?.trim();

    return roll('roll', {
        characteristic: skill.characteristic,
        label: specialization ? `${skill.name} (${specialization})` : skill.name,
        modifier,
        half,
        // Dla umiejętności z karty `hero_skill_id` to jej pozycja na karcie NPC
        skill_index: heroSkillId,
        skill_id: skillId,
    });
};

const rollAttack = (weaponId: number, conditionMet: boolean) =>
    roll('roll-attack', { weapon_id: weaponId, condition_met: conditionMet });

const rollSpell = (options: SpellRollOptions) => roll('roll-spell', options);

// Karta może się zmienić w trakcie sesji — także w innej karcie przeglądarki
watch(() => JSON.stringify(props.token.sheet), load, { immediate: true });
onMounted(() => window.addEventListener('focus', load));
onUnmounted(() => window.removeEventListener('focus', load));
</script>

<style scoped>
.npc-actions {
    border-bottom: 1px solid #2b2a27;
    background: #111;
    font-family: system-ui, sans-serif;
}

.npc-actions-row {
    padding: 6px 10px;
    font-size: 0.78rem;
}

.npc-actions-hint { color: #a08a68; }
.npc-actions-error { color: #c47a5a; }
</style>
