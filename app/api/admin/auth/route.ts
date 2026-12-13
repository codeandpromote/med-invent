import { NextRequest, NextResponse } from 'next/server';
import {
  ADMIN_COOKIE_NAME,
  buildIframeSafeCookie,
  createAdminSessionToken,
  isAdminAuthenticated,
  verifyAdminCredentials,
} from '@/lib/auth';

function isHttpsRequest(req: NextRequest): boolean {
  const proto = req.headers.get('x-forwarded-proto');
  if (proto) {
    return proto.split(',')[0].trim().toLowerCase() === 'https';
  }
  return req.url.startsWith('https://');
}

export async function GET() {
  const authenticated = await isAdminAuthenticated();
  return NextResponse.json({ authenticated });
}

export async function POST(req: NextRequest) {
  try {
    const body = (await req.json()) as { email?: string; password?: string };
    const email = String(body.email ?? '');
    const password = String(body.password ?? '');

    if (!verifyAdminCredentials(email, password)) {
      return NextResponse.json(
        { error: 'Invalid administrator email or password.' },
        { status: 401 }
      );
    }

    const token = createAdminSessionToken();
    const res = NextResponse.json({ ok: true, authenticated: true, token });
    res.headers.append(
      'Set-Cookie',
      buildIframeSafeCookie(ADMIN_COOKIE_NAME, token, 60 * 60 * 12, isHttpsRequest(req))
    );
    return res;
  } catch {
    return NextResponse.json({ error: 'Invalid login payload.' }, { status: 400 });
  }
}

export async function DELETE(req: NextRequest) {
  const res = NextResponse.json({ ok: true, authenticated: false });
  res.headers.append(
    'Set-Cookie',
    buildIframeSafeCookie(ADMIN_COOKIE_NAME, '', 0, isHttpsRequest(req))
  );
  return res;
}
