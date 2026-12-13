import crypto from 'node:crypto';
import { cookies, headers } from 'next/headers';

export const ADMIN_COOKIE_NAME = 'mid_admin_session';
export const PORTAL_COOKIE_NAME = 'mid_portal_access';

const ADMIN_EMAIL = process.env.ADMIN_EMAIL || 'admin@medinventdevices.com';
const ADMIN_PASSWORD = process.env.ADMIN_PASSWORD || 'MedInvent@2026';

const globalForSecret = globalThis as unknown as { __midSessionSecret?: string };
function getSessionSecret(): string {
  if (process.env.SESSION_SECRET && process.env.SESSION_SECRET.trim().length >= 16) {
    return process.env.SESSION_SECRET.trim();
  }
  if (!globalForSecret.__midSessionSecret) {
    globalForSecret.__midSessionSecret = crypto.randomBytes(32).toString('hex');
  }
  return globalForSecret.__midSessionSecret;
}

function signPayload(payload: string): string {
  return crypto
    .createHmac('sha256', getSessionSecret())
    .update(payload)
    .digest('hex');
}

export function verifyAdminCredentials(email: string, password: string): boolean {
  return (
    email.trim().toLowerCase() === ADMIN_EMAIL.toLowerCase() &&
    password === ADMIN_PASSWORD
  );
}

export function createAdminSessionToken(): string {
  const issuedAt = Date.now().toString();
  const payload = `admin:${issuedAt}`;
  const sig = signPayload(payload);
  return `${payload}.${sig}`;
}

export function verifyAdminSessionToken(token: string | undefined): boolean {
  if (!token) return false;
  const parts = token.split('.');
  if (parts.length !== 2) return false;
  const [payload, sig] = parts;
  if (!payload.startsWith('admin:')) return false;
  const expected = signPayload(payload);
  try {
    const sigBuf = Buffer.from(sig);
    const expBuf = Buffer.from(expected);
    if (sigBuf.length !== expBuf.length) return false;
    return crypto.timingSafeEqual(sigBuf, expBuf);
  } catch {
    return false;
  }
}

export async function isAdminAuthenticated(): Promise<boolean> {
  const hdrs = await headers();
  const authHeader = hdrs.get('authorization') || '';
  if (authHeader.startsWith('Bearer ')) {
    const bearer = authHeader.slice(7).trim();
    if (verifyAdminSessionToken(bearer)) {
      return true;
    }
  }
  const cookieStore = await cookies();
  const token = cookieStore.get(ADMIN_COOKIE_NAME)?.value;
  return verifyAdminSessionToken(token);
}

export function buildIframeSafeCookie(
  name: string,
  value: string,
  maxAgeSeconds: number,
  isHttps: boolean
): string {
  const attrs = [
    `${name}=${encodeURIComponent(value)}`,
    'Path=/',
    'HttpOnly',
    `Max-Age=${maxAgeSeconds}`,
  ];
  if (isHttps) {
    attrs.push('Secure', 'SameSite=None', 'Partitioned');
  } else {
    attrs.push('SameSite=Lax');
  }
  return attrs.join('; ');
}

export function createPortalAccessToken(passcode: string): string {
  return signPayload(`portal:${passcode}`);
}

export function verifyPortalAccessToken(
  token: string | undefined,
  expectedPasscode: string
): boolean {
  if (!token) return false;
  const expected = signPayload(`portal:${expectedPasscode}`);
  try {
    const tokBuf = Buffer.from(token);
    const expBuf = Buffer.from(expected);
    if (tokBuf.length !== expBuf.length) return false;
    return crypto.timingSafeEqual(tokBuf, expBuf);
  } catch {
    return false;
  }
}
