import { DrawingData } from '../types/DrawingData';
import { splitStroke } from './stroke';

type Point = { x: number; y: number };

// Odległość punktu od odcinka ab
const distanceToSegment = (p: Point, a: Point, b: Point): number => {
    const dx = b.x - a.x;
    const dy = b.y - a.y;
    const lengthSq = dx * dx + dy * dy;
    const t = lengthSq === 0 ? 0 : Math.max(0, Math.min(1, ((p.x - a.x) * dx + (p.y - a.y) * dy) / lengthSq));
    return Math.hypot(p.x - a.x - t * dx, p.y - a.y - t * dy);
};

// Punkty kształtu we współrzędnych mapy (po przesunięciu, skali i obrocie z transformera)
const toWorldPoints = (draw: DrawingData): Point[] => {
    const local = draw.type === 'rect'
        ? [0, 0, draw.width, 0, draw.width, draw.height, 0, draw.height, 0, 0]
        : draw.points;
    const angle = ((draw.rotation ?? 0) * Math.PI) / 180;
    const cos = Math.cos(angle);
    const sin = Math.sin(angle);
    const points: Point[] = [];

    for (let i = 0; i + 1 < local.length; i += 2) {
        const x = local[i] * (draw.scaleX ?? 1);
        const y = local[i + 1] * (draw.scaleY ?? 1);
        points.push({ x: draw.x + x * cos - y * sin, y: draw.y + x * sin + y * cos });
    }

    return points;
};

/**
 * Wymazuje z linii lub prostokąta to, co znalazło się pod gumką przeciągniętą od `from` do `to`.
 * Zwraca null, gdy kształt nie został dotknięty (albo nie da się go wymazać), a w przeciwnym razie
 * listę linii, które z niego zostały (pustą, gdy zniknął w całości).
 */
export const eraseFromDrawing = (
    draw: DrawingData,
    from: Point,
    to: Point,
    radius: number,
): Omit<DrawingData, 'id'>[] | null => {
    if (draw.type !== 'pen' && draw.type !== 'rect') return null;

    const points = toWorldPoints(draw);
    if (points.length === 0) return null;

    const scale = (Math.abs(draw.scaleX ?? 1) + Math.abs(draw.scaleY ?? 1)) / 2;
    const strokeWidth = (draw.strokeWidth ?? 3) * scale;
    const reach = radius + strokeWidth / 2;
    const isErased = (p: Point): boolean => distanceToSegment(p, from, to) <= reach;

    const pieces: Point[][] = [];
    let piece: Point[] = [];
    let touched = false;
    const closePiece = (): void => {
        if (piece.length > 1) pieces.push(piece);
        piece = [];
    };

    if (isErased(points[0])) {
        touched = true;
    } else {
        piece.push(points[0]);
    }

    for (let i = 1; i < points.length; i++) {
        const a = points[i - 1];
        const b = points[i];

        // Próbkujemy odcinek, żeby uciąć go dokładnie na krawędzi gumki
        const steps = Math.max(1, Math.ceil(Math.hypot(b.x - a.x, b.y - a.y) / Math.max(reach / 4, 0.5)));
        let previous = a;
        let previousErased = isErased(a);

        for (let step = 1; step <= steps; step++) {
            const current = step === steps
                ? b
                : { x: a.x + ((b.x - a.x) * step) / steps, y: a.y + ((b.y - a.y) * step) / steps };
            const erased = isErased(current);

            if (erased) {
                touched = true;
                if (!previousErased) {
                    if (piece[piece.length - 1] !== previous) piece.push(previous);
                    closePiece();
                }
            } else if (previousErased) {
                piece.push(current);
            } else if (step === steps) {
                piece.push(current);
            }

            previous = current;
            previousErased = erased;
        }
    }
    closePiece();

    if (!touched) return null;

    const { id: _id, ...base } = draw;

    return pieces.flatMap(piece => splitStroke(piece.flatMap(p => [p.x, p.y]))).map(partPoints => ({
        ...base,
        type: 'pen',
        points: partPoints,
        x: 0,
        y: 0,
        width: 0,
        height: 0,
        scaleX: 1,
        scaleY: 1,
        rotation: 0,
        strokeWidth,
        // Prostokąt musi zachować ostre rogi
        tension: draw.type === 'rect' ? 0 : draw.tension,
        lineCap: 'round',
        lineJoin: 'round',
    }));
};
