'use client';

/**
 * In-memory admin bearer token holder for reliable authentication inside
 * cross-site preview iframes where third-party cookies may be restricted.
 * Intentionally kept in JS memory only (never written to localStorage/sessionStorage).
 */
let memoryAdminToken: string | null = null;

export function setAdminToken(token: string | null): void {
  memoryAdminToken = token && token.trim() ? token.trim() : null;
}

export function clearAdminToken(): void {
  memoryAdminToken = null;
}

export function adminFetch(
  input: RequestInfo | URL,
  init: RequestInit = {}
): Promise<Response> {
  const headers = new Headers(init.headers);
  if (memoryAdminToken && !headers.has('Authorization')) {
    headers.set('Authorization', `Bearer ${memoryAdminToken}`);
  }
  return fetch(input, {
    ...init,
    headers,
    credentials: 'include',
  });
}
