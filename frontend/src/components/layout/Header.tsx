import { useEffect, useId, useRef, useState } from 'react';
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
  { href: '/rekorde', label: 'Rekorde' },
  { href: '/ueber', label: 'Über' },
];

/**
 * Ab lg steht die Navigation als Pille in der Kopfzeile, darunter öffnet ein Hamburger-Button ein Menü unter der
 * Kopfzeile. Escape schließt es und gibt den Fokus an den Button zurück.
 */
export function Header({ path }: { path: string }) {
  const [open, setOpen] = useState(false);
  const menuId = useId();
  const buttonRef = useRef<HTMLButtonElement>(null);

  useEffect(() => {
    if (!open) {
      return undefined;
    }
    const onKeyDown = (event: KeyboardEvent) => {
      if (event.key === 'Escape') {
        setOpen(false);
        buttonRef.current?.focus();
      }
    };
    document.addEventListener('keydown', onKeyDown);
    return () => document.removeEventListener('keydown', onKeyDown);
  }, [open]);

  return (
    <header className="bg-hero pt-[env(safe-area-inset-top)] text-white">
      <div className="container-page py-5">
        <div className="flex items-center gap-3">
          <div className="min-w-0 flex-1">
            <Logo />
          </div>
          <nav aria-label="Hauptnavigation" className="hidden lg:block">
            <ul className="flex gap-1 rounded-full bg-hero-card p-1">
              {NAV.map((item) => (
                <li key={item.href}>
                  <NavLink item={item} current={item.href === path} className="rounded-full px-4" />
                </li>
              ))}
            </ul>
          </nav>
          <a href="/leichte-sprache" className="hidden min-h-11 items-center text-sm text-hero-muted underline hover:text-white lg:inline-flex">
            Leichte Sprache
          </a>
          <ThemeToggle />
          <button
            ref={buttonRef}
            type="button"
            aria-expanded={open}
            aria-controls={menuId}
            aria-label={open ? 'Menü schließen' : 'Menü öffnen'}
            onClick={() => setOpen((value) => !value)}
            className="inline-flex h-11 w-11 items-center justify-center rounded-full bg-hero-card text-white lg:hidden"
          >
            <svg viewBox="0 0 24 24" width="22" height="22" aria-hidden="true" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round">
              {open ? <path d="M6 6l12 12M18 6L6 18" /> : <path d="M4 7h16M4 12h16M4 17h16" />}
            </svg>
          </button>
        </div>
        {open ? (
          <nav id={menuId} aria-label="Menü" className="mt-4 lg:hidden">
            <ul className="flex flex-col gap-1 rounded-3xl bg-hero-card p-2">
              {NAV.map((item) => (
                <li key={item.href}>
                  <NavLink item={item} current={item.href === path} className="w-full rounded-2xl px-4" />
                </li>
              ))}
              <li>
                <NavLink
                  item={{ href: '/leichte-sprache', label: 'Leichte Sprache' }}
                  current={path === '/leichte-sprache'}
                  className="w-full rounded-2xl px-4"
                />
              </li>
            </ul>
          </nav>
        ) : null}
      </div>
    </header>
  );
}

function NavLink({ item, current, className }: { item: NavItem; current: boolean; className: string }) {
  return (
    <a
      href={item.href}
      aria-current={current ? 'page' : undefined}
      className={`flex min-h-11 items-center text-sm font-semibold transition-colors ${className} ${
        current ? 'bg-white text-koenigsblau' : 'text-hero-muted hover:text-white'
      }`}
    >
      {item.label}
    </a>
  );
}
