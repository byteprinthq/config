import { useState } from 'react';
import { Alert, Button, Dialog, Spinner } from '@pterodactyl/sdk';
import { useMutation, useQuery } from '@tanstack/react-query';
import { api, fieldsOf, idOf, titleOf, type FileEntry, type FileForm, type Version } from './api';
import { FileLines, Rows, useShown } from './Changes';
import { useWords } from './words';

interface Props {
    server: string;
    file: FileEntry;
    form: FileForm;
    canChange: boolean;
    held: boolean;
    onBack: (form: FileForm) => void;
    onClose: () => void;
}

/** The file as it was before each change made here. */
export default function Versions({ server, file, form, canChange, held, onBack, onClose }: Props) {
    const { t, locale, dir, problem } = useWords();
    const shown = useShown();
    const [open, setOpen] = useState<Version | null>(null);
    const list = useQuery({ queryKey: ['config', server, 'versions', idOf(file), form.hash], queryFn: () => api.versions(server, file) });
    const one = useQuery({ queryKey: ['config', server, 'version', open?.id, form.hash], queryFn: () => api.version(server, file, open!.id), enabled: open !== null });
    const back = useMutation({ mutationFn: () => api.back(server, file, open!.id, form.hash), onSuccess: onBack });
    const names = new Map(fieldsOf(form).map((field) => [field.key, field]));
    const when = (at: string) => new Intl.DateTimeFormat(locale, { dateStyle: 'medium', timeStyle: 'short' }).format(new Date(at));
    const what = (version: Version) => {
        if (version.way !== 'change') return t(`versions.${version.way}`);
        const all = version.changed.map((key) => (names.has(key) ? titleOf(names.get(key)!) : key));
        return all.length > 4 ? t('versions.more', { names: all.slice(0, 3).join(', '), count: all.length - 3 }) : all.join(', ');
    };

    return (
        <Dialog open onClose={onClose} title={<span className='conff-heading' dir={dir}>{open ? t('versions.of', { when: when(open.at) }) : t('versions.title')}</span>} description={open ? undefined : <span className='conff-said' dir={dir}>{t('versions.about')}</span>}>
            <div className='conff-dialog' dir={dir}>
                {open ? (
                    one.error || back.error ? (
                        <Alert type='danger'>{problem(back.error ?? one.error)}</Alert>
                    ) : !one.data ? (
                        <Spinner centered />
                    ) : (
                        <>
                            <p className='conff-help'>{t('versions.would')}</p>
                            {one.data.changes.length > 0 ? <Rows rows={one.data.changes.map((change) => ({ key: change.key, name: names.has(change.key) ? titleOf(names.get(change.key)!) : change.key, fresh: change.before === null, before: shown(change.before, names.get(change.key)), after: shown(change.after, names.get(change.key)) }))} /> : <FileLines lines={one.data.lines} />}
                            {held && <Alert type='warning'>{t('look.running')}</Alert>}
                        </>
                    )
                ) : list.error ? (
                    <Alert type='danger'>{problem(list.error)}</Alert>
                ) : !list.data ? (
                    <Spinner centered />
                ) : list.data.length === 0 ? (
                    <p>{t('versions.none')}</p>
                ) : (
                    <ul className='conff-versions'>
                        {list.data.map((version) => (
                            <li key={version.id}>
                                <button type='button' onClick={() => setOpen(version)}>
                                    <span className='conff-row-name'>{t('versions.before', { what: what(version) })}</span>
                                    <span className='conff-help'>{t('versions.by', { when: when(version.at), name: version.by })}</span>
                                </button>
                            </li>
                        ))}
                    </ul>
                )}
            </div>
            <Dialog.Footer>
                <div className='conff-foot' dir={dir}>
                <Button.Text onClick={() => (open ? (setOpen(null), back.reset()) : onClose())}>{open ? t('versions.all') : t('close')}</Button.Text>
                {open && canChange && (
                    <Button disabled={!one.data || held || back.isPending || (one.data.lines.length === 0 && one.data.changes.length === 0)} onClick={() => back.mutate()}>
                        {t('versions.go')}
                    </Button>
                )}
                </div>
            </Dialog.Footer>
        </Dialog>
    );
}
