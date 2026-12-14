import { promises as fs } from 'node:fs';
import path from 'node:path';
import { NextRequest, NextResponse } from 'next/server';
import { isAdminAuthenticated } from '@/lib/auth';
import { buildZipArchive } from '@/lib/zip';

export const dynamic = 'force-dynamic';
export const revalidate = 0;

const PHP_ROOT = path.join(process.cwd(), 'php-package');
const ASSETS_ROOT = path.join(process.cwd(), 'public', 'assets', 'aistudio');

const BUNDLED_MEDIA_ASSETS: Array<{ sourceName: string; targetRelPath: string }> = [
  {
    sourceName: 'Pupil_Expander_Kit_4fa65b24.jpg',
    targetRelPath: 'assets/pupil-expander-kit.jpg',
  },
  {
    sourceName: 'B-HEX_Pup_Exp_9e302d2f.JPG',
    targetRelPath: 'assets/b-hex.jpg',
  },
  {
    sourceName: 'B-HEX_Pup_Exp_2.0_48d54665.JPG',
    targetRelPath: 'assets/b-hex-2.jpg',
  },
  {
    sourceName: 'B-OCTA_Pup_Exp_4df69509.JPG',
    targetRelPath: 'assets/b-octa.jpg',
  },
  {
    sourceName: 'B-HEX_23G_Forceps_7af29f1e.jpg',
    targetRelPath: 'assets/b-hex-forceps.jpg',
  },
  {
    sourceName: 'Customer_Rates_B-HEX__B-HEX_2.0__B-OCTA___B-HEX_Forceps_27048ef1.jpg',
    targetRelPath: 'assets/rate-card.jpg',
  },
  {
    sourceName: 'Ready_Reckoner_B-HEX___B-OCTA_Usage_99c2e4df.jpg',
    targetRelPath: 'assets/ready-reckoner.jpg',
  },
  {
    sourceName: 'Stocking_Guide_f7a90ad3.jpg',
    targetRelPath: 'assets/stocking-guide.jpg',
  },
  {
    sourceName: 'Catalogue-2_B-HEX__B-HEX_2.0__B-OCTA_Pupil_Expander___Forceps_8fdfc1bd.pdf',
    targetRelPath: 'assets/catalogue.pdf',
  },
];

interface CollectedFile {
  relPath: string;
  content: Buffer;
  isBinary: boolean;
}

async function collectPhpFiles(
  dir: string,
  baseDir: string
): Promise<CollectedFile[]> {
  const entries = await fs.readdir(dir, { withFileTypes: true });
  const results: CollectedFile[] = [];

  for (const entry of entries) {
    const fullPath = path.join(dir, entry.name);
    if (entry.isDirectory()) {
      const sub = await collectPhpFiles(fullPath, baseDir);
      results.push(...sub);
    } else if (entry.isFile()) {
      // Never accidentally bundle any local credential file if created during testing
      if (entry.name === 'db.local.php') continue;
      const relPath = path.relative(baseDir, fullPath).replace(/\\/g, '/');
      const content = await fs.readFile(fullPath);
      const isBinary = /\.(jpg|jpeg|png|gif|webp|pdf|zip)$/i.test(entry.name);
      results.push({ relPath, content, isBinary });
    }
  }
  return results;
}

async function collectAllBundleFiles(): Promise<CollectedFile[]> {
  const files = await collectPhpFiles(PHP_ROOT, PHP_ROOT);

  for (const media of BUNDLED_MEDIA_ASSETS) {
    const srcPath = path.join(ASSETS_ROOT, media.sourceName);
    try {
      const content = await fs.readFile(srcPath);
      files.push({
        relPath: media.targetRelPath,
        content,
        isBinary: true,
      });
    } catch {
      // Skip if an optional asset is missing
    }
  }

  return files;
}

export async function GET(req: NextRequest) {
  if (!(await isAdminAuthenticated())) {
    return NextResponse.json({ error: 'Unauthorized' }, { status: 401 });
  }

  const files = await collectAllBundleFiles();
  const mode = req.nextUrl.searchParams.get('mode');

  if (mode === 'manifest') {
    return NextResponse.json(
      {
        files: files.map((f) => ({
          path: `order-calculator/${f.relPath}`,
          size: f.content.length,
          isBinary: f.isBinary,
          preview: f.isBinary
            ? `[Bundled Media Asset: order-calculator/${f.relPath} — ${(f.content.length / 1024).toFixed(1)} KB]\nIncluded automatically inside medinvent-php-mysql-calculator.zip for direct cPanel upload.`
            : f.content.toString('utf8'),
        })),
      },
      {
        headers: {
          'Cache-Control': 'no-store, no-cache, must-revalidate, proxy-revalidate',
          Pragma: 'no-cache',
          Expires: '0',
        },
      }
    );
  }

  const zipBuffer = buildZipArchive(
    files.map((f) => ({
      name: `order-calculator/${f.relPath}`,
      content: f.content,
    }))
  );

  return new NextResponse(new Uint8Array(zipBuffer), {
    status: 200,
    headers: {
      'Content-Type': 'application/zip',
      'Content-Disposition':
        'attachment; filename="medinvent-php-mysql-calculator.zip"',
      'Content-Length': String(zipBuffer.length),
      'Cache-Control': 'no-store, no-cache, must-revalidate, proxy-revalidate',
      Pragma: 'no-cache',
      Expires: '0',
    },
  });
}
