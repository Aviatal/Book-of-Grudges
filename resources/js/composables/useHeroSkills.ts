import { ref, computed } from 'vue';
import axios from 'axios';

export interface SkillOption {
    key: string;
    id: number;
    name: string;
    type: string;
    characteristic: string;
    characteristic_value: number;
    is_purchased: boolean;
    additional_name: string | null;
    hero_skill_id: number | null;
    skill_bonus: number;
}

export interface WeaponOption {
    id: number;
    name: string;
    is_ranged: boolean;
    attack: number;
    // Kiedy broń działa jak druzgocząca; null, gdy nie ma czego przełączać
    crushing_condition: 'first_round' | 'two_handed' | null;
}

// Backend zwraca tylko cechy podstawowe (drugorzędnych, jak Żywotność czy Szybkość, nie da się
// testować), w kolejności takiej samej jak na karcie postaci (patrz HeroCharacteristicSection.vue).
const CHARACTERISTIC_ORDER = ['WW', 'US', 'K', 'Odp', 'Zr', 'Int', 'SW', 'Ogd'];

export function useHeroSkills() {
    const skills = ref<SkillOption[]>([]);
    const heroCharacteristics = ref<Record<string, number>>({});
    const isLoadingSkills = ref(false);
    const weapons = ref<WeaponOption[]>([]);
    const isLoadingWeapons = ref(false);

    const orderedHeroCharacteristics = computed(() => {
        return Object.entries(heroCharacteristics.value)
            .map(([key, val]) => ({ key, val }))
            .sort((a, b) => {
                const indexA = CHARACTERISTIC_ORDER.indexOf(a.key);
                const indexB = CHARACTERISTIC_ORDER.indexOf(b.key);

                return (indexA === -1 ? CHARACTERISTIC_ORDER.length : indexA) - (indexB === -1 ? CHARACTERISTIC_ORDER.length : indexB);
            });
    });

    const ensureLoaded = async () => {
        if (skills.value.length > 0) return;

        isLoadingSkills.value = true;
        try {
            const { data } = await axios.get<{ characteristics: Record<string, number>; skills: SkillOption[] }>('/session/chat/skills');
            heroCharacteristics.value = data.characteristics ?? {};
            skills.value = data.skills ?? [];
        } catch (e) {
            console.error('Błąd pobierania umiejętności', e);
        } finally {
            isLoadingSkills.value = false;
        }
    };

    // Bez cache — broń i bonusy zmieniają się na karcie w trakcie sesji
    const loadWeapons = async () => {
        isLoadingWeapons.value = true;
        try {
            const { data } = await axios.get<WeaponOption[]>('/session/chat/weapons');
            weapons.value = data;
        } catch (e) {
            console.error('Błąd pobierania broni', e);
        } finally {
            isLoadingWeapons.value = false;
        }
    };

    return {
        weapons,
        isLoadingWeapons,
        loadWeapons,
        skills,
        heroCharacteristics,
        isLoadingSkills,
        orderedHeroCharacteristics,
        ensureLoaded,
    };
}
