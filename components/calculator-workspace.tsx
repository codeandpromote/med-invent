'use client';

import { useCallback, useEffect, useMemo, useState } from 'react';
import Link from 'next/link';
import {
  ArrowDown,
  BookOpen,
  Download,
  ExternalLink,
  FileText,
  Mail,
  Phone,
  ShieldCheck,
  Truck,
  X,
} from 'lucide-react';
import { calculateOrderBreakdown, formatINR } from '@/lib/pricing';
import type {
  ComboPack,
  ComboSuggestion,
  Product,
  SiteSettings,
} from '@/lib/types';
import { ComboPackGrid } from './combo-pack-grid';
import { CustomerPortalGate } from './customer-portal-gate';
import { EmailComposeModal } from './email-compose-modal';
import { OrderSummaryCheckout } from './order-summary-checkout';
import { ProductConfiguratorCard } from './product-configurator-card';
import {
  ASSET_PATHS,
  HeroDeviceVisual,
  OfficialRateCardPreview,
  ReadyReckonerPreview,
  StockingGuidePreview,
} from './product-visuals';

interface CatalogResponse {
  products: Product[];
  combos: ComboPack[];
  settings: Omit<SiteSettings, 'portalPasscode'>;
  portalUnlocked: boolean;
}

export function CalculatorWorkspace() {
  const [catalog, setCatalog] = useState<CatalogResponse | null>(null);
  const [loading, setLoading] = useState(true);
  const [loadError, setLoadError] = useState('');
  const [productQuantities, setProductQuantities] = useState<Record<string, number>>({});
  const [comboQuantities, setComboQuantities] = useState<Record<string, number>>({});
  const [showRateCard, setShowRateCard] = useState(false);
  const [activeResourceModal, setActiveResourceModal] = useState<
    null | 'catalogue' | 'ready-reckoner' | 'stocking-guide'
  >(null);
  const [showEmailCompose, setShowEmailCompose] = useState(false);

  const fetchCatalog = useCallback(async () => {
    try {
      const res = await fetch('/api/catalog', { cache: 'no-store' });
      if (!res.ok) throw new Error('Failed to load catalog');
      const data = (await res.json()) as CatalogResponse;
      setLoadError('');
      setCatalog(data);
    } catch {
      setLoadError('Unable to load Med Invent Devices pricing catalog.');
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => {
    let active = true;
    (async () => {
      try {
        const res = await fetch('/api/catalog', { cache: 'no-store' });
        if (!res.ok) throw new Error('Failed to load catalog');
        const data = (await res.json()) as CatalogResponse;
        if (!active) return;
        setLoadError('');
        setCatalog(data);
      } catch {
        if (active) setLoadError('Unable to load Med Invent Devices pricing catalog.');
      } finally {
        if (active) setLoading(false);
      }
    })();
    return () => {
      active = false;
    };
  }, []);

  const breakdown = useMemo(() => {
    if (!catalog) {
      return calculateOrderBreakdown([], [], {}, {});
    }
    return calculateOrderBreakdown(
      catalog.products,
      catalog.combos,
      productQuantities,
      comboQuantities
    );
  }, [catalog, productQuantities, comboQuantities]);

  function handleChangeProductQty(productId: string, nextQty: number) {
    setProductQuantities((prev) => ({
      ...prev,
      [productId]: Math.max(0, nextQty),
    }));
  }

  function handleChangeComboQty(comboId: string, nextQty: number) {
    setComboQuantities((prev) => ({
      ...prev,
      [comboId]: Math.max(0, nextQty),
    }));
  }

  function handleApplyComboSuggestion(suggestion: ComboSuggestion) {
    setProductQuantities((prev) => ({
      ...prev,
      [suggestion.expanderProductId]: suggestion.remainingExpanderQty,
      [suggestion.forcepsProductId]: suggestion.remainingForcepsQty,
    }));
    setComboQuantities((prev) => ({
      ...prev,
      [suggestion.comboId]: (prev[suggestion.comboId] ?? 0) + suggestion.comboCount,
    }));
  }

  function handleResetSelection() {
    setProductQuantities({});
    setComboQuantities({});
  }

  const settings = catalog?.settings;
  const contactPhone = settings?.displayPhone ?? '+91 90511 12020';
  const contactEmail = settings?.supportEmail ?? 'info@medinventdevices.com';

  return (
    <div className="min-h-screen bg-[#F8FAFC] text-[#0F172A]">
      {/* Top Bar */}
      <header className="border-b border-slate-200 bg-white">
        <div className="mx-auto flex max-w-7xl items-center justify-between gap-6 px-4 py-3.5 sm:px-6">
          <a
            href={settings?.websiteUrl ?? 'https://www.medinventdevices.com/corporate/index2.php'}
            target="_blank"
            rel="noopener noreferrer"
            className="font-display text-lg font-bold tracking-tight text-slate-900 whitespace-nowrap shrink-0"
          >
            Med Invent Devices
          </a>

          <nav
            aria-label="Primary Navigation"
            className="hidden items-center gap-5 text-sm font-medium text-slate-600 lg:flex"
          >
            <a
              href="#calculator"
              className="transition-colors hover:text-slate-900 whitespace-nowrap shrink-0"
            >
              Calculator
            </a>
            <a
              href="#combos"
              className="transition-colors hover:text-slate-900 whitespace-nowrap shrink-0"
            >
              Combo Packs
            </a>
            <a
              href="#rate-card"
              className="transition-colors hover:text-slate-900 whitespace-nowrap shrink-0"
            >
              Rate Card
            </a>
            <button
              type="button"
              onClick={() => setActiveResourceModal('catalogue')}
              className="text-[#1D4ED8] transition-colors hover:text-[#1E3A8A] hover:underline whitespace-nowrap shrink-0"
            >
              Catalogue
            </button>
            <button
              type="button"
              onClick={() => setActiveResourceModal('ready-reckoner')}
              className="text-[#1D4ED8] transition-colors hover:text-[#1E3A8A] hover:underline whitespace-nowrap shrink-0"
            >
              Ready Reckoner
            </button>
            <button
              type="button"
              onClick={() => setActiveResourceModal('stocking-guide')}
              className="text-[#1D4ED8] transition-colors hover:text-[#1E3A8A] hover:underline whitespace-nowrap shrink-0"
            >
              Stocking Guide
            </button>
            <Link
              href="/admin"
              className="transition-colors hover:text-slate-900 whitespace-nowrap shrink-0"
            >
              Admin Console
            </Link>
          </nav>

          <div className="flex flex-col items-end gap-1 shrink-0">
            <a
              href={`https://wa.me/${settings?.whatsappNumber ?? '919051112020'}`}
              target="_blank"
              rel="noopener noreferrer"
              className="inline-flex items-center gap-1.5 rounded-lg bg-[#0F172A] px-3.5 py-1.5 text-xs font-semibold text-white transition-colors hover:bg-slate-800 whitespace-nowrap shrink-0"
            >
              <Phone className="h-3.5 w-3.5" />
              <span>{contactPhone}</span>
            </a>
            <a
              href={`mailto:${contactEmail}?subject=${encodeURIComponent(
                'Product / Order Enquiry — Med Invent Devices'
              )}`}
              onClick={(e) => {
                e.preventDefault();
                setShowEmailCompose(true);
              }}
              className="inline-flex items-center gap-1 text-[11px] font-medium text-[#1D4ED8] transition-colors hover:text-[#1E3A8A] hover:underline whitespace-nowrap shrink-0"
            >
              <Mail className="h-3 w-3" />
              <span>{contactEmail}</span>
            </a>
          </div>
        </div>
      </header>

      <main className="mx-auto max-w-7xl px-4 pb-24 pt-6 sm:px-6 lg:pb-16">
        {loading ? (
          <div className="space-y-4 py-12">
            <div className="h-36 animate-pulse rounded-xl border border-slate-200 bg-white" />
            <div className="grid grid-cols-1 gap-6 lg:grid-cols-12">
              <div className="h-96 animate-pulse rounded-xl border border-slate-200 bg-white lg:col-span-7" />
              <div className="h-96 animate-pulse rounded-xl border border-slate-200 bg-white lg:col-span-5" />
            </div>
          </div>
        ) : loadError ? (
          <div className="my-12 rounded-xl border border-red-200 bg-white p-6 text-center">
            <p className="text-sm font-medium text-red-700">{loadError}</p>
            <button
              type="button"
              onClick={() => void fetchCatalog()}
              className="mt-3 rounded-lg bg-[#0F172A] px-4 py-2 text-xs font-semibold text-white"
            >
              Retry
            </button>
          </div>
        ) : catalog && !catalog.portalUnlocked ? (
          <CustomerPortalGate
            companyName={catalog.settings.companyName}
            displayPhone={catalog.settings.displayPhone}
            supportEmail={catalog.settings.supportEmail}
            onUnlocked={() => void fetchCatalog()}
          />
        ) : catalog ? (
          <>
            {/* Compact Clinical Hero Split */}
            <section className="mb-8 grid grid-cols-1 items-stretch gap-6 rounded-xl border border-slate-200 bg-white p-5 sm:p-7 lg:grid-cols-12">
              <div className="flex flex-col justify-between lg:col-span-7">
                <div>
                  <p className="text-xs font-medium text-[#1D4ED8]">
                    {catalog.settings.companyName} · Direct India Customer Pricing
                  </p>
                  <h1 className="mt-2 max-w-2xl font-display text-2xl font-bold tracking-tight text-slate-900 sm:text-3xl [text-wrap:balance]">
                    &apos;Pupil Expander&apos; (B-HEX, B-HEX 2.0, B-OCTA) &amp;
                    &apos;B-HEX Forceps&apos; Order Calculator
                  </h1>
                  <p className="mt-3 max-w-xl text-sm leading-relaxed text-slate-600">
                    Select individual packs from 1 to 20 pcs, combine discounted promo
                    combos, view exact GST-inclusive totals with free shipping across
                    India, and submit an itemized order request on WhatsApp.
                  </p>
                </div>

                {/* Mobile quick resource links */}
                <div className="mt-4 flex flex-wrap items-center gap-3 text-xs font-semibold lg:hidden">
                  <button
                    type="button"
                    onClick={() => setActiveResourceModal('catalogue')}
                    className="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-slate-50 px-3 py-1.5 text-[#1D4ED8]"
                  >
                    <BookOpen className="h-3.5 w-3.5" />
                    <span>Catalogue</span>
                  </button>
                  <button
                    type="button"
                    onClick={() => setActiveResourceModal('ready-reckoner')}
                    className="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-slate-50 px-3 py-1.5 text-[#1D4ED8]"
                  >
                    <FileText className="h-3.5 w-3.5" />
                    <span>Ready Reckoner</span>
                  </button>
                  <button
                    type="button"
                    onClick={() => setActiveResourceModal('stocking-guide')}
                    className="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-slate-50 px-3 py-1.5 text-[#1D4ED8]"
                  >
                    <FileText className="h-3.5 w-3.5" />
                    <span>Stocking Guide</span>
                  </button>
                  <Link
                    href="/admin"
                    className="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-slate-50 px-3 py-1.5 text-slate-700"
                  >
                    Admin Console
                  </Link>
                </div>

                <div className="mt-5 grid grid-cols-1 gap-3 border-t border-slate-100 pt-4 text-xs text-slate-700 sm:grid-cols-3">
                  <div className="flex items-center gap-2">
                    <ShieldCheck className="h-4 w-4 shrink-0 text-[#1D4ED8]" />
                    <span>All rates inclusive of GST</span>
                  </div>
                  <div className="flex items-center gap-2">
                    <Truck className="h-4 w-4 shrink-0 text-emerald-700" />
                    <span>Free shipping within India</span>
                  </div>
                  <div className="flex items-center justify-between gap-2 sm:justify-start">
                    <a
                      href="#calculator"
                      className="inline-flex items-center gap-1 font-semibold text-slate-900 hover:underline"
                    >
                      <span>Start selecting</span>
                      <ArrowDown className="h-3.5 w-3.5" />
                    </a>
                  </div>
                </div>
              </div>

              <div className="lg:col-span-5">
                <HeroDeviceVisual />
              </div>
            </section>

            {/* Unified Responsive Calculator Grid:
                Mobile (< lg): 01 Products -> 02 Combo Packs -> Order Summary & Customer Details -> Rate Card & Resources
                Desktop (>= lg): Row 1 (01 Products [7] + Order Summary & Details [5]) -> Row 2 (02 Combo Packs [12]) -> Row 3 (Rate Card & Resources [12]) */}
            <div
              id="calculator"
              className="flex flex-col gap-8 lg:grid lg:grid-cols-12 lg:items-start lg:gap-x-7 lg:gap-y-10"
            >
              <div className="order-1 space-y-8 lg:order-1 lg:col-span-7">
                <section className="space-y-4">
                  <div>
                    <h2 className="font-display text-xl font-bold text-slate-900">
                      01. Select Pupil Expanders &amp; B-HEX Forceps
                    </h2>
                    <div className="mt-2 space-y-1.5 text-sm">
                      <div className="flex flex-wrap items-center gap-x-2 gap-y-0.5">
                        <span className="font-bold text-[#0F172A]">
                          Which to Order?
                        </span>
                        <button
                          type="button"
                          onClick={() => setActiveResourceModal('ready-reckoner')}
                          className="font-semibold text-[#1D4ED8] hover:text-[#1E3A8A] hover:underline whitespace-nowrap"
                        >
                          View Ready Reckoner
                        </button>
                      </div>
                      <div className="flex flex-wrap items-center gap-x-2 gap-y-0.5">
                        <span className="font-bold text-[#0F172A]">
                          I do Phaco/ MSICS/ Both. Which Pupil Expander should I stock?
                        </span>
                        <button
                          type="button"
                          onClick={() => setActiveResourceModal('stocking-guide')}
                          className="font-semibold text-[#1D4ED8] hover:text-[#1E3A8A] hover:underline whitespace-nowrap"
                        >
                          View Stocking Guide
                        </button>
                      </div>
                    </div>
                    <p className="mt-2 text-sm text-slate-600">
                      Enter any quantity from 1 to 20 pcs. Intermediate quantities
                      automatically receive the lower pack tier rate.
                    </p>
                  </div>

                  <div className="space-y-4">
                    {catalog.products.map((product) => (
                      <ProductConfiguratorCard
                        key={product.id}
                        product={product}
                        quantity={productQuantities[product.id] ?? 0}
                        whatsappNumber={catalog.settings.whatsappNumber}
                        onChangeQuantity={handleChangeProductQty}
                      />
                    ))}
                  </div>
                </section>
              </div>

              {/* Section 02: Discounted Combo Promo Packs (2nd on mobile before details; full-width Row 2 on desktop) */}
              <div className="order-2 lg:order-3 lg:col-span-12">
                <ComboPackGrid
                  combos={catalog.combos}
                  products={catalog.products}
                  comboQuantities={comboQuantities}
                  distributorDisclaimer={catalog.settings.distributorDisclaimer}
                  onChangeComboQuantity={handleChangeComboQty}
                />
              </div>

              {/* Order Request Summary & Customer Details (3rd on mobile after combos; Row 1 right column on desktop) */}
              <div className="order-3 lg:order-2 lg:col-span-5">
                <OrderSummaryCheckout
                  breakdown={breakdown}
                  settings={catalog.settings}
                  productQuantities={productQuantities}
                  comboQuantities={comboQuantities}
                  onApplyComboSuggestion={handleApplyComboSuggestion}
                  onResetSelection={handleResetSelection}
                  onOrderCreated={() => void fetchCatalog()}
                />
              </div>

              {/* Reference Rate Card & Bottom Quick Reference Actions (4th on both mobile and desktop) */}
              <div className="order-4 space-y-6 lg:order-4 lg:col-span-12">
                {/* Official Reference Rate Card Toggle */}
                <section
                  id="rate-card"
                  className="scroll-mt-20 rounded-xl border border-slate-200 bg-white p-5"
                >
                  <div className="flex flex-wrap items-center justify-between gap-3">
                    <div>
                      <h2 className="font-display text-base font-bold text-slate-900">
                        Official Customer Rate Sheet Reference
                      </h2>
                      <p className="mt-0.5 text-xs text-slate-600">
                        Verify published pack tiers, MRP, and combo pricing directly
                        against the Med Invent Devices rate card.
                      </p>
                    </div>
                    <button
                      type="button"
                      onClick={() => setShowRateCard((prev) => !prev)}
                      className="rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-xs font-semibold text-slate-800 hover:bg-slate-50"
                    >
                      {showRateCard ? 'Hide Rate Sheet' : 'View Official Rate Sheet'}
                    </button>
                  </div>
                  {showRateCard ? (
                    <div className="mt-4">
                      <OfficialRateCardPreview />
                    </div>
                  ) : null}
                </section>

                {/* Bottom Quick Reference Actions (Catalogue, Ready Reckoner & Stocking Guide) */}
                <div className="flex flex-wrap items-center gap-3">
                  <button
                    type="button"
                    onClick={() => setActiveResourceModal('catalogue')}
                    className="inline-flex items-center gap-2 rounded-lg border border-slate-300 bg-white px-4 py-2.5 text-xs font-semibold text-[#1D4ED8] transition-colors hover:border-[#1D4ED8] hover:bg-[#EFF6FF] whitespace-nowrap"
                  >
                    <BookOpen className="h-4 w-4" />
                    <span>View Catalogue</span>
                  </button>
                  <button
                    type="button"
                    onClick={() => setActiveResourceModal('ready-reckoner')}
                    className="inline-flex items-center gap-2 rounded-lg border border-slate-300 bg-white px-4 py-2.5 text-xs font-semibold text-[#1D4ED8] transition-colors hover:border-[#1D4ED8] hover:bg-[#EFF6FF] whitespace-nowrap"
                  >
                    <FileText className="h-4 w-4" />
                    <span>View Ready Reckoner</span>
                  </button>
                  <button
                    type="button"
                    onClick={() => setActiveResourceModal('stocking-guide')}
                    className="inline-flex items-center gap-2 rounded-lg border border-slate-300 bg-white px-4 py-2.5 text-xs font-semibold text-[#1D4ED8] transition-colors hover:border-[#1D4ED8] hover:bg-[#EFF6FF] whitespace-nowrap"
                  >
                    <FileText className="h-4 w-4" />
                    <span>View Stocking Guide</span>
                  </button>
                </div>
              </div>
            </div>
          </>
        ) : null}
      </main>

      {/* Footer */}
      <footer className="border-t border-slate-200 bg-white py-6">
        <div className="mx-auto flex max-w-7xl flex-col justify-between gap-4 px-4 text-xs text-slate-600 lg:flex-row lg:items-center sm:px-6">
          <div className="space-y-1">
            <p className="whitespace-pre-line font-medium text-[#1E3A8A]">
              {settings?.patentFooterNote}
            </p>
            <div className="flex flex-wrap items-center gap-x-3 gap-y-1 text-slate-500">
              <span>
                Ph:{' '}
                <a
                  href={`tel:${contactPhone.replace(/\s+/g, '')}`}
                  className="font-medium text-slate-700 hover:underline"
                >
                  {contactPhone}
                </a>
              </span>
              <span aria-hidden="true">·</span>
              <span>
                email:{' '}
                <a
                  href={`mailto:${contactEmail}?subject=${encodeURIComponent(
                    'Product / Order Enquiry — Med Invent Devices'
                  )}`}
                  onClick={(e) => {
                    e.preventDefault();
                    setShowEmailCompose(true);
                  }}
                  className="font-medium text-[#1D4ED8] hover:underline"
                >
                  {contactEmail}
                </a>
              </span>
            </div>
          </div>
          <div className="flex items-center gap-4 whitespace-nowrap text-slate-500">
            <a
              href={settings?.websiteUrl ?? 'https://www.medinventdevices.com/corporate/index2.php'}
              target="_blank"
              rel="noopener noreferrer"
              className="hover:text-slate-900 hover:underline"
            >
              medinventdevices.com
            </a>
            <Link href="/admin" className="hover:text-slate-900 hover:underline">
              Admin Panel
            </Link>
          </div>
        </div>
      </footer>

      {/* Catalogue, Ready Reckoner & Stocking Guide Viewer Modal */}
      {activeResourceModal ? (
        <div
          className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4"
          role="dialog"
          aria-modal="true"
          aria-labelledby="resource-modal-title"
        >
          <div className="flex max-h-[92vh] w-full max-w-4xl flex-col overflow-hidden rounded-xl border border-slate-200 bg-white shadow-xl">
            <div className="flex items-center justify-between gap-4 border-b border-slate-200 px-5 py-3.5">
              <div>
                <h2
                  id="resource-modal-title"
                  className="font-display text-base font-bold text-slate-900"
                >
                  {activeResourceModal === 'catalogue'
                    ? 'Product Catalogue — B-HEX, B-HEX 2.0, B-OCTA & B-HEX 23G Forceps'
                    : activeResourceModal === 'ready-reckoner'
                      ? 'Ready Reckoner — Which Pupil Expander to Order?'
                      : 'Stocking Guide — Wondering Which Pupil Expander to Stock?'}
                </h2>
                <p className="text-xs text-slate-500">
                  {activeResourceModal === 'catalogue'
                    ? 'Official Med Invent Devices Pvt. Ltd. Product Brochure (PDF)'
                    : activeResourceModal === 'ready-reckoner'
                      ? 'Clinical selection guide for PHACO, MSICS, Elastic & Rigid Pupils'
                      : 'Choices simplified for PHACO ONLY, MSICS ONLY & PHACO + MSICS surgeons'}
                </p>
              </div>
              <div className="flex items-center gap-2">
                <a
                  href={
                    activeResourceModal === 'catalogue'
                      ? ASSET_PATHS.cataloguePdf
                      : activeResourceModal === 'ready-reckoner'
                        ? ASSET_PATHS.readyReckoner
                        : ASSET_PATHS.stockingGuide
                  }
                  target="_blank"
                  rel="noopener noreferrer"
                  className="inline-flex items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-semibold text-slate-800 hover:bg-slate-50 whitespace-nowrap"
                >
                  {activeResourceModal === 'catalogue' ? (
                    <>
                      <Download className="h-3.5 w-3.5" />
                      <span>Open / Download PDF</span>
                    </>
                  ) : (
                    <>
                      <ExternalLink className="h-3.5 w-3.5" />
                      <span>Open Full Image</span>
                    </>
                  )}
                </a>
                <button
                  type="button"
                  aria-label="Close document preview"
                  onClick={() => setActiveResourceModal(null)}
                  className="rounded-lg p-1.5 text-slate-500 hover:bg-slate-100 hover:text-slate-900"
                >
                  <X className="h-5 w-5" />
                </button>
              </div>
            </div>

            <div className="flex-1 overflow-y-auto bg-slate-50 p-4">
              {activeResourceModal === 'catalogue' ? (
                <iframe
                  src={ASSET_PATHS.cataloguePdf}
                  title="Med Invent Devices Product Catalogue PDF"
                  className="h-[72vh] w-full rounded-lg border border-slate-200 bg-white"
                />
              ) : activeResourceModal === 'ready-reckoner' ? (
                <ReadyReckonerPreview />
              ) : (
                <StockingGuidePreview />
              )}
            </div>
          </div>
        </div>
      ) : null}

      {/* Direct Email Composing Modal */}
      {showEmailCompose ? (
        <EmailComposeModal
          recipientEmail={contactEmail}
          companyName={settings?.companyName ?? 'Med Invent Devices Pvt Ltd'}
          onClose={() => setShowEmailCompose(false)}
        />
      ) : null}

      {/* Mobile Compact Sticky Summary Bar (<= 15% mobile viewport height) */}
      {catalog?.portalUnlocked ? (
        <div className="fixed inset-x-0 bottom-0 z-30 border-t border-slate-200 bg-white/95 px-4 py-2.5 backdrop-blur lg:hidden">
          <div className="mx-auto flex max-w-lg items-center justify-between gap-3">
            <div>
              <div className="text-[11px] text-slate-500">
                {breakdown.totalUnitsExpanders} Exp · {breakdown.totalUnitsForceps} Frc · Free Shipping
              </div>
              <div className="font-mono text-base font-bold tabular-nums text-slate-900">
                {formatINR(breakdown.grandTotalInclGst)}
              </div>
            </div>
            <a
              href="#checkout-summary"
              className="rounded-lg bg-[#15803D] px-4 py-2.5 text-xs font-semibold text-white whitespace-nowrap"
            >
              Review &amp; Send
            </a>
          </div>
        </div>
      ) : null}
    </div>
  );
}
