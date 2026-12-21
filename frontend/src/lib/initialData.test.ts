import { afterEach, describe, expect, it } from 'vitest';
import { dropInitialData, initialData, resetInitialData } from './initialData';

function embed(text: string): void {
  const script = document.createElement('script');
  script.type = 'application/json';
  script.id = 'initial-data';
  script.textContent = text;
  document.head.append(script);
}

afterEach(() => {
  document.getElementById('initial-data')?.remove();
  resetInitialData();
});

describe('initialData', () => {
  it('returns the embedded answer for an address', () => {
    embed(JSON.stringify({ '/api/summary': { year: 2026 } }));

    expect(initialData('/api/summary')).toEqual({ year: 2026 });
    expect(initialData('/api/meta')).toBeUndefined();
  });

  it('forgets an answer once it is dropped', () => {
    embed(JSON.stringify({ '/api/summary': { year: 2026 } }));
    expect(initialData('/api/summary')).toBeDefined();

    dropInitialData('/api/summary');
    expect(initialData('/api/summary')).toBeUndefined();
  });

  it('has nothing without an embedding, with broken JSON or with a value that is no object', () => {
    dropInitialData('/api/summary');
    expect(initialData('/api/summary')).toBeUndefined();

    for (const text of ['{broken', 'null', '']) {
      resetInitialData();
      document.getElementById('initial-data')?.remove();
      embed(text);
      expect(initialData('/api/summary')).toBeUndefined();
    }
  });
});
