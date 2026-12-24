import type { Lines, Value } from './api';
import { useWords } from './words';

export interface Row {
    key: string;
    name: string;
    before: string;
    after: string;
    /** It was not in the file before. */
    fresh?: boolean;
}

/** What was and what will be, one setting under the other. */
export function Rows({ rows }: { rows: Row[] }) {
    const { t } = useWords();
    return (
        <ul className='conff-rows'>
            {rows.map((row) => (
                <li key={row.key}>
                    <span className='conff-row-name'>{row.name}</span>
                    <span className='conff-was' data-fresh={row.fresh || undefined}>
                        <span className='conff-hidden'>{t('was')} </span>
                        <bdi>{row.before}</bdi>
                    </span>
                    <span className='conff-will'>
                        <span className='conff-hidden'>{t('will')} </span>
                        <bdi>{row.after}</bdi>
                    </span>
                </li>
            ))}
        </ul>
    );
}

export function FileLines({ lines }: { lines: Lines[] }) {
    const { t } = useWords();
    if (lines.length === 0) return <p className='conff-help'>{t('same')}</p>;
    return (
        <div className='conff-lines' dir='ltr' tabIndex={0}>
            {lines.slice(0, 200).map((part) => (
                <div key={part.line} className='conff-part'>
                    <span className='conff-number'>{part.line}</span>
                    <div>
                        {part.before.slice(0, 200).map((line, n) => (
                            <del key={n}>{line || ' '}</del>
                        ))}
                        {part.after.slice(0, 200).map((line, n) => (
                            <ins key={n}>{line || ' '}</ins>
                        ))}
                    </div>
                </div>
            ))}
        </div>
    );
}

export const useShown = () => {
    const { t } = useWords();
    return (value: Value | null | undefined, field?: { kind: string; choices?: { value: string; name: string }[] }): string => {
        if (value === null || value === undefined) return t('absent');
        if (Array.isArray(value)) return value.join(', ') || t('empty');
        if (value === '') return t('empty');
        if (field?.kind === 'secret') return '••••••';
        if (field?.kind === 'switch') return /^(true|1|on|yes)$/i.test(value) ? t('on') : t('off');
        return field?.choices?.find((one) => one.value === value)?.name ?? value;
    };
};
