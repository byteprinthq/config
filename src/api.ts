import { http } from '@pterodactyl/sdk';

export type Value = string | string[];
export type Kind = 'switch' | 'int' | 'number' | 'text' | 'secret' | 'choice' | 'list' | 'motd';

export interface Field {
    key: string;
    name?: string;
    help?: string;
    kind: Kind;
    /** Missing when the setting is not in the file. */
    value?: Value;
    /** A secret that is in the file. What it is has a request of its own. */
    set?: boolean;
    default?: Value;
    choices?: { value: string; name: string }[];
    closed?: 'twice' | 'shape' | 'fixed';
    lock?: { by: 'owner' | 'panel'; reason: string };
    said?: string;
    min?: number;
    max?: number;
    unit?: string;
    words?: string[];
    since?: string;
    until?: string;
    pattern?: string;
    long?: number;
    filled?: boolean;
}
export interface FileEntry {
    game: string;
    of: string;
    name: string;
    path: string;
    state: 'ready' | 'missing';
    template: boolean;
}
export interface Overview {
    files: FileEntry[];
    icon: boolean;
    can: { read: boolean; change: boolean; write: boolean; create: boolean; delete: boolean; startup: boolean };
}
export interface ReadySet {
    name: string;
    about: string;
    values: { key: string; value: Value }[];
}
export interface FileForm {
    game: string;
    of: string;
    name: string;
    path: string;
    about: string | null;
    stopped: boolean;
    own: boolean;
    sources: string[];
    empty: boolean;
    hash: string;
    saved_ago: number | null;
    groups: { name: string | null; fields: Field[] }[];
    more: number;
    sets: ReadySet[];
}
export interface Lines {
    line: number;
    before: string[];
    after: string[];
}
export interface Compared {
    changes: { key: string; before: Value | null; after: Value }[];
    lines: Lines[];
}
export interface Version {
    id: number;
    way: 'change' | 'back' | 'icon';
    by: string;
    changed: string[];
    size: number;
    at: string;
}
export interface Icon {
    icon: string | null;
    back: boolean;
}
export type Draft = Record<string, Value>;

const base = (server: string) => `/api/client/servers/${server}/extensions/config`;
const file = ({ game, path }: { game: string; path: string }) => ({ game, path });
const list = (draft: Draft) => Object.entries(draft).map(([key, value]) => ({ key, value }));

export const api = {
    overview: async (server: string) => (await http.get<Overview>(base(server))).data,
    form: async (server: string, of: FileEntry) => (await http.get<FileForm>(`${base(server)}/file`, { params: file(of) })).data,
    secret: async (server: string, of: FileEntry, key: string) => (await http.post<{ value: string }>(`${base(server)}/secret`, { ...file(of), key })).data.value,
    compare: async (server: string, of: FileEntry, values: Draft) => (await http.post<Compared>(`${base(server)}/compare`, { ...file(of), values: list(values) })).data,
    save: async (server: string, of: FileEntry, hash: string, values: Draft) => (await http.put<FileForm>(`${base(server)}/file`, { ...file(of), hash, values: list(values) })).data,
    begin: async (server: string, of: FileEntry) => (await http.post<FileForm>(`${base(server)}/begin`, file(of))).data,
    versions: async (server: string, of: FileEntry) => (await http.get<{ versions: Version[] }>(`${base(server)}/versions`, { params: file(of) })).data.versions,
    version: async (server: string, of: FileEntry, id: number) => (await http.get<Version & Compared>(`${base(server)}/versions/${id}`, { params: file(of) })).data,
    back: async (server: string, of: FileEntry, id: number, hash: string) => (await http.post<FileForm>(`${base(server)}/versions/${id}/back`, { ...file(of), hash })).data,
    icon: async (server: string) => (await http.get<Icon>(`${base(server)}/icon`)).data,
    putIcon: async (server: string, picture: File) => {
        const body = new FormData();
        body.append('picture', picture);
        return (await http.post<Icon>(`${base(server)}/icon`, body)).data;
    },
    dropIcon: async (server: string) => (await http.delete<Icon>(`${base(server)}/icon`)).data,
    oldIcon: async (server: string) => (await http.post<Icon>(`${base(server)}/icon/back`)).data,
};

export const idOf = (of: { game: string; path: string }): string => `${of.game}|${of.path}`;
export const fieldsOf = (form: FileForm): Field[] => form.groups.flatMap((group) => group.fields);
export const isThere = (field: Field): boolean => field.value !== undefined || field.set === true;
export const alike = (a: Value | undefined, b: Value | undefined): boolean => (Array.isArray(a) && Array.isArray(b) ? a.length === b.length && a.every((one, n) => one === b[n]) : a === b);
/** "world-settings.default.item-despawn-rate" is called "item-despawn-rate". */
export const tail = (key: string): string => key.replace(/^\[[^\]]*\]/, '').split('.').pop() || key;
export const titleOf = (field: Field): string => field.name ?? tail(field.key);
