/**
 * What the panel answered, when a request to it failed: the panel's requests mark their errors with `isAxiosError`.
 * Asked here so that no copy of the request library has to come with the extension.
 */
export function answerOf<T>(error: unknown): { status?: number; data?: T } | undefined {
    const failed = error as { isAxiosError?: boolean; response?: { status?: number; data?: T } } | null | undefined;

    return failed?.isAxiosError === true ? failed.response : undefined;
}
