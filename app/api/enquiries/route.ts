import crypto from 'node:crypto';
import { NextRequest, NextResponse } from 'next/server';
import { mutateStore } from '@/lib/db';
import type { EnquiryRecord } from '@/lib/types';

const EMAIL_RE = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

function sanitizeSingleLine(value: unknown, maxLen: number): string {
  return String(value ?? '')
    .replace(/[\r\n]+/g, ' ')
    .trim()
    .slice(0, maxLen);
}

export async function POST(req: NextRequest) {
  try {
    const body = (await req.json()) as Record<string, unknown>;
    const senderName = sanitizeSingleLine(body.senderName, 120);
    const senderEmail = sanitizeSingleLine(body.senderEmail, 160);
    const senderPhone = sanitizeSingleLine(body.senderPhone, 24);
    const subject = sanitizeSingleLine(body.subject, 180);
    const message = String(body.message ?? '').trim().slice(0, 3000);

    const fieldErrors: Record<string, string> = {};
    if (senderName.length < 2) {
      fieldErrors.senderName = 'Please enter your name.';
    }
    if (!EMAIL_RE.test(senderEmail)) {
      fieldErrors.senderEmail = 'Please enter a valid email address.';
    }
    if (subject.length < 3) {
      fieldErrors.subject = 'Please enter a subject.';
    }
    if (message.length < 6) {
      fieldErrors.message = 'Please enter your message (at least 6 characters).';
    }

    if (Object.keys(fieldErrors).length > 0) {
      return NextResponse.json(
        { error: 'Please correct the highlighted fields.', fieldErrors },
        { status: 422 }
      );
    }

    const referenceCode = `ENQ-${new Date().getFullYear()}-${crypto
      .randomInt(1000, 9999)
      .toString()}`;

    const record: EnquiryRecord = {
      id: `enq-${crypto.randomUUID()}`,
      referenceCode,
      senderName,
      senderEmail,
      senderPhone,
      subject,
      message,
      status: 'New',
      createdAt: new Date().toISOString(),
    };

    await mutateStore((draft) => {
      draft.enquiries.unshift(record);
    });

    return NextResponse.json(
      {
        ok: true,
        referenceCode,
        enquiry: record,
      },
      { status: 201 }
    );
  } catch {
    return NextResponse.json(
      { error: 'Unable to record your message right now. Please try again.' },
      { status: 400 }
    );
  }
}
