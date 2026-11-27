'use client';

import { useState } from 'react';
import { Check, Copy, ExternalLink, Mail, Send, X } from 'lucide-react';

interface EmailComposeModalProps {
  recipientEmail: string;
  companyName: string;
  onClose: () => void;
}

export function EmailComposeModal({
  recipientEmail,
  companyName,
  onClose,
}: EmailComposeModalProps) {
  const [senderName, setSenderName] = useState('');
  const [senderEmail, setSenderEmail] = useState('');
  const [senderPhone, setSenderPhone] = useState('');
  const [subject, setSubject] = useState(
    'Product / Order Enquiry — Pupil Expanders & B-HEX 23G Forceps'
  );
  const [message, setMessage] = useState('');
  const [submitting, setSubmitting] = useState(false);
  const [error, setError] = useState('');
  const [fieldErrors, setFieldErrors] = useState<Record<string, string>>({});
  const [sentRef, setSentRef] = useState<string | null>(null);
  const [copiedEmail, setCopiedEmail] = useState(false);

  const composedBody = [
    message.trim(),
    '',
    senderName.trim() ? `Name: ${senderName.trim()}` : '',
    senderEmail.trim() ? `Email: ${senderEmail.trim()}` : '',
    senderPhone.trim() ? `Phone: ${senderPhone.trim()}` : '',
  ]
    .filter((line, idx, arr) => !(line === '' && arr[idx - 1] === ''))
    .join('\n')
    .trim();

  const mailtoHref = `mailto:${encodeURIComponent(recipientEmail)}?subject=${encodeURIComponent(
    subject.trim() || 'Enquiry — Med Invent Devices'
  )}&body=${encodeURIComponent(composedBody)}`;

  const gmailHref = `https://mail.google.com/mail/?view=cm&fs=1&to=${encodeURIComponent(
    recipientEmail
  )}&su=${encodeURIComponent(
    subject.trim() || 'Enquiry — Med Invent Devices'
  )}&body=${encodeURIComponent(composedBody)}`;

  async function handleCopyEmail() {
    try {
      await navigator.clipboard.writeText(recipientEmail);
      setCopiedEmail(true);
      setTimeout(() => setCopiedEmail(false), 2000);
    } catch {
      // Clipboard unavailable in restricted context
    }
  }

  async function handleSubmit(e: React.FormEvent) {
    e.preventDefault();
    setSubmitting(true);
    setError('');
    setFieldErrors({});
    try {
      const res = await fetch('/api/enquiries', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
          senderName,
          senderEmail,
          senderPhone,
          subject,
          message,
        }),
      });
      const data = (await res.json()) as {
        ok?: boolean;
        referenceCode?: string;
        error?: string;
        fieldErrors?: Record<string, string>;
      };
      if (!res.ok) {
        setError(data.error ?? 'Please check the highlighted fields.');
        setFieldErrors(data.fieldErrors ?? {});
        return;
      }
      setSentRef(data.referenceCode ?? 'SUBMITTED');
    } catch {
      setError('Unable to send right now. You can also use Compose in Gmail or Mail App below.');
    } finally {
      setSubmitting(false);
    }
  }

  return (
    <div
      className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4"
      role="dialog"
      aria-modal="true"
      aria-labelledby="compose-email-title"
    >
      <div className="flex max-h-[92vh] w-full max-w-xl flex-col overflow-hidden rounded-xl border border-slate-200 bg-white shadow-xl">
        <div className="flex items-center justify-between gap-4 border-b border-slate-200 bg-slate-50 px-5 py-3.5">
          <div className="flex items-center gap-2.5">
            <div className="flex h-8 w-8 items-center justify-center rounded-lg bg-[#1D4ED8] text-white">
              <Mail className="h-4 w-4" />
            </div>
            <div>
              <h2
                id="compose-email-title"
                className="font-display text-base font-bold text-slate-900"
              >
                Compose Email to {companyName}
              </h2>
              <p className="text-xs text-slate-500">
                Send a message directly to our office or open in your preferred email client
              </p>
            </div>
          </div>
          <button
            type="button"
            aria-label="Close email composer"
            onClick={onClose}
            className="rounded-lg p-1.5 text-slate-500 hover:bg-slate-200/70 hover:text-slate-900"
          >
            <X className="h-5 w-5" />
          </button>
        </div>

        <div className="overflow-y-auto p-5">
          {/* Recipient Bar */}
          <div className="mb-4 flex flex-wrap items-center justify-between gap-2 rounded-lg border border-slate-200 bg-slate-50 px-3.5 py-2.5 text-xs">
            <div className="flex items-center gap-2">
              <span className="font-semibold text-slate-500">To:</span>
              <span className="font-mono font-semibold text-[#1D4ED8]">
                {recipientEmail}
              </span>
            </div>
            <button
              type="button"
              onClick={() => void handleCopyEmail()}
              className="inline-flex items-center gap-1 rounded-md border border-slate-300 bg-white px-2.5 py-1 text-[11px] font-semibold text-slate-700 hover:bg-slate-100"
            >
              {copiedEmail ? (
                <>
                  <Check className="h-3 w-3 text-emerald-600" />
                  <span>Copied</span>
                </>
              ) : (
                <>
                  <Copy className="h-3 w-3" />
                  <span>Copy Address</span>
                </>
              )}
            </button>
          </div>

          {sentRef ? (
            <div className="rounded-xl border border-emerald-200 bg-emerald-50 p-5 text-center">
              <p className="text-sm font-bold text-emerald-900">
                Message Sent to Med Invent Devices Office
              </p>
              <p className="mt-1 text-xs text-emerald-800">
                Reference: <span className="font-mono font-semibold">{sentRef}</span> · Our
                team will reply to <span className="font-semibold">{senderEmail}</span>.
              </p>
              <div className="mt-4 flex flex-wrap justify-center gap-2">
                <a
                  href={gmailHref}
                  target="_blank"
                  rel="noopener noreferrer"
                  className="inline-flex items-center gap-1.5 rounded-lg border border-emerald-300 bg-white px-3.5 py-2 text-xs font-semibold text-emerald-900 hover:bg-emerald-100/60"
                >
                  <ExternalLink className="h-3.5 w-3.5" />
                  <span>Also Open in Gmail</span>
                </a>
                <button
                  type="button"
                  onClick={onClose}
                  className="rounded-lg bg-[#0F172A] px-4 py-2 text-xs font-semibold text-white hover:bg-slate-800"
                >
                  Done
                </button>
              </div>
            </div>
          ) : (
            <form onSubmit={handleSubmit} noValidate className="space-y-3.5">
              <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                <div>
                  <label
                    htmlFor="enq-name"
                    className="block text-xs font-semibold text-slate-700"
                  >
                    Your Name *
                  </label>
                  <input
                    id="enq-name"
                    type="text"
                    required
                    value={senderName}
                    onChange={(e) => setSenderName(e.target.value)}
                    placeholder="Dr. / Hospital Contact Name"
                    className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900 focus:border-[#1D4ED8] focus:outline-none"
                  />
                  {fieldErrors.senderName ? (
                    <p className="mt-1 text-[11px] text-red-700">
                      {fieldErrors.senderName}
                    </p>
                  ) : null}
                </div>
                <div>
                  <label
                    htmlFor="enq-email"
                    className="block text-xs font-semibold text-slate-700"
                  >
                    Your Email *
                  </label>
                  <input
                    id="enq-email"
                    type="email"
                    required
                    value={senderEmail}
                    onChange={(e) => setSenderEmail(e.target.value)}
                    placeholder="doctor@hospital.in"
                    className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900 focus:border-[#1D4ED8] focus:outline-none"
                  />
                  {fieldErrors.senderEmail ? (
                    <p className="mt-1 text-[11px] text-red-700">
                      {fieldErrors.senderEmail}
                    </p>
                  ) : null}
                </div>
              </div>

              <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                <div>
                  <label
                    htmlFor="enq-phone"
                    className="block text-xs font-semibold text-slate-700"
                  >
                    Phone / WhatsApp (Optional)
                  </label>
                  <input
                    id="enq-phone"
                    type="tel"
                    value={senderPhone}
                    onChange={(e) => setSenderPhone(e.target.value)}
                    placeholder="10-digit mobile number"
                    className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900 focus:border-[#1D4ED8] focus:outline-none"
                  />
                </div>
                <div>
                  <label
                    htmlFor="enq-subject"
                    className="block text-xs font-semibold text-slate-700"
                  >
                    Subject *
                  </label>
                  <input
                    id="enq-subject"
                    type="text"
                    required
                    value={subject}
                    onChange={(e) => setSubject(e.target.value)}
                    className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900 focus:border-[#1D4ED8] focus:outline-none"
                  />
                  {fieldErrors.subject ? (
                    <p className="mt-1 text-[11px] text-red-700">
                      {fieldErrors.subject}
                    </p>
                  ) : null}
                </div>
              </div>

              <div>
                <label
                  htmlFor="enq-message"
                  className="block text-xs font-semibold text-slate-700"
                >
                  Message *
                </label>
                <textarea
                  id="enq-message"
                  rows={4}
                  required
                  value={message}
                  onChange={(e) => setMessage(e.target.value)}
                  placeholder="Write your order query, quotation request, or clinical question..."
                  className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900 focus:border-[#1D4ED8] focus:outline-none"
                />
                {fieldErrors.message ? (
                  <p className="mt-1 text-[11px] text-red-700">
                    {fieldErrors.message}
                  </p>
                ) : null}
              </div>

              {error ? (
                <p className="rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-xs font-medium text-red-700">
                  {error}
                </p>
              ) : null}

              <div className="flex flex-wrap items-center justify-between gap-2 border-t border-slate-100 pt-3">
                <div className="flex flex-wrap items-center gap-2">
                  <a
                    href={mailtoHref}
                    target="_blank"
                    rel="noopener noreferrer"
                    className="inline-flex items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs font-semibold text-slate-800 hover:bg-slate-50"
                  >
                    <Mail className="h-3.5 w-3.5 text-[#1D4ED8]" />
                    <span>Open Mail App</span>
                  </a>
                  <a
                    href={gmailHref}
                    target="_blank"
                    rel="noopener noreferrer"
                    className="inline-flex items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs font-semibold text-slate-800 hover:bg-slate-50"
                  >
                    <ExternalLink className="h-3.5 w-3.5 text-[#1D4ED8]" />
                    <span>Compose in Gmail</span>
                  </a>
                </div>

                <button
                  type="submit"
                  disabled={submitting}
                  className="inline-flex items-center gap-1.5 rounded-lg bg-[#1D4ED8] px-4 py-2 text-xs font-semibold text-white hover:bg-[#1E40AF] disabled:opacity-60"
                >
                  <Send className="h-3.5 w-3.5" />
                  <span>{submitting ? 'Sending...' : 'Send Message'}</span>
                </button>
              </div>
            </form>
          )}
        </div>
      </div>
    </div>
  );
}
