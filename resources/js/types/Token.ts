import {Hero} from "./Hero";

export interface NpcWeapon {
    weapon_id: number;
    custom_name?: string;  // opcjonalna nazwa własna, np. "Kordelas"
}

export interface NpcArmorPiece {
    armor_id: number;
}

export interface NpcSkill {
    skill_id: number;
    specialization?: string;  // np. "Imperium" dla "Wiedza (Imperium)"
    level?: 0 | 10 | 20;      // premia za wykupione poziomy
    // wartość = sheet.characteristics[skill.characteristic] + level
}

export interface NpcTalent {
    talent_id: number;
    specialization?: string;
}

export interface NpcSheet {
    characteristics: Record<string, number | null>;
    weapons: NpcWeapon[];
    armor: NpcArmorPiece[];
    skills: NpcSkill[];
    talents: NpcTalent[];
    notes: string;
}

export interface Token {
    id: number,
    name: string,
    x: number,
    y: number,
    scale: number,
    color: string,
    image: string | null | Blob | File,
    image_url: string,
    hero_id: number | null,
    on_map: boolean,
    sheet: NpcSheet | null,
    current_wounds?: number | null,  // tylko NPC; brak = pełna Żywotność
    hero: Hero,
    created_at: string,
    updated_at: string
}
