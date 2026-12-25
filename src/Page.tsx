import { useDeferredValue, useEffect, useMemo, useRef, useState } from 'react';
import { Button, Card, Input, PageHeading, PanelLink, Select, ServerContentBlock, Spinner, Switch, toast, useCurrentServerRequired, useNavigationBlocker, useSendServerPower, useServerPermission, useServerResources } from '@pterodactyl/sdk';
import { useMutation, useQueries, useQuery, useQueryClient } from '@tanstack/react-query';
import { api, fieldsOf, idOf, isThere, type Draft, type Field, type FileEntry, type FileForm, type Value } from './api';
import { check, finds, plain } from './check';
import Control from './Control';
import IconCard from './IconCard';
import Saving, { type Work } from './Saving';
import Sets from './Sets';
import Versions from './Versions';
import { stopOf, useWords } from './words';
import { useAddress, sure } from './step';

const NONE: Draft = {};

export default function Page() {
    const { t, silent, dir, problem } = useWords();
    const { uuid, identifier } = useCurrentServerRequired().attributes;
    const client = useQueryClient();
    const [picked, setPicked] = useAddress('file');
    const [drafts, setDrafts] = useState<Record<string, Draft>>({});
    const [search, setSearch] = useState('');
    const [absent, setAbsent] = useState(false);
    const [dialog, setDialog] = useState<'save' | 'versions' | 'sets' | null>(null);
    const [moved, setMoved] = useState(false);
    const words = useDeferredValue(plain(search).split(/\s+/).filter(Boolean));
    const overview = useQuery({ queryKey: ['config', uuid, 'overview'], queryFn: () => api.overview(uuid), staleTime: 30_000 });
    const files = useMemo(() => overview.data?.files ?? [], [overview.data]);
    const can = overview.data?.can;
    const file = files.find((one) => idOf(one) === picked) ?? files[0];
    const id = file && idOf(file);
    const searching = words.length > 0;
    const wanted = files.filter((one) => one.state === 'ready' && (one.path === '' || can?.read) && (searching || idOf(one) === id || drafts[idOf(one)]));
    const forms = useQueries({ queries: wanted.map((one) => ({ queryKey: ['config', uuid, 'file', idOf(one)], queryFn: () => api.form(uuid, one), retry: false, staleTime: 15_000 })) });
    const at = (one: string) => forms[wanted.findIndex((want) => idOf(want) === one)];
    const current = id ? at(id) : undefined;
    const icon = useQuery({ queryKey: ['config', uuid, 'icon'], queryFn: () => api.icon(uuid), enabled: !!overview.data?.icon && !!can?.read });
    const [mayStart, mayStop] = [useServerPermission('control.restart'), useServerPermission('control.stop')];
    const resources = useServerResources(uuid);
    const now = resources.data?.attributes;
    const running = now !== undefined && now.current_state !== 'offline';
    const power = useSendServerPower(uuid);
    const work: Work[] = wanted.flatMap((one, n) => {
        const [form, draft] = [forms[n]?.data, drafts[idOf(one)]];
        return form && draft && Object.keys(draft).length > 0 ? [{ file: one, form, draft }] : [];
    });
    const count = work.reduce((sum, one) => sum + Object.keys(one.draft).length, 0);
    const wrong = work.some((one) => {
        const fields = new Map(fieldsOf(one.form).map((field) => [field.key, field]));
        return Object.entries(one.draft).some(([key, value]) => fields.has(key) && check(fields.get(key)!, value));
    });
    // From one file to the other nothing is lost: what is typed stays until it is saved.
    useNavigationBlocker(count > 0, { confirm: ({ current, next }) => current.pathname === next.pathname || sure(t('leave'))() });

    const put = (of: string, values: Record<string, Value | undefined>) =>
        setDrafts((all) => {
            const next = { ...all[of] };
            for (const [key, value] of Object.entries(values)) {
                if (value === undefined) delete next[key];
                else next[key] = value;
            }
            const rest = { ...all };
            delete rest[of];
            return Object.keys(next).length ? { ...rest, [of]: next } : rest;
        });
    const got = (one: FileEntry, form: FileForm) => client.setQueryData(['config', uuid, 'file', idOf(one)], form);
    const signal = async (what: 'restart' | 'stop') => {
        try {
            await power.mutateAsync({ signal: what });
            toast.success(t(what === 'stop' ? 'stopping' : 'restarting'));
        } catch (error) {
            toast.error(problem(error));
        }
    };
    const save = async (restart: boolean) => {
        for (const one of work) {
            try {
                got(one.file, await api.save(uuid, one.file, one.form.hash, one.draft));
                setDrafts(({ [idOf(one.file)]: _, ...rest }) => rest);
            } catch (error) {
                setDialog(null);
                if (stopOf(error)?.stop === 'changed') {
                    setMoved(true);
                    await client.invalidateQueries({ queryKey: ['config', uuid, 'file', idOf(one.file)] });
                } else toast.error(problem(error));
                return;
            }
        }
        setDialog(null);
        setMoved(false);
        toast.success(t('saved'));
        if (restart) await signal('restart');
    };
    const begin = useMutation({
        mutationFn: (one: FileEntry) => api.begin(uuid, one),
        onSuccess: (form, one) => {
            got(one, form);
            setPicked(idOf(one));
            void overview.refetch();
        },
        onError: (error) => toast.error(problem(error)),
    });
    const mayChange = (one: FileEntry) => !!can?.change && (one.path === '' ? can.startup : can.write);

    // Ctrl+S is what hands do in a file.
    const bar = useRef<() => void>(undefined);
    bar.current = () => count > 0 && !wrong && dialog === null && setDialog('save');
    useEffect(() => {
        const press = (event: KeyboardEvent) => {
            if ((event.ctrlKey || event.metaKey) && !event.altKey && !event.shiftKey && event.key.toLowerCase() === 's') {
                event.preventDefault();
                bar.current?.();
            }
        };
        window.addEventListener('keydown', press);
        return () => window.removeEventListener('keydown', press);
    }, []);

    if (silent) return <ServerContentBlock title=''><Spinner size='large' centered /></ServerContentBlock>;

    if (!overview.data || !can) {
        return (
            <ServerContentBlock title={t('title')}>
<div dir={dir}>
                <PageHeading title={t('title')} description={t('about')} />
                {overview.error ? <Trouble text={problem(overview.error)} again={() => void overview.refetch()} /> : <Spinner size='large' centered />}
            </div>
</ServerContentBlock>
        );
    }
    if (!file || !id) {
        return (
            <ServerContentBlock title={t('title')}>
<div dir={dir}>
                <PageHeading title={t('title')} description={t('about')} />
                <Card className='conff-none'>
                    <h2 className='conff-sub'>{t('none.title')}</h2>
                    <p>{t('none.text')}</p>
                    <Button.Text onClick={() => void overview.refetch()}>{t('none.again')}</Button.Text>
                </Card>
            </div>
</ServerContentBlock>
        );
    }

    const form = current?.data;
    // Both answers tell how long ago something was, each counted from when it came.
    const started = now?.current_state === 'running' ? resources.dataUpdatedAt - (now.resources?.uptime ?? 0) : null;
    const stale = form && form.saved_ago !== null && started !== null && (current?.dataUpdatedAt ?? 0) - form.saved_ago * 1000 > started;
    const label = (one: FileEntry) => `${one.of}: ${one.name}`;
    const group = (one: FileEntry, of: FileForm, title: string | null, fields: Field[]) =>
        fields.length > 0 && (
            <section key={`${idOf(one)}|${title ?? ''}`} className='conff-group'>
                <h3 className='conff-sub'>{title ?? t('other')}</h3>
                {title === null && <p className='conff-help'>{t('other_about')}</p>}
                <ul className='conff-fields'>
                    {fields.map((field) => (
                        <Control key={field.key} field={field} draft={drafts[idOf(one)]?.[field.key]} canChange={mayChange(one)} icon={icon.data?.icon} reveal={() => api.secret(uuid, one, field.key)} set={(value) => put(idOf(one), { [field.key]: value })} />
                    ))}
                </ul>
                {title === null && of.more > 0 && <p className='conff-help'>{t('more', { count: of.more })}</p>}
            </section>
        );
    const hits = searching ? wanted.map((one, n) => ({ one, form: forms[n]?.data, groups: (forms[n]?.data?.groups ?? []).map((part) => ({ ...part, fields: part.fields.filter((field) => finds(field, words, `${part.name ?? ''} ${one.of}`)) })) })) : [];
    const found = hits.reduce((sum, hit) => sum + hit.groups.reduce((all, part) => all + part.fields.length, 0), 0);
    const missing = form ? fieldsOf(form).filter((field) => !isThere(field)).length : 0;
    const few = form ? fieldsOf(form).length - missing < 4 : false;
    const all = absent || few;
    const editor = (one: FileEntry) => (one.path === '' ? { to: '/server/$id/startup' as const, params: { id: identifier } } : { to: '/server/$id/files/$action' as const, params: { id: identifier, action: 'edit' }, hash: `/${one.path}` });

    return (
        <ServerContentBlock title={t('title')}>
<div dir={dir}>
            <PageHeading title={t('title')} description={t('about')} />
            <div className='conff-page'>
                <nav className='conff-files' aria-label={t('files')}>
                    <div className='conff-pick'>
                        <Select aria-label={t('files')} value={id} options={files.map((one) => ({ value: idOf(one), label: label(one) }))} onChange={(value) => (setPicked(String(value)), setSearch(''))} />
                    </div>
                    <ul>
                        {files.map((one, n) => (
                            <li key={idOf(one)}>
                                {files[n - 1]?.of !== one.of && <span className='conff-game'>{one.of}</span>}
                                <button type='button' aria-current={!searching && idOf(one) === id ? 'page' : undefined} onClick={() => (setPicked(idOf(one)), setSearch(''))}>
                                    <span>
                                        {one.name}
                                        {drafts[idOf(one)] && <span className='conff-dot' role='img' aria-label={t('unsaved')} />}
                                    </span>
                                    <span className='conff-path' dir='ltr'>
                                        {one.path || t('startup')}
                                    </span>
                                </button>
                            </li>
                        ))}
                    </ul>
                </nav>
                <div className='conff-main'>
                    <div className='conff-tools'>
                        <Input type='search' className='conff-search' value={search} placeholder={t('search')} aria-label={t('search')} onChange={(event) => setSearch(event.target.value)} />
                        {!searching && form && (
                            <div className='conff-buttons'>
                                {form.sets.length > 0 && mayChange(file) && <Button.Text onClick={() => setDialog('sets')}>{t('sets.open')}</Button.Text>}
                                <Button.Text onClick={() => setDialog('versions')}>{t('versions.open')}</Button.Text>
                                <PanelLink className='conff-link' destination={editor(file)}>
                                    {file.path === '' ? t('to_startup') : t('to_editor')}
                                </PanelLink>
                            </div>
                        )}
                    </div>
                    {searching ? (
                        <>
                            <p className='conff-help' aria-live='polite'>
                                {forms.some((one) => one.isPending) ? t('searching') : found === 0 ? t('nothing', { text: search.trim() }) : t('found', { count: found })}
                            </p>
                            {hits.map((hit) => hit.form && hit.groups.some((part) => part.fields.length > 0) && (
                                <div key={idOf(hit.one)} className='conff-hit'>
                                    <h2 className='conff-title'>{label(hit.one)}</h2>
                                    {hit.groups.map((part) => group(hit.one, hit.form!, part.name, part.fields.slice(0, 60)))}
                                </div>
                            ))}
                        </>
                    ) : file.state === 'missing' ? (
                        <Begin text={t(file.template ? 'begin.template' : 'begin.empty', { file: file.path })} button={t('begin.go')} can={mayChange(file) && can.create && can.read} busy={begin.isPending} go={() => begin.mutate(file)} />
                    ) : !can.read && file.path !== '' ? (
                        <Card>{t('no_read')}</Card>
                    ) : current?.error ? (
                        <Trouble text={problem(current.error)} again={() => void current.refetch()}>
                            <PanelLink className='conff-link' destination={editor(file)}>
                                {t('to_editor')}
                            </PanelLink>
                        </Trouble>
                    ) : !form ? (
                        <Spinner size='large' centered />
                    ) : form.empty ? (
                        <Begin text={t('begin.blank', { file: file.path })} button={t('begin.go')} can={mayChange(file) && can.create} busy={begin.isPending} go={() => begin.mutate(file)} />
                    ) : (
                        <div key={id} className='conff-form'>
                            {form.stopped && running ? (
                                <Note text={t('stop_first')} button={mayStop ? t('stop') : null} busy={power.isPending || now?.current_state === 'stopping'} go={() => void signal('stop')} />
                            ) : (
                                stale && <Note text={t('stale')} button={mayStart ? t('restart') : null} busy={power.isPending} go={() => void signal('restart')} />
                            )}
                            {form.about && <p className='conff-about'>{form.about}</p>}
                            {overview.data.icon && icon.data && form.groups.some((part) => part.fields.some((field) => field.kind === 'motd')) && <IconCard server={uuid} icon={icon.data} canChange={can.read && can.change && can.write && can.create} canDrop={can.delete} />}
                            {form.groups.map((part) => group(file, form, part.name, part.fields.filter((field) => all || isThere(field) || drafts[id]?.[field.key] !== undefined)))}
                            {missing > 0 && !few && (
                                <label className='conff-absent-too'>
                                    <Switch checked={absent} onChange={setAbsent} aria-label={t('absent_too', { count: missing })} />
                                    <span>{t('absent_too', { count: missing })}</span>
                                </label>
                            )}
                            {form.sources.length > 0 && (
                                <p className='conff-help'>
                                    {t('sources')}{' '}
                                    {form.sources.map((one, n) => (
                                        <span key={one}>
                                            {n > 0 && ', '}
                                            <a className='conff-source' href={one} target='_blank' rel='noreferrer noopener' dir='ltr'>
                                                {new URL(one).hostname}
                                            </a>
                                        </span>
                                    ))}
                                </p>
                            )}
                        </div>
                    )}
                    {count > 0 && (
                        <div className='conff-bar' role='status'>
                            {moved && <p className='conff-moved'>{t('moved')}</p>}
                            <span className='conff-count'>{t(wrong ? 'bar.wrong' : 'bar.count', { count })}</span>
                            <div className='conff-buttons'>
                                <Button.Text onClick={() => (setDrafts({}), setMoved(false))}>{t('bar.drop')}</Button.Text>
                                <Button disabled={wrong} onClick={() => setDialog('save')}>
                                    {t('bar.look')}
                                </Button>
                            </div>
                        </div>
                    )}
                </div>
            </div>
            {dialog === 'save' && work.length > 0 && <Saving server={uuid} work={work} running={running} canRestart={mayStart} save={save} onClose={() => setDialog(null)} />}
            {dialog === 'versions' && form && (
                <Versions
                    server={uuid}
                    file={file}
                    form={form}
                    canChange={mayChange(file)}
                    held={form.stopped && running}
                    onBack={(next) => {
                        got(file, next);
                        put(id, Object.fromEntries(Object.keys(drafts[id] ?? NONE).map((key) => [key, undefined])));
                        setDialog(null);
                        toast.success(t('versions.done'));
                    }}
                    onClose={() => setDialog(null)}
                />
            )}
            {dialog === 'sets' && form && (
                <Sets
                    form={form}
                    draft={drafts[id] ?? NONE}
                    take={(values) => {
                        const fields = new Map(fieldsOf(form).map((field) => [field.key, field]));
                        put(id, Object.fromEntries(Object.entries(values).map(([key, value]) => [key, JSON.stringify(fields.get(key)?.value) === JSON.stringify(value) ? undefined : value])));
                        setDialog(null);
                    }}
                    onClose={() => setDialog(null)}
                />
            )}
        </div>
</ServerContentBlock>
    );
}

function Trouble({ text, again, children }: { text: string; again: () => void; children?: React.ReactNode }) {
    const { t } = useWords();
    return (
        <Card className='conff-none'>
            <p>{text}</p>
            <div className='conff-buttons'>
                <Button onClick={again}>{t('again')}</Button>
                {children}
            </div>
        </Card>
    );
}

function Note({ text, button, busy, go }: { text: string; button: string | null; busy: boolean; go: () => void }) {
    return (
        <div className='conff-note'>
            <p>{text}</p>
            {button && (
                <Button.Text disabled={busy} onClick={go}>
                    {button}
                </Button.Text>
            )}
        </div>
    );
}

function Begin({ text, button, can, busy, go }: { text: string; button: string; can: boolean; busy: boolean; go: () => void }) {
    return (
        <Card className='conff-none'>
            <p>{text}</p>
            {can && (
                <Button disabled={busy} onClick={go}>
                    {button}
                </Button>
            )}
        </Card>
    );
}
