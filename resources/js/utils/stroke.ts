// Reverb odrzuca komunikaty powyżej 10 000 bajtów — dłuższa linia nie dotarłaby do graczy
const MAX_STROKE_POINTS = 300;
const round = (value: number): number => Math.round(value * 10) / 10;

/**
 * Dzieli linię (płaska lista x, y) na części, które zmieszczą się w broadcaście.
 * Każda część zaczyna się w punkcie, w którym kończy się poprzednia, więc linia zostaje ciągła.
 */
export const splitStroke = (points: number[]): number[][] => {
    const parts: number[][] = [];
    for (let start = 0; start < points.length - 2; start += (MAX_STROKE_POINTS - 1) * 2) {
        parts.push(points.slice(start, start + MAX_STROKE_POINTS * 2).map(round));
    }
    return parts;
};
