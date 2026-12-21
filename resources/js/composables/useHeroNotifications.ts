import axios from 'axios';
import { useToast } from 'vue-toast-notification';

export interface HeroState {
    current_experience: number;
    all_experience: number;
    fortune_points: number;
}

export interface Wealth {
    goldCrowns: number;
    silverShillings: number;
    brassPennies: number;
}

export interface PurchaseResult {
    item: { item: any; type: string; message?: string };
    wealth: Wealth;
}

type HeroNotification = { id: number } & (
    | { type: 'experience'; payload: { amount: number; note: string } }
    | { type: 'fortune_point'; payload: Record<string, never> }
    | { type: 'purchase'; payload: { price: number; custom_name: string; consumable: boolean } }
);

interface Options {
    onState: (state: HeroState) => void;
    onPurchase?: (result: PurchaseResult, keep: boolean) => void;
}

const formatPrice = (price: number): string => [
    [Math.floor(price / 240), 'złotych koron'],
    [Math.floor((price % 240) / 12), 'srebrnych szylingów'],
    [price % 12, 'miedzianych pensów'],
].filter(([amount]) => Number(amount) > 0).map(([amount, name]) => `${amount} ${name}`).join(', ');

const playSound = (file: string): void => {
    new Audio(`/sounds/${file}`).play().catch((e: unknown) => console.error(e));
};

/**
 * Popupy od MG czekają w bazie, aż gracz je potwierdzi. Zdarzenie z Reverba tylko mówi,
 * że warto zajrzeć do kolejki — po wejściu na stronę i wznowieniu połączenia zaglądamy sami.
 */
export const useHeroNotifications = (heroId: number, options: Options): void => {
    const toast = useToast();
    const url = `karta-postaci/${heroId}/notifications`;
    const queued = new Set<number>();
    let queue: Promise<void> = Promise.resolve();
    // Okno wolno zamknąć tylko przyciskiem — przypadkowy klik obok nie może niczego potwierdzić.
    const locked = { allowOutsideClick: false, allowEscapeKey: false, width: '30em' };

    const show = async (notification: HeroNotification): Promise<void> => {
        if (notification.type === 'purchase') {
            const { price, custom_name, consumable } = notification.payload;
            playSound('notification_alert.mp3');
            const answer = await customSwal.fire({
                ...locked,
                title: `Kupujesz ${custom_name}!`,
                text: `Musisz na to wydać ${formatPrice(price)}`,
                showDenyButton: consumable,
                confirmButtonText: 'Schowaj do ekwipunku',
                denyButtonText: 'Zużyj natychmiast',
            });
            // Inne okno mogło zastąpić to bez odpowiedzi — wtedy zakup wraca do kolejki.
            if (!answer.isConfirmed && !answer.isDenied) {
                queued.delete(notification.id);
                return;
            }
            const { data } = await axios.post<PurchaseResult>(`${url}/${notification.id}/accept`, { keep: answer.isConfirmed });
            if (data.item.message) {
                toast.warning(data.item.message);
            }
            options.onPurchase?.(data, answer.isConfirmed);
            return;
        }

        const isExperience = notification.type === 'experience';
        playSound(isExperience ? 'notification_alert.mp3' : 'fp-added-notification.mp3');
        const answer = await customSwal.fire(isExperience
            ? {
                ...locked,
                title: `Otrzymałeś ${notification.payload.amount} punktów doświadczenia!`,
                text: notification.payload.note,
                confirmButtonText: 'Dlaczego tak mało?!',
            }
            : {
                ...locked,
                title: 'Gratulacje!',
                text: 'Otrzymałeś punkt szczęścia!',
                confirmButtonText: 'Dziękuję, wspaniały Mistrzu Gry!',
            });
        if (!answer.isConfirmed) {
            queued.delete(notification.id);
            return;
        }
        await axios.post(`${url}/${notification.id}/read`);
    };

    const refresh = async (): Promise<void> => {
        const { data } = await axios.get<{ notifications: HeroNotification[]; hero: HeroState }>(url);
        options.onState(data.hero);
        data.notifications.filter(({ id }) => !queued.has(id)).forEach(notification => {
            queued.add(notification.id);
            queue = queue.then(() => show(notification)).catch((error: any) => {
                toast.error(error.response?.data?.message ?? 'Nie udało się obsłużyć powiadomienia');
            });
        });
    };

    const safeRefresh = (): void => {
        refresh().catch((e: unknown) => console.error('Błąd pobierania powiadomień', e));
    };

    window.Echo.private(`hero.${heroId}`)
        .subscribed(safeRefresh)
        .listen('.hero.notification', safeRefresh);
    safeRefresh();
};
