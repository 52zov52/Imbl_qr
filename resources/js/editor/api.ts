import type { MediaAsset, MediaPagination, PageDocument, PageSeo } from './types';

export class ApiError extends Error {
    readonly code: string;
    readonly status: number;
    readonly details?: unknown;
    readonly cause?: unknown;

    public constructor(code: string, message: string, status: number, details?: unknown, cause?: unknown) {
        super(message);
        this.name = 'ApiError';
        this.code = code;
        this.status = status;
        this.details = details;
        this.cause = cause;
    }
}

export interface EditorApi {
    acquireLock(sessionToken: string): Promise<{ locked: true; expiresAt: string | null }>;
    heartbeat(sessionToken: string): Promise<{ locked: true }>;
    releaseLock(sessionToken: string): Promise<{ locked: false }>;
    releaseLockOnUnload(sessionToken: string): void;
    getDocument(): Promise<{ document: PageDocument; versionId: string | number | null; versionNumber: number | null; updatedAt: string | null; status: string }>;
    saveDocument(payload: {
        document: PageDocument;
        kind: 'auto' | 'manual';
        label?: string;
        session_token: string;
    }): Promise<{ saved: boolean; savedAt: string | null; versionId: string | number | null; versionNumber: number | null; title: string }>;
    publish(sessionToken: string): Promise<{ published: boolean; publishedAt: string | null; publicUrl: string; versionNumber: number | null }>;
    listMedia(query: { q?: string; kind?: string; page?: number }): Promise<{ data: MediaAsset[]; pagination: MediaPagination }>;
    uploadMedia(file: File, options?: MediaUploadOptions): Promise<MediaAsset>;
}

export interface MediaUploadOptions {
    onProgress?(percent: number): void;
    signal?: AbortSignal;
}

interface ErrorPayload {
    error?: { code?: string; message?: string; details?: unknown };
}

function uploadFile<T>(url: string, form: FormData, csrf: string, options: MediaUploadOptions = {}): Promise<T> {
    return new Promise<T>((resolve, reject) => {
        const xhr = new XMLHttpRequest();
        const onAbort = (): void => xhr.abort();
        const cleanup = (): void => options.signal?.removeEventListener('abort', onAbort);

        xhr.open('POST', url);
        xhr.timeout = 30 * 60 * 1000;
        xhr.withCredentials = true;
        xhr.setRequestHeader('X-CSRF-TOKEN', csrf);
        xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');

        xhr.upload.onprogress = (event): void => {
            if (!event.lengthComputable || event.total <= 0) {
                return;
            }
            options.onProgress?.(Math.min(100, Math.max(0, Math.round((event.loaded / event.total) * 100))));
        };
        xhr.onload = (): void => {
            cleanup();
            options.onProgress?.(100);

            let payload: unknown = null;
            if (xhr.responseText !== '') {
                try {
                    payload = JSON.parse(xhr.responseText) as unknown;
                } catch {
                    payload = null;
                }
            }

            if (xhr.status >= 200 && xhr.status < 300) {
                resolve(payload as T);

                return;
            }

            const errorPayload = payload as ErrorPayload | null;
            reject(new ApiError(
                errorPayload?.error?.code ?? `HTTP_${xhr.status}`,
                errorPayload?.error?.message ?? `Ошибка сервера (${xhr.status}).`,
                xhr.status,
                errorPayload?.error?.details,
            ));
        };
        xhr.onerror = (): void => {
            cleanup();
            reject(new ApiError('NETWORK', 'Нет связи с сервером. Проверьте соединение.', 0));
        };
        xhr.ontimeout = (): void => {
            cleanup();
            reject(new ApiError('UPLOAD_TIMEOUT', 'Загрузка прервана: сервер не ответил вовремя. Проверьте соединение и попробуйте снова.', 0));
        };
        xhr.onabort = (): void => {
            cleanup();
            reject(new ApiError('UPLOAD_ABORTED', 'Загрузка отменена.', 0));
        };

        if (options.signal?.aborted) {
            reject(new ApiError('UPLOAD_ABORTED', 'Загрузка отменена.', 0));

            return;
        }
        options.signal?.addEventListener('abort', onAbort, { once: true });
        xhr.send(form);
    });
}

/** All editor JSON calls live under the versioned internal admin prefix. */
const pagesBase = (pageId: string): string => `/api/v1/admin/pages/${encodeURIComponent(pageId)}/editor`;
export const MEDIA_ENDPOINT = '/api/v1/admin/media';

export function createApi(pageId: string, csrf: string): EditorApi {
    const base = pagesBase(pageId);

    const request = async <T>(url: string, init: RequestInit = {}): Promise<T> => {
        const headers: Record<string, string> = {
            'X-CSRF-TOKEN': csrf,
            'X-Requested-With': 'XMLHttpRequest',
        };

        if (init.body !== undefined && !(init.body instanceof FormData)) {
            headers['Content-Type'] = 'application/json';
        }
        if (init.headers) {
            Object.assign(headers, init.headers as Record<string, string>);
        }

        let response: Response;
        try {
            response = await fetch(url, {
                ...init,
                credentials: 'same-origin',
                headers,
            });
        } catch (error) {
            throw new ApiError('NETWORK', 'Нет связи с сервером. Проверьте соединение.', 0, undefined, error);
        }

        const text = await response.text();
        let payload: unknown = null;
        if (text !== '') {
            try {
                payload = JSON.parse(text) as unknown;
            } catch {
                payload = null;
            }
        }

        if (!response.ok) {
            const errorPayload = payload as ErrorPayload | null;
            throw new ApiError(
                errorPayload?.error?.code ?? `HTTP_${response.status}`,
                errorPayload?.error?.message ?? `Ошибка сервера (${response.status}).`,
                response.status,
                errorPayload?.error?.details,
            );
        }

        return payload as T;
    };

    const post = <T>(url: string, body: unknown): Promise<T> =>
        request<T>(url, { method: 'POST', body: JSON.stringify(body) });

    const unwrap = <T>(wrapper: { data: T }): T => wrapper.data;

    return {
        async acquireLock(sessionToken) {
            return unwrap(await post<{ data: { locked: true; expiresAt: string | null } }>(`${base}/lock`, { session_token: sessionToken }));
        },
        async heartbeat(sessionToken) {
            return unwrap(await post<{ data: { locked: true } }>(`${base}/heartbeat`, { session_token: sessionToken }));
        },
        async releaseLock(sessionToken) {
            return unwrap(
                await request<{ data: { locked: false } }>(`${base}/lock`, {
                    method: 'DELETE',
                    body: JSON.stringify({ session_token: sessionToken }),
                }),
            );
        },
        releaseLockOnUnload(sessionToken) {
            // Unload is the one place where a POST FormData fallback is required:
            // DELETE cannot be sent with sendBeacon, and the release endpoint is
            // available both as DELETE /lock and POST /lock/release.
            const form = new FormData();
            form.append('session_token', sessionToken);
            form.append('_token', csrf);
            const releaseUrl = `${base}/lock/release`;
            const headers = {
                'X-CSRF-TOKEN': csrf,
                'X-Requested-With': 'XMLHttpRequest',
            };

            let sent = false;
            if (typeof fetch === 'function') {
                try {
                    void fetch(releaseUrl, {
                        method: 'POST',
                        credentials: 'same-origin',
                        keepalive: true,
                        headers,
                        body: form,
                    }).catch(() => undefined);
                    sent = true;
                } catch {
                    sent = false;
                }
            }
            if (!sent && typeof navigator !== 'undefined' && typeof navigator.sendBeacon === 'function') {
                try {
                    navigator.sendBeacon(releaseUrl, form);
                } catch {
                    // Page is unloading; no further recovery is possible.
                }
            }
        },
        async getDocument() {
            return unwrap(
                await request<{
                    data: { document: PageDocument; versionId: string | number | null; versionNumber: number | null; updatedAt: string | null; status: string };
                }>(`${base}/document`),
            );
        },
        async saveDocument(payload) {
            return unwrap(
                await request<{
                    data: { saved: boolean; savedAt: string | null; versionId: string | number | null; versionNumber: number | null; title: string };
                }>(`${base}/document`, { method: 'PUT', body: JSON.stringify(payload) }),
            );
        },
        async publish(sessionToken) {
            return unwrap(
                await post<{ data: { published: boolean; publishedAt: string | null; publicUrl: string; versionNumber: number | null } }>(`${base}/publish`, {
                    session_token: sessionToken,
                }),
            );
        },
        async listMedia(query) {
            const params = new URLSearchParams();
            if (query.q) {
                params.set('q', query.q);
            }
            if (query.kind && query.kind !== 'all') {
                params.set('kind', query.kind);
            }
            if (query.page && query.page > 1) {
                params.set('page', String(query.page));
            }
            const suffix = params.toString();

            return request<{ data: MediaAsset[]; pagination: MediaPagination }>(`${MEDIA_ENDPOINT}${suffix ? `?${suffix}` : ''}`);
        },
        async uploadMedia(file, options) {
            const form = new FormData();
            form.append('file', file);

            return unwrap(await uploadFile<{ data: MediaAsset }>(MEDIA_ENDPOINT, form, csrf, options));
        },
    };
}

export function errorMessage(error: unknown): string {
    if (error instanceof ApiError) {
        return error.message;
    }
    if (error instanceof Error) {
        return error.message;
    }

    return 'Неизвестная ошибка.';
}

export function errorCode(error: unknown): string {
    return error instanceof ApiError ? error.code : 'UNKNOWN';
}

export type { PageSeo };
