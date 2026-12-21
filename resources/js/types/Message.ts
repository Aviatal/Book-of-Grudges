export interface Message {
    id: number,
    user_id: number,
    recipient_id: number | null,
    author_name: string,
    avatar_url?: string | null,
    text: string,
    type: 'chat' | 'roll' | 'skill_test' | 'dice_roll' | 'attack' | 'spell_cast'
    created_at: string
}
