export interface SkillTestResult {
    skill: string;
    characteristic: string;
    characteristic_value: number;
    effective_value: number;
    modifier: number;
    skill_bonus?: number;
    half: boolean;
    roll: number;
    passed: boolean;
    fumble: boolean;
    levels: number;
    // Obecny (null dla cechy) tylko w rzutach, które serwer potrafi powtórzyć punktem szczęścia
    skill_id?: number | null;
    // Powtórka rzutu za punkt szczęścia
    fortune_reroll?: boolean;
    // Tylko udany test WW lub US; `roll` to odwrócony rzut (100 = „00”)
    hit_location?: { roll: number; label: string } | null;
}

export interface DiceRollPayload {
    notation: string;
    count: number;
    sides: number;
    results: number[];
    total: number;
}

export const parseSkillTest = (text: string): SkillTestResult | null => {
    try {
        return JSON.parse(text) as SkillTestResult;
    } catch (e) {
        console.error('Failed to parse skill test message', e);
        return null;
    }
};

export const parseDiceRoll = (text: string): DiceRollPayload | null => {
    try {
        return JSON.parse(text) as DiceRollPayload;
    } catch {
        return null;
    }
};

export interface AttackRollPayload {
    weapon: string;
    is_ranged: boolean;
    bonus: number;
    // Dwie kości przy broni druzgoczącej; `roll` to wyższa z nich
    rolls?: number[];
    roll: number;
    total: number;
}

export const parseAttackRoll = (text: string): AttackRollPayload | null => {
    try {
        return JSON.parse(text) as AttackRollPayload;
    } catch {
        return null;
    }
};

export interface SpellWillTest {
    roll: number;
    willpower: number;
    passed: boolean;
}

export interface SpellCastPayload {
    spell: string;
    casting_number: number;
    // Kości z `counted: false` nie wliczają się do mocy, ale liczą się do manifestacji
    dice: { value: number; counted: boolean; note: string | null }[];
    modifiers: { label: string; value: number }[];
    total: number;
    success: boolean;
    // Same jedynki: test Siły Woli, nieudany = 1 Punkt Obłędu
    misfire: SpellWillTest | null;
    manifestations: {
        label: string;
        roll: number;
        name: string;
        effect: string;
        side_effect: { roll: number; name: string } | null;
    }[];
    damage: {
        strength: number;
        note: string | null;
        hits: {
            rolls: number[];
            fury: SpellWillTest | null;
            bonus: number;
            total: number;
            location: { roll: number; label: string };
        }[];
    } | null;
}

export const parseSpellCast = (text: string): SpellCastPayload | null => {
    try {
        return JSON.parse(text) as SpellCastPayload;
    } catch (e) {
        console.error('Failed to parse spell cast message', e);
        return null;
    }
};

export const parseRoll = (text: string) => {
    const match = text.match(/Zr \((\d+)\) \+ k10 \[(\d+)\] = (\d+)/);
    return match
        ? { zr: match[1], dice: match[2], total: match[3] }
        : { zr: '?', dice: '?', total: '?' };
};

export const formatDate = (isoString: string) => {
    const date = new Date(isoString);

    return new Intl.DateTimeFormat('pl-PL', {
        day: '2-digit',
        month: 'long',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
        second: '2-digit'
    }).format(date);
};

export const pluralizeLevels = (count: number): string => {
    if (count === 1) return 'poziom';
    if (count >= 2 && count <= 4) return 'poziomy';
    return 'poziomów';
};
