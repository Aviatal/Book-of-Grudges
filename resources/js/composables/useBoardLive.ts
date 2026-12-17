import type { Ref } from 'vue';
import type { Token } from '../types/Token';
import type { DrawingData, DrawingLayerId } from '../types/DrawingData';
import { eraseFromDrawing } from '../utils/eraser';
import { createThrottle } from '../utils/throttle';

/**
 * Podgląd na żywo tego, co dzieje się na mapie, ZANIM trafi do bazy: przeciąganie i skalowanie,
 * rysowanie, gumka. Komunikaty idą jako "whisper" — prosto przez Reverb do pozostałych klientów,
 * bez udziału PHP. Stan końcowy nadal przychodzi zwykłymi zdarzeniami z serwera.
 */

type TokenPatch = { id: number; x: number; y: number; scale?: number };
type DrawingPatch = { id: number; x: number; y: number; scaleX?: number; scaleY?: number; rotation?: number };
type Point = { x: number; y: number };

type LiveMessage =
    | { kind: 'tokens'; tokens: TokenPatch[] }
    | { kind: 'drawings'; drawings: DrawingPatch[] }
    // Kreska idzie przyrostowo (same nowe punkty), prostokąt i mgła w całości
    | { kind: 'shape'; shape: DrawingData; from: number }
    | { kind: 'shape-done'; id: number }
    | { kind: 'erase'; segments: [Point, Point][]; radius: number; layers: DrawingLayerId[] }
    | { kind: 'erase-done'; failed: boolean };

const EVENT = 'board-live';
// Reverb odrzuca komunikaty powyżej 10 000 bajtów, więc długie listy tniemy na porcje
const CHUNK = 40;
// Przedział id dla tymczasowych podglądów. Dodatni i duży, bo mgła sortuje się po id,
// a świeży kształt musi leżeć na wierzchu.
const PREVIEW_ID_BASE = 4_000_000_000_000_000;
// Podgląd bez dalszych wiadomości przez tyle czasu uznajemy za porzucony (np. MG zamknął kartę)
export const PREVIEW_TTL_MS = 30_000;

/** Kształt istniejący tylko u nas: ujemne id (kawałek po gumce) albo tymczasowe z Date.now(). */
export const isUnsavedId = (id: number): boolean => id < 0 || (id >= 1_000_000_000_000 && id < PREVIEW_ID_BASE);

const chunk = <T>(items: T[], size: number): T[][] =>
    Array.from({ length: Math.ceil(items.length / size) }, (_, i) => items.slice(i * size, (i + 1) * size));

export const useBoardLive = (options: {
    channelName: string;
    // Osobny kanał warstwy MG; null u graczy, którzy nie mają do niego dostępu
    gmChannelName: string | null;
    tokens: Ref<Token[]>;
    drawings: Ref<DrawingData[]>;
    reloadDrawings: () => Promise<void>;
}) => {
    const { channelName, gmChannelName, tokens, drawings, reloadDrawings } = options;
    const send = (message: LiveMessage, layer: DrawingLayerId = 'map'): void => {
        // Warstwa MG nigdy nie wychodzi na kanał, którego słuchają gracze
        const target = layer === 'gm' ? gmChannelName : channelName;
        if (target) window.Echo.private(target).whisper(EVENT, message);
    };

    // ── Nadawanie ────────────────────────────────────────────────────────────
    // Trzymamy funkcje, nie wartości — stan czytamy dopiero w chwili wysyłki
    const pendingTokens = new Map<number, () => TokenPatch>();
    const pendingDrawings = new Map<number, { layer: DrawingLayerId; read: () => DrawingPatch }>();
    let pendingShape: DrawingData | null = null;
    let sentPoints = 0;
    let sharedShapeId = 0;
    let pendingSegments: [Point, Point][] = [];
    let eraseOptions: { radius: number; layers: DrawingLayerId[] } = { radius: 0, layers: [] };

    const sendPending = (): void => {
        chunk([...pendingTokens.values()].map(read => read()), CHUNK)
            .forEach(part => send({ kind: 'tokens', tokens: part }));
        pendingTokens.clear();

        (['map', 'gm'] as const).forEach(layer => {
            const patches = [...pendingDrawings.values()].filter(p => p.layer === layer).map(p => p.read());
            chunk(patches, CHUNK).forEach(part => send({ kind: 'drawings', drawings: part }, layer));
        });
        pendingDrawings.clear();

        if (pendingShape) {
            const shape = pendingShape;
            if (shape.type === 'pen') {
                chunk(shape.points.slice(sentPoints), CHUNK * 4).forEach(points => {
                    send({ kind: 'shape', shape: { ...shape, points }, from: sentPoints }, shape.layer);
                    sentPoints += points.length;
                });
            } else {
                send({ kind: 'shape', shape: { ...shape }, from: 0 }, shape.layer);
            }
            pendingShape = null;
        }

        (['map', 'gm'] as const)
            .filter(layer => eraseOptions.layers.includes(layer))
            .forEach(layer => chunk(pendingSegments, CHUNK).forEach(segments => {
                send({ kind: 'erase', segments, radius: eraseOptions.radius, layers: [layer] }, layer);
            }));
        pendingSegments = [];
    };

    const throttle = createThrottle(sendPending);

    const shareToken = (id: number, read: () => TokenPatch): void => {
        pendingTokens.set(id, read);
        throttle.schedule();
    };

    const shareDrawing = (drawing: DrawingData, read: () => DrawingPatch): void => {
        pendingDrawings.set(drawing.id, { layer: drawing.layer, read });
        throttle.schedule();
    };

    const shareShape = (shape: DrawingData): void => {
        if (shape.id !== sharedShapeId) {
            sharedShapeId = shape.id;
            sentPoints = 0;
        }
        pendingShape = shape;
        throttle.schedule();
    };

    /** Wołać po zapisaniu kształtu na serwerze — odbiorcy zdejmują wtedy podgląd. */
    const finishShape = (id: number): void => {
        throttle.flush();
        // Samo id niczego nie zdradza, więc nie musimy pamiętać warstwy
        send({ kind: 'shape-done', id });
        send({ kind: 'shape-done', id }, 'gm');
    };

    const shareErase = (from: Point, to: Point, radius: number, layers: DrawingLayerId[]): void => {
        eraseOptions = { radius, layers };
        pendingSegments.push([from, to]);
        throttle.schedule();
    };

    const finishErase = (failed: boolean): void => {
        throttle.flush();
        send({ kind: 'erase-done', failed });
        send({ kind: 'erase-done', failed }, 'gm');
    };

    // ── Odbiór ───────────────────────────────────────────────────────────────
    let lastPieceId = 0;
    const previewTimers = new Map<number, ReturnType<typeof setTimeout>>();

    const dropPreview = (id: number): void => {
        clearTimeout(previewTimers.get(id));
        previewTimers.delete(id);
        drawings.value = drawings.value.filter(d => d.id !== id);
    };

    const applyShape = (shape: DrawingData, from: number): void => {
        const id = PREVIEW_ID_BASE + shape.id;
        const current = drawings.value.find(d => d.id === id);
        if (!current) {
            drawings.value.push({ ...shape, id });
        } else if (shape.type === 'pen') {
            current.points = current.points.slice(0, from).concat(shape.points);
        } else {
            Object.assign(current, shape, { id });
        }

        clearTimeout(previewTimers.get(id));
        previewTimers.set(id, setTimeout(() => dropPreview(id), PREVIEW_TTL_MS));
    };

    const applyErase = (segments: [Point, Point][], radius: number, layers: DrawingLayerId[]): void => {
        segments.forEach(([from, to]) => {
            drawings.value = drawings.value.flatMap(draw => {
                if (!layers.includes(draw.layer)) return [draw];
                const pieces = eraseFromDrawing(draw, from, to, radius);
                if (pieces === null) return [draw];
                // Od połowy przedziału, żeby nie zderzyć się z podglądem rysowania
                return pieces.map(piece => ({ ...piece, id: PREVIEW_ID_BASE * 1.5 + ++lastPieceId }));
            });
        });
    };

    const receive = (message: LiveMessage): void => {
        switch (message.kind) {
            case 'tokens':
                message.tokens.forEach(patch => {
                    const token = tokens.value.find(t => t.id === patch.id);
                    if (token) Object.assign(token, patch);
                });
                break;
            case 'drawings':
                message.drawings.forEach(patch => {
                    const drawing = drawings.value.find(d => d.id === patch.id);
                    if (drawing) Object.assign(drawing, patch);
                });
                break;
            case 'shape':
                applyShape(message.shape, message.from);
                break;
            case 'shape-done':
                dropPreview(PREVIEW_ID_BASE + message.id);
                break;
            case 'erase':
                applyErase(message.segments, message.radius, message.layers);
                break;
            case 'erase-done':
                if (message.failed) {
                    reloadDrawings().catch((e: unknown) => console.error('Błąd pobierania rysunków', e));
                } else {
                    // Zapisane kawałki przyszły już z serwera jako zwykłe nowe rysunki
                    drawings.value = drawings.value.filter(d => d.id < PREVIEW_ID_BASE * 1.5);
                }
                break;
        }
    };

    const listen = (): void => {
        window.Echo.private(channelName).listenForWhisper(EVENT, receive);
        if (gmChannelName) window.Echo.private(gmChannelName).listenForWhisper(EVENT, receive);
    };

    return { listen, flush: throttle.flush, shareToken, shareDrawing, shareShape, finishShape, shareErase, finishErase };
};
