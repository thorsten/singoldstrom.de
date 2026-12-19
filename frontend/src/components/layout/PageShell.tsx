import type { ReactNode } from 'react';
import { Co2Source } from './Co2Source';
import { Footer } from './Footer';
import { Header } from './Header';

export function PageShell({ path, children, dataStatus }: { path: string; children: ReactNode; dataStatus?: ReactNode }) {
  return (
    <div className="flex min-h-screen flex-col">
      <a href="#inhalt" className="sr-only focus:not-sr-only focus:absolute focus:left-4 focus:top-4 focus:z-50 focus:rounded-full focus:bg-white focus:px-4 focus:py-2 focus:text-koenigsblau">
        Zum Inhalt springen
      </a>
      <Header path={path} />
      <main id="inhalt" className="flex-1">
        {children}
      </main>
      <Footer dataStatus={dataStatus} extraSources={<Co2Source />} />
    </div>
  );
}
