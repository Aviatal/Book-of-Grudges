// Ok. 25 aktualizacji na sekundę — ruch wygląda płynnie, a Reverb nie dostaje komunikatu na każdy mousemove
export const LIVE_INTERVAL_MS = 40;

/**
 * Wywołuje callback najwyżej raz na interwał. flush() wysyła zaległości od razu — trzeba go wołać
 * przed zapisem na serwer, żeby spóźniony podgląd nie nadpisał u odbiorców stanu końcowego.
 */
export const createThrottle = (callback: () => void, interval: number = LIVE_INTERVAL_MS) => {
    let timer: ReturnType<typeof setTimeout> | null = null;

    const flush = (): void => {
        if (timer === null) return;
        clearTimeout(timer);
        timer = null;
        callback();
    };

    const schedule = (): void => {
        if (timer === null) timer = setTimeout(flush, interval);
    };

    return { schedule, flush };
};
