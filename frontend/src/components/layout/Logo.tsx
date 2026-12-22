/** Sonne (Hellgrün) über zwei Wellen (Petrol) plus Wortmarke. Kein Stadtlogo. */
export function Logo() {
  return (
    <a href="/" className="inline-flex min-h-11 items-center gap-2.5 rounded-full text-white" aria-label="SingoldStrom – Startseite">
      <svg aria-hidden="true" width="34" height="34" viewBox="0 0 34 34" fill="none">
        <circle cx="17" cy="11" r="7" fill="#ABC950" />
        <path d="M3 22c3.5-3 7-3 10.5 0s7 3 10.5 0 7-3 7 0" stroke="#3FB3AE" strokeWidth="2.6" strokeLinecap="round" />
        <path d="M3 28c3.5-3 7-3 10.5 0s7 3 10.5 0 7-3 7 0" stroke="#3FB3AE" strokeWidth="2.6" strokeLinecap="round" />
      </svg>
      <span className="font-display text-xl font-medium tracking-tight">
        Singold<strong className="font-bold">Strom</strong>
      </span>
    </a>
  );
}
