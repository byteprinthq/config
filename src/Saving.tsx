import { useState } from 'react';
import { Alert, Button, Dialog, Spinner } from '@pterodactyl/sdk';
import { useQueries } from '@tanstack/react-query';
import { api, fieldsOf, idOf, titleOf, type Draft, type FileEntry, type FileForm } from './api';
import { FileLines, Rows, useShown } from './Changes';
import { useWords } from './words';

export interface Work {
    file: FileEntry;
    form: FileForm;
    draft: Draft;
}

/** What will change, before it does. */
export default function Saving({ server, work, running, canRestart, save, onClose }: { server: string; work: Work[]; running: boolean; canRestart: boolean; save: (restart: boolean) => Promise<void>; onClose: () => void }) {
    const { t, dir, problem } = useWords();
    const shown = useShown();
    const [busy, setBusy] = useState(false);
    const asked = useQueries({ queries: work.map((one) => ({ queryKey: ['config', server, 'compare', idOf(one.file), one.form.hash, one.draft], queryFn: () => api.compare(server, one.file, one.draft), retry: false, gcTime: 0 })) });
    const good = asked.every((one) => one.data);
    const held = running && work.some((one) => one.form.stopped);
    const go = async (restart: boolean) => {
        setBusy(true);
        await save(restart);
        setBusy(false);
    };

    return (
        <Dialog open onClose={() => !busy && onClose()} title={<span className='conff-heading' dir={dir}>{t('look.title')}</span>}>
            <div className='conff-dialog' dir={dir}>
                {held && <Alert type='warning'>{t('look.running')}</Alert>}
                {work.map((one, n) => {
                    const { data, error } = asked[n]!;
                    const fields = new Map(fieldsOf(one.form).map((field) => [field.key, field]));
                    return (
                        <section key={idOf(one.file)}>
                            {work.length > 1 && <h3 className='conff-sub'>{one.form.name}</h3>}
                            {error ? (
                                <Alert type='danger'>{problem(error)}</Alert>
                            ) : !data ? (
                                <Spinner centered />
                            ) : (
                                <>
                                    {data.changes.length === 0 && <p className='conff-help'>{t('same')}</p>}
                                    <Rows rows={data.changes.map((change) => ({ key: change.key, name: fields.has(change.key) ? titleOf(fields.get(change.key)!) : change.key, fresh: change.before === null, before: shown(change.before, fields.get(change.key)), after: shown(change.after, fields.get(change.key)) }))} />
                                    {data.lines.length > 0 && (
                                        <details className='conff-details'>
                                            <summary>{t('look.lines')}</summary>
                                            <FileLines lines={data.lines} />
                                        </details>
                                    )}
                                </>
                            )}
                        </section>
                    );
                })}
            </div>
            <Dialog.Footer>
                <div className='conff-foot' dir={dir}>
                <Button.Text disabled={busy} onClick={onClose}>
                    {t('cancel')}
                </Button.Text>
                {running && canRestart && !held && (
                    <Button.Text disabled={!good || busy} onClick={() => void go(true)}>
                        {t('look.save_restart')}
                    </Button.Text>
                )}
                <Button disabled={!good || busy || held} onClick={() => void go(false)}>
                    {t('look.save')}
                </Button>
                </div>
            </Dialog.Footer>
        </Dialog>
    );
}
