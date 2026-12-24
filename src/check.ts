import type { Field, Value } from './api';

export interface Wrong {
    why: 'number' | 'range' | 'empty' | 'pattern' | 'long' | 'characters';
}

/** A text that has several lines in the file may keep them. */
export const severalLines = (field: Field): boolean => field.kind === 'text' && typeof field.value === 'string' && field.value.includes('\n');

/** What the panel would refuse, said while typing. The panel checks all of it again. */
export function check(field: Field, value: Value): Wrong | null {
    if (Array.isArray(value)) return value.some((one) => one.length > 500) || value.length > 500 ? { why: 'long' } : null;
    if (field.kind === 'int' || field.kind === 'number') {
        if (field.words?.includes(value)) return null;
        if (!(field.kind === 'int' ? /^-?\d{1,18}$/ : /^-?\d{1,18}(\.\d{1,12})?([eE][+-]?\d{1,3})?$/).test(value)) return { why: 'number' };
        const number = Number(value);
        return (field.min !== undefined && number < field.min) || (field.max !== undefined && number > field.max) ? { why: 'range' } : null;
    }
    if (field.kind === 'switch' || field.kind === 'choice') return null;
    if (field.filled && value.trim() === '') return { why: 'empty' };
    if (value.length > (field.long ?? 2000)) return { why: 'long' };
    if ((value.match(/\n/g)?.length ?? 0) > (field.kind === 'motd' ? 1 : severalLines(field) ? 20 : 0)) return { why: 'characters' };
    if (value !== '' && field.pattern) {
        try {
            if (!new RegExp(field.pattern, 'u').test(value)) return { why: 'pattern' };
        } catch {
            // The panel knows the pattern in its own way and decides.
        }
    }
    return null;
}

/** 6000 ticks are easier to read as five minutes. The game counts 20 of them in a second. */
export function asTime(field: Field, value: Value | undefined, locale: string): string | null {
    const per = { ticks: 0.05, ms: 0.001, seconds: 1, minutes: 60 }[field.unit ?? ''];
    if (!per || typeof value !== 'string' || !/^\d+(\.\d+)?$/.test(value)) return null;
    const seconds = Number(value) * per;
    const [unit, size, from] = seconds >= 7200 ? ['hour', 3600, 7200] : seconds >= 120 ? ['minute', 60, 120] : ['second', 1, 1];
    if (seconds < Number(from) || (unit === 'second' && field.unit === 'seconds') || (unit === 'minute' && field.unit === 'minutes')) return null;
    return new Intl.NumberFormat(locale, { style: 'unit', unit: String(unit), unitDisplay: 'long', maximumFractionDigits: 1 }).format(seconds / Number(size));
}

export const plain = (text: string): string => text.toLocaleLowerCase().normalize('NFKD').replace(/\p{M}/gu, '');
export const finds = (field: Field, words: string[], group: string): boolean => {
    const text = plain([field.key, field.name, field.help, group, ...(field.choices ?? []).map((one) => one.name)].join(' '));
    return words.every((word) => text.includes(word));
};
