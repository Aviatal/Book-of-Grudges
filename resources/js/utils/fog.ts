import type { DrawingData } from '../types/DrawingData';

/**
 * Czy punkt mapy jest odkryty. Domyślnie wszystko zakrywa mgła, a o wyniku decyduje
 * ostatni obszar zawierający punkt: 'fog' odkrywa, 'fog_hide' zakrywa z powrotem.
 *
 * @param shapes obszary mgły w kolejności tworzenia
 */
export const isPointRevealed = (shapes: DrawingData[], x: number, y: number): boolean => {
    let revealed = false;

    for (const shape of shapes) {
        // Prostokąt przeciągnięty w lewo lub w górę ma ujemną szerokość / wysokość.
        const endX = shape.x + shape.width * (shape.scaleX ?? 1);
        const endY = shape.y + shape.height * (shape.scaleY ?? 1);
        const inside = x >= Math.min(shape.x, endX) && x <= Math.max(shape.x, endX)
            && y >= Math.min(shape.y, endY) && y <= Math.max(shape.y, endY);

        if (inside) {
            revealed = shape.type === 'fog';
        }
    }

    return revealed;
};
