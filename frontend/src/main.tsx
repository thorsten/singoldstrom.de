import { StrictMode } from 'react';
import { createRoot } from 'react-dom/client';
import { App, isBarePath } from './App';
import { registerServiceWorker } from './lib/serviceWorker';
import './styles/app.css';

const container = document.getElementById('app');
if (container) {
  createRoot(container).render(
    <StrictMode>
      <App path={window.location.pathname} />
    </StrictMode>,
  );
}

// Widget und Kiosk laufen ohne Service Worker
registerServiceWorker(import.meta.env.PROD && !isBarePath(window.location.pathname));
