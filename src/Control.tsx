import { useId } from 'react';
import { Input, Select, Switch, TextArea } from '@pterodactyl/sdk';
import { alike, isThere, tail, titleOf, type Field, type Value } from './api';
import { asTime, check, severalLines } from './check';
import Motd from './Motd';
import Secret from './Secret';
import { useWords } from './words';

interface Props {
    field: Field;
    /** What the person set; missing when it is as in the file. */
    draft?: Value;
    canChange: boolean;
    icon?: string | null;
    /** The part of the file it stands in, when that says more than the name. */
    place?: string;
    /** Asks the panel for the secret in the file. */
    reveal: () => Promise<string>;
    set: (value: Value | undefined) => void;
}

const first = (field: Field): Value => field.default ?? { switch: 'true', int: String(field.min ?? 0), number: String(field.min ?? 0), choice: field.choices?.[0]?.value ?? '', list: [], text: '', secret: '', motd: '' }[field.kind];

export default function Control({ field, draft, canChange, icon, place, reveal, set }: Props) {
    const { t, locale } = useWords();
    const id = useId();
    const there = isThere(field);
    const value = draft ?? field.value;
    const changed = draft !== undefined;
    const free = canChange && !field.lock && !field.closed;
    const wrong = changed && value !== undefined ? check(field, value) : null;
    const usual = field.default !== undefined && value !== undefined && !alike(value, field.default) && free ? field.default : undefined;
    const name = titleOf(field);
    const change = (next: Value) => set(alike(next, field.value) ? undefined : next);
    const time = asTime(field, value, locale);
    const unit = field.unit && t(`units.${field.unit}`);
    const show = (one: Value): string => (Array.isArray(one) ? one.join(', ') || t('empty') : field.kind === 'switch' ? t(one === 'true' ? 'on' : 'off') : (field.choices?.find((choice) => choice.value === one)?.name ?? (one === '' ? t('empty') : one)));
    const about = [wrong && `${id}-wrong`, (field.help ?? field.said) && `${id}-help`].filter(Boolean).join(' ') || undefined;

    return (
        <li className='conff-field' data-changed={changed || undefined} data-wide={field.kind === 'motd' || field.kind === 'list' || undefined} id={`conff-${field.key}`}>
            <div className='conff-what'>
                <label className='conff-name' htmlFor={id}>
                    {name}
                </label>
                {(field.name || tail(field.key) !== field.key || place) && (
                    <code className='conff-key' dir='ltr'>
                        {field.key}
                    </code>
                )}
                {(field.help ?? field.said) && (
                    <p id={`${id}-help`} className='conff-help' dir={field.help ? undefined : 'auto'}>
                        {field.help ?? field.said}
                    </p>
                )}
                {field.until ? <p className='conff-help'>{t('until', { version: field.until })}</p> : field.since && !there ? <p className='conff-help'>{t('since', { version: field.since })}</p> : null}
                {field.lock && <p className='conff-help conff-held'>{field.lock.by === 'panel' ? t('lock.panel') : field.lock.reason ? t('lock.because', { reason: field.lock.reason }) : t('lock.owner')}</p>}
                {field.closed && <p className='conff-help conff-held'>{t(`closed.${field.closed}`)}</p>}
            </div>
            <div className='conff-control'>
                {!there && value === undefined ? (
                    <div className='conff-absent'>
                        <span>{t('absent')}</span>
                        {free && (
                            <button type='button' className='conff-link' onClick={() => set(first(field))}>
                                {t('add')}
                            </button>
                        )}
                    </div>
                ) : field.kind === 'secret' && !Array.isArray(value) ? (
                    <Secret id={id} set={field.set === true} value={value} disabled={!free} filled={field.filled} wrong={!!wrong} about={about} reveal={reveal} change={(next) => (next === undefined ? set(undefined) : change(next))} />
                ) : value === undefined ? null : field.kind === 'motd' && !Array.isArray(value) ? (
                    <Motd id={id} value={value} disabled={!free} icon={icon} about={about} change={change} />
                ) : field.kind === 'switch' ? (
                    <Switch id={id} checked={value === 'true'} disabled={!free} onChange={(on: boolean) => change(on ? 'true' : 'false')} aria-label={name} />
                ) : field.kind === 'choice' && !Array.isArray(value) ? (
                    <Select id={id} value={value} disabled={!free} options={(field.choices ?? []).map((one) => ({ value: one.value, label: one.name }))} onChange={(next) => change(String(next))} />
                ) : Array.isArray(value) ? (
                    <>
                        <TextArea id={id} dir='ltr' rows={Math.min(8, Math.max(2, value.length + 1))} value={value.join('\n')} disabled={!free} aria-describedby={about} onChange={(event) => change(event.target.value === '' ? [] : event.target.value.split('\n'))} />
                        <p className='conff-help'>{t('one_per_line')}</p>
                    </>
                ) : severalLines(field) ? (
                    <TextArea id={id} dir='auto' rows={Math.min(6, value.split('\n').length + 1)} value={value} disabled={!free} aria-invalid={!!wrong} aria-describedby={about} onChange={(event) => change(event.target.value.replace(/\r/g, ''))} />
                ) : (
                    <div className='conff-input'>
                        <Input
                            id={id}
                            dir={field.kind === 'text' ? 'auto' : 'ltr'}
                            inputMode={field.kind === 'int' && !field.words && (field.min ?? -1) >= 0 ? 'numeric' : undefined}
                            autoComplete='off'
                            spellCheck={false}
                            value={value}
                            disabled={!free}
                            aria-invalid={!!wrong}
                            aria-describedby={about}
                            onChange={(event) => change(field.kind === 'number' ? event.target.value.replace(',', '.') : event.target.value)}
                        />
                        {unit && <span className='conff-unit'>{unit}</span>}
                    </div>
                )}
                {wrong && (
                    <p id={`${id}-wrong`} className='conff-wrong' role='alert'>
                        {wrong.why === 'range' ? (field.max === undefined ? t('wrong.least', { min: field.min ?? 0 }) : field.min === undefined ? t('wrong.most', { max: field.max }) : t('wrong.range', { min: field.min, max: field.max })) : t(`wrong.${wrong.why}`)}
                    </p>
                )}
                {time && !wrong && <p className='conff-help conff-time'>{t('is_time', { time })}</p>}
                {(changed || usual !== undefined) && (
                    <div className='conff-after'>
                        {changed && (
                            <button type='button' className='conff-link' onClick={() => set(undefined)}>
                                {field.kind === 'secret' || !there ? t('undo') : t('undo_to', { value: show(field.value!) })}
                            </button>
                        )}
                        {usual !== undefined && !(changed && alike(usual, field.value)) && (
                            <button type='button' className='conff-link' onClick={() => change(usual)}>
                                {t('usual', { value: show(usual) })}
                            </button>
                        )}
                    </div>
                )}
            </div>
        </li>
    );
}
