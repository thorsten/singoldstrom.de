/** „Daten veraltet“: ein Import ist fehlgeschlagen oder der Cron läuft nicht (siehe DataHealth.php) */
export function StaleBanner({ problems }: { problems: string[] }) {
  return (
    <div className="container-page mb-6">
      <div role="status" className="flex gap-3 rounded-tile border border-hero-line bg-hero-card px-4 py-3 text-sm text-white">
        <svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" className="mt-0.5 shrink-0">
          <path d="M12 3 2 20h20L12 3Z" strokeLinejoin="round" />
          <path d="M12 10v4M12 17v.5" strokeLinecap="round" />
        </svg>
        <div>
          <p className="font-semibold">Daten veraltet</p>
          <ul className="text-hero-muted">
            {problems.map((problem) => (
              <li key={problem}>{problem}</li>
            ))}
          </ul>
          <a href="/status" className="text-hero-muted underline hover:text-white">
            Status der Datenquellen
          </a>
        </div>
      </div>
    </div>
  );
}
