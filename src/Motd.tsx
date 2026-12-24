import { useEffect, useRef, useState } from 'react';
import { TextArea } from '@pterodactyl/sdk';
import { COLOURS, pieces, STYLES } from './codes';
import { useWords } from './words';

interface Props {
    id: string;
    value: string;
    disabled: boolean;
    icon?: string | null;
    about?: string;
    change: (value: string) => void;
}

/** The text of the server list with its colours, and how the game will show it. */
export default function Motd({ id, value, disabled, icon, about, change }: Props) {
    const { t } = useWords();
    const box = useRef<HTMLTextAreaElement>(null);
    const put = (code: string) => {
        const area = box.current;
        const [from, to] = area ? [area.selectionStart, area.selectionEnd] : [value.length, value.length];
        change(`${value.slice(0, from)}§${code}${value.slice(from, to)}${value.slice(to)}`);
        requestAnimationFrame(() => {
            area?.focus();
            area?.setSelectionRange(from + 2, to + 2);
        });
    };

    return (
        <div className='conff-motd'>
            <TextArea
                id={id}
                ref={box}
                dir='ltr'
                rows={2}
                spellCheck={false}
                value={value}
                disabled={disabled}
                aria-describedby={about}
                onChange={(event) => change(event.target.value.replace(/\r/g, ''))}
            />
            {!disabled && (
                <div className='conff-codes' role='group' aria-label={t('motd.colours')}>
                    {COLOURS.map(([code, colour]) => (
                        <button key={code} type='button' className='conff-colour' title={`§${code}`} aria-label={t('motd.colour', { code: `§${code}` })} onClick={() => put(code)}>
                            <span style={{ background: colour }} />
                        </button>
                    ))}
                    <span className='conff-break' />
                    {STYLES.map((code) => (
                        <button key={code} type='button' className='conff-style' data-style={code} title={`§${code}`} onClick={() => put(code)}>
                            {t(`motd.${code}`)}
                        </button>
                    ))}
                </div>
            )}
            <div className='conff-preview' dir='ltr' role='img' aria-label={t('motd.preview', { text: value.replace(/§./g, '') })}>
                {icon ? <img src={`data:image/png;base64,${icon}`} alt='' width={64} height={64} /> : <span className='conff-noicon' />}
                <div>
                    {pieces(value).map((line, n) => (
                        <p key={n}>
                            {line.map((one, m) => (
                                <span key={m} style={{ color: one.colour, fontWeight: one.bold ? 700 : undefined, fontStyle: one.italic ? 'italic' : undefined, textDecoration: [one.under && 'underline', one.strike && 'line-through'].filter(Boolean).join(' ') || undefined }}>
                                    {one.odd ? <Odd text={one.text} /> : one.text}
                                </span>
                            ))}
                            {line.length === 0 && ' '}
                        </p>
                    ))}
                </div>
            </div>
        </div>
    );
}

/** Letters that never stand still. Without motion they are only strange. */
function Odd({ text }: { text: string }) {
    const [turn, setTurn] = useState(0);
    useEffect(() => {
        if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
        const timer = setInterval(() => setTurn((one) => one + 1), 90);
        return () => clearInterval(timer);
    }, []);
    const signs = 'aekmnrsuvxz023456789ABCDEFHKLMNPRSTUXYZ';
    return <>{[...text].map((sign, n) => (sign === ' ' ? ' ' : signs[(n * 7 + turn * (n + 3)) % signs.length])).join('')}</>;
}
