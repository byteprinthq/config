import { useState } from 'react';
import { Button, Dialog } from '@pterodactyl/sdk';
import { alike, fieldsOf, titleOf, type Draft, type FileForm, type ReadySet } from './api';
import { Rows, useShown } from './Changes';
import { useWords } from './words';

/** What a set would change now. Locked settings, and those newer versions of the game no longer have, are left out. */
export function changesOf(set: ReadySet, form: FileForm, draft: Draft): Draft {
    const fields = new Map(fieldsOf(form).map((field) => [field.key, field]));
    const all: Draft = {};
    for (const { key, value } of set.values) {
        const field = fields.get(key);
        if (!field || field.lock || field.closed || (field.value === undefined && field.until)) continue;
        if (!alike(draft[key] ?? field.value, value)) all[key] = value;
    }
    return all;
}

export default function Sets({ form, draft, take, onClose }: { form: FileForm; draft: Draft; take: (values: Draft) => void; onClose: () => void }) {
    const { t, dir } = useWords();
    const shown = useShown();
    const [chosen, setChosen] = useState(0);
    const set = form.sets[chosen]!;
    const changes = changesOf(set, form, draft);
    const fields = new Map(fieldsOf(form).map((field) => [field.key, field]));
    const left = set.values.length - Object.keys(changes).length;

    return (
        <Dialog open onClose={onClose} title={<span className='conff-heading' dir={dir}>{t('sets.title')}</span>} description={<span className='conff-said' dir={dir}>{t('sets.about')}</span>}>
            <div className='conff-dialog' dir={dir}>
                <div className='conff-sets' role='radiogroup' aria-label={t('sets.title')}>
                    {form.sets.map((one, n) => (
                        <button key={one.name} type='button' role='radio' aria-checked={n === chosen} onClick={() => setChosen(n)}>
                            <span className='conff-row-name'>{one.name}</span>
                            <span className='conff-help'>{one.about}</span>
                        </button>
                    ))}
                </div>
                <div key={chosen} className='conff-swap'>
                    {Object.keys(changes).length > 0 ? <Rows rows={Object.entries(changes).map(([key, value]) => ({ key, name: titleOf(fields.get(key)!), fresh: (draft[key] ?? fields.get(key)!.value) === undefined, before: shown(draft[key] ?? fields.get(key)!.value, fields.get(key)), after: shown(value, fields.get(key)) }))} /> : <p>{t('sets.same')}</p>}
                    {left > 0 && Object.keys(changes).length > 0 && <p className='conff-help'>{t('sets.left', { count: left })}</p>}
                </div>
            </div>
            <Dialog.Footer>
                <div className='conff-foot' dir={dir}>
                <Button.Text onClick={onClose}>{t('cancel')}</Button.Text>
                <Button disabled={Object.keys(changes).length === 0} onClick={() => take(changes)}>
                    {t('sets.take')}
                </Button>
                </div>
            </Dialog.Footer>
        </Dialog>
    );
}
