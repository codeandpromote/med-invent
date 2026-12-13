'use client';

import { AlertCircle, ArrowUpRight, Minus, Plus } from 'lucide-react';
import { calculateComboSavingsVsIndividual, formatINR } from '@/lib/pricing';
import type { ComboPack, Product } from '@/lib/types';

interface ComboPackGridProps {
  combos: ComboPack[];
  products: Product[];
  comboQuantities: Record<string, number>;
  distributorDisclaimer: string;
  onChangeComboQuantity: (comboId: string, nextQty: number) => void;
}

const THEME_HEADER: Record<ComboPack['accentTheme'], string> = {
  blue: 'bg-[#EFF6FF] border-[#BFDBFE] text-[#1E3A8A]',
  lime: 'bg-[#F7FEE7] border-[#D9F99D] text-[#365314]',
  terracotta: 'bg-[#FFF7ED] border-[#FED7AA] text-[#9A3412]',
};

const THEME_ACTIVE_ROW: Record<ComboPack['accentTheme'], string> = {
  blue: 'bg-[#EFF6FF]/60',
  lime: 'bg-[#F7FEE7]/70',
  terracotta: 'bg-[#FFF7ED]/70',
};

const THEME_ACTIVE_STEPPER: Record<ComboPack['accentTheme'], string> = {
  blue: 'border-[#93C5FD] bg-white',
  lime: 'border-[#BEF264] bg-white',
  terracotta: 'border-[#FDBA74] bg-white',
};

export function ComboPackGrid({
  combos,
  products,
  comboQuantities,
  distributorDisclaimer,
  onChangeComboQuantity,
}: ComboPackGridProps) {
  const productsById = new Map(products.map((p) => [p.id, p]));

  const totalSelectedCombos = Object.values(comboQuantities).reduce(
    (acc, qty) => acc + Math.max(0, qty || 0),
    0
  );

  // Group combos by expander model
  const groups = new Map<string, ComboPack[]>();
  for (const combo of combos) {
    const list = groups.get(combo.expanderProductId) ?? [];
    list.push(combo);
    groups.set(combo.expanderProductId, list);
  }

  return (
    <section id="combos" className="w-full scroll-mt-20 space-y-4">
      <div className="space-y-3">
        <div className="flex flex-col gap-2 sm:flex-row sm:items-end sm:justify-between">
          <div>
            <h2 className="font-display text-xl font-bold text-slate-900 sm:text-2xl">
              02. Discounted Combo Promo Packs
            </h2>
            <p className="mt-1 text-sm text-slate-600">
              Select multiple identical combos or pair combos with additional standalone expanders.
            </p>
          </div>
          {totalSelectedCombos > 0 ? (
            <a
              href="#checkout-summary"
              className="inline-flex w-fit items-center gap-1.5 rounded-lg border border-[#1D4ED8]/25 bg-[#EFF6FF] px-3.5 py-2 text-xs font-semibold text-[#1D4ED8] transition-colors hover:bg-[#DBEAFE] whitespace-nowrap"
            >
              <span>
                {totalSelectedCombos} Combo{totalSelectedCombos > 1 ? 's' : ''} Selected · Go to Summary
              </span>
              <ArrowUpRight className="h-3.5 w-3.5" />
            </a>
          ) : null}
        </div>

        <div className="flex items-start gap-2.5 rounded-lg border border-red-200/80 bg-red-50/70 px-3.5 py-2.5 text-xs font-semibold leading-relaxed text-red-700 sm:items-center sm:px-4">
          <AlertCircle className="mt-0.5 h-4 w-4 shrink-0 text-red-600 sm:mt-0" />
          <span>{distributorDisclaimer}</span>
        </div>
      </div>

      <div className="grid grid-cols-1 gap-4 md:grid-cols-3 lg:gap-6">
        {Array.from(groups.entries()).map(([expanderId, groupCombos]) => {
          const expProduct = productsById.get(expanderId);
          const theme = groupCombos[0]?.accentTheme ?? 'blue';
          return (
            <div
              key={expanderId}
              className="flex h-full flex-col overflow-hidden rounded-xl border border-slate-200 bg-white shadow-[0_1px_2px_rgba(15,23,42,0.03)]"
            >
              {/* Fixed equal-height 2-line header so all 3 columns align row-for-row */}
              <div
                className={`flex min-h-[72px] flex-col justify-center border-b px-4 py-3.5 sm:px-5 ${THEME_HEADER[theme]}`}
              >
                <div className="text-sm font-bold leading-snug tracking-tight sm:text-[15px]">
                  {expProduct?.name ?? 'Combo Offer'}
                </div>
                <div className="mt-0.5 text-xs font-semibold opacity-85">
                  + B-HEX 23G Forceps
                </div>
              </div>

              <div className="flex flex-1 flex-col divide-y divide-slate-100">
                {groupCombos.map((combo) => {
                  const qty = comboQuantities[combo.id] ?? 0;
                  const forcepProduct = productsById.get(combo.forcepsProductId);
                  const savingsVsIndividual = calculateComboSavingsVsIndividual(
                    combo,
                    expProduct,
                    forcepProduct
                  );
                  return (
                    <div
                      key={combo.id}
                      className={`flex flex-1 flex-row items-center justify-between gap-3 px-4 py-3.5 transition-colors sm:px-5 md:flex-col md:items-stretch lg:flex-row lg:items-center lg:justify-between ${
                        qty > 0 ? THEME_ACTIVE_ROW[theme] : ''
                      }`}
                    >
                      <div className="min-w-0">
                        <div className="text-[13.5px] font-semibold text-slate-900">
                          {combo.expanderQty} Expanders + {combo.forcepsQty} Forceps
                        </div>
                        <div className="mt-1 flex flex-wrap items-baseline gap-x-2.5 gap-y-0.5 tabular-nums">
                          <span className="font-mono text-base font-bold text-slate-900">
                            {formatINR(combo.comboPriceInclGst)}
                          </span>
                          {savingsVsIndividual > 0 ? (
                            <span className="text-xs font-semibold text-emerald-700 whitespace-nowrap">
                              Save {formatINR(savingsVsIndividual)}
                            </span>
                          ) : null}
                        </div>
                      </div>

                      <div
                        className={`flex shrink-0 items-center justify-between gap-1 rounded-lg border p-1 transition-colors md:w-full lg:w-auto ${
                          qty > 0
                            ? THEME_ACTIVE_STEPPER[theme]
                            : 'border-slate-200 bg-slate-50/70'
                        }`}
                      >
                        <button
                          type="button"
                          aria-label={`Remove ${combo.name}`}
                          onClick={() =>
                            onChangeComboQuantity(combo.id, Math.max(0, qty - 1))
                          }
                          disabled={qty === 0}
                          className="flex h-9 w-9 items-center justify-center rounded-md border border-slate-200 bg-white text-slate-700 transition-colors hover:bg-slate-100 disabled:cursor-not-allowed disabled:opacity-45 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1D4ED8]"
                        >
                          <Minus className="h-3.5 w-3.5" />
                        </button>
                        <span
                          className={`min-w-[2.25rem] text-center font-mono text-sm font-bold tabular-nums ${
                            qty > 0 ? 'text-[#1D4ED8]' : 'text-slate-700'
                          }`}
                          aria-label={`${combo.name} count`}
                        >
                          {qty}
                        </span>
                        <button
                          type="button"
                          aria-label={`Add ${combo.name}`}
                          onClick={() => onChangeComboQuantity(combo.id, qty + 1)}
                          className="flex h-9 w-9 items-center justify-center rounded-md border border-slate-200 bg-white text-slate-700 transition-colors hover:border-slate-300 hover:bg-slate-100 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1D4ED8]"
                        >
                          <Plus className="h-3.5 w-3.5" />
                        </button>
                      </div>
                    </div>
                  );
                })}
              </div>
            </div>
          );
        })}
      </div>
    </section>
  );
}
