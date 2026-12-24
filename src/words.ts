import { http, useExtensionTranslation } from '@pterodactyl/sdk';
import { useQuery } from '@tanstack/react-query';
import { isAxiosError } from 'axios';
import { httpErrorToHuman } from '@pterodactyl/sdk';

type Texts = Record<string, string>;
export type Say = (key: string, values?: Record<string, string | number>) => string;

const NAME = 'ext-config::ui';

/** The panel's route for words knows two letters: "zh-Hans" is asked for as "zh". */
const short = (locale: string): string => locale.toLowerCase().slice(0, 2);

const load = async (language: string): Promise<Texts> => {
    try {
        const { data } = await http.get<Record<string, Record<string, unknown>>>('/locales/locale.json', { params: { locale: language, namespace: NAME } });
        const all: Texts = {};
        const walk = (from: unknown, at: string) => {
            if (typeof from === 'string') all[at] = from;
            else if (from && typeof from === 'object') for (const [key, value] of Object.entries(from)) walk(value, at ? `${at}.${key}` : key);
        };
        walk(data[language]?.[NAME], '');
        return all;
    } catch {
        return {};
    }
};

const fill = (texts: Texts | undefined, key: string, values: Record<string, string | number> = {}): string =>
    texts ? (texts[key] ?? key).replace(/\{\{([\w.-]+)\}\}/g, (all, name: string) => (name in values ? String(values[name]) : all)) : '';

/**
 * The words of resources/lang/<language>/ui.php. Text for people never stands in the code.
 *
 * With any language but English the panel asks for two languages in one request ("de+en"), and its own route refuses that.
 * Nothing is loaded then and people would read the names of the words. In that case they are asked for one language at a time.
 */
export function useWords() {
    const { t: own, locale, ready } = useExtensionTranslation('ui');
    const missing = own('title') === 'title';
    const language = short(locale);
    const { data } = useQuery({
        queryKey: ['ext', 'config', 'words', language],
        queryFn: async () => {
            const all = { ...(await load('en')), ...(language === 'en' ? {} : await load(language)) };
            if (!all.title) throw new Error('No words');
            return all;
        },
        // Not before the panel has tried: until then nothing is said rather than the names of the words.
        enabled: ready && missing,
        // Until they are here the page waits. It never shows the names of the words.
        retry: true,
        retryDelay: 2500,
        staleTime: Infinity,
        gcTime: Infinity,
    });
    const t: Say = missing ? (key, values) => fill(data, key, values) : own;
    // The panel does not turn a page around by itself.
    const dir = ['ar', 'he', 'fa', 'ur'].includes(language) ? ('rtl' as const) : undefined;
    return { t, silent: missing && !data, locale, dir, problem: (error: unknown) => problem(t, error) };
}

export interface Stop {
    stop: string;
    key?: string;
    min?: number | null;
    max?: number | null;
}

export const stopOf = (error: unknown): Stop | null => {
    const data: unknown = isAxiosError(error) ? error.response?.data : null;
    return data && typeof data === 'object' && 'stop' in data ? (data as Stop) : null;
};

const problem = (t: Say, error: unknown): string => {
    const stop = stopOf(error);
    if (!stop) return httpErrorToHuman(error);
    const text = t(`stops.${stop.stop}`);
    return stop.key ? t('stop_at', { key: stop.key, why: text }) : text;
};
