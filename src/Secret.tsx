import { useState } from 'react';
import { PasswordInput, toast } from '@pterodactyl/sdk';
import { useWords } from './words';

interface Props {
    id: string;
    /** There is one in the file. The page does not know what it is until somebody asks. */
    set: boolean;
    value?: string;
    disabled: boolean;
    filled?: boolean;
    wrong: boolean;
    about?: string;
    reveal: () => Promise<string>;
    change: (value: string | undefined) => void;
}

export default function Secret({ id, set, value, disabled, filled, wrong, about, reveal, change }: Props) {
    const { t, problem } = useWords();
    const [seen, setSeen] = useState<string | null>(null);
    const [busy, setBusy] = useState(false);
    const look = async () => {
        setBusy(true);
        try {
            setSeen(await reveal());
        } catch (error) {
            toast.error(problem(error));
        }
        setBusy(false);
    };

    return (
        <>
            {/* An emptied box means "leave it as it is". Taking the secret away is a button of its own. */}
            <PasswordInput id={id} dir='ltr' autoComplete='new-password' value={value ?? ''} placeholder={set && value !== '' ? t('secret.set') : undefined} disabled={disabled} aria-invalid={wrong} aria-describedby={about} onValueChange={(next) => change(set && next === '' ? undefined : next)} />
            {set && value === '' && <p className='conff-help'>{t('secret.cleared')}</p>}
            {set && seen !== null && (
                <code className='conff-secret' dir='ltr' role='status'>
                    {seen}
                </code>
            )}
            {set && (
                <div className='conff-after'>
                    <button type='button' className='conff-link' disabled={busy} onClick={() => (seen === null ? void look() : setSeen(null))}>
                        {t(seen === null ? 'secret.show' : 'secret.hide')}
                    </button>
                    {!disabled && !filled && value !== '' && (
                        <button type='button' className='conff-link' onClick={() => change('')}>
                            {t('secret.clear')}
                        </button>
                    )}
                </div>
            )}
        </>
    );
}
