<template>
    <div class="npc-popup-overlay" @click.self="$emit('close')">
        <div class="npc-popup">
            <div class="popup-header">
                <div class="popup-title">
                    <div
                        class="popup-avatar"
                        :style="token.image_url ? `background-image: url(${token.image_url})` : ''"
                    >
                        <span v-if="!token.image_url">{{ token.name.charAt(0) }}</span>
                    </div>
                    <span>{{ token.name }}</span>
                </div>
                <button class="popup-close" @click="$emit('close')">✕</button>
            </div>

            <div v-if="loading" class="loading-state">
                <i class="mdi mdi-loading mdi-spin"></i> Ładowanie...
            </div>

            <div v-else-if="!sheet" class="no-sheet">
                <i class="mdi mdi-file-question-outline"></i>
                Brak karty postaci dla tego tokenu.
            </div>

            <template v-else>
                <!-- Pancerz, atak i zaklęcia (tylko MG) -->
                <NpcCardActions v-if="canRoll" :token="token" @message="showResult" />

                <!-- Żywotność (tylko MG) -->
                <section v-if="canRoll && npcWounds(token)" class="popup-section">
                    <h4 class="section-title">Żywotność</h4>
                    <NpcWoundsCounter :token="token" />
                </section>

                <!-- Characteristics -->
                <section class="popup-section">
                    <h4 class="section-title">Cechy</h4>
                    <div class="char-grid">
                        <div
                            v-for="key in PRIMARY_KEYS"
                            :key="key"
                            class="char-cell"
                            :class="{
                                empty:    sheet.characteristics[key] == null,
                                rollable: canRoll && sheet.characteristics[key] != null,
                            }"
                            @click="canRoll && sheet.characteristics[key] != null && rollTest(key, key)"
                        >
                            <span class="char-key">{{ key }}</span>
                            <span class="char-val">{{ sheet.characteristics[key] ?? '—' }}</span>
                        </div>
                    </div>

                    <h4 class="section-title section-title--secondary">Cechy drugorzędne</h4>
                    <!-- Cech drugorzędnych nie da się testować, więc nie są klikalne -->
                    <div class="char-grid">
                        <div
                            v-for="key in SECONDARY_KEYS"
                            :key="key"
                            class="char-cell"
                            :class="{ empty: characteristicValue(sheet.characteristics, key) == null }"
                        >
                            <span class="char-key">{{ key }}</span>
                            <span class="char-val">{{ characteristicValue(sheet.characteristics, key) ?? '—' }}</span>
                        </div>
                    </div>
                </section>

                <!-- Weapons -->
                <section v-if="sheet.weapons.length" class="popup-section">
                    <h4 class="section-title">Broń</h4>
                    <table class="popup-table">
                        <thead>
                            <tr>
                                <th>Nazwa</th>
                                <th>Obrażenia</th>
                                <th>Cechy</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="(w, i) in resolvedWeapons" :key="i">
                                <td>
                                    {{ w.name }}
                                    <span v-if="w.baseName" class="base-name">({{ w.baseName }})</span>
                                </td>
                                <td class="damage-cell">
                                    <span class="dmg-formula">{{ w.formula }}</span>
                                    <span class="dmg-value">= {{ w.damage }}</span>
                                </td>
                                <td class="traits-cell">{{ w.traits || '—' }}</td>
                            </tr>
                        </tbody>
                    </table>
                </section>

                <!-- Armor -->
                <section v-if="sheet.armor.length" class="popup-section">
                    <h4 class="section-title">Pancerz</h4>
                    <table class="popup-table">
                        <thead>
                            <tr>
                                <th>Zbroja</th>
                                <th>PP</th>
                                <th>Lokacje</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="(a, i) in resolvedArmors" :key="i">
                                <td>{{ a.label }}</td>
                                <td class="mono">{{ a.armor_points ?? '—' }}</td>
                                <td class="traits-cell">{{ a.locations }}</td>
                            </tr>
                        </tbody>
                    </table>
                </section>

                <!-- Skills -->
                <section v-if="sheet.skills.length || canRoll" class="popup-section">
                    <h4 class="section-title">Umiejętności</h4>
                    <div v-if="sheet.skills.length" class="skills-list">
                        <div
                            v-for="(s, i) in resolvedSkills"
                            :key="i"
                            class="skill-chip"
                            :class="{ rollable: canRoll && !!s.characteristic }"
                            @click="canRoll && s.characteristic && rollTest(s.characteristic, s.name, s.index)"
                        >
                            <span class="skill-name">{{ s.name }}</span>
                            <span v-if="s.characteristic" class="skill-char">{{ s.characteristic }}</span>
                            <span v-if="s.level" class="skill-level">+{{ s.level }}</span>
                            <span v-if="s.value != null" class="skill-value">{{ s.value }}</span>
                        </div>
                    </div>

                    <!-- Test dowolnej umiejętności spoza karty (tylko MG) -->
                    <template v-if="canRoll">
                        <input
                            v-model="skillSearch"
                            type="search"
                            class="skill-search"
                            placeholder="Szukaj innej umiejętności…"
                        />
                        <div class="skills-list other-skills">
                            <div
                                v-for="s in otherSkills"
                                :key="s.id"
                                class="skill-chip"
                                :class="{ rollable: s.value != null }"
                                @click="s.value != null && rollTest(s.characteristic, s.name, null, s.id)"
                            >
                                <span class="skill-name">{{ s.name }}</span>
                                <span class="skill-char">{{ s.characteristic }}</span>
                                <span v-if="s.value != null" class="skill-value">{{ s.value }}</span>
                            </div>
                        </div>
                    </template>
                </section>

                <!-- Talents -->
                <section v-if="resolvedTalents.length" class="popup-section">
                    <h4 class="section-title">Zdolności</h4>
                    <div class="talents-list">
                        <div
                            v-for="(t, i) in resolvedTalents"
                            :key="i"
                            class="talent-item"
                            :class="{ expanded: expandedTalents.has(i), 'no-desc': !t.description }"
                            @click="t.description && toggleTalent(i)"
                        >
                            <div class="talent-header">
                                <span class="talent-name">{{ t.name }}</span>
                                <i v-if="t.description" class="mdi talent-chevron" :class="expandedTalents.has(i) ? 'mdi-chevron-up' : 'mdi-chevron-down'"></i>
                            </div>
                            <div v-if="t.description && expandedTalents.has(i)" class="talent-desc">{{ t.description }}</div>
                        </div>
                    </div>
                </section>

                <!-- Notes -->
                <section v-if="sheet.notes" class="popup-section">
                    <h4 class="section-title">Notatki</h4>
                    <p class="notes-text">{{ sheet.notes }}</p>
                </section>

                <!-- Roll bar (tylko MG) -->
                <section v-if="canRoll" class="popup-section roll-bar">
                    <h4 class="section-title">Test cechy / umiejętności</h4>
                    <div class="roll-controls">
                        <label class="roll-control-label">
                            <span>Modyfikator</span>
                            <span class="modifier-stepper">
                                <button @click="modifier = Math.max(-40, modifier - 10)">−</button>
                                <span class="modifier-val" :class="{ positive: modifier > 0, negative: modifier < 0 }">
                                    {{ modifier > 0 ? '+' : '' }}{{ modifier }}
                                </span>
                                <button @click="modifier = Math.min(40, modifier + 10)">+</button>
                            </span>
                        </label>
                        <label class="half-label">
                            <input type="checkbox" v-model="half" />
                            <span>½ wartości</span>
                        </label>
                    </div>
                    <p class="roll-hint">Kliknij cechę lub umiejętność, by rzucić test</p>
                </section>
            </template>
        </div>
    </div>
</template>

<script setup lang="ts">
import { computed, ref, onMounted } from 'vue';
import axios from 'axios';
import { Token, NpcSheet } from '@/types/Token';
import { loadNpcCatalogs, type DbWeapon, type DbArmor, type DbSkill, type DbTalent } from './npcCatalogCache';
import NpcWoundsCounter from './NpcWoundsCounter.vue';
import NpcCardActions from './NpcCardActions.vue';
import type { Message } from '@/types/Message';
import { npcWounds } from './npcWounds';
import { PRIMARY_KEYS, SECONDARY_KEYS, characteristicValue } from './characteristics';

const props = defineProps<{ token: Token; canRoll?: boolean }>();
const emit = defineEmits<{ (e: 'close'): void; (e: 'message', message: Message): void }>();

// Karta zasłania czat, więc po udanym rzucie się zamyka; przy błędzie zostaje otwarta
const showResult = (message: Message): void => {
    emit('message', message);
    emit('close');
};

const sheet          = computed<NpcSheet | null>(() => props.token.sheet ?? null);
const loading        = ref(true);
const expandedTalents = ref<Set<number>>(new Set());

const toggleTalent = (i: number) => {
    if (expandedTalents.value.has(i)) expandedTalents.value.delete(i);
    else expandedTalents.value.add(i);
};
const modifier  = ref(0);
const half      = ref(false);
const isRolling = ref(false);

const rollTest = async (characteristic: string, label: string, skillIndex: number | null = null, skillId: number | null = null): Promise<void> => {
    if (isRolling.value || !props.canRoll) return;
    isRolling.value = true;
    try {
        const { data } = await axios.post<{ message: Message }>(`/session/tokens/${props.token.id}/roll`, {
            characteristic,
            label,
            modifier: modifier.value,
            half: half.value,
            skill_index: skillIndex,
            skill_id: skillId,
        });
        showResult(data.message);
    } catch (e) {
        console.error('Błąd testu cechy NPC', e);
    } finally {
        isRolling.value = false;
    }
};

// ---- Raw data from DB (broń/pancerz/umiejętności/zdolności — wspólny cache modułowy) ----
const dbWeapons = ref<DbWeapon[]>([]);
const dbArmors  = ref<DbArmor[]>([]);
const dbSkills  = ref<DbSkill[]>([]);
const dbTalents = ref<DbTalent[]>([]);

const sb = computed<number>(() => {
    const k = sheet.value?.characteristics?.['K'];
    return k != null ? Math.floor(k / 10) : 0;
});

// ---- Resolved lists for display ----
const resolvedWeapons = computed(() =>
    (sheet.value?.weapons ?? []).map(w => {
        const db = dbWeapons.value.find(d => d.id === w.weapon_id);
        if (!db) return { name: `Broń #${w.weapon_id}`, baseName: '', formula: '?', damage: '?', traits: '' };

        const traitNames = Array.isArray(db.traits)
            ? db.traits.map((t: any) => t.name).join(', ')
            : Object.values(db.traits ?? {}).map((t: any) => t.name).join(', ');

        const formula = db.add_hero_power
            ? (db.power > 0 ? `SB+${db.power}` : db.power < 0 ? `SB${db.power}` : 'SB')
            : String(db.power);

        const damage = db.add_hero_power ? sb.value + db.power : db.power;

        const name     = w.custom_name?.trim() || db.name;
        const baseName = w.custom_name?.trim() ? db.name : '';

        return { name, baseName, formula, damage, traits: traitNames };
    })
);

const resolvedArmors = computed(() =>
    (sheet.value?.armor ?? []).map(a => {
        const db = dbArmors.value.find(d => d.id === a.armor_id);
        if (!db) return { label: `Pancerz #${a.armor_id}`, armor_points: null, locations: '' };
        const locations = db.locations?.map(l => l.name).join(', ') ?? '';
        return { label: `${db.category} - ${db.name}`, armor_points: db.armor_points, locations };
    })
);

const withSpecialization = (name: string, specialization?: string): string =>
    specialization?.trim() ? `${name} (${specialization.trim()})` : name;

const resolvedSkills = computed(() =>
    (sheet.value?.skills ?? []).map((s, index) => {
        const db = dbSkills.value.find(d => d.id === s.skill_id);
        const char = db?.characteristic ?? '';
        const base  = char ? (sheet.value?.characteristics?.[char] ?? null) : null;
        const level = s.level ?? 0;
        const name  = withSpecialization(db?.name ?? `Umiejętność #${s.skill_id}`, s.specialization);
        return { index, name, characteristic: char, level, value: base != null ? base + level : null };
    })
);

const skillSearch = ref('');

const otherSkills = computed(() => {
    // Umiejętność przypisana tylko ze specjalizacją nadal jest dostępna jako "inna"
    const assigned = new Set((sheet.value?.skills ?? []).filter(s => !s.specialization?.trim()).map(s => s.skill_id));
    const query    = skillSearch.value.trim().toLocaleLowerCase('pl');

    return dbSkills.value
        .filter(s => !assigned.has(s.id) && s.name.toLocaleLowerCase('pl').includes(query))
        .map(s => ({ ...s, value: sheet.value?.characteristics?.[s.characteristic] ?? null }))
        .sort((a, b) => a.name.localeCompare(b.name, 'pl'));
});

const resolvedTalents = computed(() =>
    (sheet.value?.talents ?? []).map(t => {
        const db = dbTalents.value.find(d => d.id === t.talent_id);
        const name = withSpecialization(db?.name ?? `Zdolność #${t.talent_id}`, t.specialization);
        return { name, description: db?.description ?? '' };
    })
);

// ---- Load ----
onMounted(async () => {
    try {
        const catalogs = await loadNpcCatalogs();
        dbWeapons.value = catalogs.weapons;
        dbArmors.value  = catalogs.armors;
        dbSkills.value  = catalogs.skills;
        dbTalents.value = catalogs.talents;
    } catch (e) {
        console.error('Błąd ładowania katalogów broni/pancerzy/umiejętności/zdolności', e);
    } finally {
        loading.value = false;
    }
});
</script>

<style scoped>
.npc-popup-overlay {
    position: fixed;
    inset: 0;
    background: rgba(0, 0, 0, 0.65);
    z-index: 10010;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 1rem;
}

.npc-popup {
    background: #1f1e1b;
    border: 2px solid #8b5a2b;
    border-radius: 2px;
    width: 100%;
    max-width: 560px;
    max-height: 85vh;
    overflow-y: auto;
    box-shadow: 0 8px 32px rgba(0,0,0,0.8);
    font-family: ui-serif, Georgia, 'Times New Roman', serif;
    color: #e4d8b4;
}

.popup-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 0.85rem 1rem;
    border-bottom: 1px solid #5e4128;
    background: #2b2a27;
    position: sticky;
    top: 0;
    z-index: 1;
}

.popup-title {
    display: flex;
    align-items: center;
    gap: 0.6rem;
    font-size: 1.1rem;
    font-weight: bold;
    color: #d4af37;
    text-transform: uppercase;
    letter-spacing: 0.08em;
}

.popup-avatar {
    width: 36px;
    height: 36px;
    border-radius: 50%;
    background-color: #3b3a36;
    background-size: cover;
    background-position: center;
    border: 1px solid #8b5a2b;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 0.9rem;
    font-weight: bold;
    color: #c4a47c;
    flex-shrink: 0;
}

.popup-close {
    background: none;
    border: none;
    color: #8b5a2b;
    font-size: 1.1rem;
    cursor: pointer;
    padding: 0.25rem 0.5rem;
    transition: color 0.2s;
}
.popup-close:hover { color: #e4d8b4; }

.loading-state, .no-sheet {
    padding: 2rem;
    text-align: center;
    color: #706f6c;
    font-size: 0.9rem;
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 0.5rem;
}
.loading-state i, .no-sheet i { font-size: 1.8rem; }

.popup-section {
    padding: 0.85rem 1rem;
    border-bottom: 1px solid #2b2a27;
}
.popup-section:last-child { border-bottom: none; }

.section-title {
    font-size: 0.72rem;
    font-weight: bold;
    text-transform: uppercase;
    letter-spacing: 0.1em;
    color: #8b5a2b;
    margin-bottom: 0.6rem;
}

/* Characteristics */
.char-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(52px, 1fr)); gap: 0.4rem; }
.char-cell {
    background: #2b2a27;
    border: 1px solid #3b3a36;
    border-radius: 2px;
    display: flex;
    flex-direction: column;
    align-items: center;
    padding: 0.3rem 0.2rem;
}
.char-cell.empty { opacity: 0.35; }
.char-key { font-size: 0.65rem; font-weight: bold; color: #8b5a2b; text-transform: uppercase; }
.char-val { font-size: 1rem; font-weight: bold; color: #e4d8b4; line-height: 1.2; }

.section-title--secondary { margin-top: 0.75rem; }

/* Tables */
.popup-table { width: 100%; border-collapse: collapse; font-size: 0.82rem; }
.popup-table th {
    text-align: left;
    color: #8b5a2b;
    font-size: 0.68rem;
    text-transform: uppercase;
    letter-spacing: 0.06em;
    padding: 0.2rem 0.4rem;
    border-bottom: 1px solid #3b3a36;
}
.popup-table td { padding: 0.3rem 0.4rem; border-bottom: 1px solid #2b2a27; }
.popup-table tr:last-child td { border-bottom: none; }
.mono { font-variant-numeric: tabular-nums; }
.traits-cell { color: #c4a47c; font-size: 0.78rem; }
.base-name { color: #706f6c; font-size: 0.75rem; margin-left: 0.25rem; }

.damage-cell { white-space: nowrap; }
.dmg-formula { color: #c4a47c; font-size: 0.8rem; }
.dmg-value { margin-left: 0.4rem; font-weight: bold; color: #d4af37; }

/* Skills */
.skills-list { display: flex; flex-wrap: wrap; gap: 0.4rem; }
.skill-chip {
    background: #2b2a27;
    border: 1px solid #5e4128;
    border-radius: 2px;
    display: flex;
    align-items: center;
    gap: 0.3rem;
    padding: 0.2rem 0.55rem;
}
.skill-name { font-size: 0.8rem; color: #c4a47c; }
.skill-char { font-size: 0.68rem; color: #8b5a2b; font-weight: bold; }
.skill-level { font-size: 0.68rem; color: #7dbf7d; font-weight: bold; }
.skill-value { font-size: 0.82rem; font-weight: bold; color: #d4af37; }

.skill-search {
    width: 100%;
    margin: 0.6rem 0 0.4rem;
    padding: 0.3rem 0.55rem;
    background: #191810;
    border: 1px solid #5e4128;
    border-radius: 2px;
    color: #e4d8b4;
    font-size: 0.8rem;
}
.skill-search:focus { outline: none; border-color: #d4af37; }
.other-skills { max-height: 160px; overflow-y: auto; }

/* Talents */
.talents-list { display: flex; flex-direction: column; gap: 0.3rem; }
.talent-item {
    background: #2b2a27;
    border: 1px solid #5e4128;
    border-radius: 2px;
    overflow: hidden;
    cursor: pointer;
    transition: border-color 0.15s;
}
.talent-item.no-desc { cursor: default; }
.talent-item:not(.no-desc):hover { border-color: #8b5a2b; }
.talent-item.expanded { border-color: #8b5a2b; }
.talent-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 0.35rem 0.6rem;
    gap: 0.5rem;
}
.talent-name { font-size: 0.85rem; font-weight: bold; color: #c4a47c; }
.talent-chevron { font-size: 0.9rem; color: #5e4128; flex-shrink: 0; }
.talent-item.expanded .talent-chevron { color: #8b5a2b; }
.talent-desc {
    font-size: 0.78rem;
    color: #a09070;
    line-height: 1.5;
    padding: 0 0.6rem 0.5rem;
    border-top: 1px solid #3b3a36;
    padding-top: 0.4rem;
}

/* Notes */
.notes-text { font-size: 0.85rem; color: #c4a47c; white-space: pre-wrap; line-height: 1.5; }

/* Rollable — hover state dla klikalnych elementów */
.char-cell.rollable { cursor: pointer; transition: border-color 0.15s, background 0.15s; }
.char-cell.rollable:hover { border-color: #d4af37; background: #3a3820; }
.skill-chip.rollable { cursor: pointer; transition: border-color 0.15s, background 0.15s; }
.skill-chip.rollable:hover { border-color: #d4af37; background: #3a3820; }

/* Roll bar */
.roll-bar { background: #191810; }

.roll-controls {
    display: flex;
    align-items: center;
    gap: 1rem;
    flex-wrap: wrap;
    margin-bottom: 0.4rem;
}

.roll-control-label {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    font-size: 0.78rem;
    color: #8b5a2b;
}

.modifier-stepper {
    display: flex;
    align-items: center;
    gap: 0;
    border: 1px solid #5e4128;
    border-radius: 3px;
    overflow: hidden;
}
.modifier-stepper button {
    background: #2b2a27;
    border: none;
    color: #c4a47c;
    font-size: 1rem;
    width: 24px;
    height: 26px;
    cursor: pointer;
    line-height: 1;
    transition: background 0.1s;
}
.modifier-stepper button:hover { background: #3b3a30; color: #d4af37; }
.modifier-val {
    min-width: 36px;
    text-align: center;
    font-size: 0.82rem;
    font-weight: 700;
    font-variant-numeric: tabular-nums;
    color: #e4d8b4;
    padding: 0 4px;
    background: #1f1e1b;
}
.modifier-val.positive { color: #7dbf7d; }
.modifier-val.negative { color: #c47a5a; }

.half-label {
    display: flex;
    align-items: center;
    gap: 0.35rem;
    font-size: 0.78rem;
    color: #8b5a2b;
    cursor: pointer;
    user-select: none;
}
.half-label input { accent-color: #d4af37; cursor: pointer; }


.roll-hint {
    font-size: 0.68rem;
    color: #5e4128;
    margin: 0;
    font-style: italic;
}
</style>
