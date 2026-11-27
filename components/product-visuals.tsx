'use client';

import Image from 'next/image';
import type { Product } from '@/lib/types';

export const ASSET_PATHS = {
  heroKit: '/assets/aistudio/Pupil_Expander_Kit_4fa65b24.jpg',
  bHex: '/assets/aistudio/B-HEX_Pup_Exp_9e302d2f.JPG',
  bHex2: '/assets/aistudio/B-HEX_Pup_Exp_2.0_48d54665.JPG',
  bOcta: '/assets/aistudio/B-OCTA_Pup_Exp_4df69509.JPG',
  forceps: '/assets/aistudio/B-HEX_23G_Forceps_7af29f1e.jpg',
  rateCard:
    '/assets/aistudio/Customer_Rates_B-HEX__B-HEX_2.0__B-OCTA___B-HEX_Forceps_27048ef1.jpg',
  readyReckoner:
    '/assets/aistudio/Ready_Reckoner_B-HEX___B-OCTA_Usage_99c2e4df.jpg',
  stockingGuide: '/assets/aistudio/Stocking_Guide_f7a90ad3.jpg',
  cataloguePdf:
    '/assets/aistudio/Catalogue-2_B-HEX__B-HEX_2.0__B-OCTA_Pupil_Expander___Forceps_8fdfc1bd.pdf',
} as const;

export function HeroDeviceVisual() {
  return (
    <div className="relative aspect-[16/9] w-full overflow-hidden rounded-xl border border-slate-200 bg-[#C7651D] lg:h-full lg:min-h-[240px] lg:aspect-auto">
      <Image
        src={ASSET_PATHS.heroKit}
        alt="Complete Pupil Expander Kit — B-HEX, B-HEX 2.0, B-OCTA 8.00 Pupil Expanders and B-HEX 23G Forceps by Med Invent Devices Pvt. Ltd."
        fill
        priority
        sizes="(max-width: 1024px) 100vw, 50vw"
        className="object-contain"
        referrerPolicy="no-referrer"
      />
    </div>
  );
}

export function ProductThumbnail({
  imageKey,
  alt,
}: {
  imageKey: Product['imageKey'];
  alt: string;
}) {
  const src =
    imageKey === 'b-hex'
      ? ASSET_PATHS.bHex
      : imageKey === 'b-hex-2'
        ? ASSET_PATHS.bHex2
        : imageKey === 'b-octa'
          ? ASSET_PATHS.bOcta
          : imageKey === 'forceps'
            ? ASSET_PATHS.forceps
            : imageKey === 'hero'
              ? ASSET_PATHS.heroKit
              : ASSET_PATHS.bHex;

  return (
    <div className="relative aspect-[4/3] w-28 shrink-0 overflow-hidden rounded-lg border border-slate-200 bg-white sm:w-32">
      <Image
        src={src}
        alt={alt}
        fill
        sizes="140px"
        className="object-cover"
        referrerPolicy="no-referrer"
      />
    </div>
  );
}

export function OfficialRateCardPreview() {
  return (
    <div className="overflow-hidden rounded-xl border border-slate-200 bg-white">
      <Image
        src={ASSET_PATHS.rateCard}
        alt="Med Invent Devices Pvt Ltd Official Customer Rate Card"
        width={1024}
        height={920}
        className="h-auto w-full object-contain"
        referrerPolicy="no-referrer"
      />
    </div>
  );
}

export function ReadyReckonerPreview() {
  return (
    <div className="overflow-hidden rounded-xl border border-slate-200 bg-white">
      <Image
        src={ASSET_PATHS.readyReckoner}
        alt="Ready Reckoner: Which is best suited for PHACO or MSICS — B-HEX, B-HEX 2.0, or B-OCTA 8.00"
        width={1280}
        height={720}
        className="h-auto w-full object-contain"
        referrerPolicy="no-referrer"
      />
    </div>
  );
}

export function StockingGuidePreview() {
  return (
    <div className="overflow-hidden rounded-xl border border-slate-200 bg-white">
      <Image
        src={ASSET_PATHS.stockingGuide}
        alt="Stocking Guide: Wondering Which Pupil Expander to Stock? Choices Simplified for PHACO ONLY, MSICS ONLY, and PHACO & MSICS Surgeons"
        width={1200}
        height={1500}
        className="h-auto w-full object-contain"
        referrerPolicy="no-referrer"
      />
    </div>
  );
}
