import { useRef, useState } from 'react';
import { Alert, Button, Card, Dialog, http, Input, PageContentBlock, PageHeading, Select, Spinner, toast } from '@pterodactyl/sdk';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { isAxiosError } from 'axios';
import { useWords } from './words';

interface Game {
    id: string;
    of: string;
    name: string;
    paths: string[];
    fields: { key: string; name: string | null }[];
    own: boolean;
    replaces: boolean;
    by: string | null;
}
interface Lock {
    game: string;
    key: string;
    reason: string;
}
interface Data {
    games: Game[];
    locks: Lock[];
    keep: number;
}
interface Fault {
    at: string;
    why: string;
}

const base = '/api/admin/extensions/config';
const KEY = ['config', 'owner'];

export default function Owner() {
    const { t, silent, dir, problem } = useWords();
    const client = useQueryClient();
    const pick = useRef<HTMLInputElement>(null);
    const [faults, setFaults] = useState<{ file: string; all: Fault[] } | null>(null);
    const [leaving, setLeaving] = useState<Game | null>(null);
    const [adding, setAdding] = useState(false);
    const { data, error, refetch } = useQuery({ queryKey: KEY, queryFn: async () => (await http.get<Data>(base)).data });
    const send = useMutation({
        mutationFn: async (ask: () => Promise<{ data: Data }>) => (await ask()).data,
        onSuccess: (next) => {
            client.setQueryData(KEY, next);
            toast.success(t('saved'));
        },
    });
    const run = (ask: () => Promise<{ data: Data }>) => send.mutateAsync(ask).then(() => true, (failure) => (toast.error(problem(failure)), false));
    const upload = async (file: File) => {
        setFaults(null);
        try {
            await send.mutateAsync(async () => http.post<Data>(`${base}/games`, { text: await file.text() }));
        } catch (failure) {
            const all = isAxiosError<{ problems?: Fault[] }>(failure) ? failure.response?.data?.problems : undefined;
            if (all) setFaults({ file: file.name, all });
            else toast.error(problem(failure));
        }
    };
    const download = async (id: string) => {
        try {
            const { data: text } = await http.get<string>(`${base}/games/${id}`, { responseType: 'text', transformResponse: (one: string) => one });
            const link = document.createElement('a');
            link.href = URL.createObjectURL(new Blob([text], { type: 'application/json' }));
            link.download = `${id}.json`;
            link.click();
            URL.revokeObjectURL(link.href);
        } catch (failure) {
            toast.error(problem(failure));
        }
    };
    const locks = (all: Lock[]) => run(() => http.put<Data>(`${base}/locks`, { locks: all }));
    const nameOf = (lock: Lock) => {
        const game = data?.games.find((one) => one.id === lock.game);
        return { game: game ? `${game.of}: ${game.name}` : lock.game, name: game?.fields.find((one) => one.key === lock.key)?.name ?? lock.key };
    };

    if (silent) return <PageContentBlock title=''><Spinner size='large' centered /></PageContentBlock>;

    return (
        <PageContentBlock title={t('owner.title')}>
<div dir={dir}>
            <PageHeading title={t('owner.title')} description={t('owner.about')} />
            {error ? (
                <Card className='conff-none'>
                    <p>{problem(error)}</p>
                    <Button onClick={() => void refetch()}>{t('again')}</Button>
                </Card>
            ) : !data ? (
                <Spinner size='large' centered />
            ) : (
                <div className='conff-owner'>
                    <section>
                        <div className='conff-head'>
                            <div>
                                <h2 className='conff-title'>{t('owner.locks')}</h2>
                                <p className='conff-help'>{t('owner.locks_about')}</p>
                            </div>
                            <Button.Text onClick={() => setAdding(true)}>{t('owner.lock')}</Button.Text>
                        </div>
                        {data.locks.length === 0 ? (
                            <p className='conff-blank'>{t('owner.no_locks')}</p>
                        ) : (
                            <ul className='conff-list'>
                                {data.locks.map((lock) => {
                                    const shown = nameOf(lock);
                                    return (
                                        <li key={`${lock.game} ${lock.key}`}>
                                            <div>
                                                <span className='conff-name'>{shown.name}</span>
                                                <span className='conff-help'>{shown.game}</span>
                                                {lock.reason && <span className='conff-help'>{lock.reason}</span>}
                                            </div>
                                            <button type='button' className='conff-link' disabled={send.isPending} onClick={() => void locks(data.locks.filter((one) => one !== lock))}>
                                                {t('owner.unlock')}
                                            </button>
                                        </li>
                                    );
                                })}
                            </ul>
                        )}
                    </section>
                    <section>
                        <div className='conff-head'>
                            <div>
                                <h2 className='conff-title'>{t('owner.games')}</h2>
                                <p className='conff-help'>{t('owner.games_about')}</p>
                                {(window as unknown as { SiteConfiguration?: { extensions?: { id: string }[] } }).SiteConfiguration?.extensions?.some((one) => one.id === 'plans') && <p className='conff-help conff-plans-note'>{t('plans_note')}</p>}
                            </div>
                            <input ref={pick} type='file' accept='.json,application/json' hidden onChange={(event) => { const file = event.target.files?.[0]; event.target.value = ''; if (file) void upload(file); }} />
                            <Button.Text disabled={send.isPending} onClick={() => pick.current?.click()}>
                                {t('owner.add')}
                            </Button.Text>
                        </div>
                        {faults && (
                            <Alert type='danger' className='conff-faults'>
                                <div>
                                    <p>{t('owner.faults', { file: faults.file })}</p>
                                    <ul>
                                        {faults.all.map((one, n) => (
                                            <li key={n}>
                                                {one.at && <code dir='ltr'>{one.at}</code>} {t(`faults.${one.why}`)}
                                            </li>
                                        ))}
                                    </ul>
                                </div>
                            </Alert>
                        )}
                        <ul className='conff-list'>
                            {data.games.map((game) => (
                                <li key={game.id}>
                                    <div>
                                        <span className='conff-name'>{`${game.of}: ${game.name}`}</span>
                                        <code className='conff-key' dir='ltr'>
                                            {game.paths.join(', ') || t('startup')}
                                        </code>
                                        <span className='conff-help'>
                                            {t('owner.fields', { count: game.fields.length })} {game.own && t(game.replaces ? 'owner.replaces' : 'owner.own', { name: game.by ?? '' })}
                                        </span>
                                    </div>
                                    <div className='conff-buttons'>
                                        <button type='button' className='conff-link' onClick={() => void download(game.id)}>
                                            {t('owner.download')}
                                        </button>
                                        {game.own && (
                                            <button type='button' className='conff-link' onClick={() => setLeaving(game)}>
                                                {t('owner.remove')}
                                            </button>
                                        )}
                                    </div>
                                </li>
                            ))}
                        </ul>
                    </section>
                </div>
            )}
            {adding && data && <AddLock data={data} busy={send.isPending} onClose={() => setAdding(false)} add={async (lock) => { if (await locks([...data.locks.filter((one) => one.game !== lock.game || one.key !== lock.key), lock])) setAdding(false); }} />}
            <Dialog.Confirm open={leaving !== null} onClose={() => setLeaving(null)} title={t('owner.ask', { name: leaving ? `${leaving.of}: ${leaving.name}` : '' })} confirm={t('owner.remove')} pending={send.isPending} onConfirmed={() => void run(() => http.delete<Data>(`${base}/games/${leaving!.id}`)).then(() => setLeaving(null))}>
                {t(leaving?.replaces ? 'owner.ask_ours' : 'owner.ask_text')}
            </Dialog.Confirm>
        </div>
</PageContentBlock>
    );
}

function AddLock({ data, busy, add, onClose }: { data: Data; busy: boolean; add: (lock: Lock) => Promise<void>; onClose: () => void }) {
    const { t, dir } = useWords();
    const [game, setGame] = useState(data.games[0]!.id);
    const [key, setKey] = useState('');
    const [reason, setReason] = useState('');
    const fields = data.games.find((one) => one.id === game)?.fields ?? [];
    return (
        <Dialog open onClose={onClose} title={<span className='conff-heading' dir={dir}>{t('owner.lock')}</span>}>
            <div className='conff-dialog' dir={dir}>
                <div>
                    <label className='conff-name' htmlFor='conff-lock-game'>{t('files')}</label>
                    <Select id='conff-lock-game' value={game} options={data.games.map((one) => ({ value: one.id, label: `${one.of}: ${one.name}` }))} onChange={(value) => (setGame(String(value)), setKey(''))} />
                </div>
                <div>
                    <label className='conff-name' htmlFor='conff-lock-key'>{t('owner.setting')}</label>
                    <Select id='conff-lock-key' value={key} placeholder={t('owner.choose')} options={fields.map((one) => ({ value: one.key, label: one.name ? `${one.name} (${one.key})` : one.key }))} onChange={(value) => setKey(String(value))} />
                </div>
                <div>
                    <label className='conff-name' htmlFor='conff-lock-why'>{t('owner.reason')}</label>
                    <Input id='conff-lock-why' value={reason} maxLength={300} onChange={(event) => setReason(event.target.value)} />
                    <p className='conff-help'>{t('owner.reason_about')}</p>
                </div>
            </div>
            <Dialog.Footer>
                <div className='conff-foot' dir={dir}>
                <Button.Text onClick={onClose}>{t('cancel')}</Button.Text>
                <Button disabled={busy || key === ''} onClick={() => void add({ game, key, reason: reason.trim() })}>
                    {t('owner.lock_go')}
                </Button>
                </div>
            </Dialog.Footer>
        </Dialog>
    );
}
