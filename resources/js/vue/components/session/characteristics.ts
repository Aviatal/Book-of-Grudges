export const PRIMARY_KEYS = ['WW', 'US', 'K', 'Odp', 'Zr', 'Int', 'SW', 'Ogd'];

export const SECONDARY_KEYS = ['A', 'Żyw', 'S', 'Wt', 'Sz', 'Mag', 'PO', 'PP'];

// S i Wt nie są zapisywane na karcie NPC — wynikają z K i Odp, tak jak na karcie bohatera
export const DERIVED_FROM: Record<string, string> = { S: 'K', Wt: 'Odp' };

export function characteristicValue(characteristics: Record<string, number | null> | undefined, key: string): number | null {
    const source = DERIVED_FROM[key];
    if (!source) return characteristics?.[key] ?? null;

    const base = characteristics?.[source];
    return base != null ? Math.floor(base / 10) : null;
}
