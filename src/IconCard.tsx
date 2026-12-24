import { useRef } from 'react';
import { Button, toast } from '@pterodactyl/sdk';
import { useMutation, useQueryClient } from '@tanstack/react-query';
import { api, type Icon } from './api';
import { useWords } from './words';

/** The picture beside the server in the list of the game. The panel makes it 64 by 64 of any picture. */
export default function IconCard({ server, icon, canChange, canDrop }: { server: string; icon: Icon; canChange: boolean; canDrop: boolean }) {
    const { t, problem } = useWords();
    const pick = useRef<HTMLInputElement>(null);
    const client = useQueryClient();
    const { mutate, isPending } = useMutation({
        mutationFn: (what: File | 'drop' | 'back') => (what === 'drop' ? api.dropIcon(server) : what === 'back' ? api.oldIcon(server) : api.putIcon(server, what)),
        onSuccess: (next) => {
            client.setQueryData(['config', server, 'icon'], next);
            toast.success(t('icon.saved'));
        },
        onError: (error) => toast.error(problem(error)),
    });

    return (
        <div className='conff-field conff-iconcard'>
            <div className='conff-what'>
                <span className='conff-name'>{t('icon.title')}</span>
                {canChange && <p className='conff-help'>{t('icon.about')}</p>}
            </div>
            <div className='conff-control conff-icon'>
                {icon.icon ? <img key={icon.icon.slice(-40)} src={`data:image/png;base64,${icon.icon}`} alt={t('icon.title')} width={64} height={64} /> : <span className='conff-noicon' />}
                {canChange && (
                    <div className='conff-buttons'>
                        <input ref={pick} type='file' accept='image/png,image/jpeg,image/webp,image/gif' hidden onChange={(event) => { const file = event.target.files?.[0]; event.target.value = ''; if (file) mutate(file); }} />
                        <Button.Text disabled={isPending} onClick={() => pick.current?.click()}>
                            {t('icon.choose')}
                        </Button.Text>
                        {canDrop && icon.icon && (
                            <button type='button' className='conff-link' disabled={isPending} onClick={() => mutate('drop')}>
                                {t('icon.drop')}
                            </button>
                        )}
                        {canDrop && icon.back && (
                            <button type='button' className='conff-link' disabled={isPending} onClick={() => mutate('back')}>
                                {t('icon.back')}
                            </button>
                        )}
                    </div>
                )}
            </div>
        </div>
    );
}
