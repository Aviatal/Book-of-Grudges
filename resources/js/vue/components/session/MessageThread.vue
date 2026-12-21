<template>
    <div class="chat-messages" ref="containerEl">
        <div
            v-for="(msg, index) in messages"
            :key="msg.id"
            class="chat-row"
            :class="{ 'chat-row-own': msg.user_id === userId, 'chat-row-first': startsGroup(index) }"
        >
            <div class="chat-avatar-slot">
                <template v-if="startsGroup(index)">
                    <img
                        v-if="avatarFor(msg)"
                        :src="avatarFor(msg)"
                        :alt="msg.author_name"
                        class="chat-avatar"
                        @error="brokenAvatars.add(avatarFor(msg)!)"
                    />
                    <span v-else class="chat-avatar chat-avatar-initial" :style="{ background: avatarColor(msg.author_name) }">
                        {{ msg.author_name.charAt(0).toUpperCase() }}
                    </span>
                </template>
            </div>
            <div class="chat-body">
                <div v-if="startsGroup(index)" class="chat-author">{{ msg.author_name }}</div>
                <div v-if="msg.type === 'roll'" class="message-roll-card">
                    <div class="roll-card-header">
                        <span class="roll-card-icon">🎲</span>
                        <span class="roll-card-type">INICJATYWA</span>
                        <span class="roll-card-time">{{ formatDate(msg.created_at) }}</span>
                    </div>
                    <div class="roll-card-breakdown">
                        <div class="roll-die">
                            <span class="roll-die-value">{{ parseRoll(msg.text).zr }}</span>
                            <span class="roll-die-label">Zręczność</span>
                        </div>
                        <span class="roll-op">+</span>
                        <div class="roll-die roll-die-d10">
                            <span class="roll-die-value">{{ parseRoll(msg.text).dice }}</span>
                            <span class="roll-die-label">k10</span>
                        </div>
                        <span class="roll-op">=</span>
                        <div class="roll-die roll-die-total">
                            <span class="roll-die-value">{{ parseRoll(msg.text).total }}</span>
                            <span class="roll-die-label">Wynik</span>
                        </div>
                    </div>
                </div>
                <div
                    v-else-if="msg.type === 'skill_test'"
                    class="message-skill-card"
                    :class="[parseSkillTest(msg.text)?.passed ? 'skill-passed' : 'skill-failed', { 'skill-fumble': parseSkillTest(msg.text)?.fumble }]"
                >
                    <div class="skill-card-header">
                        <span class="skill-card-icon">🎯</span>
                        <span class="skill-card-type">TEST UMIEJĘTNOŚCI</span>
                        <span v-if="parseSkillTest(msg.text)?.fortune_reroll" class="skill-card-luck-badge">🍀 PUNKT SZCZĘŚCIA</span>
                        <span v-if="parseSkillTest(msg.text)?.fumble" class="skill-card-fumble">💀 PECH</span>
                        <span class="skill-card-time">{{ formatDate(msg.created_at) }}</span>
                    </div>
                    <div class="skill-card-name">
                        {{ parseSkillTest(msg.text)?.skill }}
                        <span class="skill-card-char">({{ parseSkillTest(msg.text)?.characteristic }})</span>
                    </div>
                    <div class="skill-card-effective" v-if="parseSkillTest(msg.text)?.half || parseSkillTest(msg.text)?.modifier !== 0 || parseSkillTest(msg.text)?.skill_bonus">
                        <span class="eff-base">{{ parseSkillTest(msg.text)?.characteristic_value }}</span>
                        <span class="eff-op" v-if="parseSkillTest(msg.text)?.half">÷2</span>
                        <span class="eff-op" v-if="parseSkillTest(msg.text)?.skill_bonus">+{{ parseSkillTest(msg.text)?.skill_bonus }}</span>
                        <span class="eff-op" v-if="parseSkillTest(msg.text)?.modifier !== 0">
                            {{ parseSkillTest(msg.text)?.modifier > 0 ? '+' + parseSkillTest(msg.text)?.modifier : parseSkillTest(msg.text)?.modifier }}
                        </span>
                        <span class="eff-sep">=</span>
                        <span class="eff-result">{{ parseSkillTest(msg.text)?.effective_value }}</span>
                    </div>
                    <div class="skill-card-breakdown">
                        <div class="skill-stat">
                            <span class="skill-stat-value">{{ parseSkillTest(msg.text)?.effective_value ?? parseSkillTest(msg.text)?.characteristic_value }}</span>
                            <span class="skill-stat-label">Próg</span>
                        </div>
                        <span class="skill-vs">vs</span>
                        <div class="skill-stat">
                            <span class="skill-stat-value">{{ parseSkillTest(msg.text)?.roll }}</span>
                            <span class="skill-stat-label">k100</span>
                        </div>
                        <div class="skill-verdict" :class="parseSkillTest(msg.text)?.passed ? 'skill-verdict-pass' : 'skill-verdict-fail'">
                            {{ parseSkillTest(msg.text)?.passed ? '✓ ZDANY' : '✗ NIEZDANY' }}
                            <span v-if="(parseSkillTest(msg.text)?.levels ?? 0) >= 1" class="skill-verdict-levels">
                                ({{ parseSkillTest(msg.text)?.passed ? '+' : '-' }}{{ parseSkillTest(msg.text)?.levels }} {{ pluralizeLevels(parseSkillTest(msg.text)?.levels ?? 0) }})
                            </span>
                        </div>
                    </div>
                    <div v-if="parseSkillTest(msg.text)?.hit_location" class="skill-card-hit">
                        🎯 Trafienie: <strong>{{ parseSkillTest(msg.text)?.hit_location?.label }}</strong>
                        ({{ formatD100(parseSkillTest(msg.text)?.hit_location?.roll ?? 0) }})
                    </div>
                    <div v-if="canSpendLuckOn(msg)" class="skill-card-luck">
                        <button
                            class="skill-card-luck-btn"
                            :disabled="(fortunePoints ?? 0) <= 0 || luckBusy"
                            :title="(fortunePoints ?? 0) <= 0 ? 'Nie masz już punktów szczęścia' : 'Wydaj punkt szczęścia i powtórz ten rzut'"
                            @click="emit('spend-luck', msg.id)"
                        >🍀 Wydaj punkt szczęścia i rzuć ponownie</button>
                    </div>
                </div>
                <div v-else-if="msg.type === 'attack'" class="message-roll-card">
                    <div class="roll-card-header">
                        <span class="roll-card-icon">{{ parseAttackRoll(msg.text)?.is_ranged ? '🏹' : '⚔️' }}</span>
                        <span class="roll-card-type">ATAK</span>
                        <span class="roll-card-time">{{ formatDate(msg.created_at) }}</span>
                    </div>
                    <div class="roll-card-weapon">{{ parseAttackRoll(msg.text)?.weapon }}</div>
                    <div class="roll-card-breakdown">
                        <div
                            v-for="(die, i) in attackDice(msg.text)"
                            :key="i"
                            class="roll-die roll-die-d10"
                            :class="{ 'roll-die-dropped': die.dropped }"
                        >
                            <span class="roll-die-value">{{ die.value }}</span>
                            <span class="roll-die-label">k10</span>
                        </div>
                        <span class="roll-op">{{ (parseAttackRoll(msg.text)?.bonus ?? 0) < 0 ? '−' : '+' }}</span>
                        <div class="roll-die">
                            <span class="roll-die-value">{{ Math.abs(parseAttackRoll(msg.text)?.bonus ?? 0) }}</span>
                            <span class="roll-die-label">Broń</span>
                        </div>
                        <span class="roll-op">=</span>
                        <div class="roll-die roll-die-total">
                            <span class="roll-die-value">{{ parseAttackRoll(msg.text)?.total }}</span>
                            <span class="roll-die-label">Wynik</span>
                        </div>
                    </div>
                </div>
                <SpellCastCard v-else-if="msg.type === 'spell_cast'" :message="msg" />
                <div v-else-if="msg.type === 'dice_roll'" class="message-dice-card">
                    <div class="dice-card-header">
                        <span class="dice-card-icon">🎲</span>
                        <span class="dice-card-notation">{{ parseDiceRoll(msg.text)?.notation }}</span>
                        <span class="dice-card-time">{{ formatDate(msg.created_at) }}</span>
                    </div>
                    <div class="dice-card-results">
                        <span
                            v-for="(r, i) in parseDiceRoll(msg.text)?.results ?? []"
                            :key="i"
                            class="dice-card-die"
                        >{{ r }}</span>
                    </div>
                    <div v-if="(parseDiceRoll(msg.text)?.count ?? 0) > 1" class="dice-card-total">
                        = {{ parseDiceRoll(msg.text)?.total }}
                    </div>
                </div>
                <div v-else class="message" :title="formatDate(msg.created_at)">
                    <span class="msg-content">{{ msg.text }}</span>
                    <span class="msg-time">{{ formatTime(msg.created_at) }}</span>
                </div>
            </div>
        </div>
    </div>
</template>

<script setup lang="ts">
import { ref, reactive, computed, watch, nextTick, onMounted } from 'vue';
import axios from 'axios';
import type { Message } from '../../../types/Message';
import SpellCastCard from './SpellCastCard.vue';
import { parseRoll, parseAttackRoll, parseSkillTest, parseDiceRoll, formatDate, pluralizeLevels } from '../../../utils/chatMessageParsers';

const props = defineProps<{
    messages: Message[];
    // Podane tylko tam, gdzie gracz może wydać punkt szczęścia po własnym nieudanym rzucie
    // (czat sesji); bez nich karty rzutów nie pokazują przycisku.
    userId?: number;
    heroId?: number;
    fortunePoints?: number;
    // Trwa już wydawanie punktu — blokuje podwójne kliknięcie
    luckBusy?: boolean;
}>();

const emit = defineEmits<{
    'spend-luck': [messageId: number];
}>();

// Przy 2k10 liczy się wyższa kość — drugą pokazujemy wyszarzoną (przy remisie dokładnie jedną)
const attackDice = (text: string): { value: number; dropped: boolean }[] => {
    const attack = parseAttackRoll(text);
    if (!attack) return [];
    const rolls = attack.rolls ?? [attack.roll];
    const kept = rolls.indexOf(attack.roll);
    return rolls.map((value, i) => ({ value, dropped: i !== kept }));
};

// Zapis k100 jak przy pancerzu: 5 → „05”, 100 → „00”
const formatD100 = (value: number): string => String(value % 100).padStart(2, '0');

// Punkt szczęścia ma sens tylko po ostatnim rzucie bohatera — starsze rzuty już „się wydarzyły".
const lastOwnSkillTestId = computed(() => {
    if (!props.heroId) return null;
    const own = props.messages.filter(m => m.type === 'skill_test' && m.user_id === props.userId);
    return own.length ? own[own.length - 1].id : null;
});

const canSpendLuckOn = (msg: Message): boolean => {
    if (msg.id !== lastOwnSkillTestId.value) return false;
    const result = parseSkillTest(msg.text);
    // Klucz skill_id ma tylko rzut, który serwer umie powtórzyć (patrz SkillTestResult)
    // Powtórka za punkt szczęścia jest ostateczna — nie da się jej przerzucić kolejnym punktem
    return !!result && 'skill_id' in result && !result.fortune_reroll && (!result.passed || result.fumble);
};

// Kolejne wiadomości tej samej osoby sklejamy w jedną grupę (jedno zdjęcie i podpis);
// po dłuższej przerwie zaczynamy nową.
const GROUP_GAP_MS = 5 * 60 * 1000;

const startsGroup = (index: number): boolean => {
    const msg = props.messages[index];
    const previous = props.messages[index - 1];
    return !previous
        || previous.user_id !== msg.user_id
        || previous.author_name !== msg.author_name
        || Date.parse(msg.created_at) - Date.parse(previous.created_at) > GROUP_GAP_MS;
};

// W dymku wystarczy godzina — pełna data jest w podpowiedzi
const formatTime = (isoString: string): string =>
    new Date(isoString).toLocaleTimeString('pl-PL', { hour: '2-digit', minute: '2-digit' });

// Zdjęcia z tokenów bohaterów: user_id => adres. Rzut tokenem niesie własne zdjęcie (avatar_url).
// Brak obu (MG, gracz bez tokenu) = inicjał.
const avatars = ref<Record<number, string>>({});
const brokenAvatars = reactive(new Set<string>());

const avatarFor = (msg: Message): string | undefined => {
    const url = msg.avatar_url ?? avatars.value[msg.user_id];
    return url && !brokenAvatars.has(url) ? url : undefined;
};

const avatarColor = (name: string): string => {
    const hue = [...name].reduce((sum, char) => sum + char.charCodeAt(0) * 31, 0) % 360;
    return `hsl(${hue}, 40%, 32%)`;
};

onMounted(async () => {
    try {
        const { data } = await axios.get<Record<number, string>>('/session/chat/avatars');
        avatars.value = data;
    } catch {
        // Zdjęcia to tylko ozdoba — bez nich czat działa dalej z inicjałami
    }
});

const containerEl = ref<HTMLElement | null>(null);

// Przewiń na dół przy każdym doklejeniu wiadomości — zarówno po wysłaniu własnej, jak i po
// odebraniu cudzej przez WebSocket (rodzic tylko dopisuje do tablicy `messages`, nie musi
// osobno wołać scrolla).
watch(() => props.messages.length, async () => {
    await nextTick();
    if (containerEl.value) {
        containerEl.value.scrollTop = containerEl.value.scrollHeight;
    }
});
</script>

<style scoped>
.chat-messages {
    flex: 1 1 0;
    /* Gwarantuje, że otwarty picker (testy / kości) nie zgniecie wiadomości do zera */
    min-height: 110px;
    overflow-y: auto;
    padding: 10px;
    display: flex;
    flex-direction: column;
    gap: 3px;
}

/* ── Układ komunikatora: zdjęcie + kolumna wiadomości, własne po prawej ── */
.chat-row {
    display: flex;
    align-items: flex-start;
    gap: 8px;
}

.chat-row-first:not(:first-child) { margin-top: 9px; }

.chat-row-own { flex-direction: row-reverse; }

.chat-avatar-slot {
    width: 32px;
    flex-shrink: 0;
}

.chat-avatar {
    display: flex;
    align-items: center;
    justify-content: center;
    width: 32px;
    height: 32px;
    border-radius: 50%;
    object-fit: cover;
    border: 1px solid #5e4128;
}

.chat-avatar-initial {
    color: #fff;
    font-size: 0.9rem;
    font-weight: 700;
}

.chat-body {
    flex: 1;
    min-width: 0;
    display: flex;
    flex-direction: column;
    align-items: flex-start;
}

.chat-row-own .chat-body { align-items: flex-end; }

.chat-author {
    font-size: 0.72rem;
    font-weight: 700;
    color: #cbbf9a;
    margin-bottom: 2px;
}

/* Karty rzutów zajmują całą szerokość kolumny, dymki tekstowe tylko tyle, ile potrzebują */
.chat-body > :not(.chat-author):not(.message) { align-self: stretch; }

.message {
    max-width: 90%;
    background: #1e1e1e;
    border: 1px solid #333;
    border-radius: 10px;
    padding: 5px 9px;
    font-size: 0.95rem;
    line-height: 1.25;
}

.chat-row-own .message {
    background: #2c1e0c;
    border-color: #5e4128;
}

.msg-content { color: #ccc; word-break: break-word; }
.msg-time { font-size: 0.65rem; color: #666; float: right; margin: 5px 0 0 8px; }

/* Roll card */
.message-roll-card {
    border: 1px solid #d4af37;
    border-radius: 6px;
    background: linear-gradient(135deg, #1a1500 0%, #0f0f0f 100%);
    padding: 8px 10px;
    margin: 4px 0;
    box-shadow: 0 0 12px rgba(212, 175, 55, 0.15), inset 0 0 20px rgba(0,0,0,0.4);
}

.roll-card-header {
    display: flex;
    align-items: center;
    gap: 6px;
    margin-bottom: 4px;
}

.roll-card-icon { font-size: 1rem; }

.roll-card-type {
    font-size: 0.65rem;
    font-weight: 800;
    letter-spacing: 2px;
    color: #d4af37;
    text-transform: uppercase;
    flex: 1;
}

.roll-card-time {
    font-size: 0.65rem;
    color: #555;
}

.roll-card-weapon {
    font-size: 0.8rem;
    color: #aaa;
    margin-bottom: 8px;
    font-style: italic;
}

.roll-card-breakdown {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
}

.roll-op {
    color: #888;
    font-size: 1.1rem;
    font-weight: bold;
}

.roll-die {
    display: flex;
    flex-direction: column;
    align-items: center;
    background: #1e1e1e;
    border: 1px solid #444;
    border-radius: 5px;
    padding: 4px 10px;
    min-width: 48px;
}

.roll-die-d10 {
    border-color: #d4af37;
    background: #1a1500;
}

.roll-die-dropped {
    opacity: 0.35;
}

.roll-die-total {
    border: 2px solid #d4af37;
    background: #d4af37;
    box-shadow: 0 0 10px rgba(212, 175, 55, 0.5);
    min-width: 54px;
}

.roll-die-value {
    font-size: 1.3rem;
    font-weight: 800;
    color: #fff;
    line-height: 1;
}

.roll-die-total .roll-die-value {
    color: #1a1a1a;
    font-size: 1.5rem;
}

.roll-die-label {
    font-size: 0.55rem;
    color: #666;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    margin-top: 2px;
}

.roll-die-total .roll-die-label { color: #5a4a00; }

/* Skill test card */
.message-skill-card {
    border-radius: 6px;
    padding: 8px 10px;
    margin: 4px 0;
    border: 1px solid #333;
    background: #0f0f0f;
}

.skill-passed { border-color: #2e7d32; background: linear-gradient(135deg, #071209 0%, #0f0f0f 100%); }
.skill-failed  { border-color: #7f1d1d; background: linear-gradient(135deg, #120707 0%, #0f0f0f 100%); }

/* Pech (rzut 97-100) — wyraźnie widoczne niezależnie od tego, czy test formalnie wyszedł */
.skill-fumble {
    border-color: #8b3fd1;
    box-shadow: 0 0 10px rgba(139, 63, 209, 0.35);
}

.skill-card-fumble {
    font-size: 0.62rem;
    font-weight: 800;
    letter-spacing: 1px;
    color: #c9a6f5;
    background: rgba(139, 63, 209, 0.18);
    border: 1px solid #8b3fd1;
    border-radius: 4px;
    padding: 1px 6px;
    text-shadow: 0 0 6px rgba(139, 63, 209, 0.6);
}

.skill-card-header {
    display: flex;
    align-items: center;
    gap: 5px;
    margin-bottom: 3px;
}

.skill-card-icon { font-size: 0.9rem; }

.skill-card-type {
    font-size: 0.6rem;
    font-weight: 800;
    letter-spacing: 2px;
    color: #888;
    text-transform: uppercase;
    flex: 1;
}

.skill-card-time { font-size: 0.65rem; color: #555; }

.skill-card-name {
    font-size: 0.9rem;
    font-weight: 700;
    color: #ddd;
    margin-bottom: 7px;
}

.skill-card-char { font-size: 0.75rem; color: #666; font-weight: normal; }

.skill-card-effective {
    display: flex;
    align-items: center;
    gap: 5px;
    font-size: 0.78rem;
    margin-bottom: 6px;
    color: #888;
}

.eff-base { color: #aaa; font-weight: 700; }
.eff-op { color: #9d91f0; font-weight: 700; }
.eff-sep { color: #555; }
.eff-result { color: #d4af37; font-weight: 800; font-size: 0.88rem; }

.skill-card-breakdown {
    display: flex;
    align-items: center;
    gap: 8px;
}

.skill-stat {
    display: flex;
    flex-direction: column;
    align-items: center;
    background: #1a1a1a;
    border: 1px solid #333;
    border-radius: 5px;
    padding: 4px 10px;
    min-width: 44px;
}

.skill-stat-value {
    font-size: 1.2rem;
    font-weight: 800;
    color: #fff;
    line-height: 1;
}

.skill-stat-label {
    font-size: 0.55rem;
    color: #555;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    margin-top: 1px;
}

.skill-vs { color: #555; font-size: 0.8rem; font-weight: bold; }

.skill-verdict {
    flex: 1;
    text-align: right;
    font-size: 0.9rem;
    font-weight: 800;
    letter-spacing: 1px;
}

.skill-verdict-pass { color: #4caf50; text-shadow: 0 0 8px rgba(76, 175, 80, 0.4); }
.skill-verdict-fail { color: #f44336; text-shadow: 0 0 8px rgba(244, 67, 54, 0.4); }

.skill-card-hit {
    margin-top: 6px;
    text-align: center;
    font-size: 0.8rem;
    color: #d4af37;
}

.skill-card-luck {
    display: flex;
    justify-content: flex-end;
    margin-top: 6px;
}

.skill-card-luck-btn {
    font-size: 0.7rem;
    font-weight: 600;
    letter-spacing: 0.5px;
    color: #d4af37;
    background: rgba(30, 30, 30, 0.8);
    border: 1px solid #d4af37;
    border-radius: 4px;
    padding: 4px 8px;
    cursor: pointer;
}

.skill-card-luck-btn:hover:not(:disabled) {
    background: #d4af37;
    color: #1a1a1a;
}

.skill-card-luck-btn:disabled {
    border-color: #555;
    color: #777;
    background: #222;
    cursor: not-allowed;
}

.skill-card-luck-badge {
    font-size: 0.62rem;
    font-weight: 800;
    letter-spacing: 1px;
    color: #d4af37;
    background: rgba(212, 175, 55, 0.12);
    border: 1px solid #d4af37;
    border-radius: 4px;
    padding: 1px 6px;
}

.skill-verdict-levels {
    display: block;
    font-size: 0.65rem;
    font-weight: 700;
    letter-spacing: 0.4px;
    opacity: 0.85;
    text-shadow: none;
}

/* ── Karta wiadomości dice_roll ── */
.message-dice-card {
    background: linear-gradient(135deg, #0f0f1a 0%, #141428 100%);
    border: 1px solid #2a2a5a;
    border-radius: 6px;
    margin: 4px 0;
    padding: 8px 10px;
}

.dice-card-header {
    display: flex;
    align-items: center;
    gap: 6px;
    margin-bottom: 3px;
}

.dice-card-icon { font-size: 0.9rem; }

.dice-card-notation {
    font-size: 0.7rem;
    font-weight: 800;
    letter-spacing: 0.1em;
    text-transform: uppercase;
    color: #7b68ee;
    flex: 1;
}

.dice-card-time {
    font-size: 0.65rem;
    color: #555;
}

.dice-card-results {
    display: flex;
    flex-wrap: wrap;
    gap: 5px;
}

.dice-card-die {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 32px;
    height: 32px;
    background: #1a1a3a;
    border: 1px solid #4a4a8a;
    border-radius: 5px;
    font-size: 1rem;
    font-weight: 700;
    color: #a0a0ff;
    font-variant-numeric: tabular-nums;
}

.dice-card-total {
    margin-top: 5px;
    font-size: 0.9rem;
    font-weight: 700;
    color: #d4af37;
    text-align: right;
}
</style>
