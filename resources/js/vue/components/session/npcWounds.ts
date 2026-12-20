import type { Token } from '@/types/Token';

/** Żywotność tokenu NPC; null = bohater gracza albo karta bez cechy Żyw */
export const npcWounds = (token: Token | undefined): { current: number; max: number } | null => {
    const max = token && !token.hero_id ? token.sheet?.characteristics?.['Żyw'] ?? null : null;
    if (!token || max === null) return null;

    return { current: Math.min(token.current_wounds ?? max, max), max };
};
