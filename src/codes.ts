export const COLOURS: [string, string][] = [
    ['0', '#000000'], ['1', '#0000aa'], ['2', '#00aa00'], ['3', '#00aaaa'], ['4', '#aa0000'], ['5', '#aa00aa'], ['6', '#ffaa00'], ['7', '#aaaaaa'],
    ['8', '#555555'], ['9', '#5555ff'], ['a', '#55ff55'], ['b', '#55ffff'], ['c', '#ff5555'], ['d', '#ff55ff'], ['e', '#ffff55'], ['f', '#ffffff'],
];
export const STYLES = ['l', 'o', 'n', 'm', 'k', 'r'] as const;

export interface Piece {
    text: string;
    colour: string;
    bold: boolean;
    italic: boolean;
    under: boolean;
    strike: boolean;
    odd: boolean;
}

/** The text as the game shows it: a colour takes the styles before it away, and all of it goes on into the second line. */
export function pieces(text: string): Piece[][] {
    const fresh = (colour = '#aaaaaa') => ({ colour, bold: false, italic: false, under: false, strike: false, odd: false });
    let now = fresh();
    return text.split('\n').slice(0, 2).map((line) => {
        const all: Piece[] = [];
        for (const part of line.split(/(§[0-9a-fk-or])/i)) {
            const code = /^§([0-9a-fk-or])$/i.exec(part)?.[1]?.toLowerCase();
            if (code === undefined) {
                if (part) all.push({ ...now, text: part });
                continue;
            }
            const colour = COLOURS.find(([one]) => one === code)?.[1];
            if (colour) now = fresh(colour);
            else if (code === 'r') now = fresh();
            else now = { ...now, bold: now.bold || code === 'l', italic: now.italic || code === 'o', under: now.under || code === 'n', strike: now.strike || code === 'm', odd: now.odd || code === 'k' };
        }
        return all;
    });
}
