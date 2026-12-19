import { ThemeToggle } from '../../theme/ThemeToggle';
import { Logo } from './Logo';

interface NavItem {
  href: string;
  label: string;
}

const NAV: NavItem[] = [
  { href: '/', label: 'Dashboard' },
  { href: '/ladesaeulen', label: 'Ladesäulen' },
  { href: '/szenario', label: 'Gedankenspiel' },
  { href: '/ueber', label: 'Über' },
];

export function Header({ path }: { path: string }) {
  return (
    <header className="bg-hero pt-[env(safe-area-inset-top)] text-white">
      {/* Mobil steht die Navigation immer in einer eigenen Zeile: kein schriftabhängiger Umbruch, kein Layout-Shift */}
      <div className="container-page grid grid-cols-[1fr_auto] items-center gap-x-3 gap-y-4 py-5 md:grid-cols-[1fr_auto_auto]">
        <Logo />
        <nav aria-label="Hauptnavigation" className="col-span-2 row-start-2 md:col-span-1 md:col-start-2 md:row-start-1">
            {/* Mobil 2 × 2, damit vier Einträge auch bei 320 px ohne Umbruch in der Pille passen */}
            <ul className="grid grid-cols-2 gap-1 rounded-3xl bg-hero-card p-1 md:flex md:flex-nowrap md:rounded-full">
              {NAV.map((item) => {
                const current = item.href === path;
                return (
                  <li key={item.href}>
                    <a
                      href={item.href}
                      aria-current={current ? 'page' : undefined}
                      className={`flex min-h-11 items-center justify-center rounded-full px-4 text-sm font-semibold transition-colors ${
                        current ? 'bg-white text-koenigsblau' : 'text-hero-muted hover:text-white'
                      }`}
                    >
                      {item.label}
                    </a>
                  </li>
                );
              })}
            </ul>
        </nav>
        <div className="col-start-2 row-start-1 md:col-start-3">
          <ThemeToggle />
        </div>
      </div>
    </header>
  );
}
