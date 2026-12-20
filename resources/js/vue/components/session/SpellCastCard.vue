<template>
    <div v-if="cast" class="spell-card" :class="cast.success ? 'spell-success' : 'spell-failure'">
        <div class="spell-header">
            <span>✨</span>
            <span class="spell-type">ZAKLĘCIE</span>
            <span class="spell-time">{{ formatDate(message.created_at) }}</span>
        </div>
        <div class="spell-author">{{ message.author_name }} — <strong>{{ cast.spell }}</strong></div>

        <div class="spell-dice">
            <span
                v-for="(die, i) in cast.dice"
                :key="i"
                class="spell-die"
                :class="{ 'spell-die-ignored': !die.counted }"
                :title="die.note ? `${die.note}: nie liczy się do mocy` : undefined"
            >{{ die.value }}</span>
            <span v-for="modifier in cast.modifiers" :key="modifier.label" class="spell-modifier">
                {{ modifier.value > 0 ? '+' : '−' }}{{ Math.abs(modifier.value) }} {{ modifier.label }}
            </span>
        </div>

        <div class="spell-verdict">
            Poziom mocy <strong>{{ cast.total }}</strong> / {{ cast.casting_number }} —
            <strong>{{ cast.success ? '✓ UDANE' : '✗ NIEUDANE' }}</strong>
        </div>

        <div v-if="cast.misfire" class="spell-alert">
            💀 Same jedynki. Test SW {{ cast.misfire.roll }} / {{ cast.misfire.willpower }}:
            {{ cast.misfire.passed ? 'zdany, moc pod kontrolą.' : 'niezdany — 1 Punkt Obłędu.' }}
        </div>

        <div v-for="(manifestation, i) in cast.manifestations" :key="i" class="spell-alert">
            <strong>{{ manifestation.label }}</strong> ({{ manifestation.roll }}): {{ manifestation.name }}. {{ manifestation.effect }}
            <div v-if="manifestation.side_effect">
                Efekt uboczny Dhar ({{ manifestation.side_effect.roll }}): <strong>{{ manifestation.side_effect.name }}</strong>
            </div>
        </div>

        <div v-if="cast.damage" class="spell-damage">
            <div v-if="!cast.damage.hits.length">Obrażenia: <strong>k10 + {{ cast.damage.strength }}</strong> na każdy cel.</div>
            <div v-for="(hit, i) in cast.damage.hits" :key="i">
                💥 <strong>{{ hit.total }}</strong> obrażeń
                ({{ hit.rolls.join(' + ') }} + {{ cast.damage.strength }}<template v-if="hit.bonus"> + {{ hit.bonus }}</template>)
                — {{ hit.location.label }}
                <span v-if="hit.fury" class="spell-fury">
                    Furia Ulryka: SW {{ hit.fury.roll }} / {{ hit.fury.willpower }} {{ hit.fury.passed ? '✓' : '✗' }}
                </span>
            </div>
            <div v-if="cast.damage.note" class="spell-note">{{ cast.damage.note }}</div>
        </div>
    </div>
</template>

<script setup lang="ts">
import { computed } from 'vue';
import type { Message } from '../../../types/Message';
import { formatDate, parseSpellCast } from '../../../utils/chatMessageParsers';

const props = defineProps<{
    message: Message;
}>();

const cast = computed(() => parseSpellCast(props.message.text));
</script>

<style scoped>
.spell-card {
    border: 1px solid #333;
    border-radius: 6px;
    background: #0f0f0f;
    padding: 8px 10px;
    margin: 4px 0;
    font-size: 0.8rem;
    color: #bbb;
}

.spell-success { border-color: #6a4fb3; background: linear-gradient(135deg, #110b1f 0%, #0f0f0f 100%); }
.spell-failure { border-color: #7f1d1d; background: linear-gradient(135deg, #120707 0%, #0f0f0f 100%); }

.spell-header { display: flex; align-items: center; gap: 5px; }
.spell-type { flex: 1; font-size: 0.6rem; font-weight: 800; letter-spacing: 2px; color: #9d91f0; }
.spell-time { font-size: 0.65rem; color: #555; }
.spell-author { color: #aaa; margin: 3px 0 6px; font-style: italic; }

.spell-dice { display: flex; flex-wrap: wrap; align-items: center; gap: 5px; }

.spell-die {
    min-width: 30px;
    text-align: center;
    padding: 4px 6px;
    border: 1px solid #d4af37;
    border-radius: 5px;
    background: #1a1500;
    color: #fff;
    font-size: 1rem;
    font-weight: 800;
}

.spell-die-ignored { opacity: 0.35; border-style: dashed; }
.spell-modifier { color: #9d91f0; font-weight: 700; }
.spell-verdict { margin-top: 6px; }
.spell-success .spell-verdict strong:last-child { color: #4caf50; }
.spell-failure .spell-verdict strong:last-child { color: #f44336; }

.spell-alert {
    margin-top: 6px;
    padding: 5px 7px;
    border: 1px solid #8b3fd1;
    border-radius: 4px;
    background: rgba(139, 63, 209, 0.14);
    color: #d9c4f7;
}

.spell-damage { margin-top: 6px; color: #d4af37; }
.spell-fury, .spell-note { color: #888; font-size: 0.72rem; }
</style>
