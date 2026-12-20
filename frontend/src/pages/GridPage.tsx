import { FrequencyCard } from '../components/grid/FrequencyCard';
import { PowerMixCard } from '../components/grid/PowerMixCard';
import { PriceHeatmap } from '../components/grid/PriceHeatmap';

/** /netz: Netzfrequenz, Strommix Deutschland und Börsenstrompreise. Jede Karte lädt und scheitert für sich. */
export function GridPage() {
  return (
    <>
      <div className="bg-hero pb-16 pt-6 text-white">
        <div className="container-page">
          <h1 className="font-display text-4xl font-semibold sm:text-5xl">Stromnetz</h1>
          <p className="mt-3 max-w-2xl text-hero-muted">
            Was gerade im deutschen Stromnetz passiert: wie stabil die Frequenz ist, woraus der Strom kommt und was er an der Börse
            kostet. Der Sonnenstrom aus Schwabmünchen ist ein kleiner Teil davon.
          </p>
        </div>
      </div>
      <div className="container-page -mt-10 space-y-8">
        <div className="grid gap-8 lg:grid-cols-2">
          <FrequencyCard />
          <PowerMixCard />
        </div>
        <PriceHeatmap />
      </div>
    </>
  );
}
